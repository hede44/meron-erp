<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPriceHistory extends Model
{
    protected $table = 'customer_price_history';

    protected $fillable = [
        'customer_id',
        'product_id',
        'sale_id',
        'sale_item_id',
        'unit_price',
        'previous_price',
        'sold_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'previous_price' => 'integer',
            'sold_at' => 'datetime',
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

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
