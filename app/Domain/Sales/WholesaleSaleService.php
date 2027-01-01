<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Debts\CustomerPaymentService;
use App\Domain\Inventory\StockService;
use App\Domain\Pricing\CustomerPricingService;
use App\Domain\Settings\SettingService;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\PriceSource;
use App\Enums\SaleChannel;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\CustomerPriceHistory;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class WholesaleSaleService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly CustomerPricingService $pricingService,
        private readonly CustomerPaymentService $paymentService,
        private readonly SettingService $settingService,
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Confirm an atomic wholesale invoice to a restaurant/business customer.
     * Supports all 7 payment options with live reconciliation and immutable snapshots.
     *
     * @param  array{
     *     branch_id: int,
     *     customer_id: int,
     *     sale_date?: string|null,
     *     payment_option: string, // credit, partial, current_only, current_plus_old, full_settlement, custom_allocation, advance_credit
     *     amount_received?: int,
     *     financial_account_id?: int|null,
     *     payment_method?: string,
     *     custom_allocations?: array<int, int>, // [sale_id => amount] (use 0 or 'current' for current invoice)
     *     invoice_discount?: int,
     *     notes?: string|null,
     *     idempotency_key?: string|null,
     *     user_id?: int|null,
     *     items: array<int, array{
     *         product_id: int,
     *         unit_id?: int|null,
     *         quantity: string|int|float,
     *         unit_price?: int|null,
     *         discount_amount?: int,
     *     }>
     * }  $payload
     */
    public function confirm(array $payload): Sale
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Sale::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items', 'customer', 'journalEntry.lines');
            }
        }

        if (empty($payload['items'])) {
            throw new \InvalidArgumentException('Wholesale invoice must contain at least one product.');
        }

        return DB::transaction(function () use ($payload): Sale {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $actor = $userId ? User::query()->find($userId) : null;

            $customer = Customer::query()->whereKey($payload['customer_id'])->lockForUpdate()->firstOrFail();
            $previousBalance = $customer->current_balance;

            $saleDate = ! empty($payload['sale_date']) ? Carbon::parse($payload['sale_date']) : now();
            $dueDate = $customer->payment_terms_days > 0
                ? $saleDate->copy()->addDays($customer->payment_terms_days)->toDateString()
                : $saleDate->toDateString();

            $subtotal = 0;
            $itemDiscountTotal = 0;
            $preparedLines = [];

            foreach ($payload['items'] as $itemData) {
                $product = Product::query()->with('baseUnit')->findOrFail($itemData['product_id']);
                $unitId = (int) ($itemData['unit_id'] ?? $product->default_selling_unit_id ?? $product->base_unit_id);
                $quantity = number_format((float) $itemData['quantity'], 3, '.', '');

                if (bccomp($quantity, '0', 3) <= 0) {
                    throw new \InvalidArgumentException("Quantity must be greater than zero for [{$product->sku}].");
                }

                $conversion = (isset($itemData['custom_conversion_factor']) && is_numeric($itemData['custom_conversion_factor']) && (float) $itemData['custom_conversion_factor'] > 0)
                    ? [
                        'conversion_factor' => number_format((float) $itemData['custom_conversion_factor'], 4, '.', ''),
                        'base_quantity' => bcmul($quantity, number_format((float) $itemData['custom_conversion_factor'], 4, '.', ''), 3),
                    ]
                    : $this->stockService->convertToBase($product, $quantity, $unitId);

                $sellingUnit = Unit::query()->find($unitId);
                $priceInfo = $this->pricingService->resolvePrice($customer, $product);

                $unitPrice = isset($itemData['unit_price']) && $itemData['unit_price'] !== null
                    ? (int) $itemData['unit_price']
                    : $priceInfo['suggested_price'];

                $priceSource = ($unitPrice !== $priceInfo['suggested_price'])
                    ? PriceSource::ManualOverride
                    : $priceInfo['price_source'];

                if ($product->min_selling_price > 0 && $unitPrice < $product->min_selling_price) {
                    if ($actor && ! $actor->can('sell_below_min_price')) {
                        throw new \RuntimeException("Selling [{$product->sku}] below minimum price ({$product->min_selling_price} IQD) is not permitted.");
                    }
                }

                $grossLine = Money::multiplyToIqd($quantity, $unitPrice);
                $lineDiscount = max(0, (int) ($itemData['discount_amount'] ?? 0));
                $lineTotal = max(0, $grossLine - $lineDiscount);

                $subtotal += $grossLine;
                $itemDiscountTotal += $lineDiscount;

                $preparedLines[] = [
                    'product' => $product,
                    'unit_id' => $unitId,
                    'unit_name_snapshot' => $sellingUnit?->symbol_ckb ?? $product->baseUnit?->symbol_ckb,
                    'quantity' => $quantity,
                    'conversion_factor' => $conversion['conversion_factor'],
                    'base_quantity' => $conversion['base_quantity'],
                    'unit_price' => $unitPrice,
                    'suggested_price' => $priceInfo['suggested_price'],
                    'previous_price' => $priceInfo['last_sold_price'],
                    'price_source' => $priceSource,
                    'discount_amount' => $lineDiscount,
                    'price_override_reason' => $itemData['price_override_reason'] ?? null,
                    'line_total' => $lineTotal,
                ];
            }

            $invoiceDiscount = max(0, (int) ($payload['invoice_discount'] ?? 0));
            $totalDiscount = $itemDiscountTotal + $invoiceDiscount;
            $totalAmount = max(0, $subtotal - $totalDiscount);

            $paymentOption = PaymentOption::from($payload['payment_option'] ?? PaymentOption::Credit->value);
            $amountReceived = match ($paymentOption) {
                PaymentOption::Credit => 0,
                PaymentOption::CurrentOnly => $totalAmount,
                PaymentOption::FullSettlement => max(0, $previousBalance + $totalAmount),
                default => max(0, (int) ($payload['amount_received'] ?? 0)),
            };

            // Check credit limit on projected remaining balance
            $projectedRemainingBalance = $previousBalance + $totalAmount - $amountReceived;
            if ($customer->credit_limit > 0 && $projectedRemainingBalance > $customer->credit_limit) {
                if ($actor && ! $actor->can('exceed_credit_limit')) {
                    throw new \RuntimeException(
                        "Projected balance ({$projectedRemainingBalance} IQD) exceeds customer credit limit ({$customer->credit_limit} IQD)."
                    );
                }
            }

            $invoiceNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::WholesaleSale);
            $businessSnapshot = $this->settingService->group('business');
            $latestRate = $this->exchangeRateService->getLatestRate(null, false);

            // Step 1: Create confirmed sale with full immutable snapshots (initially unpaid before payment allocation)
            $sale = Sale::query()->create([
                'branch_id' => $branchId,
                'invoice_number' => $invoiceNumber,
                'channel' => SaleChannel::Wholesale->value,
                'status' => DocumentStatus::Confirmed->value,
                'customer_id' => $customer->id,
                'customer_name_snapshot' => $customer->business_name,
                'customer_phone_snapshot' => $customer->phone,
                'customer_address_snapshot' => $customer->address,
                'business_snapshot' => $businessSnapshot,
                'sale_date' => $saleDate,
                'due_date' => $dueDate,
                'subtotal_amount' => $subtotal,
                'invoice_discount_amount' => $invoiceDiscount,
                'discount_amount' => $totalDiscount,
                'total_amount' => $totalAmount,
                'total_cogs' => 0,
                'previous_balance_at_issue' => $previousBalance,
                'payment_received_at_issue' => $amountReceived,
                'remaining_balance_at_issue' => $projectedRemainingBalance,
                'paid_amount' => 0,
                'remaining_amount' => $totalAmount,
                'payment_status' => PaymentStatus::Unpaid->value,
                'payment_option' => $paymentOption->value,
                'applied_exchange_rate' => $latestRate?->rate_per_unit,
                'exchange_rate_id' => $latestRate?->id,
                'exchange_rate_source' => $latestRate ? "{$latestRate->provider}:{$latestRate->location}" : null,
                'exchange_rate_observed_at' => $latestRate?->source_observed_at,
                'created_by' => $userId,
                'confirmed_by' => $userId,
                'confirmed_at' => now(),
                'notes' => $payload['notes'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
            ]);

            $totalCogs = 0;

            foreach ($preparedLines as $line) {
                $product = $line['product'];
                $unitCostSnapshot = (string) $product->average_cost;
                $lineCogs = 0;

                if ($product->track_inventory) {
                    $deduction = $this->stockService->deductStockFefo(
                        branchId: $branchId,
                        product: $product,
                        baseQuantity: $line['base_quantity'],
                        movementType: StockMovementType::WholesaleSale,
                        referenceType: Sale::class,
                        referenceId: $sale->id,
                        notes: "Wholesale sale {$invoiceNumber}",
                        userId: $userId,
                    );
                    $unitCostSnapshot = $deduction['unit_cost_snapshot'];
                    $lineCogs = $deduction['total_cogs'];
                }

                $totalCogs += $lineCogs;

                $saleItem = $sale->items()->create([
                    'product_id' => $product->id,
                    'product_name_snapshot' => $product->name_ckb,
                    'sku_snapshot' => $product->sku,
                    'barcode_snapshot' => $product->primary_barcode,
                    'unit_name_snapshot' => $line['unit_name_snapshot'] ?? $product->baseUnit?->symbol_ckb,
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_price' => $line['unit_price'],
                    'suggested_price' => $line['suggested_price'],
                    'price_source' => $line['price_source']->value,
                    'unit_cost_snapshot' => $unitCostSnapshot,
                    'total_cogs' => $lineCogs,
                    'discount_amount' => $line['discount_amount'],
                    'price_override_reason' => $line['price_override_reason'],
                    'line_total' => $line['line_total'],
                ]);

                // Record customer-specific price history ONLY on confirmed sales
                CustomerPriceHistory::query()->create([
                    'customer_id' => $customer->id,
                    'product_id' => $product->id,
                    'sale_id' => $sale->id,
                    'sale_item_id' => $saleItem->id,
                    'unit_price' => $line['unit_price'],
                    'previous_price' => $line['previous_price'],
                    'sold_at' => $saleDate,
                    'created_by' => $userId,
                ]);
            }

            // Step 2: Post Wholesale Revenue + COGS Journal Entry (recognizes revenue at confirmation!)
            $saleJournalLines = [
                [
                    'account_code' => '1100',
                    'debit' => $totalAmount,
                    'customer_id' => $customer->id,
                    'memo' => "Wholesale receivable {$invoiceNumber}",
                ],
                [
                    'account_code' => '4010',
                    'credit' => $totalAmount,
                    'customer_id' => $customer->id,
                    'memo' => "Wholesale revenue {$invoiceNumber}",
                ],
            ];

            if ($totalCogs > 0) {
                $saleJournalLines[] = [
                    'account_code' => '5000',
                    'debit' => $totalCogs,
                    'customer_id' => $customer->id,
                    'memo' => "COGS {$invoiceNumber}",
                ];
                $saleJournalLines[] = [
                    'account_code' => '1200',
                    'credit' => $totalCogs,
                    'customer_id' => $customer->id,
                    'memo' => "Inventory out {$invoiceNumber}",
                ];
            }

            $saleJournal = $this->journalService->post(
                branchId: $branchId,
                entryDate: $saleDate->toDateString(),
                description: "Wholesale Sale {$invoiceNumber}",
                lines: $saleJournalLines,
                referenceType: Sale::class,
                referenceId: $sale->id,
                createdBy: $userId,
            );

            $sale->forceFill([
                'total_cogs' => $totalCogs,
                'journal_entry_id' => $saleJournal->id,
            ])->save();

            // Step 3: Record Customer Ledger Entry for the sale
            CustomerLedgerEntry::query()->create([
                'branch_id' => $branchId,
                'customer_id' => $customer->id,
                'entry_date' => $saleDate,
                'entry_type' => 'sale',
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'reference_number' => $invoiceNumber,
                'debit' => $totalAmount,
                'credit' => 0,
                'running_balance' => $previousBalance + $totalAmount,
                'journal_entry_id' => $saleJournal->id,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            // Step 4: If payment received at issue, allocate cleanly via CustomerPaymentService
            if ($amountReceived > 0) {
                if (empty($payload['financial_account_id'])) {
                    throw new \InvalidArgumentException('A cash or bank account is required when receiving payment.');
                }

                $paymentPayload = [
                    'branch_id' => $branchId,
                    'customer_id' => $customer->id,
                    'amount' => $amountReceived,
                    'financial_account_id' => (int) $payload['financial_account_id'],
                    'payment_method' => $payload['payment_method'] ?? 'cash',
                    'notes' => "Payment at wholesale invoice {$invoiceNumber}",
                    'user_id' => $userId,
                ];

                if ($paymentOption === PaymentOption::Partial || $paymentOption === PaymentOption::CurrentOnly) {
                    $paymentPayload['allocation_mode'] = 'manual';
                    $paymentPayload['manual_allocations'] = [$sale->id => min($amountReceived, $totalAmount)];
                } elseif ($paymentOption === PaymentOption::CurrentPlusOld) {
                    // Pay current invoice first, then allocate extra to oldest outstanding invoices
                    $manualMap = [$sale->id => min($amountReceived, $totalAmount)];
                    $extra = max(0, $amountReceived - $totalAmount);

                    if ($extra > 0) {
                        $oldInvoices = Sale::query()
                            ->where('customer_id', $customer->id)
                            ->where('id', '!=', $sale->id)
                            ->where('status', DocumentStatus::Confirmed->value)
                            ->where('remaining_amount', '>', 0)
                            ->orderBy('sale_date', 'asc')
                            ->orderBy('id', 'asc')
                            ->get();

                        foreach ($oldInvoices as $old) {
                            if ($extra <= 0) {
                                break;
                            }
                            $apply = min($extra, $old->remaining_amount);
                            $manualMap[$old->id] = $apply;
                            $extra -= $apply;
                        }
                    }

                    $paymentPayload['allocation_mode'] = 'manual';
                    $paymentPayload['manual_allocations'] = $manualMap;
                } elseif ($paymentOption === PaymentOption::CustomAllocation && ! empty($payload['custom_allocations'])) {
                    $resolvedMap = [];
                    foreach ($payload['custom_allocations'] as $targetSaleId => $allocAmt) {
                        $id = ($targetSaleId === 0 || $targetSaleId === 'current') ? $sale->id : (int) $targetSaleId;
                        $resolvedMap[$id] = (int) $allocAmt;
                    }
                    $paymentPayload['allocation_mode'] = 'manual';
                    $paymentPayload['manual_allocations'] = $resolvedMap;
                } else {
                    // FullSettlement or AdvanceCredit
                    $paymentPayload['allocation_mode'] = 'auto_oldest';
                    $paymentPayload['allow_advance_credit'] = ($paymentOption === PaymentOption::AdvanceCredit);
                }

                $this->paymentService->receivePayment($paymentPayload);
            }

            activity('sales')
                ->performedOn($sale)
                ->causedBy($userId)
                ->event('confirmed')
                ->withProperties([
                    'invoice_number' => $invoiceNumber,
                    'customer_id' => $customer->id,
                    'total_amount' => $totalAmount,
                    'payment_option' => $paymentOption->value,
                    'amount_received' => $amountReceived,
                ])
                ->log("Confirmed wholesale sale {$invoiceNumber}");

            return $sale->fresh()->load('items', 'customer', 'journalEntry.lines');
        });
    }

    /**
     * Duplicate an existing wholesale invoice as a new editable draft (does NOT update price history or stock).
     */
    public function duplicateAsDraft(Sale $originalSale, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($originalSale, $userId): Sale {
            $originalSale->loadMissing('items', 'customer');

            $draft = Sale::query()->create([
                'branch_id' => $originalSale->branch_id,
                'invoice_number' => null,
                'channel' => SaleChannel::Wholesale->value,
                'status' => DocumentStatus::Draft->value,
                'customer_id' => $originalSale->customer_id,
                'customer_name_snapshot' => $originalSale->customer?->business_name ?? $originalSale->customer_name_snapshot,
                'sale_date' => now(),
                'subtotal_amount' => $originalSale->subtotal_amount,
                'discount_amount' => $originalSale->discount_amount,
                'total_amount' => $originalSale->total_amount,
                'remaining_amount' => $originalSale->total_amount,
                'payment_status' => PaymentStatus::Unpaid->value,
                'payment_option' => PaymentOption::Credit->value,
                'created_by' => $userId ?? auth()->id(),
                'notes' => "Duplicated from {$originalSale->invoice_number}",
            ]);

            foreach ($originalSale->items as $item) {
                $draft->items()->create([
                    'product_id' => $item->product_id,
                    'product_name_snapshot' => $item->product_name_snapshot,
                    'sku_snapshot' => $item->sku_snapshot,
                    'barcode_snapshot' => $item->barcode_snapshot,
                    'unit_name_snapshot' => $item->unit_name_snapshot,
                    'unit_id' => $item->unit_id,
                    'quantity' => $item->quantity,
                    'conversion_factor' => $item->conversion_factor,
                    'base_quantity' => $item->base_quantity,
                    'unit_price' => $item->unit_price,
                    'suggested_price' => $item->unit_price,
                    'price_source' => PriceSource::LastCustomerPrice->value,
                    'discount_amount' => $item->discount_amount,
                    'line_total' => $item->line_total,
                ]);
            }

            return $draft->load('items');
        });
    }
}
