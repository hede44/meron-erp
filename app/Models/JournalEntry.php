<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    protected $fillable = [
        'branch_id',
        'entry_number',
        'entry_date',
        'description',
        'reference_type',
        'reference_id',
        'status',
        'reversed_by_entry_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBalanced(): bool
    {
        $totalDebit = (int) $this->lines()->sum('debit');
        $totalCredit = (int) $this->lines()->sum('credit');

        return $totalDebit > 0 && $totalDebit === $totalCredit;
    }
}
