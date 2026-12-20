<?php

namespace App\Models;

use App\Support\LocaleHelper;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $fillable = [
        'code',
        'name_ckb',
        'name_en',
        'name_ar',
        'symbol_ckb',
        'symbol_en',
        'is_weight',
        'allow_decimal',
    ];

    protected function casts(): array
    {
        return [
            'is_weight' => 'boolean',
            'allow_decimal' => 'boolean',
        ];
    }

    public function getLocalizedNameAttribute(): string
    {
        return LocaleHelper::localizedField($this, 'name');
    }

    public function getLocalizedSymbolAttribute(): string
    {
        return LocaleHelper::current() === 'en' ? $this->symbol_en : $this->symbol_ckb;
    }
}
