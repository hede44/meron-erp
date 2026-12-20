<?php

namespace App\Filament\Pages;

use App\Domain\Inventory\MeatStockPoolService;
use App\Enums\DocumentStatus;
use App\Enums\NavigationGroup;
use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\Purchase;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class InventoryDashboardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.inventory-dashboard-page';

    public ?int $yieldPurchaseId = null;

    public string $yieldUsableKg = '';

    public string $yieldCarcassKg = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.inventory_dashboard');
    }

    public function getTitle(): string
    {
        return __('erp.quick_actions.inventory');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_inventory') ?? false;
    }

    public function openYieldForm(int $purchaseId): void
    {
        $this->yieldPurchaseId = $purchaseId;
        $this->yieldUsableKg = '';
        $this->yieldCarcassKg = '';
    }

    public function submitMarketYield(MeatStockPoolService $poolService): void
    {
        if (! $this->yieldPurchaseId) {
            return;
        }

        try {
            $purchase = Purchase::query()->findOrFail($this->yieldPurchaseId);
            $poolService->recordMarketPurchaseYield($purchase, [
                'usable_weight_kg' => $this->yieldUsableKg,
                'carcass_weight_kg' => $this->yieldCarcassKg ?: null,
            ]);

            Notification::make()
                ->title(__('erp.messages.saved_successfully'))
                ->success()
                ->send();

            $this->yieldPurchaseId = null;
            $this->yieldUsableKg = '';
            $this->yieldCarcassKg = '';
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getDashboardDataProperty(): array
    {
        $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id') ?? 1;
        $pools = app(MeatStockPoolService::class)->poolDashboardSummary($branchId);

        $individualProducts = Product::query()
            ->with(['baseUnit', 'category'])
            ->where('track_inventory', true)
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->where('inventory_mode', 'individual')
                    ->orWhereNull('meat_stock_pool_id');
            })
            ->get()
            ->map(function (Product $p) use ($branchId): array {
                $qty = $p->getCurrentStock($branchId);
                $val = Money::multiplyToIqd($qty, (string) $p->average_cost);

                return [
                    'product' => $p,
                    'remaining' => $qty,
                    'unit' => $p->baseUnit?->localized_symbol ?? '',
                    'avg_cost' => (string) $p->average_cost,
                    'last_cost' => (string) $p->last_purchase_cost,
                    'value' => $val,
                    'is_low' => bccomp($qty, (string) $p->min_stock_level, 3) <= 0,
                ];
            });

        $expiringBatches = InventoryBatch::query()
            ->with(['product', 'meatStockPool'])
            ->where('branch_id', $branchId)
            ->where('status', 'active')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(7)->toDateString())
            ->orderBy('expiry_date')
            ->limit(15)
            ->get();

        $unprocessedMarketPurchases = Purchase::query()
            ->with(['meatStockPool', 'items'])
            ->where('status', DocumentStatus::Confirmed->value)
            ->where('is_yield_processed', false)
            ->orderByDesc('purchase_date')
            ->get();

        $totalValue = collect($pools)->sum('inventory_value')
            + $individualProducts->sum('value')
            + $unprocessedMarketPurchases->sum(fn (Purchase $p): int => $p->total_amount + $p->acquisition_expenses_total);

        return [
            'pools' => $pools,
            'individual_products' => $individualProducts,
            'expiring_batches' => $expiringBatches,
            'unprocessed_market_purchases' => $unprocessedMarketPurchases,
            'total_value' => $totalValue,
        ];
    }
}
