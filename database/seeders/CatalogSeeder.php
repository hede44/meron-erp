<?php

namespace Database\Seeders;

use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Enums\SupplierStatus;
use App\Models\Category;
use App\Models\MeatStockPool;
use App\Models\Product;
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
                'show_in_pos_quick' => true,
            ],
        );

        $lambCuts = [
            ['LAMB-LEG-01', '2000004', 'ڕانی بەرخ', 'Lamb Leg', 'فخذ غنم', 24000, 22000, 20500],
            ['LAMB-RIBS-01', '2000005', 'پەراسووی بەرخ', 'Lamb Ribs', 'أضلاع غنم', 21000, 19500, 18000],
            ['LAMB-SHLD-01', '2000006', 'شانەی بەرخ', 'Lamb Shoulder', 'كتف غنم', 22500, 20500, 19000],
        ];
        foreach ($lambCuts as [$sku, $barcode, $ckb, $en, $ar, $retail, $wholesale, $min]) {
            Product::query()->firstOrCreate(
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
                    'show_in_pos_quick' => true,
                ],
            );
        }

        Product::query()->firstOrCreate(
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
