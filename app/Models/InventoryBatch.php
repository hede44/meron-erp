<?php

namespace App\Models;

use App\Enums\BatchSourceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBatch extends Model
{
    protected $fillable = [
        'branch_id',
        'product_id',
        'meat_stock_pool_id',
        'batch_number',
        'source_type',
        'source_id',
        'received_date',
        'expiry_date',
        'initial_quantity',
        'remaining_quantity',
        'unit_cost',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'source_type' => BatchSourceType::class,
            'received_date' => 'date',
            'expiry_date' => 'date',
            'initial_quantity' => 'decimal:3',
            'remaining_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function meatStockPool(): BelongsTo
    {
        return $this->belongsTo(MeatStockPool::class);
    }
}
