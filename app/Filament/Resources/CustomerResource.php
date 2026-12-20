<?php

namespace App\Filament\Resources;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\NavigationGroup;
use App\Filament\Resources\CustomerResource\Pages;
use App\Models\Customer;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.restaurants');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.restaurants');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_customers') || auth()->user()?->can('manage_customers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('business_name')->label(__('erp.customer_fields.business_name'))->required(),
                TextInput::make('phone')->label(__('erp.customer_fields.phone'))->tel(),
                Select::make('customer_type')->label(__('erp.customer_fields.customer_type'))->options(CustomerType::class)->default(CustomerType::Restaurant->value)->required(),
                TextInput::make('credit_limit')->label(__('erp.customer_fields.credit_limit'))->helperText(__('erp.customer_fields.credit_limit_help'))->numeric()->integer()->default(0)->suffix('IQD'),
            ]),
            Section::make(__('erp.fields.optional_details'))
                ->collapsed()
                ->columns(2)
                ->schema([
                    TextInput::make('code')
                        ->label(__('erp.customer_fields.code'))
                        ->helperText(__('erp.customer_fields.code_help'))
                        ->default(static fn (): string => self::nextCustomerCode())
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(32),
                    Select::make('status')->label(__('erp.customer_fields.status'))->options(CustomerStatus::class)->default(CustomerStatus::Active->value)->required(),
                    TextInput::make('contact_person')->label(__('erp.customer_fields.contact_person')),
                    TextInput::make('payment_terms_days')->label(__('erp.customer_fields.payment_terms_days'))->helperText(__('erp.customer_fields.payment_terms_help'))->numeric()->integer()->default(0),
                    TextInput::make('opening_balance')->label(__('erp.customer_fields.opening_balance'))->helperText(__('erp.customer_fields.opening_balance_help'))->numeric()->integer()->default(0)->suffix('IQD'),
                    TextInput::make('address')->label(__('erp.customer_fields.address'))->columnSpanFull(),
                    Textarea::make('notes')->label(__('erp.customer_fields.notes'))->columnSpanFull(),
                ]),
            Section::make(__('erp.nav_items.customer_prices'))
                ->collapsed()
                ->schema([
                    Repeater::make('agreedPrices')
                        ->relationship()
                        ->schema([
                            Select::make('product_id')->label(__('erp.customer_fields.product'))->relationship('product', 'name_ckb')->searchable()->preload()->required(),
                            TextInput::make('agreed_price')->label(__('erp.customer_fields.agreed_price'))->numeric()->integer()->required()->suffix('IQD'),
                        ])
                        ->columns(2)
                        ->defaultItems(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('erp.customer_fields.code'))->badge()->searchable(),
                TextColumn::make('business_name')->label(__('erp.customer_fields.business_name'))->searchable()->sortable(),
                TextColumn::make('customer_type')->label(__('erp.customer_fields.customer_type'))->badge(),
                TextColumn::make('phone')->label(__('erp.customer_fields.phone'))->searchable(),
                TextColumn::make('current_balance')
                    ->label(__('erp.customer_fields.outstanding_debt'))
                    ->state(static fn (Customer $record): string => Money::format($record->current_balance))
                    ->badge()
                    ->color(static fn (Customer $record): string => $record->current_balance > 0 ? 'danger' : 'success'),
                TextColumn::make('credit_limit')->label(__('erp.customer_fields.credit_limit'))->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('status')->label(__('erp.customer_fields.status'))->badge(),
            ])
            ->filters([
                SelectFilter::make('customer_type')->label(__('erp.customer_fields.customer_type'))->options(CustomerType::class),
                SelectFilter::make('status')->label(__('erp.customer_fields.status'))->options(CustomerStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('detailed_statement')
                    ->label(__('erp.customer_fields.statement'))
                    ->icon('heroicon-o-document-text')
                    ->url(static fn (Customer $record): string => route('erp.statement.print', ['customer' => $record->id, 'type' => 'detailed']))
                    ->openUrlInNewTab(),
            ]);
    }

    /**
     * Next sequential customer code, e.g. `CUS-0001`. Includes soft-deleted rows so codes are never reused.
     */
    public static function nextCustomerCode(): string
    {
        $lastNumber = Customer::withTrashed()
            ->where('code', 'like', 'CUS-%')
            ->pluck('code')
            ->map(static fn (string $code): int => preg_match('/^CUS-(\d+)$/', $code, $matches) ? (int) $matches[1] : 0)
            ->max() ?? 0;

        return 'CUS-'.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
