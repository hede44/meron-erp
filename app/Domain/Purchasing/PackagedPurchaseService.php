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
use App\Enums\PurchaseCategory;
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

class PackagedPurchaseService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly ExchangeRateService $exchangeRateService,
        private readonly SellerLookupService $sellerLookupService,
    ) {}

    /**
     * Confirm a multi-line packaged/individual/frozen product purchase in IQD or USD.
     *
     * @param  array<string, mixed>  $payload
     */
    public function confirm(array $payload): Purchase
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Purchase::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items', 'supplier', 'journalEntry.lines');
            }
        }

        if (empty($payload['items'])) {
            throw new \InvalidArgumentException('Purchase must contain at least one product line.');
        }

        $currencyCode = strtoupper((string) ($payload['currency_code'] ?? 'IQD'));
        $exchangeRate = $currencyCode === 'USD' ? $this->exchangeRateService->requireUsableRate() : null;
        if ($currencyCode !== 'USD') {
            $currencyCode = 'IQD';
        }

        return DB::transaction(function () use ($payload, $currencyCode, $exchangeRate): Purchase {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();

            $supplier = null;
            if (! empty($payload['supplier_id'])) {
                $supplier = Supplier::query()->whereKey($payload['supplier_id'])->lockForUpdate()->firstOrFail();
            } elseif (! empty($payload['seller_name'])) {
                // Resolved after totals are computed if credit remains, or matched now if existing
                $supplier = Supplier::query()
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $payload['seller_name']))])
                    ->lockForUpdate()
                    ->first();
            }

            $purchaseDate = ! empty($payload['purchase_date'])
                ? Carbon::parse($payload['purchase_date'])->toDateString()
                : now()->toDateString();

            $dueDate = $supplier && $supplier->credit_terms_days > 0
                ? Carbon::parse($purchaseDate)->addDays($supplier->credit_terms_days)->toDateString()
                : $purchaseDate;

            $subtotal = 0;
            $totalDiscount = 0;
            $originalTotalUsd = '0.00';
            $preparedLines = [];

            foreach ($payload['items'] as $itemData) {
                $product = Product::query()->findOrFail($itemData['product_id']);
                $unitId = (int) ($itemData['unit_id'] ?? $product->default_purchase_unit_id ?? $product->base_unit_id);
                $quantity = number_format((float) $itemData['quantity'], 3, '.', '');

                if (bccomp($quantity, '0', 3) <= 0) {
                    throw new \InvalidArgumentException("Line quantity must be greater than zero for [{$product->sku}].");
                }

                $conversion = $this->stockService->convertToBase($product, $quantity, $unitId);
                $rawUnitCost = number_format((float) $itemData['unit_cost'], 4, '.', '');

                if ($currencyCode === 'USD' && $exchangeRate) {
                    $lineUsdGross = bcmul($quantity, $rawUnitCost, 2);
                    $lineUsdDiscount = number_format(max(0, (float) ($itemData['discount_amount'] ?? 0)), 2, '.', '');
                    $lineUsdNet = bcsub($lineUsdGross, $lineUsdDiscount, 2);
                    if (bccomp($lineUsdNet, '0', 2) < 0) {
                        $lineUsdNet = '0.00';
                    }

                    $originalTotalUsd = bcadd($originalTotalUsd, $lineUsdNet, 2);
                    $grossLine = $this->exchangeRateService->convertUsdToIqd($lineUsdGross, $exchangeRate)['iqd_amount'];
                    $lineDiscount = $this->exchangeRateService->convertUsdToIqd($lineUsdDiscount, $exchangeRate)['iqd_amount'];
                    $lineTotal = max(0, $grossLine - $lineDiscount);
                    $unitCostIqd = bcmul($rawUnitCost, (string) $exchangeRate->rate_per_unit, 4);
                } else {
                    $unitCostIqd = $rawUnitCost;
                    $grossLine = Money::multiplyToIqd($quantity, $unitCostIqd);
                    $lineDiscount = max(0, (int) ($itemData['discount_amount'] ?? 0));
                    $lineTotal = max(0, $grossLine - $lineDiscount);
                }

                $baseUnitCost = Money::divideUnitCost($lineTotal, $conversion['base_quantity']);

                $subtotal += $grossLine;
                $totalDiscount += $lineDiscount;

                $preparedLines[] = [
                    'product' => $product,
                    'unit_id' => $unitId,
                    'quantity' => $quantity,
                    'conversion_factor' => $conversion['conversion_factor'],
                    'base_quantity' => $conversion['base_quantity'],
                    'unit_cost' => $unitCostIqd,
                    'base_unit_cost' => $baseUnitCost,
                    'discount_amount' => $lineDiscount,
                    'line_total' => $lineTotal,
                    'batch_number' => $itemData['batch_number'] ?? null,
                    'expiry_date' => $itemData['expiry_date'] ?? null,
                    'supplier_product_code' => $itemData['supplier_product_code'] ?? null,
                ];
            }

            $totalAmount = $subtotal - $totalDiscount;
            $originalPaidUsd = null;

            if ($currencyCode === 'USD' && $exchangeRate) {
                $rawPaidUsd = $payload['paid_amount_original'] ?? $payload['paid_amount_iqd'] ?? 0;
                $convertedPaid = bccomp((string) $rawPaidUsd, '0', 2) > 0
                    ? $this->exchangeRateService->convertUsdToIqd($rawPaidUsd, $exchangeRate)
                    : ['usd_amount' => '0.00', 'iqd_amount' => 0];
                $paidAmount = min($totalAmount, $convertedPaid['iqd_amount']);
                $originalPaidUsd = $convertedPaid['usd_amount'];
            } else {
                $paidAmount = (int) ($payload['paid_amount_iqd'] ?? $payload['paid_amount_original'] ?? 0);
            }

            if ($paidAmount < 0 || $paidAmount > $totalAmount) {
                throw new \InvalidArgumentException('Paid amount must be between 0 and total invoice amount.');
            }

            $remainingAmount = $totalAmount - $paidAmount;
            if ($remainingAmount > 0 && ! $supplier) {
                $supplier = $this->sellerLookupService->resolveOrCreateSupplier(
                    supplierId: null,
                    sellerName: $payload['seller_name'] ?? null,
                    sellerPhone: $payload['seller_phone'] ?? null,
                    requiresPayableAccount: true,
                    notes: 'Auto-created from packaged purchase',
                );
            }

            if ($remainingAmount > 0 && ! $supplier) {
                throw new \InvalidArgumentException('A supplier is required for unpaid or partially paid purchases.');
            }

            $financialAccount = $paidAmount > 0
                ? FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id'])
                : null;

            $invoiceNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::Purchase);
            $paymentStatus = match (true) {
                $paidAmount === 0 => PaymentStatus::Unpaid,
                $paidAmount < $totalAmount => PaymentStatus::Partial,
                default => PaymentStatus::Paid,
            };

            $purchase = Purchase::query()->create([
                'branch_id' => $branchId,
                'invoice_number' => $invoiceNumber,
                'supplier_invoice_number' => $payload['supplier_invoice_number'] ?? null,
                'supplier_id' => $supplier?->id,
                'seller_name' => $payload['seller_name'] ?? $supplier?->name,
                'seller_phone' => $payload['seller_phone'] ?? $supplier?->phone,
                'purchase_category' => PurchaseCategory::Packaged->value,
                'purchase_mode' => PurchaseMode::PackagedIndividual->value,
                'currency_code' => $currencyCode,
                'status' => DocumentStatus::Confirmed->value,
                'purchase_date' => $purchaseDate,
                'due_date' => $dueDate,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $totalDiscount,
                'total_amount' => $totalAmount,
                'original_total_amount' => $currencyCode === 'USD' ? $originalTotalUsd : null,
                'paid_amount' => $paidAmount,
                'original_paid_amount' => $originalPaidUsd,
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

            foreach ($preparedLines as $index => $line) {
                $batchNo = $line['batch_number'] ?: "{$invoiceNumber}-".($index + 1);

                $purchaseItem = $purchase->items()->create([
                    'product_id' => $line['product']->id,
                    'product_name_snapshot' => $line['product']->name_ckb,
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'base_unit_cost' => $line['base_unit_cost'],
                    'discount_amount' => $line['discount_amount'],
                    'line_total' => $line['line_total'],
                    'batch_number' => $batchNo,
                    'expiry_date' => $line['expiry_date'],
                    'supplier_product_code' => $line['supplier_product_code'],
                ]);

                if ($line['product']->track_inventory) {
                    $this->stockService->receiveStock(
                        branchId: $branchId,
                        product: $line['product'],
                        baseQuantity: $line['base_quantity'],
                        baseUnitCost: $line['base_unit_cost'],
                        movementType: StockMovementType::Purchase,
                        sourceType: BatchSourceType::Purchase,
                        sourceId: $purchaseItem->id,
                        batchNumber: $batchNo,
                        receivedDate: $purchaseDate,
                        expiryDate: $line['expiry_date'],
                        referenceType: Purchase::class,
                        referenceId: $purchase->id,
                        notes: "Purchase {$invoiceNumber}",
                        userId: $userId,
                    );
                }
            }

            $journalLines = [
                [
                    'account_code' => '1200',
                    'debit' => $totalAmount,
                    'supplier_id' => $supplier?->id,
                    'memo' => "Inventory purchase {$invoiceNumber}",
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
                description: "Packaged Purchase {$invoiceNumber}",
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
                    'original_amount' => $financialAccount->currency_code === 'USD' ? $originalPaidUsd : null,
                    'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'transaction_date' => now(),
                    'notes' => "Purchase payment {$invoiceNumber}",
                ]);
            }

            if ($supplier) {
                $runningAfterPurchase = $supplier->current_balance + $totalAmount;

                SupplierLedgerEntry::query()->create([
                    'branch_id' => $branchId,
                    'supplier_id' => $supplier->id,
                    'entry_date' => now(),
                    'entry_type' => 'purchase',
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'reference_number' => $invoiceNumber,
                    'debit' => 0,
                    'credit' => $totalAmount,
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

            return $purchase->load('items', 'supplier', 'journalEntry.lines');
        });
    }
}
