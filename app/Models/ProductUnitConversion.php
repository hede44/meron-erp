<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnitConversion extends Model
{
    protected $fillable = [
        'product_id',
        'from_unit_id',
        'to_base_factor',
        'is_purchase_allowed',
        'is_sale_allowed',
    ];

    protected function casts(): array
    {
        return [
            'to_base_factor' => 'decimal:4',
            'is_purchase_allowed' => 'boolean',
            'is_sale_allowed' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }
}
