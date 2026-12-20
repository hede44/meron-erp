<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id',
        'product_id',
        'product_name_snapshot',
        'unit_id',
        'quantity',
        'conversion_factor',
        'base_quantity',
        'unit_cost',
        'base_unit_cost',
        'discount_amount',
        'line_total',
        'batch_number',
        'expiry_date',
        'supplier_product_code',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'conversion_factor' => 'decimal:4',
            'base_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'base_unit_cost' => 'decimal:4',
            'discount_amount' => 'integer',
            'line_total' => 'integer',
            'expiry_date' => 'date',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
