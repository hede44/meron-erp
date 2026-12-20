<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleReturnItem extends Model
{
    protected $fillable = [
        'sale_return_id',
        'sale_item_id',
        'product_id',
        'base_quantity',
        'unit_price',
        'unit_cost_snapshot',
        'line_total',
        'is_resellable',
    ];

    protected function casts(): array
    {
        return [
            'base_quantity' => 'decimal:3',
            'unit_price' => 'integer',
            'unit_cost_snapshot' => 'decimal:4',
            'line_total' => 'integer',
            'is_resellable' => 'boolean',
        ];
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
