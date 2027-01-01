<?php

use App\Enums\ProductType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $pcsUnitId = DB::table('units')->where('code', 'pcs')->value('id');
        if (! $pcsUnitId) {
            return;
        }

        $serupeCategoryId = DB::table('categories')->where('slug', 'serupe')->value('id');
        if (! $serupeCategoryId) {
            $serupeCategoryId = DB::table('categories')->insertGetId([
                'name_ckb' => 'سەروپێ',
                'name_en' => 'Head & Trotters (Serupe)',
                'name_ar' => 'باجة وكوارع',
                'slug' => 'serupe',
                'sort_order' => 4,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $productIds = DB::table('products')
            ->whereIn('sku', ['LAMB-SERUPE-01', 'VEAL-SERUPE-01'])
            ->orWhere('name_ckb', 'like', '%سەروپێ%')
            ->pluck('id');

        if ($productIds->isEmpty()) {
            return;
        }

        // Move into سەروپێ category and set unit to pieces (pcs) without modifying barcodes, names, pools, or stocks
        DB::table('products')
            ->whereIn('id', $productIds)
            ->update([
                'category_id' => $serupeCategoryId,
                'product_type' => ProductType::PieceBased->value,
                'base_unit_id' => $pcsUnitId,
                'default_purchase_unit_id' => $pcsUnitId,
                'default_selling_unit_id' => $pcsUnitId,
                'updated_at' => now(),
            ]);

        DB::table('product_barcodes')
            ->whereIn('product_id', $productIds)
            ->update([
                'unit_id' => $pcsUnitId,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive category and unit update
    }
};
