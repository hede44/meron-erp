<?php

namespace App\Models;

use App\Enums\SupplierStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Supplier extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'credit_terms_days',
        'opening_balance',
        'status',
        'is_lightweight',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'credit_terms_days' => 'integer',
            'opening_balance' => 'integer',
            'status' => SupplierStatus::class,
            'is_lightweight' => 'boolean',
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(SupplierLedgerEntry::class);
    }

    public function getCurrentBalanceAttribute(): int
    {
        $credits = (int) $this->ledgerEntries()->sum('credit');
        $debits = (int) $this->ledgerEntries()->sum('debit');

        return $this->opening_balance + $credits - $debits;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'phone', 'credit_terms_days', 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
