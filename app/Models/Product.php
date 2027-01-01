<?php

namespace App\Models;

use App\Enums\InventoryMode;
use App\Enums\ProductType;
use App\Support\LocaleHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Product extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'sku',
        'primary_barcode',
        'name_ckb',
        'name_en',
        'name_ar',
        'category_id',
        'meat_stock_pool_id',
        'inventory_mode',
        'subcategory_id',
        'brand',
        'product_type',
        'base_unit_id',
        'default_purchase_unit_id',
        'default_selling_unit_id',
        'average_cost',
        'last_purchase_cost',
        'retail_price',
        'wholesale_price',
        'min_selling_price',
        'min_stock_level',
        'track_inventory',
        'track_expiry',
        'track_batches',
        'is_made_to_order',
        'recipe_id',
        'show_in_pos_quick',
        'image_path',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'inventory_mode' => InventoryMode::class,
            'average_cost' => 'decimal:4',
            'last_purchase_cost' => 'decimal:4',
            'retail_price' => 'integer',
            'wholesale_price' => 'integer',
            'min_selling_price' => 'integer',
            'min_stock_level' => 'decimal:3',
            'track_inventory' => 'boolean',
            'track_expiry' => 'boolean',
            'track_batches' => 'boolean',
            'is_made_to_order' => 'boolean',
            'show_in_pos_quick' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getLocalizedNameAttribute(): string
    {
        return LocaleHelper::localizedField($this, 'name');
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http')) {
            return $this->image_path;
        }

        if (str_starts_with($this->image_path, 'images/')) {
            return asset($this->image_path);
        }

        if (is_file(public_path('storage/'.$this->image_path))) {
            return asset('storage/'.$this->image_path);
        }

        if (str_starts_with($this->image_path, 'products/') && is_file(public_path('images/'.$this->image_path))) {
            return asset('images/'.$this->image_path);
        }

        return asset('storage/'.$this->image_path);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function meatStockPool(): BelongsTo
    {
        return $this->belongsTo(MeatStockPool::class);
    }

    public function priceHistories(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class);
    }

    public function usesSharedPool(): bool
    {
        $mode = $this->inventory_mode instanceof InventoryMode
            ? $this->inventory_mode
            : InventoryMode::tryFrom((string) $this->inventory_mode);

        return $mode === InventoryMode::SharedPool && $this->meat_stock_pool_id !== null;
    }

    public static function defaultPoolIdForCategory(?int $categoryId): ?int
    {
        if (! $categoryId) {
            return null;
        }

        $category = Category::query()->with('parent')->find($categoryId);
        if (! $category) {
            return null;
        }

        $slug = strtolower((string) ($category->slug ?: $category->parent?->slug ?: ''));
        $haystack = mb_strtolower(trim("{$slug} {$category->name_ckb} {$category->name_en} {$category->name_ar} {$category->parent?->name_ckb} {$category->parent?->name_en}"));

        $poolCode = match (true) {
            $slug === 'lamb'
                || str_contains($haystack, 'بەرخ')
                || str_contains($haystack, 'lamb')
                || str_contains($haystack, 'غنم') => 'POOL-LAMB',
            $slug === 'sheep'
                || str_contains($haystack, 'مەڕ')
                || str_contains($haystack, 'sheep')
                || str_contains($haystack, 'ضأن') => 'POOL-SHEEP',
            $slug === 'beef'
                || str_contains($haystack, 'گۆلک')
                || str_contains($haystack, 'گوێرەکە')
                || str_contains($haystack, 'مانگا')
                || str_contains($haystack, 'veal')
                || str_contains($haystack, 'beef')
                || str_contains($haystack, 'عجل')
                || str_contains($haystack, 'بقري') => 'POOL-VEAL',
            $slug === 'chicken'
                || str_contains($haystack, 'مریشک')
                || str_contains($haystack, 'chicken')
                || str_contains($haystack, 'دجاج') => 'POOL-CHICKEN',
            default => null,
        };

        if (! $poolCode) {
            return null;
        }

        return MeatStockPool::query()
            ->where('code', $poolCode)
            ->where('is_active', true)
            ->value('id');
    }

    public function effectiveUnitCost(): string
    {
        if ($this->usesSharedPool() && $this->meatStockPool) {
            return (string) $this->meatStockPool->average_cost;
        }

        return (string) $this->average_cost;
    }

    public function effectiveLastPurchaseCost(): string
    {
        if ($this->usesSharedPool() && $this->meatStockPool) {
            return (string) $this->meatStockPool->last_purchase_cost;
        }

        return (string) $this->last_purchase_cost;
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'subcategory_id');
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function defaultPurchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_purchase_unit_id');
    }

    public function defaultSellingUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_selling_unit_id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class);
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
        if ($this->usesSharedPool()) {
            $query = InventoryBatch::query()
                ->where('meat_stock_pool_id', $this->meat_stock_pool_id)
                ->where('status', 'active');

            if ($branchId !== null) {
                $query->where('branch_id', $branchId);
            }

            return number_format((float) $query->sum('remaining_quantity'), 3, '.', '');
        }

        $query = $this->inventoryBatches()->where('status', 'active');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $total = $query->sum('remaining_quantity');

        return number_format((float) $total, 3, '.', '');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name_ckb',
                'name_en',
                'primary_barcode',
                'category_id',
                'meat_stock_pool_id',
                'inventory_mode',
                'default_selling_unit_id',
                'retail_price',
                'wholesale_price',
                'min_selling_price',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
