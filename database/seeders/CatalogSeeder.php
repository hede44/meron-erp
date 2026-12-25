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
            ['beef', 'گۆشتی گوێرەکە', 'Beef', 'لحم بقري', 1],
            ['lamb', 'گۆشتی بەرخ', 'Lamb', 'لحم غنم', 2],
            ['chicken', 'مریشک', 'Chicken', 'دجاج', 3],
            ['minced-meat', 'قیمە', 'Minced Meat', 'لحم مفروم', 4],
            ['kebab', 'کەباب', 'Kebab', 'كباب', 5],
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

        // Sample core meat products linked to shared meat stock pools
        Product::query()->updateOrCreate(
            ['sku' => 'BEEF-FRESH-01'],
            [
                'primary_barcode' => '2000001',
                'name_ckb' => 'گۆشتی گوێرەکەی تازە',
                'name_en' => 'Fresh Local Beef',
                'name_ar' => 'لحم بقري طازج',
                'category_id' => $catMap['beef']->id,
                'meat_stock_pool_id' => $poolMap['POOL-BEEF']->id,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $unitMap['kg']->id,
                'default_purchase_unit_id' => $unitMap['kg']->id,
                'default_selling_unit_id' => $unitMap['kg']->id,
                'retail_price' => 16000,
                'wholesale_price' => 14500,
                'min_selling_price' => 13500,
                'min_stock_level' => 25,
                'image_path' => 'images/products/veal-leg.jpg',
                'show_in_pos_quick' => true,
            ],
        );

        Product::query()->updateOrCreate(
            ['sku' => 'LAMB-FRESH-01'],
            [
                'primary_barcode' => '2000002',
                'name_ckb' => 'گۆشتی بەرخ',
                'name_en' => 'Fresh Local Lamb',
                'name_ar' => 'لحم غنم طازج',
                'category_id' => $catMap['lamb']->id,
                'meat_stock_pool_id' => $poolMap['POOL-LAMB']->id,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $unitMap['kg']->id,
                'default_purchase_unit_id' => $unitMap['kg']->id,
                'default_selling_unit_id' => $unitMap['kg']->id,
                'retail_price' => 22000,
                'wholesale_price' => 20000,
                'min_selling_price' => 19000,
                'min_stock_level' => 20,
                'image_path' => 'images/products/lamb-chops-ribs.jpg',
                'show_in_pos_quick' => true,
            ],
        );

        $lambCuts = [
            ['LAMB-LEG-01', '2000004', 'ڕانی بەرخی', 'Lamb Leg', 'فخذ غنم', 24000, 22000, 20500, 'images/products/lamb-leg-shank.jpg'],
            ['LAMB-RIBS-01', '2000005', 'پەراسوی بەرخ', 'Lamb Ribs', 'أضلاع غنم', 21000, 19500, 18000, 'images/products/lamb-chops-ribs.jpg'],
            ['LAMB-SHLD-01', '2000006', 'شانەی بەرخ', 'Lamb Shoulder', 'كتف غنم', 22500, 20500, 19000, 'images/products/lamb-neck-boneless.jpg'],
        ];
        foreach ($lambCuts as [$sku, $barcode, $ckb, $en, $ar, $retail, $wholesale, $min, $img]) {
            Product::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'primary_barcode' => $barcode,
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'category_id' => $catMap['lamb']->id,
                    'meat_stock_pool_id' => $poolMap['POOL-LAMB']->id,
                    'inventory_mode' => InventoryMode::SharedPool->value,
                    'product_type' => ProductType::WeightBased->value,
                    'base_unit_id' => $unitMap['kg']->id,
                    'default_purchase_unit_id' => $unitMap['kg']->id,
                    'default_selling_unit_id' => $unitMap['kg']->id,
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'min_selling_price' => $min,
                    'min_stock_level' => 10,
                    'image_path' => $img,
                    'show_in_pos_quick' => true,
                ],
            );
        }

        // Complete MERON Butcher Shop Product Catalog (Kurdish Cuts with Images)
        $butcherCatalog = [
            ['LAMB-WHOLE-01', '2000101', 'بەرخ کامل', 'Whole Lamb', 'خروف كامل', 'lamb', 'POOL-LAMB', true, 18500, 17500, 16500, 'images/products/whole-lamb.jpg'],
            ['LAMB-BACK-01', '2000102', 'پشتی بەرخی', 'Lamb Back Loin', 'ظهر غنم', 'lamb', 'POOL-LAMB', true, 24000, 22000, 20500, 'images/products/lamb-chops-ribs.jpg'],
            ['LAMB-CHOP-01', '2000103', 'بەرزۆلە', 'Lamb Chops (Berzole)', 'ريش غنم (برزل)', 'lamb', 'POOL-LAMB', true, 25000, 23000, 21500, 'images/products/lamb-chops-ribs.jpg'],
            ['LAMB-NECK-01', '2000104', 'ملی بەرخی', 'Lamb Neck', 'رقبة غنم', 'lamb', 'POOL-LAMB', true, 20000, 18500, 17000, 'images/products/lamb-neck-boneless.jpg'],
            ['LAMB-SHANK-01', '2000105', 'قۆزی بەرخ', 'Lamb Shank (Qozi)', 'موزة غنم (قوزي)', 'lamb', 'POOL-LAMB', true, 23500, 21500, 20000, 'images/products/lamb-leg-shank.jpg'],
            ['LAMB-OFFAL-01', '2000106', 'جەرگوناوی بەرخ', 'Lamb Liver & Pluck', 'معلاق غنم كامل', 'lamb', null, false, 16000, 14500, 13000, 'images/products/liver-offal.jpg'],
            ['LAMB-LIVER-01', '2000107', 'جەرگی بەرخی', 'Lamb Liver', 'كبدة غنم', 'lamb', null, false, 20000, 18500, 17000, 'images/products/liver-offal.jpg'],
            ['VEAL-LIVER-01', '2000108', 'جەرگی گۆلکی', 'Veal Liver', 'كبدة عجل', 'beef', null, false, 18000, 16500, 15000, 'images/products/liver-offal.jpg'],
            ['LAMB-SOFT-01', '2000109', 'نەرمکی بەرخ', 'Boneless Lamb', 'لحم غنم صافي بدون عظم', 'lamb', 'POOL-LAMB', true, 27000, 25000, 23500, 'images/products/lamb-neck-boneless.jpg'],
            ['KEBAB-LAMB-01', '2000110', 'کەبابی بەرخ', 'Lamb Kebab', 'كباب غنم', 'kebab', 'POOL-LAMB', true, 22000, 20000, 18500, 'images/products/kebab.jpg'],
            ['LAMB-SERUPE-01', '2000111', 'سەروپێ بەرخ', 'Lamb Head & Trotters', 'باجة / كوارع غنم', 'lamb', null, false, 15000, 13500, 12000, 'images/products/serupe.jpg'],
            ['VEAL-SOFT-01', '2000112', 'نەرمکی گۆلک', 'Boneless Veal', 'لحم عجل صافي بدون عظم', 'beef', 'POOL-VEAL', true, 22000, 20000, 18500, 'images/products/veal-boneless.jpg'],
            ['VEAL-BACK-01', '2000113', 'پشتی گۆلکی', 'Veal Back Loin', 'ظهر عجل', 'beef', 'POOL-VEAL', true, 20500, 19000, 17500, 'images/products/veal-boneless.jpg'],
            ['VEAL-LEG-01', '2000114', 'ڕانی گۆلکی', 'Veal Leg', 'فخذ عجل', 'beef', 'POOL-VEAL', true, 20000, 18500, 17000, 'images/products/veal-leg.jpg'],
            ['VEAL-NECK-BONE-01', '2000115', 'ملی گۆلکی(بە ئێسک)', 'Veal Neck (Bone-in)', 'رقبة عجل بالعظم', 'beef', 'POOL-VEAL', true, 16500, 15000, 14000, 'images/products/veal-neck.jpg'],
            ['VEAL-NECK-BONELESS-01', '2000116', 'ملی گۆلکی(بێ ئێسک)', 'Veal Neck (Boneless)', 'رقبة عجل بدون عظم', 'beef', 'POOL-VEAL', true, 19500, 18000, 16500, 'images/products/veal-neck.jpg'],
            ['LAMB-SPLEEN-01', '2000117', 'سیپەلاک بەرخ', 'Lamb Spleen', 'طحال غنم', 'lamb', null, false, 14000, 12500, 11000, 'images/products/liver-offal.jpg'],
            ['VEAL-SPLEEN-01', '2000118', 'سیپەلاک گۆلک', 'Veal Spleen', 'طحال عجل', 'beef', null, false, 13000, 11500, 10000, 'images/products/liver-offal.jpg'],
            ['KEBAB-VEAL-01', '2000119', 'کەبابی گۆلک', 'Veal Kebab', 'كباب عجل', 'kebab', 'POOL-VEAL', true, 18500, 17000, 15500, 'images/products/kebab.jpg'],
            ['VEAL-SERUPE-01', '2000120', 'سەروپێی گۆلک', 'Veal Head & Trotters', 'باجة / كوارع عجل', 'beef', null, false, 14000, 12500, 11000, 'images/products/serupe.jpg'],
            ['VEAL-RIBS-BONE-01', '2000121', 'پەراسوی گۆلک بە ئێسک', 'Veal Ribs (Bone-in)', 'أضلاع عجل بالعظم', 'beef', 'POOL-VEAL', true, 17000, 15500, 14500, 'images/products/veal-ribs.jpg'],
            ['VEAL-RIBS-BONELESS-01', '2000122', 'پەراسوی گۆلک بێ ئێسک', 'Veal Ribs (Boneless)', 'أضلاع عجل بدون عظم', 'beef', 'POOL-VEAL', true, 21000, 19500, 18000, 'images/products/veal-ribs.jpg'],
            ['STEAK-01', '2000123', 'ستەیک', 'Beef Steak', 'ستيك لحم', 'beef', 'POOL-VEAL', true, 26000, 24000, 22000, 'images/products/steak.jpg'],
            ['LAMB-HABLI-01', '2000124', 'حەبلی بەرخ', 'Lamb Tenderloin (Habli)', 'فلتو غنم (حبلي)', 'lamb', 'POOL-LAMB', true, 28000, 26000, 24000, 'images/products/lamb-neck-boneless.jpg'],
            ['VEAL-HABLI-01', '2000125', 'حەبلی گۆلک', 'Veal Tenderloin (Habli)', 'فلتو عجل (حبلي)', 'beef', 'POOL-VEAL', true, 26000, 24000, 22000, 'images/products/veal-boneless.jpg'],
        ];

        foreach ($butcherCatalog as [$sku, $barcode, $ckb, $en, $ar, $catKey, $poolKey, $isShared, $retail, $wholesale, $min, $img]) {
            Product::query()->updateOrCreate(
                ['sku' => $sku],
                [
                    'primary_barcode' => $barcode,
                    'name_ckb' => $ckb,
                    'name_en' => $en,
                    'name_ar' => $ar,
                    'category_id' => $catMap[$catKey]->id,
                    'meat_stock_pool_id' => $poolKey ? $poolMap[$poolKey]->id : null,
                    'inventory_mode' => $isShared ? InventoryMode::SharedPool->value : InventoryMode::Individual->value,
                    'product_type' => ProductType::WeightBased->value,
                    'base_unit_id' => $unitMap['kg']->id,
                    'default_purchase_unit_id' => $unitMap['kg']->id,
                    'default_selling_unit_id' => $unitMap['kg']->id,
                    'retail_price' => $retail,
                    'wholesale_price' => $wholesale,
                    'min_selling_price' => $min,
                    'min_stock_level' => 10,
                    'image_path' => $img,
                    'show_in_pos_quick' => true,
                ],
            );
        }

        Product::query()->updateOrCreate(
            ['sku' => 'VEAL-FRESH-01'],
            [
                'primary_barcode' => '2000007',
                'name_ckb' => 'گۆشتی گۆلکی تازە',
                'name_en' => 'Fresh Local Veal',
                'name_ar' => 'لحم عجل طازج',
                'category_id' => $catMap['beef']->id,
                'meat_stock_pool_id' => $poolMap['POOL-VEAL']->id,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $unitMap['kg']->id,
                'default_purchase_unit_id' => $unitMap['kg']->id,
                'default_selling_unit_id' => $unitMap['kg']->id,
                'retail_price' => 18000,
                'wholesale_price' => 16500,
                'min_selling_price' => 15500,
                'min_stock_level' => 20,
                'image_path' => 'images/products/veal-boneless.jpg',
                'show_in_pos_quick' => true,
            ],
        );

        Product::query()->updateOrCreate(
            ['sku' => 'CHKN-FRESH-01'],
            [
                'primary_barcode' => '2000003',
                'name_ckb' => 'مریشکی تازە',
                'name_en' => 'Fresh Chicken',
                'name_ar' => 'دجاج طازج',
                'category_id' => $catMap['chicken']->id,
                'meat_stock_pool_id' => $poolMap['POOL-CHICKEN']->id,
                'inventory_mode' => InventoryMode::SharedPool->value,
                'product_type' => ProductType::WeightBased->value,
                'base_unit_id' => $unitMap['kg']->id,
                'default_purchase_unit_id' => $unitMap['kg']->id,
                'default_selling_unit_id' => $unitMap['kg']->id,
                'retail_price' => 5500,
                'wholesale_price' => 5000,
                'min_selling_price' => 4500,
                'min_stock_level' => 30,
                'show_in_pos_quick' => true,
            ],
        );

        // Sample packaged frozen burger with Carton -> 20 Packages conversion
        $burger = Product::query()->firstOrCreate(
            ['sku' => 'FRZ-BRG-01'],
            [
                'primary_barcode' => '6281000000012',
                'name_ckb' => 'بەرگەری بەستوو (پاکەت)',
                'name_en' => 'Frozen Beef Burger (Pack)',
                'name_ar' => 'برغر بقري مجمد (عبوة)',
                'category_id' => $catMap['burgers']->id,
                'product_type' => ProductType::Frozen->value,
                'base_unit_id' => $unitMap['pkg']->id,
                'default_purchase_unit_id' => $unitMap['ctn']->id,
                'default_selling_unit_id' => $unitMap['pkg']->id,
                'retail_price' => 6000,
                'wholesale_price' => 5250,
                'min_selling_price' => 4750,
                'min_stock_level' => 20,
                'show_in_pos_quick' => false,
            ],
        );

        ProductUnitConversion::query()->firstOrCreate(
            ['product_id' => $burger->id, 'from_unit_id' => $unitMap['ctn']->id],
            [
                'to_base_factor' => 20,
                'is_purchase_allowed' => true,
                'is_sale_allowed' => true,
            ],
        );

        // Register weight-embedded EAN-13 scale PLU codes for every meat product
        Product::query()
            ->where('product_type', ProductType::WeightBased->value)
            ->whereNotNull('primary_barcode')
            ->get()
            ->each(static function (Product $product) use ($unitMap): void {
                $barcode = (string) $product->primary_barcode;
                if (ctype_digit($barcode) && strlen($barcode) >= 7 && str_starts_with($barcode, '20')) {
                    $plu = substr($barcode, 2, 5);
                    ProductBarcode::query()->updateOrCreate(
                        ['barcode' => $barcode],
                        [
                            'product_id' => $product->id,
                            'unit_id' => $unitMap['kg']->id,
                            'is_scale_code' => true,
                            'scale_plu_code' => $plu,
                        ],
                    );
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
