<?php

namespace App\Filament\Pages;

use App\Domain\Reporting\FinancialReportService;
use App\Domain\Reporting\ProfitabilityPerKgService;
use App\Enums\NavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class ProfitabilityPerKgPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 7;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.profitability-per-kg-page';

    public string $fromDate = '';

    public string $toDate = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.profit_per_kg');
    }

    public function getTitle(): string
    {
        return __('erp.reports.profit_per_kg_title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->can('view_profit') || $user?->can('view_financial_reports') || false;
    }

    public function mount(): void
    {
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function getAnalysisProperty(): array
    {
        $from = $this->fromDate ?: now()->startOfMonth()->toDateString();
        $to = $this->toDate ?: now()->toDateString();

        $report = app(ProfitabilityPerKgService::class)->weightBasedReport($from, $to);
        $pnl = app(FinancialReportService::class)->profitAndLoss($from, $to);

        $soldFloat = (float) $report['totals']['sold_kg'];
        $blendedOperatingProfitPerKg = $soldFloat > 0
            ? (int) round($pnl['net_operating_profit'] / $soldFloat)
            : 0;

        return array_merge($report, [
            'blended_net_operating_profit' => $pnl['net_operating_profit'],
            'blended_net_operating_profit_per_kg' => $blendedOperatingProfitPerKg,
        ]);
    }
}
