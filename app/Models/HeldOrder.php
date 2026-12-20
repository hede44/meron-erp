<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HeldOrder extends Model
{
    protected $fillable = [
        'branch_id',
        'pos_terminal_id',
        'reference_label',
        'customer_id',
        'cart_payload',
        'held_by',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'cart_payload' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function posTerminal(): BelongsTo
    {
        return $this->belongsTo(PosTerminal::class);
    }
}
