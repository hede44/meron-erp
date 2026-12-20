<?php

namespace App\Models;

use App\Enums\InvoiceSequenceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceSequence extends Model
{
    protected $fillable = [
        'branch_id',
        'type',
        'prefix',
        'current_number',
        'padding',
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceSequenceType::class,
            'current_number' => 'integer',
            'padding' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
