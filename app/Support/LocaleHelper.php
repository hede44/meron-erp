<?php

namespace App\Support;

use App\Domain\Settings\SettingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class LocaleHelper
{
    public static function current(): string
    {
        $locale = app()->getLocale();

        return array_key_exists($locale, config('erp.locales', [])) ? $locale : 'ckb';
    }

    public static function direction(?string $locale = null): string
    {
        $activeLocale = $locale ?? self::current();

        return in_array($activeLocale, config('erp.rtl_locales', ['ckb', 'ar']), true) ? 'rtl' : 'ltr';
    }

    public static function isRtl(?string $locale = null): bool
    {
        return self::direction($locale) === 'rtl';
    }

    public static function numeralSystem(): string
    {
        $user = auth()->user();

        if ($user && ! empty($user->numeral_system)) {
            return (string) $user->numeral_system;
        }

        return (string) config('erp.numeral_system', 'western');
    }

    public static function dateFormat(): string
    {
        try {
            $format = app(SettingService::class)->get('date_format', config('erp.date_format', 'd-m-Y'), 'business');

            return is_string($format) && $format !== '' ? $format : 'd-m-Y';
        } catch (\Throwable) {
            return (string) config('erp.date_format', 'd-m-Y');
        }
    }

    public static function dateTimeFormat(bool $withSeconds = false): string
    {
        $date = self::dateFormat();

        return $withSeconds ? "{$date} H:i:s" : "{$date} H:i";
    }

    public static function formatDate(CarbonInterface|string|null $value, ?string $fallback = '-'): string
    {
        if ($value === null || $value === '') {
            return $fallback ?? '';
        }

        $carbon = $value instanceof CarbonInterface ? $value : \Carbon\Carbon::parse($value);

        return $carbon->format(self::dateFormat());
    }

    public static function formatDateTime(CarbonInterface|string|null $value, bool $withSeconds = false, ?string $fallback = '-'): string
    {
        if ($value === null || $value === '') {
            return $fallback ?? '';
        }

        $carbon = $value instanceof CarbonInterface ? $value : \Carbon\Carbon::parse($value);

        return $carbon->format(self::dateTimeFormat($withSeconds));
    }

    public static function localizedField(Model $model, string $baseColumn, ?string $locale = null): string
    {
        $activeLocale = $locale ?? self::current();
        $localizedValue = $model->getAttribute("{$baseColumn}_{$activeLocale}");

        if (is_string($localizedValue) && $localizedValue !== '') {
            return $localizedValue;
        }

        foreach (['ckb', 'en', 'ar'] as $fallbackLocale) {
            $fallbackValue = $model->getAttribute("{$baseColumn}_{$fallbackLocale}");
            if (is_string($fallbackValue) && $fallbackValue !== '') {
                return $fallbackValue;
            }
        }

        return '';
    }
}
