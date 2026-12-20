<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $fillable = [
        'output_product_id',
        'name_ckb',
        'name_en',
        'name_ar',
        'expected_yield_quantity',
        'is_made_to_order_default',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expected_yield_quantity' => 'decimal:3',
            'is_made_to_order_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function outputProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'output_product_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }
}
