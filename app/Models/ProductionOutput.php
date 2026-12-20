<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionOutput extends Model
{
    protected $fillable = [
        'production_batch_id',
        'product_id',
        'output_type',
        'base_quantity',
        'allocated_unit_cost',
        'allocated_total_cost',
        'expiry_date',
        'created_inventory_batch_id',
    ];

    protected function casts(): array
    {
        return [
            'base_quantity' => 'decimal:3',
            'allocated_unit_cost' => 'decimal:4',
            'allocated_total_cost' => 'integer',
            'expiry_date' => 'date',
        ];
    }

    public function productionBatch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
