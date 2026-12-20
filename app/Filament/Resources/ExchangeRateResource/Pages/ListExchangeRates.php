<?php

namespace App\Filament\Resources\ExchangeRateResource\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Filament\Resources\ExchangeRateResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListExchangeRates extends ListRecords
{
    protected static string $resource = ExchangeRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh_now')
                ->label(__('erp.actions.refresh_rate'))
                ->icon('heroicon-o-arrow-path')
                ->visible(fn (): bool => auth()->user()?->can('refresh_exchange_rates') ?? false)
                ->action(function (): void {
                    app(ExchangeRateService::class)->fetchLatestRate();
                    Notification::make()->title(__('erp.exchange_rate.refreshed'))->success()->send();
                }),
        ];
    }
}
