<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $lambCatId = DB::table('categories')->where('slug', 'lamb')->value('id');
        $lambPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-LAMB')->value('id');
        $kgUnitId = DB::table('units')->where('code', 'kg')->value('id');

        if (! $lambCatId || ! $kgUnitId) {
            return;
        }

        $existing = DB::table('products')
            ->where('sku', 'LAMB-FAT-01')
            ->orWhere('name_ckb', 'دونگ')
            ->orWhere('name_ckb', 'دونگی بەرخ')
            ->first();

        if ($existing) {
            DB::table('products')
                ->where('id', $existing->id)
                ->update([
                    'meat_stock_pool_id' => $lambPoolId,
                    'inventory_mode' => 'shared_pool',
                    'image_path' => $existing->image_path ?: 'products/lamb-tail-fat.jpg',
                    'is_active' => true,
                    'show_in_pos_quick' => true,
                    'deleted_at' => null,
                ]);

            return;
        }

        $productId = DB::table('products')->insertGetId([
            'sku' => 'LAMB-FAT-01',
            'primary_barcode' => '2000126',
            'name_ckb' => 'دونگی بەرخ',
            'name_en' => 'Lamb Tail Fat',
            'name_ar' => 'لية غنم',
            'category_id' => $lambCatId,
            'meat_stock_pool_id' => $lambPoolId,
            'inventory_mode' => 'shared_pool',
            'product_type' => 'weight_based',
            'base_unit_id' => $kgUnitId,
            'default_purchase_unit_id' => $kgUnitId,
            'default_selling_unit_id' => $kgUnitId,
            'retail_price' => 12000,
            'wholesale_price' => 10500,
            'min_selling_price' => 9000,
            'min_stock_level' => 10,
            'track_inventory' => true,
            'track_expiry' => true,
            'track_batches' => true,
            'show_in_pos_quick' => true,
            'image_path' => 'products/lamb-tail-fat.jpg',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('product_barcodes')->insertOrIgnore([
            'product_id' => $productId,
            'barcode' => '2000126',
            'unit_id' => $kgUnitId,
            'is_scale_code' => true,
            'scale_plu_code' => '00126',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Non-destructive product addition
    }
};
