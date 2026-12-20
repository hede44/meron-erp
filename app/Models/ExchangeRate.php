<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class ExchangeRate extends Model
{
    protected $fillable = [
        'base_currency',
        'quote_currency',
        'location',
        'provider',
        'quoted_amount',
        'quoted_value',
        'rate_per_unit',
        'source_observed_at',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'quoted_amount' => 'integer',
            'quoted_value' => 'integer',
            'rate_per_unit' => 'decimal:4',
            'source_observed_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (ExchangeRate $rate): void {
            Cache::forget("erp.exchange_rates.latest.{$rate->location}");
        });
    }
}
