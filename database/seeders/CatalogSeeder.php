<?php

namespace Database\Seeders;

use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Enums\SupplierStatus;
use App\Models\Category;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnitConversion;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['kg', 'کیلۆگرام', 'Kilogram', 'كيلوغرام', 'کگم', 'kg', true, true],
            ['g', 'گرام', 'Gram', 'غرام', 'گم', 'g', true, false],
            ['pcs', 'دانە', 'Piece', 'قطعة', 'دانە', 'pcs', false, false],
            ['pkg', 'پاکەت', 'Package', 'عبوة', 'پاکەت', 'pkg', false, false],
            ['ctn', 'کارتۆن', 'Carton', 'كرتون', 'کارتۆن', 'ctn', false, false],
        ];

        $unitMap = [];
        foreach ($units as [$code, $ckb, $en, $ar, $symCkb, $symEn, $isWeight, $allowDec]) {
            $unitMap[$code] = Unit::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'symbol_ckb' => $symCkb,
                    'symbol_en' => $symEn,
                    'is_weight' => $isWeight,
                    'allow_decimal' => $allowDec,
                ],
            );
        }

        $categories = [
            ['beef', 'گۆشتی گوێرەکە / گۆلک', 'Beef & Veal', 'لحم بقري وعجل', 1],
            ['lamb', 'گۆشتی بەرخ', 'Lamb', 'لحم غنم', 2],
            ['kebab', 'کەباب', 'Kebab', 'كباب', 3],
            ['serupe', 'سەروپێ', 'Head & Trotters (Serupe)', 'باجة وكوارع', 4],
            ['chicken', 'مریشک', 'Chicken', 'دجاج', 5],
            ['minced-meat', 'قیمە', 'Minced Meat', 'لحم مفروم', 5],
            ['sausages', 'سۆسج', 'Sausages', 'نقانق', 6],
            ['burgers', 'بەرگەر', 'Burgers', 'برغر', 7],
            ['frozen-food', 'بەرهەمی بەستوو', 'Frozen Food', 'أطعمة مجمدة', 8],
            ['packaged-meat', 'گۆشتی پاکەتکراو', 'Packaged Meat', 'لحوم معبأة', 9],
            ['spices', 'بەهارات', 'Spices', 'بهارات', 10],
            ['sauces', 'سۆس', 'Sauces', 'صلصات', 11],
            ['bbq-accessories', 'کەلوپەلی برژاندن', 'BBQ Accessories', 'مستلزمات الشواء', 12],
        ];

        $catMap = [];
        foreach ($categories as [$slug, $ckb, $en, $ar, $order]) {
            $catMap[$slug] = Category::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'sort_order' => $order,
                    'is_active' => true,
                ],
            );
        }

        $pools = [
            ['POOL-LAMB', 'گۆشتی بەرخ', 'Lamb Stock Pool', 'مخزون لحم الغنم', 20],
            ['POOL-SHEEP', 'گۆشتی مەڕ', 'Sheep Stock Pool', 'مخزون لحم الضأن', 20],
            ['POOL-VEAL', 'گۆشتی گۆلک', 'Veal Stock Pool', 'مخزون لحم العجل', 25],
            ['POOL-BEEF', 'گۆشتی مانگا', 'Beef Stock Pool', 'مخزون اللحم البقري', 25],
            ['POOL-CHICKEN', 'گۆشتی مریشک', 'Chicken Stock Pool', 'مخزون الدجاج', 30],
        ];

        $poolMap = [];
        foreach ($pools as [$code, $ckb, $en, $ar, $minLevel]) {
            $poolMap[$code] = MeatStockPool::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'unit_id' => $unitMap['kg']->id,
                    'min_stock_level' => $minLevel,
                    'is_active' => true,
                ],
            );
        }

        // Ensure seeded butcher images are available on the Laravel public storage disk (for Filament FileUpload)
        $sourceImgDir = public_path('images/products');
        $targetImgDir = storage_path('app/public/products');
        if (File::isDirectory($sourceImgDir)) {
            File::ensureDirectoryExists($targetImgDir);
            foreach (File::files($sourceImgDir) as $file) {
                File::copy($file->getPathname(), $targetImgDir.DIRECTORY_SEPARATOR.$file->getFilename());
            }
        }

        // Exact 27 requested MERON Butcher Shop products (all lamb cuts/items linked to POOL-LAMB)
        $butcherCatalog = [
            ['LAMB-WHOLE-01', '2000101', 'بەرخ کامل', 'Whole Lamb', 'خروف كامل', 'lamb', 'POOL-LAMB', true, 18500, 17500, 16500, 'products/whole-lamb.jpg'],
            ['LAMB-LEG-01', '2000004', 'ڕانی بەرخی', 'Lamb Leg', 'فخذ غنم', 'lamb', 'POOL-LAMB', true, 24000, 22000, 20500, 'products/lamb-leg-shank.jpg'],
            ['LAMB-BACK-01', '2000102', 'پشتی بەرخی', 'Lamb Back Loin', 'ظهر غنم', 'lamb', 'POOL-LAMB', true, 24000, 22000, 20500, 'products/lamb-chops-ribs.jpg'],
            ['LAMB-CHOP-01', '2000103', 'بەرزۆلە', 'Lamb Chops (Berzole)', 'ريش غنم (برزل)', 'lamb', 'POOL-LAMB', true, 25000, 23000, 21500, 'products/lamb-chops-ribs.jpg'],
            ['LAMB-NECK-01', '2000104', 'ملی بەرخی', 'Lamb Neck', 'رقبة غنم', 'lamb', 'POOL-LAMB', true, 20000, 18500, 17000, 'products/lamb-neck-boneless.jpg'],
            ['LAMB-SHANK-01', '2000105', 'قۆزی بەرخ', 'Lamb Shank (Qozi)', 'موزة غنم (قوزي)', 'lamb', 'POOL-LAMB', true, 23500, 21500, 20000, 'products/lamb-leg-shank.jpg'],
            ['LAMB-OFFAL-01', '2000106', 'جەرگوناوی بەرخ', 'Lamb Liver & Pluck', 'معلاق غنم كامل', 'lamb', 'POOL-LAMB', true, 16000, 14500, 13000, 'products/liver-offal.jpg'],
            ['LAMB-LIVER-01', '2000107', 'جەرگی بەرخی', 'Lamb Liver', 'كبدة غنم', 'lamb', 'POOL-LAMB', true, 20000, 18500, 17000, 'products/liver-offal.jpg'],
            ['VEAL-LIVER-01', '2000108', 'جەرگی گۆلکی', 'Veal Liver', 'كبدة عجل', 'beef', 'POOL-VEAL', true, 18000, 16500, 15000, 'products/liver-offal.jpg'],
            ['LAMB-SOFT-01', '2000109', 'نەرمکی بەرخ', 'Boneless Lamb', 'لحم غنم صافي بدون عظم', 'lamb', 'POOL-LAMB', true, 27000, 25000, 23500, 'products/lamb-neck-boneless.jpg'],
            ['KEBAB-LAMB-01', '2000110', 'کەبابی بەرخ', 'Lamb Kebab', 'كباب غنم', 'kebab', 'POOL-LAMB', true, 22000, 20000, 18500, 'products/kebab.jpg'],
            ['LAMB-RIBS-01', '2000005', 'پەراسوی بەرخ', 'Lamb Ribs', 'أضلاع غنم', 'lamb', 'POOL-LAMB', true, 21000, 19500, 18000, 'products/lamb-chops-ribs.jpg'],
            ['LAMB-SERUPE-01', '2000111', 'سەروپێ بەرخ', 'Lamb Head & Trotters', 'باجة / كوارع غنم', 'serupe', 'POOL-LAMB', true, 15000, 13500, 12000, 'products/serupe.jpg'],
            ['VEAL-SOFT-01', '2000112', 'نەرمکی گۆلک', 'Boneless Veal', 'لحم عجل صافي بدون عظم', 'beef', 'POOL-VEAL', true, 22000, 20000, 18500, 'products/veal-boneless.jpg'],
            ['VEAL-BACK-01', '2000113', 'پشتی گۆلکی', 'Veal Back Loin', 'ظهر عجل', 'beef', 'POOL-VEAL', true, 20500, 19000, 17500, 'products/veal-boneless.jpg'],
            ['VEAL-LEG-01', '2000114', 'ڕانی گۆلکی', 'Veal Leg', 'فخذ عجل', 'beef', 'POOL-VEAL', true, 20000, 18500, 17000, 'products/veal-leg.jpg'],
            ['VEAL-NECK-BONE-01', '2000115', 'ملی گۆلکی(بە ئێسک)', 'Veal Neck (Bone-in)', 'رقبة عجل بالعظم', 'beef', 'POOL-VEAL', true, 16500, 15000, 14000, 'products/veal-neck.jpg'],
            ['VEAL-NECK-BONELESS-01', '2000116', 'ملی گۆلکی(بێ ئێسک)', 'Veal Neck (Boneless)', 'رقبة عجل بدون عظم', 'beef', 'POOL-VEAL', true, 19500, 18000, 16500, 'products/veal-neck.jpg'],
            ['LAMB-SPLEEN-01', '2000117', 'سیپەلاک بەرخ', 'Lamb Spleen', 'طحال غنم', 'lamb', 'POOL-LAMB', true, 14000, 12500, 11000, 'products/liver-offal.jpg'],
            ['VEAL-SPLEEN-01', '2000118', 'سیپەلاک گۆلک', 'Veal Spleen', 'طحال عجل', 'beef', 'POOL-VEAL', true, 13000, 11500, 10000, 'products/liver-offal.jpg'],
            ['KEBAB-VEAL-01', '2000119', 'کەبابی گۆلک', 'Veal Kebab', 'كباب عجل', 'kebab', 'POOL-VEAL', true, 18500, 17000, 15500, 'products/kebab.jpg'],
            ['VEAL-SERUPE-01', '2000120', 'سەروپێی گۆلک', 'Veal Head & Trotters', 'باجة / كوارع عجل', 'serupe', 'POOL-VEAL', true, 14000, 12500, 11000, 'products/serupe.jpg'],
            ['VEAL-RIBS-BONE-01', '2000121', 'پەراسوی گۆلک بە ئێسک', 'Veal Ribs (Bone-in)', 'أضلاع عجل بالعظم', 'beef', 'POOL-VEAL', true, 17000, 15500, 14500, 'products/veal-ribs.jpg'],
            ['VEAL-RIBS-BONELESS-01', '2000122', 'پەراسوی گۆلک بێ ئێسک', 'Veal Ribs (Boneless)', 'أضلاع عجل بدون عظم', 'beef', 'POOL-VEAL', true, 21000, 19500, 18000, 'products/veal-ribs.jpg'],
            ['STEAK-01', '2000123', 'ستەیک', 'Beef Steak', 'ستيك لحم', 'beef', 'POOL-VEAL', true, 26000, 24000, 22000, 'products/steak.jpg'],
            ['LAMB-HABLI-01', '2000124', 'حەبلی بەرخ', 'Lamb Tenderloin (Habli)', 'فلتو غنم (حبلي)', 'lamb', 'POOL-LAMB', true, 28000, 26000, 24000, 'products/lamb-neck-boneless.jpg'],
            ['VEAL-HABLI-01', '2000125', 'حەبلی گۆلک', 'Veal Tenderloin (Habli)', 'فلتو عجل (حبلي)', 'beef', 'POOL-VEAL', true, 26000, 24000, 22000, 'products/veal-boneless.jpg'],
            ['LAMB-FAT-01', '2000126', 'دونگی بەرخ', 'Lamb Tail Fat', 'لية غنم', 'lamb', 'POOL-LAMB', true, 12000, 10500, 9000, 'products/lamb-tail-fat.jpg'],
            ['LAMB-HAND-01', '2000127', 'دەستی بەرخ', 'Lamb Shoulder', 'كتف غنم', 'lamb', 'POOL-LAMB', true, 22000, 20000, 18500, 'products/lamb-shoulder.jpg'],
            ['LAMB-BACK-SOFT-01', '2000128', 'نەرمکی پشتی بەرخ', 'Lamb Back Fillet', 'فيليه ظهر غنم', 'lamb', 'POOL-LAMB', true, 26000, 24000, 22000, 'products/lamb-loin-fillet.jpg'],
            ['VEAL-BACK-BONELESS-01', '2000129', 'پشتی گۆلک بێ ئێسک', 'Veal Back Loin (Boneless)', 'ظهر عجل بدون عظم', 'beef', 'POOL-VEAL', true, 22500, 21000, 19500, 'products/veal-boneless.jpg'],
            ['VEAL-OFFAL-01', '2000130', 'جەرگوناوی گۆلک', 'Veal Liver & Pluck', 'معلاق عجل كامل', 'beef', 'POOL-VEAL', true, 15000, 13500, 12000, 'products/liver-offal.jpg'],
            ['LAMB-BLACK-OFFAL-01', '2000131', 'فاتەرەشەی بەرخ', 'Lamb Black Offal', 'كرش وطحال غنم', 'lamb', 'POOL-LAMB', true, 14000, 12500, 11000, 'products/liver-offal.jpg'],
            ['LAMB-TESTICLES-01', '2000134', 'گونی بەرخ', 'Lamb Testicles', 'خصي غنم', 'lamb', 'POOL-LAMB', true, 18000, 16500, 15000, 'products/lamb-testicles.jpg'],
            ['VEAL-SHANK-01', '2000133', 'لولەقی گۆلک', 'Veal Marrow Shank', 'موزة عجل بالعظم / نخاع', 'beef', 'POOL-VEAL', true, 16500, 15000, 13500, 'products/veal-shank-marrow.jpg'],
            ['LAMB-BONE-01', '000132', 'ئێسکی بەرخ', 'Lamb Bone', 'عظم غنم', 'lamb', 'POOL-LAMB', true, 8000, 7000, 6000, 'products/lamb-bone.jpg'],
        ];

        $keptSkus = [];
        $pieceBaseSkus = ['LAMB-SERUPE-01', 'VEAL-SERUPE-01'];
        $piecePerHalfKgSkus = ['LAMB-SPLEEN-01', 'VEAL-SPLEEN-01', 'VEAL-SHANK-01'];

        foreach ($butcherCatalog as [$sku, $barcode, $ckb, $en, $ar, $catKey, $poolKey, $isShared, $retail, $wholesale, $min, $img]) {
            $keptSkus[] = $sku;
            $isPieceBase = in_array($sku, $pieceBaseSkus, true);
            $sellsByPiece = in_array($sku, $piecePerHalfKgSkus, true);

            // Preserve user edits to product names, prices, barcodes, and units across redeploys
            $product = Product::query()->withTrashed()->firstOrCreate(
                ['sku' => $sku],
                [
                    'primary_barcode' => $barcode,
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'category_id' => $catMap[$catKey]->id,
                    'meat_stock_pool_id' => $poolKey ? $poolMap[$poolKey]->id : null,
                    'inventory_mode' => $isShared ? InventoryMode::SharedPool->value : InventoryMode::Individual->value,
                    'product_type' => $isPieceBase ? ProductType::PieceBased->value : ProductType::WeightBased->value,
                    'base_unit_id' => $isPieceBase ? $unitMap['pcs']->id : $unitMap['kg']->id,
                    'default_purchase_unit_id' => $isPieceBase ? $unitMap['pcs']->id : $unitMap['kg']->id,
                    'default_selling_unit_id' => ($isPieceBase || $sellsByPiece) ? $unitMap['pcs']->id : $unitMap['kg']->id,
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'min_selling_price' => $min,
                    'min_stock_level' => 10,
                    'image_path' => $img,
                    'show_in_pos_quick' => true,
                    'is_active' => true,
                    'deleted_at' => null,
                ],
            );

            if ($sellsByPiece) {
                ProductUnitConversion::query()->firstOrCreate(
                    [
                        'product_id' => $product->id,
                        'from_unit_id' => $unitMap['pcs']->id,
                    ],
                    [
                        'to_base_factor' => '0.5000',
                        'is_purchase_allowed' => false,
                        'is_sale_allowed' => true,
                    ],
                );
            }

            $plu = strlen($barcode) >= 6 && str_starts_with($barcode, '20')
                ? substr($barcode, 2, 5)
                : str_pad(ltrim($barcode, '0') ?: '0', 5, '0', STR_PAD_LEFT);

            ProductBarcode::query()->firstOrCreate(
                ['barcode' => $barcode],
                [
                    'product_id' => $product->id,
                    'unit_id' => ($isPieceBase || $sellsByPiece) ? $unitMap['pcs']->id : $unitMap['kg']->id,
                    'is_scale_code' => true,
                    'scale_plu_code' => $plu,
                ],
            );

            if ($sku === 'LAMB-BONE-01') {
                ProductBarcode::query()->firstOrCreate(
                    ['barcode' => '2000132'],
                    [
                        'product_id' => $product->id,
                        'unit_id' => $unitMap['kg']->id,
                        'is_scale_code' => true,
                        'scale_plu_code' => '00132',
                    ],
                );
            }
        }

        // Remove or deactivate ONLY the 6 legacy demo products (never delete user-created products)
        Product::query()
            ->whereIn('sku', ['BEEF-FRESH-01', 'LAMB-FRESH-01', 'LAMB-SHLD-01', 'VEAL-FRESH-01', 'CHKN-FRESH-01', 'FRZ-BRG-01'])
            ->get()
            ->each(static function (Product $extra): void {
                $hasReferences = DB::table('sale_items')->where('product_id', $extra->id)->exists()
                    || DB::table('purchase_items')->where('product_id', $extra->id)->exists()
                    || DB::table('stock_movements')->where('product_id', $extra->id)->exists();

                if ($hasReferences) {
                    $extra->forceFill([
                        'is_active' => false,
                        'show_in_pos_quick' => false,
                    ])->save();
                } else {
                    ProductBarcode::query()->where('product_id', $extra->id)->delete();
                    $extra->forceDelete();
                }
            });

        Supplier::query()->firstOrCreate(
            ['code' => 'SUP-EBL-001'],
            [
                'name' => 'Erbil Livestock & Meat Wholesale',
                'contact_person' => 'Haji Aram',
                'phone' => '+964 750 111 2233',
                'address' => 'Erbil Slaughterhouse Road',
                'credit_terms_days' => 14,
                'status' => SupplierStatus::Active->value,
            ],
        );
    }
}
