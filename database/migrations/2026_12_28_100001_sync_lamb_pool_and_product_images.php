<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        // Copy committed product photos into storage/app/public/products so Filament FileUpload finds them
        $sourceDir = public_path('images/products');
        $targetDir = storage_path('app/public/products');
        if (File::isDirectory($sourceDir)) {
            File::ensureDirectoryExists($targetDir);
            foreach (File::files($sourceDir) as $file) {
                File::copy($file->getPathname(), $targetDir.DIRECTORY_SEPARATOR.$file->getFilename());
            }
        }

        $lambPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-LAMB')->value('id');
        $vealPoolId = DB::table('meat_stock_pools')->where('code', 'POOL-VEAL')->value('id');

        $lambSkus = [
            'LAMB-WHOLE-01' => 'products/whole-lamb.jpg',
            'LAMB-LEG-01' => 'products/lamb-leg-shank.jpg',
            'LAMB-BACK-01' => 'products/lamb-chops-ribs.jpg',
            'LAMB-CHOP-01' => 'products/lamb-chops-ribs.jpg',
            'LAMB-NECK-01' => 'products/lamb-neck-boneless.jpg',
            'LAMB-SHANK-01' => 'products/lamb-leg-shank.jpg',
            'LAMB-OFFAL-01' => 'products/liver-offal.jpg',
            'LAMB-LIVER-01' => 'products/liver-offal.jpg',
            'LAMB-SOFT-01' => 'products/lamb-neck-boneless.jpg',
            'KEBAB-LAMB-01' => 'products/kebab.jpg',
            'LAMB-RIBS-01' => 'products/lamb-chops-ribs.jpg',
            'LAMB-SERUPE-01' => 'products/serupe.jpg',
            'LAMB-SPLEEN-01' => 'products/liver-offal.jpg',
            'LAMB-HABLI-01' => 'products/lamb-neck-boneless.jpg',
        ];

        $vealSkus = [
            'VEAL-LIVER-01' => 'products/liver-offal.jpg',
            'VEAL-SOFT-01' => 'products/veal-boneless.jpg',
            'VEAL-BACK-01' => 'products/veal-boneless.jpg',
            'VEAL-LEG-01' => 'products/veal-leg.jpg',
            'VEAL-NECK-BONE-01' => 'products/veal-neck.jpg',
            'VEAL-NECK-BONELESS-01' => 'products/veal-neck.jpg',
            'VEAL-SPLEEN-01' => 'products/liver-offal.jpg',
            'KEBAB-VEAL-01' => 'products/kebab.jpg',
            'VEAL-SERUPE-01' => 'products/serupe.jpg',
            'VEAL-RIBS-BONE-01' => 'products/veal-ribs.jpg',
            'VEAL-RIBS-BONELESS-01' => 'products/veal-ribs.jpg',
            'STEAK-01' => 'products/steak.jpg',
            'VEAL-HABLI-01' => 'products/veal-boneless.jpg',
        ];

        if ($lambPoolId) {
            DB::table('products')
                ->whereIn('sku', array_keys($lambSkus))
                ->update([
                    'meat_stock_pool_id' => $lambPoolId,
                    'inventory_mode' => 'shared_pool',
                ]);

            // Also ensure any user-added product inside the Lamb category links to POOL-LAMB if unassigned
            $lambCatId = DB::table('categories')->where('slug', 'lamb')->value('id');
            if ($lambCatId) {
                DB::table('products')
                    ->where('category_id', $lambCatId)
                    ->whereNull('meat_stock_pool_id')
                    ->update([
                        'meat_stock_pool_id' => $lambPoolId,
                        'inventory_mode' => 'shared_pool',
                    ]);
            }
        }

        if ($vealPoolId) {
            DB::table('products')
                ->whereIn('sku', array_keys($vealSkus))
                ->update([
                    'meat_stock_pool_id' => $vealPoolId,
                    'inventory_mode' => 'shared_pool',
                ]);
        }

        // Normalize image paths and restore any wiped photos without touching user prices
        foreach (array_merge($lambSkus, $vealSkus) as $sku => $defaultImg) {
            $product = DB::table('products')->where('sku', $sku)->first();
            if (! $product) {
                continue;
            }

            if (empty($product->image_path)) {
                DB::table('products')->where('id', $product->id)->update(['image_path' => $defaultImg]);
            } elseif (str_starts_with((string) $product->image_path, 'images/products/')) {
                $normalized = substr((string) $product->image_path, strlen('images/'));
                DB::table('products')->where('id', $product->id)->update(['image_path' => $normalized]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive data alignment migration
    }
};
