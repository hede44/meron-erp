<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerProductPrice extends Model
{
    protected $fillable = [
        'customer_id',
        'product_id',
        'agreed_price',
        'effective_from',
        'effective_to',
        'updated_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'agreed_price' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
