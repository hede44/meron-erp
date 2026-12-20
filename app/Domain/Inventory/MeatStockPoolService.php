<?php

namespace App\Domain\Inventory;

use App\Enums\BatchSourceType;
use App\Enums\PurchaseCategory;
use App\Enums\StockMovementType;
use App\Models\InventoryBatch;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class MeatStockPoolService
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * Record slaughter/cutting yield for an unprocessed Market live-animal purchase
     * and move actual usable meat weight into saleable inventory (shared pool or individual cuts).
     *
     * @param  array{
     *     carcass_weight_kg?: string|int|float|null,
     *     usable_weight_kg?: string|int|float|null,
     *     product_id?: int|null,
     *     meat_stock_pool_id?: int|null,
     *     outputs?: array<int, array{product_id: int, base_quantity: string|int|float}>,
     *     expiry_date?: string|null,
     *     user_id?: int|null,
     * }  $payload
     */
    public function recordMarketPurchaseYield(Purchase $purchase, array $payload): Purchase
    {
        return DB::transaction(function () use ($purchase, $payload): Purchase {
            $locked = Purchase::query()->with('items.product')->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_yield_processed) {
                throw new \InvalidArgumentException("Yield has already been recorded for purchase [{$locked->invoice_number}].");
            }

            $totalAcquisitionCost = $locked->total_amount + $locked->acquisition_expenses_total;
            $userId = $payload['user_id'] ?? auth()->id();

            $outputs = $payload['outputs'] ?? [];
            if (empty($outputs)) {
                $usableWeight = number_format((float) ($payload['usable_weight_kg'] ?? 0), 3, '.', '');
                if (bccomp($usableWeight, '0', 3) <= 0) {
                    throw new \InvalidArgumentException('Usable meat weight must be greater than zero.');
                }

                $poolId = ! empty($payload['meat_stock_pool_id']) ? (int) $payload['meat_stock_pool_id'] : $locked->meat_stock_pool_id;
                $product = ! empty($payload['product_id'])
                    ? Product::query()->findOrFail($payload['product_id'])
                    : $locked->items->first()?->product;

                if (! $product) {
                    throw new \InvalidArgumentException('Product is required to receive usable yield.');
                }

                $unitCostPerKg = bcdiv((string) $totalAcquisitionCost, $usableWeight, 4);

                $this->stockService->receiveStock(
                    branchId: $locked->branch_id,
                    product: $product,
                    baseQuantity: $usableWeight,
                    baseUnitCost: $unitCostPerKg,
                    movementType: StockMovementType::CuttingOutput,
                    sourceType: BatchSourceType::Purchase,
                    sourceId: $locked->id,
                    batchNumber: $locked->invoice_number.'-YLD',
                    receivedDate: now()->toDateString(),
                    expiryDate: $payload['expiry_date'] ?? null,
                    referenceType: Purchase::class,
                    referenceId: $locked->id,
                    notes: "Slaughter/cutting yield from live purchase {$locked->invoice_number}",
                    userId: $userId,
                    poolIdOverride: $poolId,
                );

                $locked->forceFill([
                    'carcass_weight_kg' => ! empty($payload['carcass_weight_kg']) ? number_format((float) $payload['carcass_weight_kg'], 3, '.', '') : $locked->carcass_weight_kg,
                    'usable_weight_kg' => $usableWeight,
                    'is_yield_processed' => true,
                ])->save();

                return $locked->fresh(['items', 'meatStockPool']);
            }

            // Multiple individual cuts yielded from carcass
            $totalUsable = '0.000';
            foreach ($outputs as $line) {
                $totalUsable = bcadd($totalUsable, number_format((float) $line['base_quantity'], 3, '.', ''), 3);
            }

            if (bccomp($totalUsable, '0', 3) <= 0) {
                throw new \InvalidArgumentException('Total usable output weight must be greater than zero.');
            }

            $allocatedCostPerKg = bcdiv((string) $totalAcquisitionCost, $totalUsable, 4);

            foreach ($outputs as $line) {
                $qty = number_format((float) $line['base_quantity'], 3, '.', '');
                if (bccomp($qty, '0', 3) <= 0) {
                    continue;
                }
                $cutProduct = Product::query()->findOrFail($line['product_id']);
                $this->stockService->receiveStock(
                    branchId: $locked->branch_id,
                    product: $cutProduct,
                    baseQuantity: $qty,
                    baseUnitCost: $allocatedCostPerKg,
                    movementType: StockMovementType::CuttingOutput,
                    sourceType: BatchSourceType::Purchase,
                    sourceId: $locked->id,
                    batchNumber: $locked->invoice_number.'-CUT',
                    receivedDate: now()->toDateString(),
                    expiryDate: $payload['expiry_date'] ?? null,
                    referenceType: Purchase::class,
                    referenceId: $locked->id,
                    notes: "Slaughter cut output from {$locked->invoice_number}",
                    userId: $userId,
                );
            }

            $locked->forceFill([
                'carcass_weight_kg' => ! empty($payload['carcass_weight_kg']) ? number_format((float) $payload['carcass_weight_kg'], 3, '.', '') : $locked->carcass_weight_kg,
                'usable_weight_kg' => $totalUsable,
                'is_yield_processed' => true,
            ])->save();

            return $locked->fresh(['items', 'meatStockPool']);
        });
    }

    /**
     * Get live dashboard metrics for all active meat stock pools and cut-level sales breakdown.
     *
     * @return array<int, array<string, mixed>>
     */
    public function poolDashboardSummary(int $branchId): array
    {
        $pools = MeatStockPool::query()
            ->with(['unit', 'products'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $summary = [];

        foreach ($pools as $pool) {
            $remainingKg = $this->stockService->currentPoolStock($branchId, $pool->id);
            $value = 0;

            $batches = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->where('meat_stock_pool_id', $pool->id)
                ->where('status', 'active')
                ->get();

            foreach ($batches as $batch) {
                $value += Money::multiplyToIqd((string) $batch->remaining_quantity, (string) $batch->unit_cost);
            }

            $cutIds = $pool->products->pluck('id')->all();
            $cutSales = [];
            if (! empty($cutIds)) {
                $movements = StockMovement::query()
                    ->with('product')
                    ->where('branch_id', $branchId)
                    ->where('meat_stock_pool_id', $pool->id)
                    ->whereIn('movement_type', [StockMovementType::RetailSale->value, StockMovementType::WholesaleSale->value])
                    ->get()
                    ->groupBy('product_id');

                foreach ($movements as $productId => $group) {
                    $soldKg = '0.000';
                    foreach ($group as $move) {
                        $soldKg = bcadd($soldKg, ltrim((string) $move->quantity_change, '-'), 3);
                    }
                    $cutSales[] = [
                        'product_id' => $productId,
                        'product_name' => $group->first()?->product?->localized_name ?? "#{$productId}",
                        'sold_kg' => $soldKg,
                    ];
                }
            }

            $summary[] = [
                'pool' => $pool,
                'remaining_kg' => $remainingKg,
                'average_cost' => (string) $pool->average_cost,
                'last_purchase_cost' => (string) $pool->last_purchase_cost,
                'inventory_value' => $value,
                'is_low_stock' => bccomp($remainingKg, (string) $pool->min_stock_level, 3) <= 0,
                'linked_cuts_count' => count($cutIds),
                'cut_sales' => $cutSales,
            ];
        }

        return $summary;
    }
}
