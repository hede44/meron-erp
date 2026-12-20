<?php

namespace App\Filament\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Purchasing\PackagedPurchaseService;
use App\Enums\CurrencyCode;
use App\Enums\NavigationGroup;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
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

class PackagedPurchasePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Purchases;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.packaged-purchase';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $idempotencyKey = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.individual_product_purchases');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.individual_product_purchases');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_packaged_purchase') ?? false;
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $defaultAccount = FinancialAccount::query()->where('code', 'MAIN-CASH')->first();

        $this->form->fill([
            'currency_code' => CurrencyCode::Iqd->value,
            'purchase_date' => now()->toDateString(),
            'paid_amount_original' => 0,
            'financial_account_id' => $defaultAccount?->id,
            'items' => [
                ['quantity' => 1, 'unit_cost' => 0, 'discount_amount' => 0],
            ],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()->columns(3)->schema([
                    Select::make('supplier_id')
                        ->label(__('erp.nav_items.suppliers'))
                        ->options(fn (): array => Supplier::query()->where('status', 'active')->pluck('name', 'id')->all())
                        ->searchable()
                        ->nullable(),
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
                    TextInput::make('paid_amount_original')
                        ->label(fn (Get $get): string => $get('currency_code') === 'USD'
                            ? __('erp.fields.paid_now_usd')
                            : __('erp.fields.paid_now'))
                        ->numeric()
                        ->default(0),
                    Placeholder::make('auto_rate')
                        ->label(__('erp.exchange_rate.title'))
                        ->visible(fn (Get $get): bool => $get('currency_code') === 'USD')
                        ->content(function (): string {
                            $rate = app(ExchangeRateService::class)->getLatestRate();

                            return $rate
                                ? "1 USD = {$rate->rate_per_unit} IQD"
                                : __('erp.exchange_rate.unavailable');
                        })
                        ->columnSpanFull(),
                ]),
                Section::make(__('erp.nav_items.products'))->schema([
                    Repeater::make('items')
                        ->label('')
                        ->schema([
                            Select::make('product_id')
                                ->label(__('erp.nav_items.products'))
                                ->options(fn (): array => Product::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                                ->searchable()
                                ->required()
                                ->columnSpan(2),
                            Select::make('unit_id')
                                ->label(__('erp.nav_items.units'))
                                ->options(fn (): array => Unit::query()->pluck('name_ckb', 'id')->all())
                                ->required(),
                            TextInput::make('quantity')->label(__('erp.fields.value'))->numeric()->step('0.001')->minValue(0.001)->required(),
                            TextInput::make('unit_cost')->label(__('erp.fields.amount'))->numeric()->required(),
                            TextInput::make('discount_amount')->label(__('erp.fields.discount'))->numeric()->default(0),
                            DatePicker::make('expiry_date')->label(__('erp.fields.expiry_date')),
                        ])
                        ->columns(7)
                        ->minItems(1)
                        ->required(),
                ]),
                Section::make(__('erp.fields.optional_details'))
                    ->collapsed()
                    ->columns(3)
                    ->schema([
                        DatePicker::make('purchase_date')->label(__('erp.fields.date'))->required(),
                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                            ->searchable(),
                        TextInput::make('supplier_invoice_number')->label(__('erp.fields.supplier_invoice_no')),
                        Textarea::make('notes')->label(__('erp.fields.notes'))->rows(1)->columnSpanFull(),
                    ]),
            ]);
    }

    public function confirmPurchase(PackagedPurchaseService $service): void
    {
        abort_unless(auth()->user()?->can('create_packaged_purchase'), 403);

        $state = $this->form->getState();
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            $purchase = $service->confirm([
                'branch_id' => $branchId,
                'supplier_id' => $state['supplier_id'] ? (int) $state['supplier_id'] : null,
                'currency_code' => $state['currency_code'],
                'supplier_invoice_number' => $state['supplier_invoice_number'] ?? null,
                'purchase_date' => $state['purchase_date'],
                'paid_amount_original' => $state['paid_amount_original'] ?? 0,
                'paid_amount_iqd' => $state['currency_code'] === 'IQD' ? (int) ($state['paid_amount_original'] ?? 0) : 0,
                'financial_account_id' => $state['financial_account_id'] ? (int) $state['financial_account_id'] : null,
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $this->idempotencyKey,
                'items' => $state['items'],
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
