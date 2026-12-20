<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\ProductionBatchResource\Pages;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Recipe;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ProductionBatchResource extends Resource
{
    protected static ?string $model = ProductionBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Production;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.production_batches');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.production_batches');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_production_batch') || auth()->user()?->can('record_meat_cutting');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                Select::make('batch_type')
                    ->label(__('erp.fields.section'))
                    ->options([
                        'processing' => __('erp.nav_items.meat_processing'),
                        'meat_cutting' => __('erp.nav_items.meat_cutting'),
                    ])
                    ->default('processing')
                    ->required(),
                Select::make('recipe_id')
                    ->label(__('erp.nav_items.recipes'))
                    ->options(fn (): array => Recipe::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                    ->searchable()
                    ->nullable(),
                TextInput::make('waste_weight')->label(__('erp.fields.waste_kg'))->numeric()->step('0.001')->nullable(),
            ]),
            Section::make(__('erp.nav_items.meat_processing'))->schema([
                Repeater::make('inputs_data')
                    ->label(app()->getLocale() === 'ckb' ? 'ماددە خاوە بەکارهاتووەکان' : 'Raw Inputs Consumed')
                    ->schema([
                        Select::make('product_id')
                            ->label(__('erp.nav_items.products'))
                            ->options(fn (): array => Product::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                            ->searchable()
                            ->required(),
                        TextInput::make('base_quantity')->label(__('erp.fields.meat_weight_kg'))->numeric()->step('0.001')->minValue(0.001)->required(),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->required(),
                Repeater::make('outputs_data')
                    ->label(app()->getLocale() === 'ckb' ? 'بەرهەمی ئامادەکراو / بڕاو' : 'Outputs Produced')
                    ->schema([
                        Select::make('product_id')
                            ->label(__('erp.nav_items.products'))
                            ->options(fn (): array => Product::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                            ->searchable()
                            ->required(),
                        TextInput::make('base_quantity')->label(__('erp.fields.production_output_kg'))->numeric()->step('0.001')->minValue(0.001)->required(),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->required(),
            ]),
            Section::make(__('erp.fields.optional_details'))
                ->collapsed()
                ->columns(2)
                ->schema([
                    DatePicker::make('production_date')->label(__('erp.fields.date'))->default(now()->toDateString())->required(),
                    Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('batch_number')->badge()->searchable(),
                TextColumn::make('batch_type')->badge(),
                TextColumn::make('production_date')->date()->sortable(),
                TextColumn::make('total_input_weight')->numeric(3)->suffix(' kg'),
                TextColumn::make('total_output_weight')->numeric(3)->suffix(' kg'),
                TextColumn::make('waste_weight')->numeric(3)->suffix(' kg'),
                TextColumn::make('yield_percentage')->suffix('%')->badge()->color('success'),
                TextColumn::make('total_input_cost')
                    ->visible(fn (): bool => auth()->user()?->can('view_purchase_costs') ?? false)
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProductionBatches::route('/'),
            'create' => Pages\CreateProductionBatch::route('/create'),
        ];
    }
}
