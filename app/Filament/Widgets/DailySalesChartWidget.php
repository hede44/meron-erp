<?php

namespace App\Filament\Widgets;

use App\Enums\DocumentStatus;
use App\Enums\SaleChannel;
use App\Models\Sale;
use Filament\Widgets\ChartWidget;

class DailySalesChartWidget extends ChartWidget
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return auth()->user()?->can('view_dashboard') ?? false;
    }

    public function getHeading(): string
    {
        return __('erp.dashboard.retail_vs_wholesale');
    }

    protected function getData(): array
    {
        $fromDate = now()->subDays(6)->toDateString();

        $rows = Sale::query()
            ->where('status', DocumentStatus::Confirmed->value)
            ->whereDate('sale_date', '>=', $fromDate)
            ->selectRaw('DATE(sale_date) as day, channel, SUM(total_amount) as total')
            ->groupByRaw('DATE(sale_date), channel')
            ->get()
            ->groupBy('day');

        $labels = [];
        $retailData = [];
        $wholesaleData = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $labels[] = $date;
            $dayRows = $rows->get($date, collect());

            $retailData[] = (int) ($dayRows->firstWhere('channel', SaleChannel::RetailPos->value)?->total ?? 0);
            $wholesaleData[] = (int) ($dayRows->firstWhere('channel', SaleChannel::Wholesale->value)?->total ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => __('erp.dashboard.retail_sales'),
                    'data' => $retailData,
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.2)',
                ],
                [
                    'label' => __('erp.dashboard.wholesale_sales'),
                    'data' => $wholesaleData,
                    'borderColor' => '#0ea5e9',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.2)',
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
