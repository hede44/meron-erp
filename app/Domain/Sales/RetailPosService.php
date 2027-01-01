<?php

namespace App\Domain\Sales;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Inventory\StockService;
use App\Domain\Settings\SettingService;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentOption;
use App\Enums\PaymentStatus;
use App\Enums\PriceSource;
use App\Enums\SaleChannel;
use App\Enums\StockMovementType;
use App\Events\PosDisplayUpdated;
use App\Models\CashRegisterSession;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class RetailPosService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly SettingService $settingService,
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Confirm an atomic retail POS sale supporting IQD, USD, and Mixed IQD + USD payments.
     * Revenue is recognized once in IQD; USD cash is tracked natively in the USD account.
     */
    public function checkout(array $payload): Sale
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Sale::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items', 'journalEntry.lines');
            }
        }

        if (empty($payload['items'])) {
            throw new \InvalidArgumentException('POS cart cannot be empty.');
        }

        $sale = DB::transaction(function () use ($payload): Sale {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $actor = $userId ? User::query()->find($userId) : null;
            $terminal = ! empty($payload['pos_terminal_id'])
                ? PosTerminal::query()->with('cashRegister.financialAccount.glAccount')->find($payload['pos_terminal_id'])
                : null;

            $session = ! empty($payload['cash_register_session_id'])
                ? CashRegisterSession::query()->with('cashRegister.financialAccount.glAccount')->find($payload['cash_register_session_id'])
                : null;

            $subtotal = 0;
            $itemDiscountTotal = 0;
            $preparedLines = [];

            foreach ($payload['items'] as $itemData) {
                $product = Product::query()->with('baseUnit', 'meatStockPool')->findOrFail($itemData['product_id']);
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
                $unitPrice = isset($itemData['unit_price']) && $itemData['unit_price'] !== null
                    ? (int) $itemData['unit_price']
                    : $product->retail_price;

                if ($product->min_selling_price > 0 && $unitPrice < $product->min_selling_price) {
                    if ($actor && ! $actor->can('sell_below_min_price')) {
                        throw new \RuntimeException("Selling [{$product->sku}] below minimum price ({$product->min_selling_price} IQD) is not permitted.");
                    }
                }

                $grossLine = Money::multiplyToIqd($quantity, $unitPrice);

                $lineDiscountType = (string) ($itemData['discount_type'] ?? 'fixed');
                $rawLineDiscountVal = (float) ($itemData['discount_value'] ?? ($itemData['discount_amount'] ?? 0));
                if ($lineDiscountType === 'percentage') {
                    if ($rawLineDiscountVal < 0 || $rawLineDiscountVal > 100) {
                        throw new \InvalidArgumentException("Invalid percentage discount for [{$product->sku}].");
                    }
                    $lineDiscount = (int) round($grossLine * $rawLineDiscountVal / 100);
                    $lineDiscountVal = number_format($rawLineDiscountVal, 2, '.', '');
                } else {
                    $lineDiscount = max(0, (int) ($itemData['discount_amount'] ?? $rawLineDiscountVal));
                    if ($lineDiscount > $grossLine) {
                        throw new \InvalidArgumentException("Line discount cannot exceed line total for [{$product->sku}].");
                    }
                    $lineDiscountVal = number_format((float) $lineDiscount, 2, '.', '');
                }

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
                    'price_source' => ($unitPrice !== $product->retail_price) ? PriceSource::ManualOverride : PriceSource::Retail,
                    'discount_type' => $lineDiscountType,
                    'discount_value' => $lineDiscountVal,
                    'discount_amount' => $lineDiscount,
                    'price_override_reason' => $itemData['price_override_reason'] ?? null,
                    'line_total' => $lineTotal,
                ];
            }

            $netAfterItemDiscounts = max(0, $subtotal - $itemDiscountTotal);
            $invoiceDiscountType = (string) ($payload['invoice_discount_type'] ?? 'fixed');
            $rawInvoiceDiscountVal = (float) ($payload['invoice_discount_value'] ?? ($payload['invoice_discount'] ?? 0));

            if ($invoiceDiscountType === 'percentage') {
                if ($rawInvoiceDiscountVal < 0 || $rawInvoiceDiscountVal > 100) {
                    throw new \InvalidArgumentException('Percentage invoice discount must be between 0 and 100.');
                }
                $invoiceDiscount = (int) round($netAfterItemDiscounts * $rawInvoiceDiscountVal / 100);
                $invoiceDiscountValue = number_format($rawInvoiceDiscountVal, 2, '.', '');
            } else {
                $invoiceDiscount = max(0, (int) ($payload['invoice_discount'] ?? $rawInvoiceDiscountVal));
                if ($invoiceDiscount > $netAfterItemDiscounts) {
                    throw new \InvalidArgumentException('Invoice discount cannot exceed eligible invoice subtotal.');
                }
                $invoiceDiscountValue = number_format((float) $invoiceDiscount, 2, '.', '');
            }

            $totalDiscount = $itemDiscountTotal + $invoiceDiscount;
            $totalAmount = max(0, $subtotal - $totalDiscount);

            // Enforce cashier discount limits unless approved by a manager or user has unlimited permission
            $discountApprover = ! empty($payload['discount_approved_by'])
                ? User::query()->find($payload['discount_approved_by'])
                : null;

            if ($totalDiscount > 0 && $actor && ! $actor->can('apply_unlimited_pos_discount') && ! $actor->can('give_unauthorized_discount')) {
                $approverAuthorized = $discountApprover && ($discountApprover->can('apply_unlimited_pos_discount') || $discountApprover->can('give_unauthorized_discount'));
                if (! $approverAuthorized) {
                    $maxPercent = (float) $this->settingService->get('cashier_max_discount_percent', 5, 'pos');
                    $maxIqd = (int) $this->settingService->get('cashier_max_discount_iqd', 10000, 'pos');
                    $actualPercent = $subtotal > 0 ? ($totalDiscount * 100 / $subtotal) : 0;

                    if ($totalDiscount > $maxIqd || $actualPercent > $maxPercent) {
                        throw new \RuntimeException(
                            "Discount ({$totalDiscount} IQD) exceeds cashier limit ({$maxPercent}% / {$maxIqd} IQD) and requires manager approval."
                        );
                    }
                }
            }

            // Allocate invoice-level discount proportionally across lines so item P&L and returns remain exact
            $allocatedSoFar = 0;
            $lineCount = count($preparedLines);
            foreach ($preparedLines as $idx => $line) {
                if ($invoiceDiscount <= 0 || $netAfterItemDiscounts <= 0) {
                    $alloc = 0;
                } elseif ($idx === $lineCount - 1) {
                    $alloc = $invoiceDiscount - $allocatedSoFar;
                } else {
                    $alloc = (int) floor($line['line_total'] * $invoiceDiscount / $netAfterItemDiscounts);
                    $allocatedSoFar += $alloc;
                }
                $preparedLines[$idx]['allocated_invoice_discount'] = $alloc;
            }

            $paymentOption = PaymentOption::from($payload['payment_option'] ?? PaymentOption::PosCash->value);
            $receivedUsd = number_format(max(0, (float) ($payload['received_usd_amount'] ?? 0)), 2, '.', '');
            $hasUsd = bccomp($receivedUsd, '0', 2) > 0;

            // Capture current rate metadata for dual-currency receipt display whenever available
            $exchangeRate = $hasUsd
                ? $this->exchangeRateService->requireUsableRate()
                : $this->exchangeRateService->getLatestRate(null, false);
            $appliedRate = $exchangeRate ? (string) $exchangeRate->rate_per_unit : null;
            $receivedUsdIqdEquivalent = 0;

            if ($hasUsd && $exchangeRate) {
                if (! empty($payload['expected_exchange_rate']) && bccomp((string) $payload['expected_exchange_rate'], (string) $exchangeRate->rate_per_unit, 4) !== 0) {
                    throw new \RuntimeException('Exchange rate changed during checkout. Please review recalculated totals and confirm again.');
                }
                $receivedUsdIqdEquivalent = $this->exchangeRateService->convertUsdToIqd($receivedUsd, $exchangeRate)['iqd_amount'];
            }

            $receivedIqd = isset($payload['received_cash'])
                ? (int) $payload['received_cash']
                : ($hasUsd ? max(0, $totalAmount - $receivedUsdIqdEquivalent) : $totalAmount);

            $totalTenderedIqd = $receivedIqd + $receivedUsdIqdEquivalent;
            if ($totalTenderedIqd < $totalAmount) {
                throw new \InvalidArgumentException('Retail POS payment must cover the full invoice total.');
            }

            $changeAmount = max(0, $totalTenderedIqd - $totalAmount);
            $paymentCurrency = match (true) {
                $hasUsd && $receivedIqd > 0 => 'MIX',
                $hasUsd => 'USD',
                default => 'IQD',
            };

            $iqdAccount = $session?->cashRegister?->financialAccount
                ?? $terminal?->cashRegister?->financialAccount
                ?? FinancialAccount::query()->where('code', 'POS-CASH-1')->first()
                ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->firstOrFail();

            $usdAccount = $hasUsd
                ? (FinancialAccount::query()->with('glAccount')->where('code', 'USD-CASH')->first() ?? $iqdAccount)
                : null;

            // Build accounting splits: USD received goes into USD cash account; net IQD (received - change) settles the rest
            $payments = $payload['payments'] ?? [];
            if (empty($payments)) {
                if ($hasUsd && $usdAccount) {
                    $payments[] = [
                        'financial_account_id' => $usdAccount->id,
                        'amount' => $receivedUsdIqdEquivalent,
                        'currency_code' => 'USD',
                        'original_amount' => $receivedUsd,
                    ];
                }

                $netIqdLeg = $totalAmount - $receivedUsdIqdEquivalent;
                if ($netIqdLeg > 0) {
                    $payments[] = [
                        'financial_account_id' => $iqdAccount->id,
                        'amount' => $netIqdLeg,
                        'currency_code' => 'IQD',
                        'original_amount' => null,
                    ];
                } elseif ($netIqdLeg < 0) {
                    // Change given in IQD from the IQD cash register when USD exceeded invoice total
                    $payments[] = [
                        'financial_account_id' => $iqdAccount->id,
                        'amount' => $netIqdLeg, // negative => credit IQD register for change dispensed
                        'currency_code' => 'IQD',
                        'original_amount' => null,
                    ];
                }
            }

            $invoiceNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::RetailSale);
            $businessSnapshot = $this->settingService->group('business');

            $customerFreeName = isset($payload['customer_free_name']) && trim((string) $payload['customer_free_name']) !== ''
                ? trim((string) $payload['customer_free_name'])
                : null;
            $customerNameSnapshot = $customerFreeName ?? 'Walk-in Customer';

            $sale = Sale::query()->create([
                'branch_id' => $branchId,
                'pos_terminal_id' => $terminal?->id,
                'cash_register_session_id' => $session?->id,
                'invoice_number' => $invoiceNumber,
                'channel' => SaleChannel::RetailPos->value,
                'status' => DocumentStatus::Confirmed->value,
                'customer_id' => $payload['customer_id'] ?? null,
                'customer_name_snapshot' => $customerNameSnapshot,
                'customer_free_name' => $customerFreeName,
                'business_snapshot' => $businessSnapshot,
                'sale_date' => now(),
                'due_date' => now()->toDateString(),
                'subtotal_amount' => $subtotal,
                'invoice_discount_type' => $invoiceDiscountType,
                'invoice_discount_value' => $invoiceDiscountValue,
                'invoice_discount_amount' => $invoiceDiscount,
                'discount_amount' => $totalDiscount,
                'total_amount' => $totalAmount,
                'total_cogs' => 0,
                'previous_balance_at_issue' => 0,
                'payment_received_at_issue' => $totalAmount,
                'remaining_balance_at_issue' => 0,
                'paid_amount' => $totalAmount,
                'remaining_amount' => 0,
                'payment_status' => PaymentStatus::Paid->value,
                'payment_option' => $paymentOption->value,
                'payment_currency' => $paymentCurrency,
                'received_cash' => $receivedIqd,
                'received_usd_amount' => $receivedUsd,
                'received_usd_iqd_equivalent' => $receivedUsdIqdEquivalent,
                'applied_exchange_rate' => $appliedRate,
                'exchange_rate_id' => $exchangeRate?->id,
                'exchange_rate_source' => $exchangeRate ? "{$exchangeRate->provider}:{$exchangeRate->location}" : null,
                'exchange_rate_observed_at' => $exchangeRate?->source_observed_at,
                'change_amount' => $changeAmount,
                'created_by' => $userId,
                'confirmed_by' => $userId,
                'discount_approved_by' => $discountApprover?->id,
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
                        movementType: StockMovementType::RetailSale,
                        referenceType: Sale::class,
                        referenceId: $sale->id,
                        notes: "Retail POS {$invoiceNumber}",
                        userId: $userId,
                    );
                    $unitCostSnapshot = $deduction['unit_cost_snapshot'];
                    $lineCogs = $deduction['total_cogs'];
                }

                $totalCogs += $lineCogs;

                $sale->items()->create([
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
                    'discount_type' => $line['discount_type'],
                    'discount_value' => $line['discount_value'],
                    'suggested_price' => $product->retail_price,
                    'price_source' => $line['price_source']->value,
                    'unit_cost_snapshot' => $unitCostSnapshot,
                    'total_cogs' => $lineCogs,
                    'discount_amount' => $line['discount_amount'],
                    'allocated_invoice_discount' => $line['allocated_invoice_discount'],
                    'price_override_reason' => $line['price_override_reason'],
                    'line_total' => $line['line_total'],
                ]);
            }

            $journalLines = [];
            $resolvedLegs = [];

            foreach ($payments as $payment) {
                $amt = (int) $payment['amount'];
                if ($amt === 0) {
                    continue;
                }
                $account = FinancialAccount::query()->with('glAccount')->findOrFail($payment['financial_account_id']);
                $resolvedLegs[] = [
                    'account' => $account,
                    'amount' => abs($amt),
                    'direction' => $amt > 0 ? 'in' : 'out',
                    'currency_code' => $payment['currency_code'] ?? $account->currency_code ?? 'IQD',
                    'original_amount' => $payment['original_amount'] ?? null,
                ];

                $journalLines[] = [
                    'account_code' => $account->glAccount->code,
                    'debit' => $amt > 0 ? $amt : 0,
                    'credit' => $amt < 0 ? abs($amt) : 0,
                    'memo' => $amt > 0 ? "Retail POS receipt {$invoiceNumber}" : "Change dispensed {$invoiceNumber}",
                ];
            }

            $journalLines[] = [
                'account_code' => '4000',
                'credit' => $totalAmount,
                'memo' => "Retail sales revenue {$invoiceNumber}",
            ];

            if ($totalCogs > 0) {
                $journalLines[] = [
                    'account_code' => '5000',
                    'debit' => $totalCogs,
                    'memo' => "COGS {$invoiceNumber}",
                ];
                $journalLines[] = [
                    'account_code' => '1200',
                    'credit' => $totalCogs,
                    'memo' => "Inventory out {$invoiceNumber}",
                ];
            }

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: now()->toDateString(),
                description: "Retail POS Sale {$invoiceNumber}",
                lines: $journalLines,
                referenceType: Sale::class,
                referenceId: $sale->id,
                createdBy: $userId,
            );

            $sale->forceFill([
                'total_cogs' => $totalCogs,
                'journal_entry_id' => $journalEntry->id,
            ])->save();

            foreach ($resolvedLegs as $leg) {
                FinancialTransaction::query()->create([
                    'branch_id' => $branchId,
                    'financial_account_id' => $leg['account']->id,
                    'cash_register_session_id' => $leg['currency_code'] === 'IQD' ? $session?->id : null,
                    'transaction_type' => 'sale_receipt',
                    'direction' => $leg['direction'],
                    'amount' => $leg['amount'],
                    'currency_code' => $leg['currency_code'],
                    'original_amount' => $leg['original_amount'],
                    'applied_exchange_rate' => $leg['currency_code'] === 'USD' ? $appliedRate : null,
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'transaction_date' => now(),
                    'notes' => "Retail POS {$invoiceNumber}",
                ]);
            }

            activity('sales')
                ->performedOn($sale)
                ->causedBy($userId)
                ->event('confirmed')
                ->withProperties([
                    'invoice_number' => $invoiceNumber,
                    'total_amount' => $totalAmount,
                    'payment_currency' => $paymentCurrency,
                    'received_usd_amount' => $receivedUsd,
                    'applied_exchange_rate' => $appliedRate,
                ])
                ->log("Confirmed retail sale {$invoiceNumber}");

            return $sale->load('items', 'posTerminal', 'journalEntry.lines');
        });

        if ($sale->posTerminal) {
            try {
                PosDisplayUpdated::broadcastForTerminal($sale->posTerminal, [
                    'state' => 'completed',
                    'items' => $sale->items->map(static fn ($item): array => [
                        'name' => $item->product_name_snapshot,
                        'quantity' => (string) $item->quantity,
                        'unit' => (string) $item->unit_name_snapshot,
                        'unit_price' => $item->unit_price,
                        'discount' => $item->discount_amount,
                        'line_total' => $item->line_total,
                    ])->all(),
                    'subtotal' => $sale->subtotal_amount,
                    'discount' => $sale->discount_amount,
                    'total' => $sale->total_amount,
                    'received' => $sale->received_cash + $sale->received_usd_iqd_equivalent,
                    'change' => $sale->change_amount,
                    'invoice_number' => $sale->invoice_number,
                ]);
            } catch (\Throwable) {
                // Never fail or reverse a confirmed sale if WebSocket broadcast fails
            }
        }

        return $sale;
    }
}
