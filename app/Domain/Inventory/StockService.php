<?php

namespace App\Domain\Inventory;

use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Enums\BatchSourceType;
use App\Enums\StockMovementType;
use App\Models\InventoryBatch;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\StockMovement;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockService
{
    /**
     * Resolve conversion factor from an entered unit to the product's base unit.
     */
    public function resolveConversionFactor(Product $product, int $unitId): string
    {
        if ($product->base_unit_id === $unitId) {
            return '1.0000';
        }

        $conversion = ProductUnitConversion::query()
            ->where('product_id', $product->id)
            ->where('from_unit_id', $unitId)
            ->first();

        if (! $conversion) {
            throw new \InvalidArgumentException("No unit conversion defined for product [{$product->sku}] and unit ID [{$unitId}].");
        }

        return (string) $conversion->to_base_factor;
    }

    /**
     * Convert an entered quantity in a given unit into base-unit quantity (3 decimal places).
     */
    public function convertToBase(Product $product, string $quantity, int $unitId): array
    {
        $factor = $this->resolveConversionFactor($product, $unitId);
        $baseQuantity = bcmul($quantity, $factor, 3);

        return [
            'conversion_factor' => $factor,
            'base_quantity' => $baseQuantity,
        ];
    }

    /**
     * Authoritative current stock quantity for a product in a branch.
     * For shared-pool products, returns the remaining balance of the parent pool (never duplicating stock per cut).
     */
    public function currentStock(int $branchId, int $productId): string
    {
        $product = Product::query()->find($productId);

        if ($product && $product->usesSharedPool()) {
            return $this->currentPoolStock($branchId, (int) $product->meat_stock_pool_id);
        }

        $sum = InventoryBatch::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->whereNull('meat_stock_pool_id')
            ->where('status', 'active')
            ->sum('remaining_quantity');

        return number_format((float) $sum, 3, '.', '');
    }

    /**
     * Authoritative remaining weight in a shared meat stock pool for a branch.
     */
    public function currentPoolStock(int $branchId, int $poolId): string
    {
        $sum = InventoryBatch::query()
            ->where('branch_id', $branchId)
            ->where('meat_stock_pool_id', $poolId)
            ->where('status', 'active')
            ->sum('remaining_quantity');

        return number_format((float) $sum, 3, '.', '');
    }

    /**
     * Receive stock into a new inventory batch, record movement, and recalculate perpetual weighted-average cost.
     */
    public function receiveStock(
        int $branchId,
        Product $product,
        string $baseQuantity,
        string $baseUnitCost,
        StockMovementType $movementType,
        BatchSourceType $sourceType,
        ?int $sourceId = null,
        ?string $batchNumber = null,
        string|CarbonInterface|null $receivedDate = null,
        string|CarbonInterface|null $expiryDate = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        ?int $userId = null,
        ?int $poolIdOverride = null,
    ): InventoryBatch {
        if (bccomp($baseQuantity, '0', 3) <= 0) {
            throw new \InvalidArgumentException('Received stock quantity must be greater than zero.');
        }

        return DB::transaction(function () use (
            $branchId,
            $product,
            $baseQuantity,
            $baseUnitCost,
            $movementType,
            $sourceType,
            $sourceId,
            $batchNumber,
            $receivedDate,
            $expiryDate,
            $referenceType,
            $referenceId,
            $notes,
            $userId,
            $poolIdOverride,
        ): InventoryBatch {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            $targetPoolId = $poolIdOverride ?? ($lockedProduct->usesSharedPool() ? $lockedProduct->meat_stock_pool_id : null);
            $lockedPool = $targetPoolId ? MeatStockPool::query()->whereKey($targetPoolId)->lockForUpdate()->firstOrFail() : null;

            $existingQty = $lockedPool
                ? $this->currentPoolStock($branchId, $lockedPool->id)
                : $this->currentStock($branchId, $lockedProduct->id);
            $existingAvgCost = $lockedPool ? (string) $lockedPool->average_cost : (string) $lockedProduct->average_cost;

            $newTotalQty = bcadd($existingQty, $baseQuantity, 3);
            $existingValue = bcmul($existingQty, $existingAvgCost, 6);
            $incomingValue = bcmul($baseQuantity, $baseUnitCost, 6);
            $newAvgCost = bccomp($newTotalQty, '0', 3) > 0
                ? bcdiv(bcadd($existingValue, $incomingValue, 6), $newTotalQty, 4)
                : $baseUnitCost;

            $batch = InventoryBatch::query()->create([
                'branch_id' => $branchId,
                'product_id' => $lockedProduct->id,
                'meat_stock_pool_id' => $lockedPool?->id,
                'batch_number' => $batchNumber ?: 'B-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'source_type' => $sourceType->value,
                'source_id' => $sourceId,
                'received_date' => $receivedDate ?? now()->toDateString(),
                'expiry_date' => $expiryDate,
                'initial_quantity' => $baseQuantity,
                'remaining_quantity' => $baseQuantity,
                'unit_cost' => $baseUnitCost,
                'status' => 'active',
            ]);

            $totalCostIqd = Money::multiplyToIqd($baseQuantity, $baseUnitCost);

            StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $lockedProduct->id,
                'meat_stock_pool_id' => $lockedPool?->id,
                'inventory_batch_id' => $batch->id,
                'movement_type' => $movementType->value,
                'quantity_change' => $baseQuantity,
                'balance_after' => $newTotalQty,
                'unit_cost' => $baseUnitCost,
                'total_cost' => $totalCostIqd,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'notes' => $notes,
                'created_by' => $userId ?? auth()->id(),
                'created_at' => now(),
            ]);

            if ($lockedPool) {
                $lockedPool->forceFill([
                    'average_cost' => $newAvgCost,
                    'last_purchase_cost' => $movementType === StockMovementType::Purchase ? $baseUnitCost : $lockedPool->last_purchase_cost,
                ])->save();

                // Sync displayed weighted average cost on cuts sharing this pool so all screens stay consistent
                Product::query()
                    ->where('meat_stock_pool_id', $lockedPool->id)
                    ->where('inventory_mode', 'shared_pool')
                    ->update([
                        'average_cost' => $newAvgCost,
                        'last_purchase_cost' => $movementType === StockMovementType::Purchase ? $baseUnitCost : $lockedPool->last_purchase_cost,
                    ]);
            } else {
                $lockedProduct->forceFill([
                    'average_cost' => $newAvgCost,
                    'last_purchase_cost' => $movementType === StockMovementType::Purchase ? $baseUnitCost : $lockedProduct->last_purchase_cost,
                ])->save();
            }

            return $batch;
        });
    }

    /**
     * Deduct stock using FEFO (First Expired, First Out) with pessimistic row locking and negative stock prevention.
     *
     * @return array{unit_cost_snapshot: string, total_cogs: int, deductions: array<int, array{batch_id: int, quantity: string}>}
     */
    public function deductStockFefo(
        int $branchId,
        Product $product,
        string $baseQuantity,
        StockMovementType $movementType,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        ?int $userId = null,
    ): array {
        if (bccomp($baseQuantity, '0', 3) <= 0) {
            throw new \InvalidArgumentException('Deducted stock quantity must be greater than zero.');
        }

        return DB::transaction(function () use (
            $branchId,
            $product,
            $baseQuantity,
            $movementType,
            $referenceType,
            $referenceId,
            $notes,
            $userId,
        ): array {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            $usesPool = $lockedProduct->usesSharedPool();
            $lockedPool = $usesPool ? MeatStockPool::query()->whereKey($lockedProduct->meat_stock_pool_id)->lockForUpdate()->firstOrFail() : null;

            $batchQuery = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->where('status', 'active')
                ->where('remaining_quantity', '>', 0);

            if ($lockedPool) {
                $batchQuery->where('meat_stock_pool_id', $lockedPool->id);
            } else {
                $batchQuery->where('product_id', $lockedProduct->id)
                    ->whereNull('meat_stock_pool_id');
            }

            $batches = $batchQuery
                ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('expiry_date', 'asc')
                ->orderBy('received_date', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $available = '0.000';
            foreach ($batches as $batch) {
                $available = bcadd($available, (string) $batch->remaining_quantity, 3);
            }

            if (bccomp($available, $baseQuantity, 3) < 0) {
                $label = $lockedPool ? "{$lockedProduct->sku} ({$lockedPool->code})" : $lockedProduct->sku;
                throw new InsufficientStockException(
                    "Insufficient stock for [{$label}]: requested {$baseQuantity}, available {$available}."
                );
            }

            $unitCostSnapshot = $lockedPool
                ? (string) $lockedPool->average_cost
                : (string) $lockedProduct->average_cost;
            $remainingToDeduct = $baseQuantity;
            $runningBalance = $available;
            $deductions = [];

            foreach ($batches as $batch) {
                if (bccomp($remainingToDeduct, '0', 3) <= 0) {
                    break;
                }

                $batchRemaining = (string) $batch->remaining_quantity;
                $take = bccomp($batchRemaining, $remainingToDeduct, 3) >= 0 ? $remainingToDeduct : $batchRemaining;

                $newBatchRemaining = bcsub($batchRemaining, $take, 3);
                $batch->forceFill([
                    'remaining_quantity' => $newBatchRemaining,
                    'status' => bccomp($newBatchRemaining, '0', 3) <= 0 ? 'depleted' : 'active',
                ])->save();

                $runningBalance = bcsub($runningBalance, $take, 3);
                $lineCostIqd = Money::multiplyToIqd($take, $unitCostSnapshot);

                StockMovement::query()->create([
                    'branch_id' => $branchId,
                    'product_id' => $lockedProduct->id,
                    'meat_stock_pool_id' => $lockedPool?->id,
                    'inventory_batch_id' => $batch->id,
                    'movement_type' => $movementType->value,
                    'quantity_change' => '-'.$take,
                    'balance_after' => $runningBalance,
                    'unit_cost' => $unitCostSnapshot,
                    'total_cost' => $lineCostIqd,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'notes' => $notes,
                    'created_by' => $userId ?? auth()->id(),
                    'created_at' => now(),
                ]);

                $deductions[] = [
                    'batch_id' => $batch->id,
                    'quantity' => $take,
                ];

                $remainingToDeduct = bcsub($remainingToDeduct, $take, 3);
            }

            return [
                'unit_cost_snapshot' => $unitCostSnapshot,
                'total_cogs' => Money::multiplyToIqd($baseQuantity, $unitCostSnapshot),
                'deductions' => $deductions,
            ];
        });
    }

    /**
     * Reverse inventory batches received by a specific purchase invoice without distorting older batch costs.
     */
    public function reversePurchaseBatches(
        int $branchId,
        int $purchaseId,
        string $referenceType,
        string $notes,
        ?int $userId = null,
    ): void {
        DB::transaction(function () use ($branchId, $purchaseId, $referenceType, $notes, $userId): void {
            $batches = InventoryBatch::query()
                ->where('branch_id', $branchId)
                ->where('source_type', BatchSourceType::Purchase->value)
                ->where('source_id', $purchaseId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($batches as $batch) {
                $initial = (string) $batch->initial_quantity;
                $remaining = (string) $batch->remaining_quantity;

                if (bccomp($remaining, $initial, 3) < 0) {
                    throw new \RuntimeException(
                        __('erp.errors.purchase_stock_already_used') !== 'erp.errors.purchase_stock_already_used'
                            ? __('erp.errors.purchase_stock_already_used')
                            : 'Cannot modify or delete this purchase because some of its stock has already been sold or used.'
                    );
                }

                $pool = $batch->meat_stock_pool_id
                    ? MeatStockPool::query()->whereKey($batch->meat_stock_pool_id)->lockForUpdate()->first()
                    : null;
                $product = Product::query()->whereKey($batch->product_id)->lockForUpdate()->first();

                $currentQty = $pool
                    ? $this->currentPoolStock($branchId, $pool->id)
                    : $this->currentStock($branchId, (int) $batch->product_id);

                $batch->forceFill([
                    'remaining_quantity' => '0.000',
                    'status' => 'reversed',
                ])->save();

                $afterQty = bcsub($currentQty, $initial, 3);
                if (bccomp($afterQty, '0', 3) < 0) {
                    $afterQty = '0.000';
                }

                StockMovement::query()->create([
                    'branch_id' => $branchId,
                    'product_id' => $batch->product_id,
                    'meat_stock_pool_id' => $batch->meat_stock_pool_id,
                    'inventory_batch_id' => $batch->id,
                    'movement_type' => StockMovementType::Adjustment->value,
                    'quantity_change' => '-'.$initial,
                    'balance_after' => $afterQty,
                    'unit_cost' => $batch->unit_cost,
                    'total_cost' => Money::multiplyToIqd($initial, (string) $batch->unit_cost),
                    'reference_type' => $referenceType,
                    'reference_id' => $purchaseId,
                    'notes' => $notes,
                    'created_by' => $userId ?? auth()->id(),
                    'created_at' => now(),
                ]);

                // Recalculate weighted-average cost from remaining active batches
                $activeBatches = InventoryBatch::query()
                    ->where('branch_id', $branchId)
                    ->where('status', 'active')
                    ->where('remaining_quantity', '>', 0)
                    ->when(
                        $pool !== null,
                        fn ($q) => $q->where('meat_stock_pool_id', $pool->id),
                        fn ($q) => $q->where('product_id', $batch->product_id)->whereNull('meat_stock_pool_id'),
                    )
                    ->get();

                $totalQty = '0.000';
                $totalValue = '0.000000';
                foreach ($activeBatches as $active) {
                    $qty = (string) $active->remaining_quantity;
                    $totalQty = bcadd($totalQty, $qty, 3);
                    $totalValue = bcadd($totalValue, bcmul($qty, (string) $active->unit_cost, 6), 6);
                }

                $recalculatedAvg = bccomp($totalQty, '0', 3) > 0
                    ? bcdiv($totalValue, $totalQty, 4)
                    : '0.0000';

                if ($pool) {
                    $pool->forceFill(['average_cost' => $recalculatedAvg])->save();
                    Product::query()
                        ->where('meat_stock_pool_id', $pool->id)
                        ->where('inventory_mode', 'shared_pool')
                        ->update(['average_cost' => $recalculatedAvg]);
                } elseif ($product) {
                    $product->forceFill(['average_cost' => $recalculatedAvg])->save();
                }
            }
        });
    }
}
