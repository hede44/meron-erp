<?php

namespace App\Domain\Purchasing;

use App\Domain\Accounting\JournalService;
use App\Domain\Currency\ExchangeRateService;
use App\Domain\Debts\SupplierPaymentService;
use App\Domain\Inventory\StockService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\BatchSourceType;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceSequenceType;
use App\Enums\InventoryMode;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseMode;
use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SupplierLedgerEntry;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MeatPurchaseService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
        private readonly ExchangeRateService $exchangeRateService,
        private readonly SellerLookupService $sellerLookupService,
        private readonly SupplierPaymentService $supplierPaymentService,
    ) {}

    /**
     * Confirm a Market, Butcher, or Clean Meat purchase with optional/autocomplete seller,
     * live USD-to-IQD conversion, capitalized directly attributable acquisition expenses,
     * shared meat stock pool crediting, and live-weight separation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function confirm(array $payload): Purchase
    {
        if (! empty($payload['idempotency_key'])) {
            $existing = Purchase::query()->where('idempotency_key', $payload['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items', 'supplier', 'meatStockPool', 'journalEntry.lines');
            }
        }

        $category = $payload['purchase_category'] instanceof PurchaseCategory
            ? $payload['purchase_category']
            : PurchaseCategory::from((string) ($payload['purchase_category'] ?? PurchaseCategory::Butcher->value));

        $targets = $this->resolvePurchaseTargets($payload);
        $product = $targets[0]['product'];
        $poolId = count($targets) === 1 ? $targets[0]['pool_id'] : null;

        $liveWeight = ! empty($payload['live_weight_kg']) ? number_format((float) $payload['live_weight_kg'], 3, '.', '') : null;
        $carcassWeight = ! empty($payload['carcass_weight_kg']) ? number_format((float) $payload['carcass_weight_kg'], 3, '.', '') : null;
        $usableWeight = ! empty($payload['usable_weight_kg']) ? number_format((float) $payload['usable_weight_kg'], 3, '.', '') : null;
        $enteredWeight = ! empty($payload['total_weight_kg']) ? number_format((float) $payload['total_weight_kg'], 3, '.', '') : null;

        if ($category === PurchaseCategory::Market) {
            if (($liveWeight === null || bccomp($liveWeight, '0', 3) <= 0)
                && ($usableWeight === null || bccomp($usableWeight, '0', 3) <= 0)
                && ($enteredWeight === null || bccomp($enteredWeight, '0', 3) <= 0)
            ) {
                throw new \InvalidArgumentException('Market purchase requires live animal weight or usable meat weight.');
            }

            // Never treat live animal weight as immediately saleable meat inventory.
            $saleableWeight = $usableWeight ?? ($liveWeight ? null : $enteredWeight);
            $isYieldProcessed = $saleableWeight !== null && bccomp($saleableWeight, '0', 3) > 0;
            $referenceWeight = $saleableWeight ?? ($liveWeight ?? ($enteredWeight ?? '0.000'));
        } else {
            $saleableWeight = $usableWeight ?? $enteredWeight;
            if ($saleableWeight === null || bccomp($saleableWeight, '0', 3) <= 0) {
                throw new \InvalidArgumentException('Purchased meat weight must be greater than zero.');
            }
            $isYieldProcessed = true;
            $referenceWeight = $saleableWeight;
        }

        $currencyCode = strtoupper((string) ($payload['currency_code'] ?? 'IQD'));
        $exchangeRate = null;
        $originalTotal = null;
        $originalPaid = null;

        if ($currencyCode === 'USD') {
            $exchangeRate = $this->exchangeRateService->requireUsableRate();
            $usdPurchase = $payload['total_price_original'] ?? $payload['total_price_iqd'] ?? 0;
            $usdPaid = $payload['paid_amount_original'] ?? $payload['paid_amount_iqd'] ?? 0;

            $convertedPurchase = $this->exchangeRateService->convertUsdToIqd($usdPurchase, $exchangeRate);
            $convertedPaid = bccomp((string) $usdPaid, '0', 2) > 0
                ? $this->exchangeRateService->convertUsdToIqd($usdPaid, $exchangeRate)
                : ['usd_amount' => '0.00', 'iqd_amount' => 0];

            $purchaseBaseIqd = $convertedPurchase['iqd_amount'];
            $paidBaseIqd = $convertedPaid['iqd_amount'];
            $originalTotal = $convertedPurchase['usd_amount'];
            $originalPaid = $convertedPaid['usd_amount'];
        } else {
            $currencyCode = 'IQD';
            $purchaseBaseIqd = (int) ($payload['total_price_iqd'] ?? $payload['total_price_original'] ?? 0);
            $paidBaseIqd = (int) ($payload['paid_amount_iqd'] ?? $payload['paid_amount_original'] ?? 0);
        }

        if ($purchaseBaseIqd <= 0) {
            throw new \InvalidArgumentException('Purchase amount must be greater than zero.');
        }

        $transportCost = max(0, (int) ($payload['transportation_cost'] ?? 0));
        $prepCost = max(0, (int) ($payload['preparation_cost'] ?? 0));
        $otherCost = max(0, (int) ($payload['other_acquisition_cost'] ?? 0));
        $acquisitionExpensesTotal = $transportCost + $prepCost + $otherCost;

        // Supplier invoice covers $purchaseBaseIqd; direct capitalized expenses add to Inventory Asset cost
        if ($paidBaseIqd < 0 || $paidBaseIqd > $purchaseBaseIqd) {
            throw new \InvalidArgumentException('Paid amount to seller cannot exceed purchase invoice total.');
        }

        return DB::transaction(function () use (
            $payload,
            $category,
            $targets,
            $poolId,
            $liveWeight,
            $carcassWeight,
            $saleableWeight,
            $referenceWeight,
            $isYieldProcessed,
            $currencyCode,
            $exchangeRate,
            $originalTotal,
            $originalPaid,
            $purchaseBaseIqd,
            $paidBaseIqd,
            $transportCost,
            $prepCost,
            $otherCost,
            $acquisitionExpensesTotal,
        ): Purchase {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['user_id'] ?? auth()->id();
            $remainingDebt = $purchaseBaseIqd - $paidBaseIqd;

            $supplier = $this->sellerLookupService->resolveOrCreateSupplier(
                supplierId: ! empty($payload['supplier_id']) ? (int) $payload['supplier_id'] : null,
                sellerName: $payload['seller_name'] ?? null,
                sellerPhone: $payload['seller_phone'] ?? null,
                requiresPayableAccount: $remainingDebt > 0,
                notes: 'Auto-created from meat purchase',
            );

            $sellerDisplay = $payload['seller_name'] ?? $supplier?->name;

            $account = ($paidBaseIqd > 0 || $acquisitionExpensesTotal > 0)
                ? FinancialAccount::query()->with('glAccount')->findOrFail($payload['financial_account_id'])
                : null;

            $expenseAccount = $acquisitionExpensesTotal > 0
                ? (! empty($payload['expense_financial_account_id'])
                    ? FinancialAccount::query()->with('glAccount')->findOrFail($payload['expense_financial_account_id'])
                    : $account)
                : null;

            $purchaseDate = ! empty($payload['purchase_date'])
                ? Carbon::parse($payload['purchase_date'])->toDateString()
                : now()->toDateString();

            $dueDate = $supplier && $supplier->credit_terms_days > 0
                ? Carbon::parse($purchaseDate)->addDays($supplier->credit_terms_days)->toDateString()
                : $purchaseDate;

            $totalCapitalizedInventoryCost = $purchaseBaseIqd + $acquisitionExpensesTotal;
            $costPerKg = bccomp($referenceWeight, '0', 3) > 0
                ? bcdiv((string) $totalCapitalizedInventoryCost, $referenceWeight, 4)
                : '0.0000';

            $invoiceNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::Purchase);
            $paymentStatus = match (true) {
                $paidBaseIqd === 0 => PaymentStatus::Unpaid,
                $paidBaseIqd < $purchaseBaseIqd => PaymentStatus::Partial,
                default => PaymentStatus::Paid,
            };

            $purchase = Purchase::query()->create([
                'branch_id' => $branchId,
                'invoice_number' => $invoiceNumber,
                'supplier_id' => $supplier?->id,
                'seller_name' => $sellerDisplay,
                'seller_phone' => $payload['seller_phone'] ?? $supplier?->phone,
                'purchase_mode' => PurchaseMode::BulkMeat->value,
                'purchase_category' => $category->value,
                'meat_stock_pool_id' => $poolId,
                'animal_count' => ! empty($payload['animal_count']) ? (int) $payload['animal_count'] : null,
                'live_weight_kg' => $liveWeight,
                'carcass_weight_kg' => $carcassWeight,
                'usable_weight_kg' => $saleableWeight,
                'is_yield_processed' => $isYieldProcessed,
                'currency_code' => $currencyCode,
                'status' => DocumentStatus::Confirmed->value,
                'purchase_date' => $purchaseDate,
                'due_date' => $dueDate,
                'subtotal_amount' => $purchaseBaseIqd,
                'discount_amount' => 0,
                'transportation_cost' => $transportCost,
                'preparation_cost' => $prepCost,
                'other_acquisition_cost' => $otherCost,
                'acquisition_expenses_total' => $acquisitionExpensesTotal,
                'total_amount' => $purchaseBaseIqd,
                'original_total_amount' => $originalTotal,
                'paid_amount' => $paidBaseIqd,
                'original_paid_amount' => $originalPaid,
                'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                'exchange_rate_id' => $exchangeRate?->id,
                'exchange_rate_source' => $exchangeRate ? "{$exchangeRate->provider}:{$exchangeRate->location}" : null,
                'exchange_rate_observed_at' => $exchangeRate?->source_observed_at,
                'remaining_amount' => $remainingDebt,
                'payment_status' => $paymentStatus->value,
                'financial_account_id' => $account?->id,
                'created_by' => $userId,
                'confirmed_by' => $userId,
                'confirmed_at' => now(),
                'notes' => $payload['notes'] ?? null,
                'receipt_path' => $payload['receipt_path'] ?? null,
                'idempotency_key' => $payload['idempotency_key'] ?? null,
            ]);

            $targetCount = count($targets);
            $remainingWeight = $referenceWeight;
            $remainingSaleable = $saleableWeight ?? '0.000';
            $remainingBaseIqd = $purchaseBaseIqd;
            $remainingCapCost = $totalCapitalizedInventoryCost;

            foreach ($targets as $idx => $target) {
                $targetProduct = $target['product'];
                $targetPoolId = $target['pool_id'];
                $isLast = ($idx === $targetCount - 1);

                $sliceWeight = $isLast
                    ? $remainingWeight
                    : bcdiv($referenceWeight, (string) $targetCount, 3);
                $sliceSaleable = ($saleableWeight !== null && bccomp($saleableWeight, '0', 3) > 0)
                    ? ($isLast ? $remainingSaleable : bcdiv($saleableWeight, (string) $targetCount, 3))
                    : '0.000';
                $sliceLineIqd = $isLast
                    ? $remainingBaseIqd
                    : intdiv($purchaseBaseIqd, $targetCount);
                $sliceCapCost = $isLast
                    ? $remainingCapCost
                    : intdiv($totalCapitalizedInventoryCost, $targetCount);

                $remainingWeight = bcsub($remainingWeight, $sliceWeight, 3);
                $remainingSaleable = bcsub($remainingSaleable, $sliceSaleable, 3);
                $remainingBaseIqd -= $sliceLineIqd;
                $remainingCapCost -= $sliceCapCost;

                $sliceUnitCost = bccomp($sliceWeight, '0', 3) > 0
                    ? bcdiv((string) $sliceCapCost, $sliceWeight, 4)
                    : $costPerKg;

                $purchase->items()->create([
                    'product_id' => $targetProduct->id,
                    'product_name_snapshot' => $targetProduct->name_ckb,
                    'unit_id' => $targetProduct->base_unit_id,
                    'quantity' => $sliceWeight,
                    'conversion_factor' => '1.0000',
                    'base_quantity' => $sliceWeight,
                    'unit_cost' => $sliceUnitCost,
                    'base_unit_cost' => $sliceUnitCost,
                    'discount_amount' => 0,
                    'line_total' => $sliceLineIqd,
                    'batch_number' => $invoiceNumber,
                    'expiry_date' => $payload['expiry_date'] ?? null,
                ]);

                if ($isYieldProcessed && bccomp($sliceSaleable, '0', 3) > 0) {
                    $this->stockService->receiveStock(
                        branchId: $branchId,
                        product: $targetProduct,
                        baseQuantity: $sliceSaleable,
                        baseUnitCost: $sliceUnitCost,
                        movementType: StockMovementType::Purchase,
                        sourceType: BatchSourceType::Purchase,
                        sourceId: $purchase->id,
                        batchNumber: $invoiceNumber,
                        receivedDate: $purchaseDate,
                        expiryDate: $payload['expiry_date'] ?? null,
                        referenceType: Purchase::class,
                        referenceId: $purchase->id,
                        notes: "{$category->value} meat purchase {$invoiceNumber}".($sellerDisplay ? " ({$sellerDisplay})" : ''),
                        userId: $userId,
                        poolIdOverride: $targetPoolId,
                    );
                }
            }

            // Double-entry Journal: Capitalized acquisition expenses debit Inventory Asset (1200), NEVER 6000 Operating Expenses.
            $journalLines = [
                [
                    'account_code' => '1200',
                    'debit' => $totalCapitalizedInventoryCost,
                    'memo' => $isYieldProcessed
                        ? "Meat inventory purchase {$invoiceNumber}"
                        : "Unprocessed livestock purchase {$invoiceNumber}",
                ],
            ];

            if ($paidBaseIqd > 0 && $account) {
                $journalLines[] = [
                    'account_code' => $account->glAccount->code,
                    'credit' => $paidBaseIqd,
                    'memo' => "Paid to seller for {$invoiceNumber}",
                ];
            }

            if ($acquisitionExpensesTotal > 0 && $expenseAccount) {
                $journalLines[] = [
                    'account_code' => $expenseAccount->glAccount->code,
                    'credit' => $acquisitionExpensesTotal,
                    'memo' => "Direct capitalized acquisition expenses {$invoiceNumber}",
                ];
            }

            if ($remainingDebt > 0) {
                $journalLines[] = [
                    'account_code' => '2000',
                    'credit' => $remainingDebt,
                    'memo' => "Payable for {$invoiceNumber}",
                ];
            }

            $journalEntry = $this->journalService->post(
                branchId: $branchId,
                entryDate: $purchaseDate,
                description: "Meat Purchase ({$category->value}) {$invoiceNumber}",
                lines: $journalLines,
                referenceType: Purchase::class,
                referenceId: $purchase->id,
                createdBy: $userId,
            );

            $purchase->forceFill(['journal_entry_id' => $journalEntry->id])->save();

            if ($paidBaseIqd > 0 && $account) {
                FinancialTransaction::query()->create([
                    'branch_id' => $branchId,
                    'financial_account_id' => $account->id,
                    'transaction_type' => 'supplier_payment',
                    'direction' => 'out',
                    'amount' => $paidBaseIqd,
                    'currency_code' => $currencyCode,
                    'original_amount' => $originalPaid,
                    'applied_exchange_rate' => $exchangeRate?->rate_per_unit,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'transaction_date' => now(),
                    'notes' => "Purchase payment {$invoiceNumber}",
                ]);
            }

            if ($acquisitionExpensesTotal > 0 && $expenseAccount) {
                FinancialTransaction::query()->create([
                    'branch_id' => $branchId,
                    'financial_account_id' => $expenseAccount->id,
                    'transaction_type' => 'purchase_acquisition_cost',
                    'direction' => 'out',
                    'amount' => $acquisitionExpensesTotal,
                    'currency_code' => 'IQD',
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'journal_entry_id' => $journalEntry->id,
                    'created_by' => $userId,
                    'transaction_date' => now(),
                    'notes' => "Direct acquisition costs (transport/prep) {$invoiceNumber}",
                ]);
            }

            if ($supplier) {
                $previousSupplierBalance = $supplier->current_balance;
                if ($remainingDebt > 0 || $paidBaseIqd > 0) {
                    $afterPurchaseBalance = $previousSupplierBalance + $purchaseBaseIqd;
                    SupplierLedgerEntry::query()->create([
                        'branch_id' => $branchId,
                        'supplier_id' => $supplier->id,
                        'entry_date' => now(),
                        'entry_type' => 'purchase',
                        'reference_type' => Purchase::class,
                        'reference_id' => $purchase->id,
                        'reference_number' => $invoiceNumber,
                        'debit' => 0,
                        'credit' => $purchaseBaseIqd,
                        'running_balance' => $afterPurchaseBalance,
                        'journal_entry_id' => $journalEntry->id,
                        'created_by' => $userId,
                        'created_at' => now(),
                    ]);

                    if ($paidBaseIqd > 0) {
                        SupplierLedgerEntry::query()->create([
                            'branch_id' => $branchId,
                            'supplier_id' => $supplier->id,
                            'entry_date' => now(),
                            'entry_type' => 'payment',
                            'reference_type' => Purchase::class,
                            'reference_id' => $purchase->id,
                            'reference_number' => $invoiceNumber,
                            'debit' => $paidBaseIqd,
                            'credit' => 0,
                            'running_balance' => $afterPurchaseBalance - $paidBaseIqd,
                            'journal_entry_id' => $journalEntry->id,
                            'created_by' => $userId,
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            // Optional extra settlement toward prior supplier invoices right from the purchase flow
            $extraOldDebtPayment = max(0, (int) ($payload['extra_old_debt_payment_iqd'] ?? 0));
            if ($supplier && $extraOldDebtPayment > 0 && $account) {
                $this->supplierPaymentService->paySupplier([
                    'branch_id' => $branchId,
                    'supplier_id' => $supplier->id,
                    'amount' => $extraOldDebtPayment,
                    'currency_code' => 'IQD',
                    'financial_account_id' => $account->id,
                    'allocation_mode' => 'auto_oldest',
                    'notes' => "Additional old debt settlement alongside {$invoiceNumber}",
                    'user_id' => $userId,
                ]);
            }

            activity('purchases')
                ->performedOn($purchase)
                ->causedBy($userId)
                ->event('confirmed')
                ->withProperties([
                    'invoice_number' => $invoiceNumber,
                    'purchase_category' => $category->value,
                    'seller_name' => $sellerDisplay,
                    'total_amount' => $purchaseBaseIqd,
                    'acquisition_expenses_total' => $acquisitionExpensesTotal,
                    'is_yield_processed' => $isYieldProcessed,
                ])
                ->log("Confirmed {$category->value} purchase {$invoiceNumber}");

            return $purchase->load('items', 'supplier', 'meatStockPool', 'journalEntry.lines');
        });
    }

    /**
     * Resolve stock-receiving targets for a specific product, an entire category, or a meat stock pool.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, array{product: Product, pool_id: int|null}>
     */
    private function resolvePurchaseTargets(array $payload): array
    {
        if (! empty($payload['product_id'])) {
            $product = Product::query()->with('baseUnit', 'meatStockPool')->findOrFail($payload['product_id']);
            $poolId = $product->usesSharedPool()
                ? ($product->meat_stock_pool_id ?: (! empty($payload['meat_stock_pool_id']) ? (int) $payload['meat_stock_pool_id'] : null))
                : null;

            return [['product' => $product, 'pool_id' => $poolId]];
        }

        if (! empty($payload['category_id'])) {
            $category = Category::query()->findOrFail($payload['category_id']);
            $categoryProducts = Product::query()
                ->with('baseUnit', 'meatStockPool')
                ->where('category_id', $category->id)
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            if ($categoryProducts->isEmpty()) {
                if (! empty($payload['meat_stock_pool_id'])) {
                    return $this->resolvePoolTargets((int) $payload['meat_stock_pool_id']);
                }

                throw new \InvalidArgumentException("No active products found in category [{$category->name_ckb}].");
            }

            $pooled = $categoryProducts->filter(static fn (Product $item): bool => $item->usesSharedPool());
            $unpooled = $categoryProducts->filter(static fn (Product $item): bool => ! $item->usesSharedPool());

            // If a category has multiple unpooled products and no shared pool yet, group them under one category pool
            if ($pooled->isEmpty() && $unpooled->count() > 1) {
                $firstProduct = $unpooled->first();
                $categoryPool = MeatStockPool::query()->firstOrCreate(
                    ['code' => "POOL-CAT-{$category->id}"],
                    [
                        'name_ckb' => $category->name_ckb,
                        'name_en' => $category->name_en ?: $category->name_ckb,
                        'name_ar' => $category->name_ar ?: $category->name_ckb,
                        'unit_id' => $firstProduct->base_unit_id,
                        'min_stock_level' => 10,
                        'is_active' => true,
                    ],
                );

                Product::query()
                    ->whereIn('id', $unpooled->pluck('id'))
                    ->update([
                        'meat_stock_pool_id' => $categoryPool->id,
                        'inventory_mode' => InventoryMode::SharedPool->value,
                    ]);

                return [['product' => $firstProduct->fresh(['baseUnit', 'meatStockPool']), 'pool_id' => $categoryPool->id]];
            }

            $targets = [];
            foreach ($pooled->unique('meat_stock_pool_id') as $poolRepresentative) {
                $targets[] = [
                    'product' => $poolRepresentative,
                    'pool_id' => (int) $poolRepresentative->meat_stock_pool_id,
                ];
            }

            foreach ($unpooled as $individualProduct) {
                $targets[] = [
                    'product' => $individualProduct,
                    'pool_id' => null,
                ];
            }

            return $targets;
        }

        if (! empty($payload['meat_stock_pool_id'])) {
            return $this->resolvePoolTargets((int) $payload['meat_stock_pool_id']);
        }

        throw new \InvalidArgumentException('A valid meat product, category, or meat stock pool must be selected.');
    }

    /**
     * @return array<int, array{product: Product, pool_id: int}>
     */
    private function resolvePoolTargets(int $poolId): array
    {
        $pool = MeatStockPool::query()->findOrFail($poolId);
        $product = Product::query()
            ->with('baseUnit', 'meatStockPool')
            ->where('meat_stock_pool_id', $pool->id)
            ->orderBy('id')
            ->first();

        if (! $product) {
            throw new \InvalidArgumentException('A valid meat product or meat stock pool must be selected.');
        }

        return [['product' => $product, 'pool_id' => $pool->id]];
    }
}
