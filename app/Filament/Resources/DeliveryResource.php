<?php

namespace App\Filament\Resources;

use App\Enums\NavigationGroup;
use App\Filament\Resources\DeliveryResource\Pages;
use App\Models\Branch;
use App\Models\Delivery;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DeliveryResource extends Resource
{
    protected static ?string $model = Delivery::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.deliveries');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.deliveries');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('manage_deliveries') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('branch_id')->default(fn () => Branch::query()->where('is_default', true)->value('id'))->options(fn () => Branch::query()->pluck('name_ckb', 'id')->all())->required(),
                Select::make('sale_id')->relationship('sale', 'invoice_number')->searchable()->preload()->required(),
                Select::make('customer_id')->relationship('customer', 'business_name')->searchable()->preload(),
                Select::make('status')->options([
                    'pending' => 'Pending',
                    'dispatched' => 'Dispatched',
                    'delivered' => 'Delivered',
                    'failed' => 'Failed',
                ])->default('pending')->required(),
                TextInput::make('driver_name'),
                TextInput::make('driver_phone')->tel(),
                TextInput::make('vehicle_info'),
                TextInput::make('delivery_address'),
                DateTimePicker::make('dispatched_at'),
                DateTimePicker::make('delivered_at'),
                Textarea::make('notes')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('sale.invoice_number')->badge()->searchable(),
                TextColumn::make('customer.business_name')->searchable(),
                TextColumn::make('driver_name'),
                TextColumn::make('status')->badge(),
                TextColumn::make('delivered_at')->dateTime()->placeholder('-'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeliveries::route('/'),
            'create' => Pages\CreateDelivery::route('/create'),
            'edit' => Pages\EditDelivery::route('/{record}/edit'),
        ];
    }
}
