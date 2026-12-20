<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\CategoryResource\Pages;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.categories');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.categories');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_categories') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name_ckb')->label('Kurdish Name (کوردی)')->required(),
                TextInput::make('name_en')->label('English Name')->required(),
                TextInput::make('name_ar')->label('Arabic Name (العربية)'),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                Select::make('parent_id')->relationship('parent', 'name_ckb')->searchable()->preload(),
                TextInput::make('sort_order')->numeric()->default(0),
                Toggle::make('is_active')->label(__('erp.fields.is_active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name_ckb')->label('کوردی')->searchable()->sortable(),
                TextColumn::make('name_en')->label('English')->searchable()->sortable(),
                TextColumn::make('parent.name_ckb')->label('Parent')->toggleable(),
                TextColumn::make('products_count')->counts('products')->badge(),
                IconColumn::make('is_active')->label(__('erp.fields.is_active'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
