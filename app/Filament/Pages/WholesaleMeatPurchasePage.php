<?php

namespace App\Filament\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Purchasing\BulkMeatPurchaseService;
use App\Enums\CurrencyCode;
use App\Enums\NavigationGroup;
use App\Enums\ProductType;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use UnitEnum;

class WholesaleMeatPurchasePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Purchases;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.wholesale-meat-purchase';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $idempotencyKey = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.wholesale_meat_purchases');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.wholesale_meat_purchases');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_bulk_meat_purchase') ?? false;
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $defaultAccount = FinancialAccount::query()->where('code', 'MAIN-CASH')->first();

        $this->form->fill([
            'currency_code' => CurrencyCode::Iqd->value,
            'payment_mode' => 'paid_all',
            'purchase_date' => now()->toDateString(),
            'paid_amount_original' => 0,
            'financial_account_id' => $defaultAccount?->id,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        Select::make('product_id')
                            ->label(__('erp.nav_items.products'))
                            ->options(fn (): array => Product::query()
                                ->whereIn('product_type', [ProductType::WeightBased->value, ProductType::RawMaterial->value])
                                ->where('is_active', true)
                                ->pluck('name_ckb', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('supplier_id')
                            ->label(__('erp.nav_items.suppliers'))
                            ->options(fn (): array => Supplier::query()->where('status', 'active')->pluck('name', 'id')->all())
                            ->searchable()
                            ->nullable(),
                        TextInput::make('total_weight_kg')
                            ->label(__('erp.fields.meat_weight_kg'))
                            ->numeric()
                            ->step('0.001')
                            ->minValue(0.001)
                            ->live()
                            ->required()
                            ->suffix('کگم'),
                        Select::make('currency_code')
                            ->label(__('erp.fields.currency'))
                            ->options([
                                CurrencyCode::Iqd->value => CurrencyCode::Iqd->getLabel(),
                                CurrencyCode::Usd->value => CurrencyCode::Usd->getLabel(),
                            ])
                            ->default(CurrencyCode::Iqd->value)
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set): void {
                                $code = $state === 'USD' ? 'USD-CASH' : 'MAIN-CASH';
                                if ($id = FinancialAccount::query()->where('code', $code)->value('id')) {
                                    $set('financial_account_id', $id);
                                }
                            })
                            ->required(),
                        TextInput::make('total_price_original')
                            ->label(fn (Get $get): string => $get('currency_code') === 'USD'
                                ? __('erp.fields.total_price_usd')
                                : __('erp.fields.total_price'))
                            ->numeric()
                            ->minValue(0.01)
                            ->live()
                            ->required()
                            ->suffix(fn (Get $get): string => $get('currency_code') === 'USD' ? 'USD' : 'IQD'),
                        Select::make('payment_mode')
                            ->label(__('erp.fields.payment_method'))
                            ->options([
                                'paid_all' => app()->getLocale() === 'ckb' ? 'هەموویم داوە (پارەی تەواو)' : 'Paid in Full',
                                'partial' => app()->getLocale() === 'ckb' ? 'بەشێکی دراوە' : 'Partial Payment',
                                'unpaid' => app()->getLocale() === 'ckb' ? 'بە قەرز (نەدراوە)' : 'Unpaid (Credit)',
                            ])
                            ->default('paid_all')
                            ->live()
                            ->required(),
                        TextInput::make('paid_amount_original')
                            ->label(fn (Get $get): string => $get('currency_code') === 'USD'
                                ? __('erp.fields.paid_now_usd')
                                : __('erp.fields.paid_now'))
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->live()
                            ->visible(fn (Get $get): bool => ($get('payment_mode') ?? 'paid_all') === 'partial')
                            ->suffix(fn (Get $get): string => $get('currency_code') === 'USD' ? 'USD' : 'IQD'),
                        Placeholder::make('calculated_cost_per_kg')
                            ->label(__('erp.fields.cost_per_kg'))
                            ->content(function (Get $get): string {
                                $weight = (float) ($get('total_weight_kg') ?? 0);
                                $rawTotal = (float) ($get('total_price_original') ?? 0);
                                if ($weight <= 0 || $rawTotal <= 0) {
                                    return '-';
                                }

                                $totalIqd = (int) round($rawTotal);
                                if ($get('currency_code') === 'USD') {
                                    $rate = app(ExchangeRateService::class)->getLatestRate();
                                    if (! $rate) {
                                        return __('erp.exchange_rate.unavailable');
                                    }
                                    $totalIqd = Money::multiplyToIqd(number_format($rawTotal, 2, '.', ''), (string) $rate->rate_per_unit);
                                }

                                $perKg = Money::divideUnitCost($totalIqd, number_format($weight, 3, '.', ''));

                                return Money::format((int) round((float) $perKg)).' / کگم';
                            }),
                        Placeholder::make('auto_exchange_rate')
                            ->label(__('erp.exchange_rate.title'))
                            ->visible(fn (Get $get): bool => $get('currency_code') === 'USD')
                            ->content(function (): string {
                                $rate = app(ExchangeRateService::class)->getLatestRate();

                                return $rate
                                    ? "1 USD = {$rate->rate_per_unit} IQD (100 USD = ".number_format($rate->quoted_value).' IQD)'
                                    : __('erp.exchange_rate.unavailable');
                            }),
                    ]),
                Section::make(__('erp.fields.optional_details'))
                    ->collapsed()
                    ->columns(3)
                    ->schema([
                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                            ->searchable(),
                        DatePicker::make('purchase_date')->label(__('erp.fields.date'))->required(),
                        DatePicker::make('expiry_date')->label(__('erp.fields.expiry_date'))->nullable(),
                        Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }

    public function confirmPurchase(BulkMeatPurchaseService $service): void
    {
        abort_unless(auth()->user()?->can('create_bulk_meat_purchase'), 403);

        $state = $this->form->getState();
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            $paidOriginal = match ($state['payment_mode'] ?? 'paid_all') {
                'paid_all' => $state['total_price_original'],
                'unpaid' => 0,
                default => $state['paid_amount_original'] ?? 0,
            };

            $purchase = $service->confirm([
                'branch_id' => $branchId,
                'product_id' => (int) $state['product_id'],
                'supplier_id' => $state['supplier_id'] ? (int) $state['supplier_id'] : null,
                'total_weight_kg' => $state['total_weight_kg'],
                'currency_code' => $state['currency_code'],
                'total_price_original' => $state['total_price_original'],
                'paid_amount_original' => $paidOriginal,
                'financial_account_id' => $state['financial_account_id'] ? (int) $state['financial_account_id'] : null,
                'purchase_date' => $state['purchase_date'],
                'expiry_date' => $state['expiry_date'] ?? null,
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $this->idempotencyKey,
            ]);

            Notification::make()
                ->title("Purchase {$purchase->invoice_number} confirmed (".Money::format($purchase->total_amount).')')
                ->success()
                ->send();

            $this->mount();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
