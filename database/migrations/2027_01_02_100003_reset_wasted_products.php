<?php

use App\Domain\Inventory\StockService;
use App\Enums\BatchSourceType;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\SaleReturn;
use App\Models\Wastage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $stockService = app(StockService::class);

        // Restore any returned items that were mistakenly logged as non_resellable_return waste back to stock
        $returnWastages = Wastage::query()
            ->where('reason', 'non_resellable_return')
            ->get();

        foreach ($returnWastages as $wastage) {
            $product = Product::query()->find($wastage->product_id);
            if ($product && (float) $wastage->quantity > 0) {
                $stockService->receiveStock(
                    branchId: (int) $wastage->branch_id,
                    product: $product,
                    baseQuantity: number_format((float) $wastage->quantity, 3, '.', ''),
                    baseUnitCost: number_format((float) $wastage->unit_cost, 4, '.', ''),
                    movementType: StockMovementType::SalesReturn,
                    sourceType: BatchSourceType::SalesReturn,
                    sourceId: null,
                    batchNumber: 'SR-RESTORED-'.$wastage->id,
                    referenceType: SaleReturn::class,
                    referenceId: null,
                    notes: 'Restored mistakenly wasted return back to stock',
                    userId: $wastage->responsible_user_id,
                );
            }
        }

        DB::table('sale_return_items')
            ->where('is_resellable', false)
            ->update(['is_resellable' => true, 'updated_at' => now()]);

        DB::table('wastages')->delete();
        DB::table('stock_movements')
            ->where('movement_type', StockMovementType::Waste->value)
            ->delete();
    }

    public function down(): void
    {
        // Non-destructive waste reset
    }
};
