<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\RecipeResource\Pages;
use App\Models\Recipe;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RecipeResource extends Resource
{
    protected static ?string $model = Recipe::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Production;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.recipes');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.recipes');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_recipes') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('output_product_id')->relationship('outputProduct', 'name_ckb')->searchable()->preload()->required(),
                TextInput::make('expected_yield_quantity')->numeric()->step('0.001')->default(1)->required(),
                TextInput::make('name_ckb')->label('کوردی')->required(),
                TextInput::make('name_en')->label('English')->required(),
                TextInput::make('name_ar')->label('العربية'),
                Toggle::make('is_made_to_order_default')->default(false),
                Toggle::make('is_active')->default(true),
                Textarea::make('notes')->columnSpanFull(),
            ]),
            Section::make('Ingredients')->schema([
                Repeater::make('items')
                    ->relationship()
                    ->schema([
                        Select::make('ingredient_product_id')->relationship('ingredient', 'name_ckb')->searchable()->preload()->required(),
                        TextInput::make('quantity')->numeric()->step('0.001')->required(),
                        Select::make('unit_id')->relationship('ingredient.baseUnit', 'name_ckb')->required(),
                    ])
                    ->columns(3),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_ckb')->searchable()->sortable(),
                TextColumn::make('outputProduct.name_ckb'),
                TextColumn::make('expected_yield_quantity')->numeric(3),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRecipes::route('/'),
            'create' => Pages\CreateRecipe::route('/create'),
            'edit' => Pages\EditRecipe::route('/{record}/edit'),
        ];
    }
}
