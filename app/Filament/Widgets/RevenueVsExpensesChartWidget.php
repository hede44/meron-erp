<?php

namespace App\Filament\Widgets;

use App\Domain\Reporting\FinancialReportService;
use Filament\Widgets\ChartWidget;

class RevenueVsExpensesChartWidget extends ChartWidget
{
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return (auth()->user()?->can('view_dashboard') ?? false)
            && (auth()->user()?->can('view_profit') ?? false);
    }

    public function getHeading(): string
    {
        return __('erp.dashboard.revenue_vs_expenses');
    }

    protected function getData(): array
    {
        $reports = app(FinancialReportService::class);
        $labels = [];
        $revenue = [];
        $expenses = [];
        $grossProfit = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $labels[] = $month->format('Y-m');
            $pnl = $reports->profitAndLoss(
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            );
            $revenue[] = $pnl['net_sales_revenue'];
            $expenses[] = $pnl['operating_expenses'];
            $grossProfit[] = $pnl['gross_profit'];
        }

        return [
            'datasets' => [
                [
                    'label' => __('erp.dashboard.net_sales'),
                    'data' => $revenue,
                    'borderColor' => '#10b981',
                ],
                [
                    'label' => __('erp.dashboard.gross_profit'),
                    'data' => $grossProfit,
                    'borderColor' => '#3b82f6',
                ],
                [
                    'label' => __('erp.dashboard.operating_expenses'),
                    'data' => $expenses,
                    'borderColor' => '#f43f5e',
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
