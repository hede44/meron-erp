<?php

namespace App\Domain\Inventory;

use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductBarcode;

class WeightBarcodeParser
{
    /**
     * Resolve a scanned barcode (either standard packaged product or weighing-scale embedded barcode).
     *
     * @return array{product: Product, quantity: string, unit_id: int, is_scale_barcode: bool}|null
     */
    public function parse(string $rawBarcode, ?PosTerminal $terminal = null): ?array
    {
        $barcode = trim($rawBarcode);
        if ($barcode === '') {
            return null;
        }

        // 1. Check weighing-scale embedded barcode format if configured and length is 12 or 13 digits
        $scaleConfig = $terminal?->scale_barcode_config ?? [
            'enabled' => true,
            'prefixes' => ['20', '21', '22'],
            'plu_start' => 2,
            'plu_length' => 5,
            'value_start' => 7,
            'value_length' => 5,
            'mode' => 'weight_grams',
        ];

        if (($scaleConfig['enabled'] ?? false) && ctype_digit($barcode) && in_array(strlen($barcode), [12, 13], true)) {
            $prefix = substr($barcode, 0, 2);
            if (in_array($prefix, $scaleConfig['prefixes'] ?? ['20', '21', '22'], true)) {
                $pluCode = substr($barcode, (int) ($scaleConfig['plu_start'] ?? 2), (int) ($scaleConfig['plu_length'] ?? 5));
                $rawValue = (int) substr($barcode, (int) ($scaleConfig['value_start'] ?? 7), (int) ($scaleConfig['value_length'] ?? 5));

                $product = $this->findByScalePlu($pluCode, $prefix.$pluCode);
                if ($product) {
                    $mode = $scaleConfig['mode'] ?? 'weight_grams';
                    $quantity = $mode === 'price_iqd' && $product->retail_price > 0
                        ? bcdiv((string) $rawValue, (string) $product->retail_price, 3)
                        : bcdiv((string) $rawValue, '1000', 3);

                    if (bccomp($quantity, '0', 3) > 0) {
                        return [
                            'product' => $product,
                            'quantity' => $quantity,
                            'unit_id' => $product->default_selling_unit_id ?? $product->base_unit_id,
                            'is_scale_barcode' => true,
                        ];
                    }
                }
            }
        }

        // 2. Check exact product_barcodes table
        $barcodeRow = ProductBarcode::query()
            ->with('product')
            ->where('barcode', $barcode)
            ->first();

        if ($barcodeRow && $barcodeRow->product && $barcodeRow->product->is_active) {
            return [
                'product' => $barcodeRow->product,
                'quantity' => '1.000',
                'unit_id' => $barcodeRow->unit_id ?? $barcodeRow->product->default_selling_unit_id ?? $barcodeRow->product->base_unit_id,
                'is_scale_barcode' => false,
            ];
        }

        // 3. Check primary_barcode or SKU on products
        $product = Product::query()
            ->where('is_active', true)
            ->where(function ($query) use ($barcode): void {
                $query->where('primary_barcode', $barcode)
                    ->orWhere('sku', $barcode);
            })
            ->first();

        if ($product) {
            return [
                'product' => $product,
                'quantity' => '1.000',
                'unit_id' => $product->default_selling_unit_id ?? $product->base_unit_id,
                'is_scale_barcode' => false,
            ];
        }

        return null;
    }

    private function findByScalePlu(string $pluCode, string $prefixedPlu): ?Product
    {
        $barcodeMatch = ProductBarcode::query()
            ->with('product')
            ->where('is_scale_code', true)
            ->where(function ($query) use ($pluCode, $prefixedPlu): void {
                $query->where('scale_plu_code', $pluCode)
                    ->orWhere('scale_plu_code', $prefixedPlu);
            })
            ->first();

        if ($barcodeMatch && $barcodeMatch->product && $barcodeMatch->product->is_active) {
            return $barcodeMatch->product;
        }

        return Product::query()
            ->where('is_active', true)
            ->where(function ($query) use ($pluCode, $prefixedPlu): void {
                $query->where('primary_barcode', $prefixedPlu)
                    ->orWhere('primary_barcode', $pluCode);
            })
            ->first();
    }
}
