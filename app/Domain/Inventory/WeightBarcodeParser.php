<?php

namespace App\Domain\Inventory;

use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductBarcode;

class WeightBarcodeParser
{
    /** @var array<int, string> */
    public const DEFAULT_SCALE_PREFIXES = ['20', '21', '22', '23', '24', '25', '26', '27', '28', '29'];

    /**
     * Resolve a scanned barcode (either standard packaged product or weighing-scale EAN-13 embedded barcode).
     *
     * Standard EAN-13 variable-weight format: PP IIIII WWWWW C
     * - PP: 2-digit scale prefix (20-29)
     * - IIIII: 5-digit PLU item code
     * - WWWWW: 5-digit weight in grams (or price in IQD)
     * - C: EAN-13 check digit
     *
     * @return array{product: Product, quantity: string, unit_id: int, is_scale_barcode: bool}|null
     */
    public function parse(string $rawBarcode, ?PosTerminal $terminal = null): ?array
    {
        $barcode = preg_replace('/\s+/', '', trim($rawBarcode)) ?? '';
        if ($barcode === '') {
            return null;
        }

        // 1. Check weighing-scale embedded EAN-13/12-digit barcode format
        $scaleConfig = $this->normalizeConfig($terminal?->scale_barcode_config);

        if ($scaleConfig['enabled'] && ctype_digit($barcode) && in_array(strlen($barcode), [12, 13], true)) {
            $prefix = substr($barcode, 0, 2);
            if (in_array($prefix, $scaleConfig['prefixes'], true)) {
                $pluCode = substr($barcode, $scaleConfig['plu_start'], $scaleConfig['plu_length']);
                $rawValue = (int) substr($barcode, $scaleConfig['value_start'], $scaleConfig['value_length']);

                $product = $this->findByScalePlu($pluCode, $prefix.$pluCode);
                if ($product) {
                    $quantity = $scaleConfig['mode'] === 'price_iqd' && $product->retail_price > 0
                        ? bcdiv((string) $rawValue, (string) $product->retail_price, 3)
                        : bcdiv((string) $rawValue, '1000', 3);

                    if (bccomp($quantity, '0', 3) > 0) {
                        return [
                            'product' => $product,
                            'quantity' => $quantity,
                            'unit_id' => $scaleConfig['mode'] === 'weight_grams'
                                ? $product->base_unit_id
                                : ($product->default_selling_unit_id ?? $product->base_unit_id),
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

    /**
     * Compute standard GS1 EAN-13 check digit from the first 12 numeric digits.
     */
    public static function calculateEan13CheckDigit(string $firstTwelveDigits): int
    {
        $digits = str_pad(preg_replace('/\D/', '', $firstTwelveDigits) ?? '', 12, '0', STR_PAD_LEFT);
        $sum = 0;

        for ($index = 0; $index < 12; $index++) {
            $digit = (int) $digits[$index];
            $sum += ($index % 2 === 0) ? $digit : ($digit * 3);
        }

        return (10 - ($sum % 10)) % 10;
    }

    /**
     * Build a complete 13-digit GS1 EAN-13 weight-embedded barcode (PP + IIIII + WWWWW + C).
     */
    public static function buildScaleEan13(string $plu, int $grams, string $prefix = '20'): string
    {
        $cleanPrefix = str_pad(substr(preg_replace('/\D/', '', $prefix) ?? '20', 0, 2), 2, '0', STR_PAD_LEFT);
        $cleanPlu = str_pad(substr(preg_replace('/\D/', '', $plu) ?? '0', -5), 5, '0', STR_PAD_LEFT);
        $cleanWeight = str_pad((string) max(0, min(99999, $grams)), 5, '0', STR_PAD_LEFT);
        $body = $cleanPrefix.$cleanPlu.$cleanWeight;

        return $body.self::calculateEan13CheckDigit($body);
    }

    /**
     * @param  array<string, mixed>|null  $config
     * @return array{enabled: bool, prefixes: array<int, string>, plu_start: int, plu_length: int, value_start: int, value_length: int, mode: string}
     */
    private function normalizeConfig(?array $config): array
    {
        $prefixes = $config['prefixes'] ?? self::DEFAULT_SCALE_PREFIXES;
        if (is_string($prefixes)) {
            $prefixes = array_values(array_filter(array_map('trim', explode(',', $prefixes))));
        }

        return [
            'enabled' => (bool) ($config['enabled'] ?? true),
            'prefixes' => $prefixes ?: self::DEFAULT_SCALE_PREFIXES,
            'plu_start' => (int) ($config['plu_start'] ?? 2),
            'plu_length' => (int) ($config['plu_length'] ?? 5),
            'value_start' => (int) ($config['value_start'] ?? 7),
            'value_length' => (int) ($config['value_length'] ?? 5),
            'mode' => (string) ($config['mode'] ?? 'weight_grams'),
        ];
    }

    private function findByScalePlu(string $pluCode, string $prefixedPlu): ?Product
    {
        $trimmedPlu = ltrim($pluCode, '0');
        $trimmedPlu = $trimmedPlu === '' ? '0' : $trimmedPlu;
        $paddedPlu = str_pad($trimmedPlu, 5, '0', STR_PAD_LEFT);
        $defaultPrefixed = '20'.$paddedPlu;

        $pluCandidates = array_values(array_unique([
            $pluCode,
            $prefixedPlu,
            $paddedPlu,
            $trimmedPlu,
            $defaultPrefixed,
        ]));

        $barcodeMatch = ProductBarcode::query()
            ->with('product')
            ->where('is_scale_code', true)
            ->whereIn('scale_plu_code', $pluCandidates)
            ->first();

        if ($barcodeMatch && $barcodeMatch->product && $barcodeMatch->product->is_active) {
            return $barcodeMatch->product;
        }

        return Product::query()
            ->where('is_active', true)
            ->whereIn('primary_barcode', $pluCandidates)
            ->first();
    }
}
