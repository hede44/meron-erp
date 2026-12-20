<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingService
{
    public function get(string $key, mixed $default = null, string $group = 'general'): mixed
    {
        $cacheKey = $this->cacheKey($group, $key);

        return Cache::remember($cacheKey, 3600, function () use ($group, $key, $default): mixed {
            $setting = Setting::query()
                ->where('group', $group)
                ->where('key', $key)
                ->first();

            if (! $setting) {
                return $default;
            }

            return $this->decodeValue($setting->value, $setting->type);
        });
    }

    public function set(string $key, mixed $value, string $group = 'general', ?string $type = null): Setting
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        $resolvedType = $type ?? $this->detectType($value);
        $encoded = $this->encodeValue($value, $resolvedType);

        $setting = Setting::query()->updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $encoded, 'type' => $resolvedType],
        );

        Cache::forget($this->cacheKey($group, $key));

        return $setting;
    }

    /**
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $settings = Setting::query()->where('group', $group)->get();
        $result = [];

        foreach ($settings as $setting) {
            $result[$setting->key] = $this->decodeValue($setting->value, $setting->type);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values, string $group = 'general'): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $group);
        }
    }

    private function cacheKey(string $group, string $key): string
    {
        return "erp.settings.{$group}.{$key}";
    }

    private function detectType(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_array($value) => 'json',
            default => 'string',
        };
    }

    private function encodeValue(mixed $value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            default => (string) $value,
        };
    }

    private function decodeValue(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'boolean' => $value === '1' || $value === 'true',
            'integer' => (int) $value,
            'json' => json_decode($value, true, 512, JSON_THROW_ON_ERROR),
            default => $value,
        };
    }
}
