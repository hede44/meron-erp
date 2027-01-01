<?php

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

        $restorableFields = [
            'name_ckb',
            'name_en',
            'retail_price',
            'wholesale_price',
            'min_selling_price',
            'is_active',
        ];

        $products = Product::query()->withTrashed()->get();

        foreach ($products as $product) {
            $logs = DB::table('activity_log')
                ->where('subject_type', Product::class)
                ->where('subject_id', $product->id)
                ->orderBy('id')
                ->get();

            if ($logs->isEmpty()) {
                continue;
            }

            // If user already manually edited after 2027-01-01 19:50 UTC, do not touch it
            $latestUserLog = $logs->whereNotNull('causer_id')->last();
            $seedOverwriteLog = $logs
                ->whereNull('causer_id')
                ->where('event', 'updated')
                ->where('created_at', '>=', '2027-01-01 12:00:00')
                ->first();

            $restorePayload = [];

            if ($seedOverwriteLog && (! $latestUserLog || $latestUserLog->id < $seedOverwriteLog->id)) {
                $changesRaw = $seedOverwriteLog->attribute_changes ?? $seedOverwriteLog->properties;
                $props = is_array($changesRaw) ? $changesRaw : json_decode((string) $changesRaw, true);
                if (empty($props)) {
                    $props = json_decode((string) ($seedOverwriteLog->properties ?? '[]'), true);
                }
                $old = is_array($props['old'] ?? null) ? $props['old'] : [];

                foreach ($restorableFields as $field) {
                    if (array_key_exists($field, $old) && $old[$field] !== null && $old[$field] !== '') {
                        $restorePayload[$field] = $old[$field];
                    }
                }
            } elseif ($latestUserLog && $latestUserLog->created_at < '2027-01-01 22:20:00') {
                $changesRaw = $latestUserLog->attribute_changes ?? $latestUserLog->properties;
                $props = is_array($changesRaw) ? $changesRaw : json_decode((string) $changesRaw, true);
                if (empty($props)) {
                    $props = json_decode((string) ($latestUserLog->properties ?? '[]'), true);
                }
                $attrs = is_array($props['attributes'] ?? null) ? $props['attributes'] : [];

                foreach ($restorableFields as $field) {
                    if (array_key_exists($field, $attrs) && $attrs[$field] !== null && $attrs[$field] !== '') {
                        $restorePayload[$field] = $attrs[$field];
                    }
                }
            }

            // Check if user added a non-seeded barcode in product_barcodes before today's deploy
            $seededCodes = [
                '000132',
                '2000004',
                '2000005',
                ...array_map(static fn (int $n): string => '2000'.$n, range(101, 134)),
            ];

            $customBarcode = DB::table('product_barcodes')
                ->where('product_id', $product->id)
                ->whereNotIn('barcode', $seededCodes)
                ->orderByDesc('id')
                ->value('barcode');

            if ($customBarcode && in_array((string) $product->primary_barcode, $seededCodes, true)) {
                $restorePayload['primary_barcode'] = $customBarcode;
            }

            if ($restorePayload !== []) {
                DB::table('products')
                    ->where('id', $product->id)
                    ->update(array_merge($restorePayload, ['updated_at' => now()]));
            }
        }
    }

    public function down(): void
    {
        // Non-destructive activity log restoration
    }
};
