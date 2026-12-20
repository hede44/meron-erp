<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\StockCountResource\Pages;
use App\Models\Branch;
use App\Models\StockCount;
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

class StockCountResource extends Resource
{
    protected static ?string $model = StockCount::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Management;

    protected static ?int $navigationSort = 7;

    public static function getNavigationLabel(): string
    {
        return 'Stock Counts';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_stock_counts') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('count_number')->default(fn (): string => 'SC-'.now()->format('Ymd-His'))->required()->unique(ignoreRecord: true),
                DatePicker::make('count_date')->default(now()->toDateString())->required(),
                Select::make('branch_id')->default(fn () => Branch::query()->where('is_default', true)->value('id'))->options(fn () => Branch::query()->pluck('name_ckb', 'id')->all())->required(),
                Select::make('status')->options(['draft' => 'Draft', 'pending_approval' => 'Pending Approval', 'approved' => 'Approved'])->default('pending_approval')->required(),
                Textarea::make('notes')->columnSpanFull(),
            ]),
            Section::make('Counted Items')->schema([
                Repeater::make('items')
                    ->relationship()
                    ->schema([
                        Select::make('product_id')->relationship('product', 'name_ckb')->searchable()->preload()->required(),
                        TextInput::make('system_quantity')->numeric()->step('0.001')->default(0)->required(),
                        TextInput::make('counted_quantity')->numeric()->step('0.001')->default(0)->required(),
                        TextInput::make('variance_quantity')->numeric()->step('0.001')->default(0)->required(),
                        TextInput::make('unit_cost')->numeric()->default(0)->required(),
                        TextInput::make('variance_value')->numeric()->integer()->default(0)->required(),
                        TextInput::make('reason'),
                    ])
                    ->columns(4),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('count_number')->badge()->searchable(),
                TextColumn::make('count_date')->date()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('creator.name'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockCounts::route('/'),
            'create' => Pages\CreateStockCount::route('/create'),
        ];
    }
}
