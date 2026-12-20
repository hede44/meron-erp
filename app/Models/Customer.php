<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Customer extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'customer_group_id',
        'customer_type',
        'business_name',
        'contact_person',
        'phone',
        'address',
        'credit_limit',
        'payment_terms_days',
        'opening_balance',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'customer_type' => CustomerType::class,
            'status' => CustomerStatus::class,
            'credit_limit' => 'integer',
            'payment_terms_days' => 'integer',
            'opening_balance' => 'integer',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function agreedPrices(): HasMany
    {
        return $this->hasMany(CustomerProductPrice::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(CustomerPriceHistory::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CustomerLedgerEntry::class);
    }

    /**
     * Authoritative current outstanding balance (positive = customer owes us; negative = advance credit).
     */
    public function getCurrentBalanceAttribute(): int
    {
        $debits = (int) $this->ledgerEntries()->sum('debit');
        $credits = (int) $this->ledgerEntries()->sum('credit');

        return (int) ($this->opening_balance ?? 0) + $debits - $credits;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['business_name', 'phone', 'credit_limit', 'payment_terms_days', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
