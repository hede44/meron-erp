<?php

namespace App\Domain\Production;

use App\Domain\Accounting\JournalService;
use App\Domain\Inventory\StockService;
use App\Domain\Sales\InvoiceSequenceService;
use App\Enums\BatchSourceType;
use App\Enums\InvoiceSequenceType;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Wastage;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ProductionService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequenceService,
        private readonly StockService $stockService,
        private readonly JournalService $journalService,
    ) {}

    /**
     * Confirm a meat processing or bulk meat cutting batch.
     * - Deducts actual raw ingredients / bulk meat via FEFO.
     * - Allocates total input cost across actual usable outputs.
     * - Records production/cutting loss in `wastages` with `is_embedded_in_production_cost = true`
     *   and NO separate waste expense journal entry so loss is NEVER double-counted in P&L.
     *
     * @param  array{
     *     branch_id: int,
     *     batch_type?: string, // processing, meat_cutting
     *     recipe_id?: int|null,
     *     production_date?: string|null,
     *     waste_weight?: string|int|float|null,
     *     responsible_user_id?: int|null,
     *     notes?: string|null,
     *     inputs: array<int, array{product_id: int, base_quantity: string|int|float}>,
     *     outputs: array<int, array{product_id: int, base_quantity: string|int|float, output_type?: string, expiry_date?: string|null}>,
     * }  $payload
     */
    public function confirmBatch(array $payload): ProductionBatch
    {
        if (empty($payload['inputs']) || empty($payload['outputs'])) {
            throw new \InvalidArgumentException('Production batch requires at least one input and one output.');
        }

        return DB::transaction(function () use ($payload): ProductionBatch {
            $branchId = (int) $payload['branch_id'];
            $userId = $payload['responsible_user_id'] ?? auth()->id();
            $batchType = $payload['batch_type'] ?? 'processing';
            $productionDate = ! empty($payload['production_date'])
                ? Carbon::parse($payload['production_date'])->toDateString()
                : now()->toDateString();

            $batchNumber = $this->sequenceService->nextNumber($branchId, InvoiceSequenceType::ProductionBatch);
            $isCutting = $batchType === 'meat_cutting';

            $totalInputWeight = '0.000';
            foreach ($payload['inputs'] as $input) {
                $totalInputWeight = bcadd($totalInputWeight, number_format((float) $input['base_quantity'], 3, '.', ''), 3);
            }

            $totalOutputWeight = '0.000';
            foreach ($payload['outputs'] as $output) {
                $totalOutputWeight = bcadd($totalOutputWeight, number_format((float) $output['base_quantity'], 3, '.', ''), 3);
            }

            if (bccomp($totalOutputWeight, '0', 3) <= 0) {
                throw new \InvalidArgumentException('Total output weight must be greater than zero.');
            }

            $wasteWeight = isset($payload['waste_weight'])
                ? number_format((float) $payload['waste_weight'], 3, '.', '')
                : max('0.000', bcsub($totalInputWeight, $totalOutputWeight, 3));

            if ($isCutting) {
                $reconciled = bcadd($totalOutputWeight, $wasteWeight, 3);
                if (bccomp($reconciled, $totalInputWeight, 3) !== 0) {
                    throw new \InvalidArgumentException(
                        "Cutting outputs ({$totalOutputWeight}) + waste ({$wasteWeight}) must reconcile with input weight ({$totalInputWeight})."
                    );
                }
            }

            $yieldPercent = bccomp($totalInputWeight, '0', 3) > 0
                ? bcmul(bcdiv($totalOutputWeight, $totalInputWeight, 6), '100', 2)
                : '0.00';

            $batch = ProductionBatch::query()->create([
                'branch_id' => $branchId,
                'batch_number' => $batchNumber,
                'batch_type' => $batchType,
                'recipe_id' => $payload['recipe_id'] ?? null,
                'production_date' => $productionDate,
                'total_input_weight' => $totalInputWeight,
                'total_output_weight' => $totalOutputWeight,
                'waste_weight' => $wasteWeight,
                'yield_percentage' => $yieldPercent,
                'total_input_cost' => 0,
                'cost_allocation_method' => 'by_weight',
                'status' => 'confirmed',
                'responsible_user_id' => $userId,
                'notes' => $payload['notes'] ?? null,
            ]);

            $totalInputCost = 0;
            $primaryInputProductId = null;

            foreach ($payload['inputs'] as $input) {
                $product = Product::query()->findOrFail($input['product_id']);
                $primaryInputProductId ??= $product->id;
                $qty = number_format((float) $input['base_quantity'], 3, '.', '');

                $deduction = $this->stockService->deductStockFefo(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: $qty,
                    movementType: $isCutting ? StockMovementType::CuttingInput : StockMovementType::ProductionInput,
                    referenceType: ProductionBatch::class,
                    referenceId: $batch->id,
                    notes: "Production {$batchNumber}",
                    userId: $userId,
                );

                $totalInputCost += $deduction['total_cogs'];

                $batch->inputs()->create([
                    'product_id' => $product->id,
                    'inventory_batch_id' => $deduction['deductions'][0]['batch_id'] ?? null,
                    'base_quantity' => $qty,
                    'unit_cost' => $deduction['unit_cost_snapshot'],
                    'total_cost' => $deduction['total_cogs'],
                ]);
            }

            // Allocate total input cost across actual usable outputs by weight (exact integer sum reconciliation)
            $allocatedSoFar = 0;
            $outputCount = count($payload['outputs']);

            foreach (array_values($payload['outputs']) as $index => $output) {
                $product = Product::query()->findOrFail($output['product_id']);
                $qty = number_format((float) $output['base_quantity'], 3, '.', '');

                if ($index === $outputCount - 1) {
                    $allocatedCost = max(0, $totalInputCost - $allocatedSoFar);
                } else {
                    $share = bcdiv($qty, $totalOutputWeight, 6);
                    $allocatedCost = Money::multiplyToIqd($share, $totalInputCost);
                    $allocatedSoFar += $allocatedCost;
                }

                $allocatedUnitCost = Money::divideUnitCost($allocatedCost, $qty);

                $createdBatch = $this->stockService->receiveStock(
                    branchId: $branchId,
                    product: $product,
                    baseQuantity: $qty,
                    baseUnitCost: $allocatedUnitCost,
                    movementType: $isCutting ? StockMovementType::CuttingOutput : StockMovementType::ProductionOutput,
                    sourceType: $isCutting ? BatchSourceType::Cutting : BatchSourceType::Production,
                    sourceId: $batch->id,
                    batchNumber: "{$batchNumber}-".($index + 1),
                    receivedDate: $productionDate,
                    expiryDate: $output['expiry_date'] ?? null,
                    referenceType: ProductionBatch::class,
                    referenceId: $batch->id,
                    notes: "Production output {$batchNumber}",
                    userId: $userId,
                );

                $batch->outputs()->create([
                    'product_id' => $product->id,
                    'output_type' => $output['output_type'] ?? ($isCutting ? 'cut' : 'finished_product'),
                    'base_quantity' => $qty,
                    'allocated_unit_cost' => $allocatedUnitCost,
                    'allocated_total_cost' => $allocatedCost,
                    'expiry_date' => $output['expiry_date'] ?? null,
                    'created_inventory_batch_id' => $createdBatch->id,
                ]);
            }

            // Record normal production/cutting loss as embedded in production cost (NO separate P&L waste expense)
            if (bccomp($wasteWeight, '0', 3) > 0 && $primaryInputProductId) {
                $avgInputCost = Money::divideUnitCost($totalInputCost, $totalInputWeight);
                Wastage::query()->create([
                    'branch_id' => $branchId,
                    'product_id' => $primaryInputProductId,
                    'production_batch_id' => $batch->id,
                    'quantity' => $wasteWeight,
                    'unit_cost' => $avgInputCost,
                    'total_cost' => Money::multiplyToIqd($wasteWeight, $avgInputCost),
                    'reason' => $isCutting ? 'cutting_loss' : 'weight_loss',
                    'is_embedded_in_production_cost' => true,
                    'responsible_user_id' => $userId,
                    'wastage_date' => $productionDate,
                    'notes' => "Embedded normal loss in {$batchNumber}",
                ]);
            }

            // Balanced inventory reclassification journal (Dr 1200 Finished Inventory, Cr 1200 Raw Inventory)
            $journalEntry = $totalInputCost > 0
                ? $this->journalService->post(
                    branchId: $branchId,
                    entryDate: $productionDate,
                    description: "Production Batch {$batchNumber}",
                    lines: [
                        ['account_code' => '1200', 'debit' => $totalInputCost, 'memo' => "Finished output {$batchNumber}"],
                        ['account_code' => '1200', 'credit' => $totalInputCost, 'memo' => "Raw input consumed {$batchNumber}"],
                    ],
                    referenceType: ProductionBatch::class,
                    referenceId: $batch->id,
                    createdBy: $userId,
                )
                : null;

            $batch->forceFill([
                'total_input_cost' => $totalInputCost,
                'journal_entry_id' => $journalEntry?->id,
            ])->save();

            return $batch->load('inputs', 'outputs', 'journalEntry.lines');
        });
    }

    /**
     * Record standalone inventory waste (spoiled, expired, damaged, discrepancy).
     * Deducts stock and posts Dr 5100 Waste Loss / Cr 1200 Inventory Asset.
     */
    public function recordStandaloneWastage(
        int $branchId,
        int $productId,
        string|int|float $quantity,
        string $reason,
        ?string $notes = null,
        ?int $userId = null,
    ): Wastage {
        return DB::transaction(function () use ($branchId, $productId, $quantity, $reason, $notes, $userId): Wastage {
            $actorId = $userId ?? auth()->id();
            $product = Product::query()->findOrFail($productId);
            $qty = number_format((float) $quantity, 3, '.', '');

            $deduction = $this->stockService->deductStockFefo(
                branchId: $branchId,
                product: $product,
                baseQuantity: $qty,
                movementType: StockMovementType::Waste,
                notes: "Waste ({$reason}): {$notes}",
                userId: $actorId,
            );

            $costIqd = $deduction['total_cogs'];

            $wastage = Wastage::query()->create([
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'inventory_batch_id' => $deduction['deductions'][0]['batch_id'] ?? null,
                'quantity' => $qty,
                'unit_cost' => $deduction['unit_cost_snapshot'],
                'total_cost' => $costIqd,
                'reason' => $reason,
                'is_embedded_in_production_cost' => false,
                'responsible_user_id' => $actorId,
                'wastage_date' => now()->toDateString(),
                'notes' => $notes,
            ]);

            if ($costIqd > 0) {
                $journalEntry = $this->journalService->post(
                    branchId: $branchId,
                    entryDate: now()->toDateString(),
                    description: "Inventory Wastage ({$reason}) - {$product->sku}",
                    lines: [
                        ['account_code' => '5100', 'debit' => $costIqd, 'memo' => "Waste loss ({$reason})"],
                        ['account_code' => '1200', 'credit' => $costIqd, 'memo' => "Inventory written off ({$product->sku})"],
                    ],
                    referenceType: Wastage::class,
                    referenceId: $wastage->id,
                    createdBy: $actorId,
                );

                $wastage->forceFill(['journal_entry_id' => $journalEntry->id])->save();
            }

            return $wastage->load('journalEntry.lines');
        });
    }
}
