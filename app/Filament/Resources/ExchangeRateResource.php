<?php

namespace App\Filament\Resources;

use App\Domain\Currency\ExchangeRateService;
use App\Enums\NavigationGroup;
use App\Filament\Resources\ExchangeRateResource\Pages;
use App\Models\ExchangeRate;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ExchangeRateResource extends Resource
{
    protected static ?string $model = ExchangeRate::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('erp.exchange_rate.history');
    }

    public static function getModelLabel(): string
    {
        return __('erp.exchange_rate.history');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_exchange_rates') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('source_observed_at', 'desc')
            ->columns([
                TextColumn::make('source_observed_at')->label(__('erp.exchange_rate.observed_at'))->dateTime()->sortable(),
                TextColumn::make('location')->badge(),
                TextColumn::make('quoted_value')->label(__('erp.exchange_rate.per_100_usd'))->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('rate_per_unit')->label(__('erp.exchange_rate.per_1_usd'))->suffix(' IQD'),
                TextColumn::make('provider')->badge()->color('info'),
                TextColumn::make('fetched_at')->label(__('erp.exchange_rate.synced_at'))->dateTime(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExchangeRates::route('/'),
        ];
    }
}
