<?php

namespace App\Models;

use App\Enums\FinancialAccountType;
use App\Support\LocaleHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialAccount extends Model
{
    protected $fillable = [
        'branch_id',
        'code',
        'name_ckb',
        'name_en',
        'name_ar',
        'account_type',
        'currency_code',
        'gl_account_id',
        'opening_balance',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'account_type' => FinancialAccountType::class,
            'opening_balance' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getLocalizedNameAttribute(): string
    {
        return LocaleHelper::localizedField($this, 'name');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    public function cashRegisters(): HasMany
    {
        return $this->hasMany(CashRegister::class);
    }
}
