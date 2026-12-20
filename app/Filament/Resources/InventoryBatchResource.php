<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\InventoryBatchResource\Pages;
use App\Models\InventoryBatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class InventoryBatchResource extends Resource
{
    protected static ?string $model = InventoryBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.inventory');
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
            ->defaultSort('expiry_date', 'asc')
            ->columns([
                TextColumn::make('batch_number')->searchable()->badge(),
                TextColumn::make('product.name_ckb')->searchable()->sortable(),
                TextColumn::make('initial_quantity')->numeric(3),
                TextColumn::make('remaining_quantity')->numeric(3)->badge()->color('success'),
                TextColumn::make('unit_cost')
                    ->visible(fn (): bool => auth()->user()?->can('view_purchase_costs') ?? false)
                    ->formatStateUsing(static fn ($state): string => number_format((float) $state, 0).' IQD'),
                TextColumn::make('received_date')->date()->sortable(),
                TextColumn::make('expiry_date')
                    ->date()
                    ->sortable()
                    ->color(static fn ($state): ?string => $state && now()->diffInDays($state, false) <= 7 ? 'danger' : null),
                TextColumn::make('status')->badge(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInventoryBatches::route('/'),
        ];
    }
}
