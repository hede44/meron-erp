<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = [
        'branch_id',
        'expense_number',
        'expense_category_id',
        'description',
        'amount',
        'currency_code',
        'original_amount',
        'applied_exchange_rate',
        'exchange_rate_id',
        'exchange_rate_source',
        'exchange_rate_observed_at',
        'expense_date',
        'payment_method',
        'financial_account_id',
        'cash_register_session_id',
        'is_recurring',
        'recurrence_interval',
        'receipt_path',
        'approval_status',
        'approved_by',
        'created_by',
        'journal_entry_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'original_amount' => 'decimal:2',
            'applied_exchange_rate' => 'decimal:4',
            'exchange_rate_observed_at' => 'datetime',
            'expense_date' => 'date',
            'is_recurring' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
