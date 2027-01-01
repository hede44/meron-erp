<?php

use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Models\Product;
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
        $beefCatId = DB::table('categories')->where('slug', 'beef')->value('id');
        $lambPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-LAMB')->value('id');
        $vealPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-VEAL')->value('id');
        $kgUnitId = DB::table('units')->where('code', 'kg')->value('id');

        if (! $lambCatId || ! $beefCatId || ! $kgUnitId) {
            return;
        }

        $newItems = [
            ['LAMB-HAND-01', '2000127', 'دەستی بەرخ', [], 'Lamb Shoulder', 'كتف غنم', $lambCatId, $lambPoolId, 22000, 20000, 18500, 'products/lamb-shoulder.jpg'],
            ['LAMB-BACK-SOFT-01', '2000128', 'نەرمکی پشتی بەرخ', [], 'Lamb Back Fillet', 'فيليه ظهر غنم', $lambCatId, $lambPoolId, 26000, 24000, 22000, 'products/lamb-loin-fillet.jpg'],
            ['VEAL-BACK-BONELESS-01', '2000129', 'پشتی گۆلک بێ ئێسک', ['پشتی گۆلک بی ئیسک'], 'Veal Back Loin (Boneless)', 'ظهر عجل بدون عظم', $beefCatId, $vealPoolId, 22500, 21000, 19500, 'products/veal-boneless.jpg'],
            ['VEAL-OFFAL-01', '2000130', 'جەرگوناوی گۆلک', [], 'Veal Liver & Pluck', 'معلاق عجل كامل', $beefCatId, $vealPoolId, 15000, 13500, 12000, 'products/liver-offal.jpg'],
            ['LAMB-BLACK-OFFAL-01', '2000131', 'فاتەرەشەی بەرخ', [], 'Lamb Black Offal', 'كرش وطحال غنم', $lambCatId, $lambPoolId, 14000, 12500, 11000, 'products/liver-offal.jpg'],
            ['LAMB-TESTICLES-01', '2000132', 'گونی بەرخ', [], 'Lamb Testicles', 'خصي غنم', $lambCatId, $lambPoolId, 18000, 16500, 15000, 'products/lamb-testicles.jpg'],
            ['VEAL-SHANK-01', '2000133', 'لولەقی گۆلک', ['لولاقی گۆلک'], 'Veal Marrow Shank', 'موزة عجل بالعظم / نخاع', $beefCatId, $vealPoolId, 16500, 15000, 13500, 'products/veal-shank-marrow.jpg'],
        ];

        foreach ($newItems as [$sku, $barcode, $nameCkb, $aliases, $nameEn, $nameAr, $catId, $poolId, $retail, $wholesale, $min, $img]) {
            $matchNames = array_merge([$nameCkb], $aliases);
            $existing = DB::table('products')
                ->where('sku', $sku)
                ->orWhereIn('name_ckb', $matchNames)
                ->first();

            if ($existing) {
                DB::table('products')
                    ->where('id', $existing->id)
                    ->update([
                        'meat_stock_pool_id' => $poolId,
                        'inventory_mode' => InventoryMode::SharedPool->value,
                        'image_path' => $existing->image_path ?: $img,
                        'is_active' => true,
                        'show_in_pos_quick' => true,
                        'deleted_at' => null,
                    ]);

                continue;
            }

            $productId = DB::table('products')->insertGetId([
                'sku' => $sku,
                'primary_barcode' => $barcode,
                'name_ckb' => $nameCkb,
                'name_en' => $nameEn,
                'name_ar' => $nameAr,
                'category_id' => $catId,
                'meat_stock_pool_id' => $poolId,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $kgUnitId,
                'default_purchase_unit_id' => $kgUnitId,
                'default_selling_unit_id' => $kgUnitId,
                'retail_price' => $retail,
                'wholesale_price' => $wholesale,
                'min_selling_price' => $min,
                'min_stock_level' => 10,
                'track_inventory' => true,
                'track_expiry' => true,
                'track_batches' => true,
                'show_in_pos_quick' => true,
                'image_path' => $img,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('product_barcodes')->insertOrIgnore([
                'product_id' => $productId,
                'barcode' => $barcode,
                'unit_id' => $kgUnitId,
                'is_scale_code' => true,
                'scale_plu_code' => substr($barcode, 2, 5),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Link any previously user-created weight-based lamb/veal/chicken products that have no individual batches
        $unlinked = Product::query()
            ->whereIn('product_type', [ProductType::WeightBased->value, ProductType::RawMaterial->value])
            ->where('inventory_mode', InventoryMode::Individual->value)
            ->whereNull('meat_stock_pool_id')
            ->get();

        foreach ($unlinked as $product) {
            if (DB::table('inventory_batches')->where('product_id', $product->id)->exists()) {
                continue;
            }

            $defaultPoolId = Product::defaultPoolIdForCategory($product->category_id);
            if ($defaultPoolId) {
                $product->forceFill([
                    'inventory_mode' => InventoryMode::SharedPool->value,
                    'meat_stock_pool_id' => $defaultPoolId,
                ])->save();
            }
        }
    }

    public function down(): void
    {
        // Non-destructive product and pool synchronization
    }
};
