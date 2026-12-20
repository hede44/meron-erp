<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerPayment extends Model
{
    protected $fillable = [
        'branch_id',
        'receipt_number',
        'customer_id',
        'payment_date',
        'amount',
        'currency_code',
        'original_amount',
        'applied_exchange_rate',
        'exchange_rate_id',
        'unallocated_advance_amount',
        'payment_method',
        'financial_account_id',
        'cash_register_session_id',
        'allocation_mode',
        'status',
        'journal_entry_id',
        'received_by',
        'notes',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'datetime',
            'amount' => 'integer',
            'unallocated_advance_amount' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
