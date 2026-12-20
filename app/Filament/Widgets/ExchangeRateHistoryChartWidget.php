<?php

namespace App\Filament\Widgets;

use App\Domain\Currency\ExchangeRateService;
use Filament\Widgets\ChartWidget;

class ExchangeRateHistoryChartWidget extends ChartWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('view_exchange_rates') || auth()->user()?->can('view_dashboard');
    }

    public function getHeading(): string
    {
        return __('erp.dashboard.exchange_rate_chart');
    }

    protected function getData(): array
    {
        $history = app(ExchangeRateService::class)->getRateHistory(20)->reverse()->values();

        return [
            'datasets' => [
                [
                    'label' => __('erp.exchange_rate.per_100_usd').' (IQD)',
                    'data' => $history->pluck('quoted_value')->all(),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'fill' => true,
                ],
            ],
            'labels' => $history->map(static fn ($row): string => $row->source_observed_at->format('m-d H:i'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
