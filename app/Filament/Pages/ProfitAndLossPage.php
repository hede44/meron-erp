<?php

namespace App\Filament\Pages;

use App\Domain\Reporting\FinancialReportService;
use App\Domain\Reporting\ProfitabilityPerKgService;
use App\Enums\NavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class ProfitAndLossPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.profit-and-loss';

    public string $fromDate = '';

    public string $toDate = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.profit_loss');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.profit_loss');
    }

    public static function canAccess(): bool
    {
        return (auth()->user()?->can('view_financial_reports') ?? false)
            && (auth()->user()?->can('view_profit') ?? false);
    }

    public function mount(): void
    {
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function getViewData(): array
    {
        $service = app(FinancialReportService::class);
        $pnl = $service->profitAndLoss($this->fromDate, $this->toDate);
        $perKg = app(ProfitabilityPerKgService::class)->weightBasedReport($this->fromDate, $this->toDate);

        $soldFloat = (float) ($perKg['totals']['sold_kg'] ?? 0);
        $blendedPerKg = $soldFloat > 0 ? (int) round($pnl['net_operating_profit'] / $soldFloat) : 0;

        return [
            'pnl' => $pnl,
            'reconciliation' => $service->reconciliationReport(),
            'perKg' => $perKg,
            'blendedPerKg' => $blendedPerKg,
        ];
    }
}
