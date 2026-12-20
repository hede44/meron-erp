<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\UnitResource\Pages;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.units');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.units');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_units') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('code')->required()->unique(ignoreRecord: true),
                TextInput::make('name_ckb')->label('کوردی')->required(),
                TextInput::make('name_en')->label('English')->required(),
                TextInput::make('name_ar')->label('العربية'),
                TextInput::make('symbol_ckb')->required(),
                TextInput::make('symbol_en')->required(),
                Toggle::make('is_weight')->default(false),
                Toggle::make('allow_decimal')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->badge()->sortable(),
                TextColumn::make('name_ckb')->label('کوردی')->searchable(),
                TextColumn::make('name_en')->label('English')->searchable(),
                IconColumn::make('is_weight')->boolean(),
                IconColumn::make('allow_decimal')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUnits::route('/'),
            'create' => Pages\CreateUnit::route('/create'),
            'edit' => Pages\EditUnit::route('/{record}/edit'),
        ];
    }
}
