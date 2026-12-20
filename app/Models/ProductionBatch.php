<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionBatch extends Model
{
    protected $fillable = [
        'branch_id',
        'batch_number',
        'batch_type',
        'recipe_id',
        'production_date',
        'total_input_weight',
        'total_output_weight',
        'waste_weight',
        'yield_percentage',
        'total_input_cost',
        'cost_allocation_method',
        'status',
        'responsible_user_id',
        'journal_entry_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'total_input_weight' => 'decimal:3',
            'total_output_weight' => 'decimal:3',
            'waste_weight' => 'decimal:3',
            'yield_percentage' => 'decimal:2',
            'total_input_cost' => 'integer',
        ];
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(ProductionInput::class);
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(ProductionOutput::class);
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
