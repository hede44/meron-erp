<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\CashRegisterSessionResource\Pages;
use App\Models\CashRegisterSession;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CashRegisterSessionResource extends Resource
{
    protected static ?string $model = CashRegisterSession::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.cash_registers');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.cash_registers');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('open_close_cash_register') || auth()->user()?->can('manage_cash_registers');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#')->badge()->sortable(),
                TextColumn::make('cashRegister.name')->searchable(),
                TextColumn::make('user.name')->label(__('erp.fields.causer'))->searchable(),
                TextColumn::make('opened_at')->dateTime()->sortable(),
                TextColumn::make('closed_at')->dateTime()->placeholder('-'),
                TextColumn::make('opening_balance')->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('expected_closing_balance')->formatStateUsing(static fn ($state): string => $state !== null ? Money::format((int) $state) : '-'),
                TextColumn::make('actual_counted_cash')->formatStateUsing(static fn ($state): string => $state !== null ? Money::format((int) $state) : '-'),
                TextColumn::make('discrepancy_amount')
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state))
                    ->color(static fn ($state): string => (int) $state === 0 ? 'success' : 'danger'),
                TextColumn::make('status')->badge(),
            ])
            ->recordActions([
                Action::make('print_z_report')
                    ->label(fn (): string => app()->getLocale() === 'ckb' ? 'چاپکردنی کۆتایی ڕۆژ' : 'Print EOD Receipt')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(static fn (CashRegisterSession $record): string => route('erp.shift.receipt', ['session' => $record->id]))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCashRegisterSessions::route('/'),
        ];
    }
}
