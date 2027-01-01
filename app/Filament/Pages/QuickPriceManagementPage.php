<?php

namespace App\Filament\Pages;

use App\Domain\Pricing\SellingPriceService;
use App\Enums\NavigationGroup;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class QuickPriceManagementPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.quick-price-management-page';

    public string $search = '';

    public string $changeReason = '';

    /** @var array<int, array{retail_price: int, wholesale_price: int, min_selling_price: int}> */
    public array $prices = [];

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.price_management');
    }

    public function getTitle(): string
    {
        return __('erp.quick_actions.price_management');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return ($user?->can('view_dashboard') ?? false)
            && ($user?->can('manage_selling_prices') || $user?->can('manage_products'));
    }

    public function mount(): void
    {
        $this->loadPriceRows();
    }

    public function loadPriceRows(): void
    {
        $this->prices = [];
        foreach (Product::query()->where('is_active', true)->orderBy('id')->get() as $product) {
            $this->prices[$product->id] = [
                'retail_price' => (int) $product->retail_price,
                'wholesale_price' => (int) $product->wholesale_price,
                'min_selling_price' => (int) $product->min_selling_price,
            ];
        }
    }

    public function saveAllPrices(SellingPriceService $service): void
    {
        $updates = [];
        foreach ($this->prices as $productId => $row) {
            $updates[] = [
                'product_id' => (int) $productId,
                'retail_price' => (int) $row['retail_price'],
                'wholesale_price' => (int) $row['wholesale_price'],
                'min_selling_price' => (int) $row['min_selling_price'],
                'reason' => $this->changeReason ?: null,
            ];
        }

        $count = $service->updatePrices($updates);
        $this->changeReason = '';
        $this->loadPriceRows();

        Notification::make()
            ->title(__('erp.messages.saved_successfully')." ({$count})")
            ->success()
            ->send();
    }

    public function getCatalogRowsProperty(): array
    {
        $needle = trim($this->search);

        return Product::query()
            ->with(['meatStockPool', 'baseUnit'])
            ->where('is_active', true)
            ->when($needle !== '', fn ($q) => $q->where(function ($sub) use ($needle): void {
                $sub->where('name_ckb', 'like', "%{$needle}%")
                    ->orWhere('name_en', 'like', "%{$needle}%")
                    ->orWhere('sku', 'like', "%{$needle}%");
            }))
            ->orderBy('id')
            ->get()
            ->map(function (Product $product): array {
                $avgCost = (float) $product->effectiveUnitCost();
                $lastCost = (float) $product->effectiveLastPurchaseCost();
                $editedRetail = (int) ($this->prices[$product->id]['retail_price'] ?? $product->retail_price);
                $profitPerUnit = (int) round($editedRetail - $avgCost);
                $marginPct = $editedRetail > 0 ? round(($profitPerUnit * 100) / $editedRetail, 1) : 0.0;

                return [
                    'product' => $product,
                    'avg_cost' => $avgCost,
                    'last_cost' => $lastCost,
                    'profit_per_unit' => $profitPerUnit,
                    'margin_pct' => $marginPct,
                ];
            })
            ->all();
    }

    public function getRecentHistoriesProperty()
    {
        return ProductPriceHistory::query()
            ->with(['product', 'changedBy'])
            ->orderByDesc('changed_at')
            ->limit(25)
            ->get();
    }
}
