<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierPayment extends Model
{
    protected $fillable = [
        'branch_id',
        'receipt_number',
        'supplier_id',
        'payment_date',
        'amount',
        'currency_code',
        'original_amount',
        'applied_exchange_rate',
        'exchange_rate_id',
        'payment_method',
        'financial_account_id',
        'allocation_mode',
        'status',
        'journal_entry_id',
        'paid_by',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'datetime',
            'amount' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
