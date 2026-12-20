<?php

namespace App\Models;

use App\Enums\PriceSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name_snapshot',
        'sku_snapshot',
        'barcode_snapshot',
        'unit_name_snapshot',
        'unit_id',
        'quantity',
        'conversion_factor',
        'base_quantity',
        'unit_price',
        'discount_type',
        'discount_value',
        'suggested_price',
        'price_source',
        'unit_cost_snapshot',
        'total_cogs',
        'discount_amount',
        'allocated_invoice_discount',
        'price_override_reason',
        'line_total',
        'is_made_to_order_deducted',
    ];

    protected function casts(): array
    {
        return [
            'price_source' => PriceSource::class,
            'quantity' => 'decimal:3',
            'conversion_factor' => 'decimal:4',
            'base_quantity' => 'decimal:3',
            'unit_price' => 'integer',
            'suggested_price' => 'integer',
            'unit_cost_snapshot' => 'decimal:4',
            'total_cogs' => 'integer',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'integer',
            'allocated_invoice_discount' => 'integer',
            'line_total' => 'integer',
            'is_made_to_order_deducted' => 'boolean',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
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
