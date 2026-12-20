<?php

namespace App\Filament\Pages;

use App\Domain\Reporting\FinancialReportService;
use App\Enums\NavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class ReportsCenterPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.reports-center-page';

    public string $preset = 'today';

    public string $fromDate = '';

    public string $toDate = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.reports_center');
    }

    public function getTitle(): string
    {
        return __('erp.quick_actions.reports');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->can('view_financial_reports') || $user?->can('export_reports') || false;
    }

    public function mount(): void
    {
        $this->applyPreset('today');
    }

    public function applyPreset(string $preset): void
    {
        $this->preset = $preset;

        match ($preset) {
            'today', 'daily' => [$this->fromDate, $this->toDate] = [now()->toDateString(), now()->toDateString()],
            'yesterday' => [$this->fromDate, $this->toDate] = [now()->subDay()->toDateString(), now()->subDay()->toDateString()],
            'weekly' => [$this->fromDate, $this->toDate] = [now()->startOfWeek()->toDateString(), now()->toDateString()],
            'monthly' => [$this->fromDate, $this->toDate] = [now()->startOfMonth()->toDateString(), now()->toDateString()],
            'annual' => [$this->fromDate, $this->toDate] = [now()->startOfYear()->toDateString(), now()->toDateString()],
            default => null,
        };
    }

    public function updatedFromDate(): void
    {
        $this->preset = 'custom';
    }

    public function updatedToDate(): void
    {
        $this->preset = 'custom';
    }

    public function getReportDataProperty(): array
    {
        $from = $this->fromDate ?: now()->toDateString();
        $to = $this->toDate ?: now()->toDateString();

        return app(FinancialReportService::class)->comprehensiveBusinessReport($from, $to);
    }
}
