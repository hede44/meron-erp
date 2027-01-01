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

        $kgUnitId = DB::table('units')->where('code', 'kg')->value('id');
        $pcsUnitId = DB::table('units')->where('code', 'pcs')->value('id');

        if (! $kgUnitId || ! $pcsUnitId) {
            return;
        }

        $products = DB::table('products')
            ->where(function ($query): void {
                $query->whereIn('sku', ['LAMB-SPLEEN-01', 'VEAL-SPLEEN-01', 'VEAL-SHANK-01'])
                    ->orWhereIn('name_ckb', ['سیپەلاک بەرخ', 'سیپەلاک گۆلک', 'لولەقی گۆلک', 'لولاقی گۆلک']);
            })
            ->get();

        foreach ($products as $product) {
            DB::table('products')
                ->where('id', $product->id)
                ->update([
                    'base_unit_id' => $kgUnitId,
                    'default_purchase_unit_id' => $kgUnitId,
                    'default_selling_unit_id' => $pcsUnitId,
                    'updated_at' => now(),
                ]);

            $existingConversion = DB::table('product_unit_conversions')
                ->where('product_id', $product->id)
                ->where('from_unit_id', $pcsUnitId)
                ->first();

            if (! $existingConversion) {
                DB::table('product_unit_conversions')->insert([
                    'product_id' => $product->id,
                    'from_unit_id' => $pcsUnitId,
                    'to_base_factor' => '0.5000',
                    'is_purchase_allowed' => false,
                    'is_sale_allowed' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('product_barcodes')
                ->where('product_id', $product->id)
                ->update([
                    'unit_id' => $pcsUnitId,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Non-destructive configuration migration
    }
};
