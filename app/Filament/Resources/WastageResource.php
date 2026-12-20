<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\WastageResource\Pages;
use App\Models\Product;
use App\Models\Wastage;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class WastageResource extends Resource
{
    protected static ?string $model = Wastage::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-trash';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Production;

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.waste_losses');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.waste_losses');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('record_wastage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('product_id')
                    ->label(__('erp.nav_items.products'))
                    ->options(fn (): array => Product::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                    ->searchable()
                    ->required(),
                TextInput::make('quantity')->label(__('erp.fields.waste_kg'))->numeric()->step('0.001')->minValue(0.001)->required(),
                Select::make('reason')
                    ->label(__('erp.fields.reason'))
                    ->options([
                        'spoiled' => app()->getLocale() === 'ckb' ? 'گۆشتی تێکچوو' : 'Spoiled Meat',
                        'expired' => app()->getLocale() === 'ckb' ? 'بەسەرچوو' : 'Expired Product',
                        'cutting_loss' => app()->getLocale() === 'ckb' ? 'بەفیڕۆچوونی بڕین' : 'Cutting Loss',
                        'non_sellable_bones' => app()->getLocale() === 'ckb' ? 'ئێسکی نافرۆشرێت' : 'Non-Sellable Bones',
                        'damaged' => app()->getLocale() === 'ckb' ? 'زیانلێکەوتوو' : 'Damaged Product',
                        'weight_loss' => app()->getLocale() === 'ckb' ? 'کەمبوونەوەی کێش' : 'Weight Loss',
                        'inventory_discrepancy' => app()->getLocale() === 'ckb' ? 'جیاوازی کۆگا' : 'Inventory Discrepancy',
                    ])
                    ->required(),
                Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('wastage_date')->date()->sortable(),
                TextColumn::make('product.name_ckb')->searchable(),
                TextColumn::make('quantity')->numeric(3),
                TextColumn::make('reason')->badge()->color('danger'),
                TextColumn::make('total_cost')
                    ->visible(fn (): bool => auth()->user()?->can('view_purchase_costs') ?? false)
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                IconColumn::make('is_embedded_in_production_cost')->label('Embedded')->boolean(),
                TextColumn::make('responsibleUser.name')->toggleable(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWastages::route('/'),
            'create' => Pages\CreateWastage::route('/create'),
        ];
    }
}
