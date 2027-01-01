<?php

namespace App\Filament\Resources;

use App\Domain\Currency\ExchangeRateService;
use App\Enums\CurrencyCode;
use App\Enums\NavigationGroup;
use App\Filament\Resources\ExpenseResource\Pages;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.expenses');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.expenses');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return ($user?->can('view_dashboard') ?? false) && ($user?->can('manage_expenses') ?? false);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('expense_category_id')
                    ->label(__('erp.nav_items.expense_categories'))
                    ->options(fn (): array => ExpenseCategory::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('currency_code')
                    ->label(__('erp.fields.currency'))
                    ->options([
                        CurrencyCode::Iqd->value => CurrencyCode::Iqd->getLabel(),
                        CurrencyCode::Usd->value => CurrencyCode::Usd->getLabel(),
                    ])
                    ->default(CurrencyCode::Iqd->value)
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set): void {
                        $code = ($state instanceof CurrencyCode ? $state->value : $state) === 'USD' ? 'USD-CASH' : 'MAIN-CASH';
                        if ($accId = FinancialAccount::query()->where('code', $code)->value('id')) {
                            $set('financial_account_id', $accId);
                        }
                    })
                    ->required(),
                TextInput::make('original_amount')
                    ->label(fn (Get $get): string => (($get('currency_code') instanceof CurrencyCode ? $get('currency_code')->value : $get('currency_code')) === 'USD')
                        ? __('erp.fields.amount_usd')
                        : __('erp.fields.amount_iqd'))
                    ->numeric()
                    ->minValue(0.01)
                    ->live(onBlur: true)
                    ->required()
                    ->suffix(fn (Get $get): string => (($get('currency_code') instanceof CurrencyCode ? $get('currency_code')->value : $get('currency_code')) === 'USD') ? 'USD' : 'IQD'),
                TextInput::make('description')
                    ->label(__('erp.fields.description'))
                    ->required(),
                Placeholder::make('converted_iqd')
                    ->label(__('erp.fields.converted_iqd'))
                    ->visible(fn (Get $get): bool => ($get('currency_code') instanceof CurrencyCode ? $get('currency_code')->value : $get('currency_code')) === 'USD')
                    ->content(function (Get $get): string {
                        $raw = (float) ($get('original_amount') ?? 0);
                        $rate = app(ExchangeRateService::class)->getLatestRate();
                        if (! $rate) {
                            return __('erp.exchange_rate.unavailable');
                        }
                        if ($raw <= 0) {
                            return "1 USD = {$rate->rate_per_unit} IQD";
                        }

                        return Money::format(Money::multiplyToIqd(number_format($raw, 2, '.', ''), (string) $rate->rate_per_unit))." (1$ = {$rate->rate_per_unit})";
                    })
                    ->columnSpanFull(),
            ]),

            Section::make(__('erp.fields.optional_details'))
                ->collapsed()
                ->columns(2)
                ->schema([
                    DatePicker::make('expense_date')->label(__('erp.fields.date'))->default(now()->toDateString())->required(),
                    Select::make('financial_account_id')
                        ->label(__('erp.fields.financial_account'))
                        ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                        ->default(fn () => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'))
                        ->searchable()
                        ->required(),
                    Select::make('payment_method')
                        ->label(__('erp.fields.payment_method'))
                        ->options([
                            'cash' => __('erp.payment_options.pos_cash'),
                            'card' => __('erp.payment_options.pos_card'),
                            'bank_transfer' => __('erp.payment_options.pos_transfer'),
                        ])
                        ->default('cash')
                        ->required(),
                    FileUpload::make('receipt_path')->label(__('erp.fields.receipt'))->directory('expense-receipts'),
                    Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('expense_number')->badge()->searchable(),
                TextColumn::make('expense_date')->date()->sortable(),
                TextColumn::make('category.name_ckb')->label(__('erp.nav_items.expense_categories'))->sortable(),
                TextColumn::make('description')->label(__('erp.fields.description'))->searchable()->limit(40),
                TextColumn::make('currency_code')->badge(),
                TextColumn::make('original_amount')->placeholder('-'),
                TextColumn::make('amount')->label('IQD')->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('financialAccount.name_ckb')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('expense_category_id')->relationship('category', 'name_ckb'),
                SelectFilter::make('currency_code')->options(['IQD' => 'IQD', 'USD' => 'USD']),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenses::route('/'),
            'create' => Pages\CreateExpense::route('/create'),
        ];
    }
}
