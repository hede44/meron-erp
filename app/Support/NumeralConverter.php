<?php

namespace App\Support;

class NumeralConverter
{
    private const array WESTERN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    private const array ARABIC_INDIC = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    private const array PERSIAN_KURDISH = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    public static function toArabic(string $value): string
    {
        return str_replace(self::WESTERN, self::ARABIC_INDIC, $value);
    }

    public static function toWestern(string $value): string
    {
        $normalized = str_replace(self::ARABIC_INDIC, self::WESTERN, $value);

        return str_replace(self::PERSIAN_KURDISH, self::WESTERN, $normalized);
    }

    public static function format(string $value, ?string $system = null): string
    {
        $activeSystem = $system ?? LocaleHelper::numeralSystem();

        return $activeSystem === 'arabic'
            ? self::toArabic($value)
            : self::toWestern($value);
    }
}
