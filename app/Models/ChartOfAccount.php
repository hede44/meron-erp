<?php

namespace App\Models;

use App\Enums\AccountCategory;
use App\Support\LocaleHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    protected $fillable = [
        'code',
        'name_ckb',
        'name_en',
        'name_ar',
        'category',
        'normal_balance',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => AccountCategory::class,
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getLocalizedNameAttribute(): string
    {
        return LocaleHelper::localizedField($this, 'name');
    }

    public function financialAccounts(): HasMany
    {
        return $this->hasMany(FinancialAccount::class, 'gl_account_id');
    }
}
