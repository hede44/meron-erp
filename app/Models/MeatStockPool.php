<?php

namespace App\Models;

use App\Support\LocaleHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeatStockPool extends Model
{
    protected $fillable = [
        'code',
        'name_ckb',
        'name_en',
        'name_ar',
        'unit_id',
        'average_cost',
        'last_purchase_cost',
        'min_stock_level',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'average_cost' => 'decimal:4',
            'last_purchase_cost' => 'decimal:4',
            'min_stock_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function getLocalizedNameAttribute(): string
    {
        return LocaleHelper::localizedField($this, 'name');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function inventoryBatches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getCurrentStock(?int $branchId = null): string
    {
        $query = $this->inventoryBatches()->where('status', 'active');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return number_format((float) $query->sum('remaining_quantity'), 3, '.', '');
    }
}
