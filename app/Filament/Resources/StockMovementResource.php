<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\StockMovementResource\Pages;
use App\Models\StockMovement;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.stock_movements');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.stock_movements');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_inventory') ?? false;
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
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('product.name_ckb')->searchable()->sortable(),
                TextColumn::make('movement_type')->badge(),
                TextColumn::make('quantity_change')
                    ->numeric(3)
                    ->color(static fn ($state): string => (float) $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('balance_after')->numeric(3),
                TextColumn::make('total_cost')
                    ->visible(fn (): bool => auth()->user()?->can('view_purchase_costs') ?? false)
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('creator.name')->toggleable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockMovements::route('/'),
        ];
    }
}
