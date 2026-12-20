<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLedgerEntry extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'branch_id',
        'customer_id',
        'entry_date',
        'entry_type',
        'reference_type',
        'reference_id',
        'reference_number',
        'debit',
        'credit',
        'running_balance',
        'journal_entry_id',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'datetime',
            'debit' => 'integer',
            'credit' => 'integer',
            'running_balance' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
