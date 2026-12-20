<?php

namespace App\Filament\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Debts\SupplierPaymentService;
use App\Enums\CurrencyCode;
use App\Enums\NavigationGroup;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use App\Support\Money;
use BackedEnum;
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

class SupplierPaymentPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Debts;

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.supplier-payment';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $idempotencyKey = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.supplier_payments');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.supplier_payments');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('make_supplier_payment') ?? false;
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $defaultAccount = FinancialAccount::query()->where('code', 'MAIN-CASH')->first();

        $this->form->fill([
            'currency_code' => CurrencyCode::Iqd->value,
            'payment_method' => 'cash',
            'allocation_mode' => 'auto_oldest',
            'financial_account_id' => $defaultAccount?->id,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()->columns(2)->schema([
                    Select::make('supplier_id')
                        ->label(__('erp.nav_items.suppliers'))
                        ->options(fn (): array => Supplier::query()->pluck('name', 'id')->all())
                        ->searchable()
                        ->live()
                        ->required(),
                    Placeholder::make('supplier_debt')
                        ->label(__('erp.fields.current_balance'))
                        ->content(function (Get $get): string {
                            $id = $get('supplier_id');
                            $supplier = $id ? Supplier::query()->find($id) : null;

                            return $supplier ? Money::format($supplier->current_balance) : '-';
                        }),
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
                    TextInput::make('original_amount')
                        ->label(fn (Get $get): string => $get('currency_code') === 'USD'
                            ? __('erp.fields.amount_usd')
                            : __('erp.fields.amount_iqd'))
                        ->numeric()
                        ->minValue(0.01)
                        ->live()
                        ->required(),
                    Placeholder::make('auto_rate')
                        ->label(__('erp.exchange_rate.title'))
                        ->visible(fn (Get $get): bool => $get('currency_code') === 'USD')
                        ->content(function (): string {
                            $rate = app(ExchangeRateService::class)->getLatestRate();

                            return $rate ? "1 USD = {$rate->rate_per_unit} IQD" : __('erp.exchange_rate.unavailable');
                        })
                        ->columnSpanFull(),
                ]),
                Section::make(__('erp.fields.optional_details'))
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                            ->required(),
                        Select::make('payment_method')
                            ->label(__('erp.fields.payment_method'))
                            ->options([
                                'cash' => __('erp.payment_options.pos_cash'),
                                'bank_transfer' => __('erp.payment_options.pos_transfer'),
                            ])
                            ->required(),
                        Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }

    public function submitPayment(SupplierPaymentService $service): void
    {
        abort_unless(auth()->user()?->can('make_supplier_payment'), 403);

        $state = $this->form->getState();
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            $payment = $service->paySupplier([
                'branch_id' => $branchId,
                'supplier_id' => (int) $state['supplier_id'],
                'currency_code' => $state['currency_code'],
                'original_amount' => $state['original_amount'],
                'amount' => $state['currency_code'] === 'IQD' ? (int) $state['original_amount'] : 0,
                'financial_account_id' => (int) $state['financial_account_id'],
                'payment_method' => $state['payment_method'],
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $this->idempotencyKey,
            ]);

            Notification::make()
                ->title("Supplier payment {$payment->receipt_number} recorded")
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
