<?php

namespace App\Support;

class Money
{
    /**
     * Format an integer IQD amount for display with localized currency symbol and numeral system.
     */
    public static function format(int|string $amount, bool $withSymbol = true, ?string $locale = null, ?string $numeralSystem = null): string
    {
        $integerAmount = is_string($amount) ? self::parse($amount) : $amount;
        $formatted = number_format($integerAmount, 0, '.', ',');
        $formatted = NumeralConverter::format($formatted, $numeralSystem);

        if (! $withSymbol) {
            return $formatted;
        }

        $activeLocale = $locale ?? LocaleHelper::current();
        $symbol = (string) config("erp.currency.symbol_{$activeLocale}", config('erp.currency.code', 'IQD'));

        return "{$formatted} {$symbol}";
    }

    /**
     * Parse a formatted or numeric string into an integer IQD amount safely (no floating point).
     */
    public static function parse(int|string|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value;
        }

        $normalized = NumeralConverter::toWestern(trim($value));
        $cleaned = preg_replace('/[^0-9\-]/', '', $normalized);

        if ($cleaned === null || $cleaned === '' || $cleaned === '-') {
            return 0;
        }

        return (int) $cleaned;
    }

    /**
     * Multiply a decimal quantity string by an integer or decimal unit rate using bcmath and round half up to integer IQD.
     */
    public static function multiplyToIqd(string $quantity, string|int $unitRate): int
    {
        $product = bcmul($quantity, (string) $unitRate, 6);

        return self::roundHalfUp($product);
    }

    /**
     * Divide an integer IQD total by a decimal quantity to get a 4-decimal unit cost string.
     */
    public static function divideUnitCost(int $totalIqd, string $quantity): string
    {
        if (bccomp($quantity, '0', 6) <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero when calculating unit cost.');
        }

        return bcdiv((string) $totalIqd, $quantity, 4);
    }

    public static function roundHalfUp(string $decimalValue): int
    {
        $isNegative = str_starts_with($decimalValue, '-');
        $absolute = ltrim($decimalValue, '-');
        $rounded = bcadd($absolute, '0.5', 0);

        return $isNegative ? -((int) $rounded) : (int) $rounded;
    }
}
