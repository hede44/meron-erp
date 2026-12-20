<?php

namespace App\Filament\Widgets;

use App\Domain\Currency\ExchangeRateService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

class ExchangeRateWidget extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.exchange-rate-widget';

    public static function canView(): bool
    {
        return auth()->user()?->can('view_exchange_rates') ?? true;
    }

    public function refreshRate(ExchangeRateService $service): void
    {
        abort_unless(auth()->user()?->can('refresh_exchange_rates'), 403);

        try {
            $service->fetchLatestRate();

            Notification::make()
                ->title(__('erp.exchange_rate.refreshed'))
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getViewData(): array
    {
        return [
            'statusData' => app(ExchangeRateService::class)->getStatus(),
            'canRefresh' => auth()->user()?->can('refresh_exchange_rates') ?? false,
        ];
    }
}
