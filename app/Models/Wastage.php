<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wastage extends Model
{
    protected $fillable = [
        'branch_id',
        'product_id',
        'inventory_batch_id',
        'production_batch_id',
        'quantity',
        'unit_cost',
        'total_cost',
        'reason',
        'is_embedded_in_production_cost',
        'responsible_user_id',
        'wastage_date',
        'journal_entry_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'integer',
            'is_embedded_in_production_cost' => 'boolean',
            'wastage_date' => 'date',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function responsibleUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
