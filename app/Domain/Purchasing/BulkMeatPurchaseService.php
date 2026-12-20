<?php

namespace App\Domain\Purchasing;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Inventory\StockService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\BatchSourceType;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseMode;
use App\Enums\StockMovementType;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BulkMeatPurchaseService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Confirm a fast wholesale bulk meat purchase in IQD or USD.
     * For USD purchases, automatically retrieves the live/cached Erbil DinarLive rate
     * and preserves the historical exchange rate permanently on the purchase record.
     *
     * @param  array{
     *     branch_id: int,
     *     product_id: int,
     *     supplier_id?: int|null,
     *     currency_code?: string,
     *     total_weight_kg: string|int|float,
     *     total_price_iqd?: int,
     *     total_price_original?: string|int|float,
     *     paid_amount_iqd?: int,
     *     paid_amount_original?: string|int|float,
     *     financial_account_id?: int|null,
     *     purchase_date?: string|null,
     *     expiry_date?: string|null,
     *     notes?: string|null,
     *     idempotency_key?: string|null,
     *     user_id?: int|null,
     * }  $payload
     */
    public function confirm(array $payload): Purchase
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Purchase::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items', 'supplier', 'journalEntry.lines');
            }
        }

        $weight = number_format((float) $payload['total_weight_kg'], 3, '.', '');
        if (bccomp($weight, '0', 3) <= 0) {
            throw new \InvalidArgumentException('Purchased weight must be greater than zero.');
        }

        $currencyCode = strtoupper((string) ($payload['currency_code'] ?? 'IQD'));
        $exchangeRate = null;
        $originalTotal = null;
        $originalPaid = null;

        if ($currencyCode === 'USD') {
            $exchangeRate = $this->exchangeRateService->requireUsableRate();
            $usdTotal = $payload['total_price_original'] ?? $payload['total_price_iqd'] ?? 0;
            $usdPaid = $payload['paid_amount_original'] ?? $payload['paid_amount_iqd'] ?? 0;

            $convertedTotal = $this->exchangeRateService->convertUsdToIqd($usdTotal, $exchangeRate);
            $convertedPaid = bccomp((string) $usdPaid, '0', 2) > 0
                ? $this->exchangeRateService->convertUsdToIqd($usdPaid, $exchangeRate)
                : ['usd_amount' => '0.00', 'iqd_amount' => 0];

            $totalPrice = $convertedTotal['iqd_amount'];
            $paidAmount = $convertedPaid['iqd_amount'];
            $originalTotal = $convertedTotal['usd_amount'];
            $originalPaid = $convertedPaid['usd_amount'];
        } else {
            $currencyCode = 'IQD';
            $totalPrice = (int) ($payload['total_price_iqd'] ?? $payload['total_price_original'] ?? 0);
            $paidAmount = (int) ($payload['paid_amount_iqd'] ?? $payload['paid_amount_original'] ?? 0);
        }

        if ($totalPrice <= 0) {
            throw new \InvalidArgumentException('Total purchase price must be greater than zero.');
        }

        if ($paidAmount < 0 || $paidAmount > $totalPrice) {
            throw new \InvalidArgumentException('Paid amount must be between 0 and total purchase price.');
        }

        $remainingAmount = $totalPrice - $paidAmount;
        if ($remainingAmount > 0 && empty($payload['supplier_id'])) {
            throw new \InvalidArgumentException('A supplier is required when recording an unpaid or partially paid purchase.');
        }

        if ($paidAmount > 0 && empty($payload['financial_account_id'])) {
            throw new \InvalidArgumentException('A cash or bank account is required when recording a payment.');
        }

        return DB::transaction(function () use (
            $payload,
            $weight,
            $currencyCode,
            $exchangeRate,
            $originalTotal,
            $originalPaid,
            $totalPrice,
            $paidAmount,
            $remainingAmount,
        ): Purchase {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $product = Product::query()->with('baseUnit')->findOrFail($payload['product_id']);
            $supplier = ! empty($payload['supplier_id'])
                ? Supplier::query()->whereKey($payload['supplier_id'])->lockForUpdate()->firstOrFail()
                : null;

            $financialAccount = $paidAmount > 0
                ? FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id'])
                : null;

            $purchaseDate = ! empty($payload['purchase_date'])
                ? Carbon::parse($payload['purchase_date'])->toDateString()
                : now()->toDateString();

            $dueDate = $supplier && $supplier->credit_terms_days > 0
                ? Carbon::parse($purchaseDate)->addDays($supplier->credit_terms_days)->toDateString()
                : $purchaseDate;

            $unitCostPerKg = Money::divideUnitCost($totalPrice, $weight);
            $invoiceNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::Purchase);

            $paymentStatus = match (true) {
                $paidAmount === 0 => PaymentStatus::Unpaid,
                $paidAmount < $totalPrice => PaymentStatus::Partial,
                default => PaymentStatus::Paid,
            };

            $purchase = Purchase::query()->create([
                'branch_id' => $branchId,
                'invoice_number' => $invoiceNumber,
                'supplier_id' => $supplier?->id,
                'purchase_mode' => PurchaseMode::BulkMeat->value,
                'currency_code' => $currencyCode,
                'status' => DocumentStatus::Confirmed->value,
                'purchase_date' => $purchaseDate,
                'due_date' => $dueDate,
                'subtotal_amount' => $totalPrice,
                'discount_amount' => 0,
                'total_amount' => $totalPrice,
                'original_total_amount' => $originalTotal,
                'paid_amount' => $paidAmount,
                'original_paid_amount' => $originalPaid,
                'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                'exchange_rate_id' => $exchangeRate?->id,
                'exchange_rate_source' => $exchangeRate ? "{$exchangeRate->provider}:{$exchangeRate->location}" : null,
                'exchange_rate_observed_at' => $exchangeRate?->source_observed_at,
                'remaining_amount' => $remainingAmount,
                'payment_status' => $paymentStatus->value,
                'financial_account_id' => $financialAccount?->id,
                'created_by' => $userId,
                'confirmed_by' => $userId,
                'confirmed_at' => now(),
                'notes' => $payload['notes'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
            ]);

            $purchaseItem = $purchase->items()->create([
                'product_id' => $product->id,
                'product_name_snapshot' => $product->name_ckb,
                'unit_id' => $product->base_unit_id,
                'quantity' => $weight,
                'conversion_factor' => '1.0000',
                'base_quantity' => $weight,
                'unit_cost' => $unitCostPerKg,
                'base_unit_cost' => $unitCostPerKg,
                'discount_amount' => 0,
                'line_total' => $totalPrice,
                'batch_number' => "BM-{$invoiceNumber}",
                'expiry_date' => $payload['expiry_date'] ?? null,
            ]);

            $this->stockService->receiveStock(
                branchId: $branchId,
                product: $product,
                baseQuantity: $weight,
                baseUnitCost: $unitCostPerKg,
                movementType: StockMovementType::Purchase,
                sourceType: BatchSourceType::Purchase,
                sourceId: $purchaseItem->id,
                batchNumber: $purchaseItem->batch_number,
                receivedDate: $purchaseDate,
                expiryDate: $payload['expiry_date'] ?? null,
                referenceType: Purchase::class,
                referenceId: $purchase->id,
                notes: "Bulk meat purchase {$invoiceNumber}",
                userId: $userId,
            );

            $journalLines = [
                [
                    'account_code' => '1200',
                    'debit' => $totalPrice,
                    'supplier_id' => $supplier?->id,
                    'memo' => "Bulk meat inventory {$invoiceNumber}",
                ],
            ];

            if ($paidAmount > 0 && $financialAccount) {
                $journalLines[] = [
                    'account_code' => $financialAccount->glAccount->code,
                    'credit' => $paidAmount,
                    'supplier_id' => $supplier?->id,
                    'memo' => "Payment for {$invoiceNumber}",
                ];
            }

            if ($remainingAmount > 0) {
                $journalLines[] = [
                    'account_code' => '2000',
                    'credit' => $remainingAmount,
                    'supplier_id' => $supplier?->id,
                    'memo' => "Supplier payable for {$invoiceNumber}",
                ];
            }

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: $purchaseDate,
                description: "Bulk Meat Purchase {$invoiceNumber}",
                lines: $journalLines,
                referenceType: Purchase::class,
                referenceId: $purchase->id,
                createdBy: $userId,
            );

            $purchase->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            if ($paidAmount > 0 && $financialAccount) {
                FinancialTransaction::query()->create([
                    'branch_id' => $branchId,
                    'financial_account_id' => $financialAccount->id,
                    'transaction_type' => 'supplier_payment',
                    'direction' => 'out',
                    'amount' => $paidAmount,
                    'currency_code' => $financialAccount->currency_code ?? $currencyCode,
                    'original_amount' => $financialAccount->currency_code === 'USD' ? $originalPaid : null,
                    'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'transaction_date' => now(),
                    'notes' => "Bulk meat purchase payment {$invoiceNumber}",
                ]);
            }

            if ($supplier) {
                $runningAfterPurchase = $supplier->current_balance + $totalPrice;

                SupplierLedgerEntry::query()->create([
                    'branch_id' => $branchId,
                    'supplier_id' => $supplier->id,
                    'entry_date' => now(),
                    'entry_type' => 'purchase',
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'reference_number' => $invoiceNumber,
                    'debit' => 0,
                    'credit' => $totalPrice,
                    'running_balance' => $runningAfterPurchase,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);

                if ($paidAmount > 0) {
                    SupplierLedgerEntry::query()->create([
                        'branch_id' => $branchId,
                        'supplier_id' => $supplier->id,
                        'entry_date' => now(),
                        'entry_type' => 'payment',
                        'reference_type' => Purchase::class,
                        'reference_id' => $purchase->id,
                        'reference_number' => $invoiceNumber,
                        'debit' => $paidAmount,
                        'credit' => 0,
                        'running_balance' => $runningAfterPurchase - $paidAmount,
                        'journal_entry_id' => $journalEntry->id,
                        'created_by' => $userId,
                        'created_at' => now(),
                    ]);
                }
            }

            activity('purchases')
                ->performedOn($purchase)
                ->causedBy($userId)
                ->event('confirmed')
                ->withProperties([
                    'invoice_number' => $invoiceNumber,
                    'currency_code' => $currencyCode,
                    'original_total_amount' => $originalTotal,
                    'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                    'weight_kg' => $weight,
                    'total_amount_iqd' => $totalPrice,
                    'unit_cost_per_kg' => $unitCostPerKg,
                    'paid_amount_iqd' => $paidAmount,
                ])
                ->log("Confirmed bulk meat purchase {$invoiceNumber}");

            return $purchase->load('items', 'supplier', 'journalEntry.lines');
        });
    }
}
