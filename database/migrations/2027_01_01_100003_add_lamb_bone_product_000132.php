<?php

use App\Enums\InventoryMode;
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

        $lambCatId = DB::table('categories')->where('slug', 'lamb')->value('id');
        $lambPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-LAMB')->value('id');
        $kgUnitId = DB::table('units')->where('code', 'kg')->value('id');

        if (! $lambCatId || ! $kgUnitId) {
            return;
        }

        // Move LAMB-TESTICLES-01 off 2000132/00132 if it still holds the old auto-assigned PLU
        $testicles = DB::table('products')->where('sku', 'LAMB-TESTICLES-01')->first();
        if ($testicles && $testicles->primary_barcode === '2000132') {
            DB::table('products')
                ->where('id', $testicles->id)
                ->update([
                    'primary_barcode' => '2000134',
                    'updated_at' => now(),
                ]);

            DB::table('product_barcodes')
                ->where('product_id', $testicles->id)
                ->where('barcode', '2000132')
                ->update([
                    'barcode' => '2000134',
                    'scale_plu_code' => '00134',
                    'updated_at' => now(),
                ]);
        }

        $existing = DB::table('products')
            ->where('sku', 'LAMB-BONE-01')
            ->orWhere('name_ckb', 'ئێسکی بەرخ')
            ->first();

        if ($existing) {
            $productId = $existing->id;
        } else {
            $productId = DB::table('products')->insertGetId([
                'sku' => 'LAMB-BONE-01',
                'primary_barcode' => '000132',
                'name_ckb' => 'ئێسکی بەرخ',
                'name_en' => 'Lamb Bone',
                'name_ar' => 'عظم غنم',
                'category_id' => $lambCatId,
                'meat_stock_pool_id' => $lambPoolId,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $kgUnitId,
                'default_purchase_unit_id' => $kgUnitId,
                'default_selling_unit_id' => $kgUnitId,
                'retail_price' => 8000,
                'wholesale_price' => 7000,
                'min_selling_price' => 6000,
                'min_stock_level' => 10,
                'track_inventory' => true,
                'track_expiry' => true,
                'track_batches' => true,
                'show_in_pos_quick' => true,
                'image_path' => 'products/lamb-bone.jpg',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['000132', '2000132'] as $code) {
            DB::table('product_barcodes')->insertOrIgnore([
                'product_id' => $productId,
                'barcode' => $code,
                'unit_id' => $kgUnitId,
                'is_scale_code' => true,
                'scale_plu_code' => '00132',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive product addition
    }
};
