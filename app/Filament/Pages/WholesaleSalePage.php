<?php

namespace App\Filament\Pages;

use App\Domain\Pricing\CustomerPricingService;
use App\Domain\Sales\WholesaleSaleService;
use App\Enums\NavigationGroup;
use App\Enums\PaymentOption;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\Product;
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
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use UnitEnum;

class WholesaleSalePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-plus';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.wholesale-sale';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public string $idempotencyKey = '';

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.wholesale_sales');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.wholesale_sales');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_wholesale_sale') ?? false;
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $defaultAccount = FinancialAccount::query()->where('code', 'MAIN-CASH')->first();

        $this->form->fill([
            'sale_date' => now()->toDateString(),
            'payment_option' => PaymentOption::Credit->value,
            'amount_received' => 0,
            'financial_account_id' => $defaultAccount?->id,
            'items' => [
                ['quantity' => 1, 'unit_price' => 0, 'discount_amount' => 0],
            ],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Restaurant / Wholesale Customer')->columns(3)->schema([
                    Select::make('customer_id')
                        ->label(__('erp.nav_items.restaurants'))
                        ->options(fn (): array => Customer::query()->where('status', 'active')->pluck('business_name', 'id')->all())
                        ->searchable()
                        ->live()
                        ->required(),
                    DatePicker::make('sale_date')->required(),
                    Placeholder::make('customer_previous_debt')
                        ->label(__('erp.fields.current_balance'))
                        ->content(function (Get $get): string {
                            $customerId = $get('customer_id');
                            if (! $customerId) {
                                return '-';
                            }
                            $customer = Customer::query()->find($customerId);

                            return $customer ? Money::format($customer->current_balance) : '-';
                        }),
                ]),
                Section::make(__('erp.nav_items.products'))->schema([
                    Repeater::make('items')
                        ->label('')
                        ->live()
                        ->schema([
                            Select::make('product_id')
                                ->label(__('erp.nav_items.products'))
                                ->options(fn (): array => Product::query()
                                    ->with('baseUnit')
                                    ->where('is_active', true)
                                    ->get()
                                    ->mapWithKeys(static fn (Product $product): array => [
                                        $product->id => "{$product->name_ckb} ({$product->getCurrentStock()} ".($product->baseUnit?->symbol_ckb ?? '').')',
                                    ])
                                    ->all())
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                    $customerId = $get('../../customer_id');
                                    if (! $state || ! $customerId) {
                                        return;
                                    }
                                    $customer = Customer::query()->find($customerId);
                                    $product = Product::query()->find($state);
                                    if ($customer && $product) {
                                        $resolved = app(CustomerPricingService::class)->resolvePrice($customer, $product);
                                        $set('unit_price', $resolved['suggested_price']);
                                    }
                                })
                                ->required()
                                ->columnSpan(2),
                            Placeholder::make('available_stock')
                                ->label(__('erp.messages.available_stock'))
                                ->content(function (Get $get): string {
                                    $productId = $get('product_id');
                                    if (! $productId) {
                                        return '-';
                                    }
                                    $product = Product::query()->with('baseUnit')->find($productId);

                                    return $product
                                        ? $product->getCurrentStock().' '.($product->baseUnit?->symbol_ckb ?? '')
                                        : '-';
                                }),
                            TextInput::make('quantity')->label(__('erp.fields.value'))->numeric()->step('0.001')->minValue(0.001)->live()->required(),
                            TextInput::make('unit_price')->label(__('erp.fields.amount_iqd'))->numeric()->integer()->live()->required(),
                            TextInput::make('discount_amount')->label(__('erp.fields.discount'))->numeric()->integer()->default(0)->live(),
                        ])
                        ->columns(6)
                        ->minItems(1)
                        ->required(),
                ]),
                Section::make(__('erp.fields.payment_method'))->columns(3)->schema([
                    Select::make('payment_option')
                        ->label(__('erp.fields.payment_method'))
                        ->options([
                            PaymentOption::Credit->value => PaymentOption::Credit->getLabel(),
                            PaymentOption::Partial->value => PaymentOption::Partial->getLabel(),
                            PaymentOption::CurrentOnly->value => PaymentOption::CurrentOnly->getLabel(),
                            PaymentOption::CurrentPlusOld->value => PaymentOption::CurrentPlusOld->getLabel(),
                            PaymentOption::FullSettlement->value => PaymentOption::FullSettlement->getLabel(),
                            PaymentOption::AdvanceCredit->value => PaymentOption::AdvanceCredit->getLabel(),
                        ])
                        ->live()
                        ->required(),
                    TextInput::make('amount_received')
                        ->label(__('erp.fields.paid_now'))
                        ->numeric()
                        ->integer()
                        ->default(0)
                        ->live()
                        ->suffix('IQD'),
                    Select::make('financial_account_id')
                        ->label(__('erp.fields.financial_account'))
                        ->options(fn (): array => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')->all())
                        ->searchable(),
                    Placeholder::make('live_invoice_total')
                        ->label(__('erp.fields.total_iqd'))
                        ->content(fn (Get $get): string => Money::format($this->computeInvoiceTotal($get('items') ?? []))),
                    Placeholder::make('live_combined_balance')
                        ->label(__('erp.fields.current_balance'))
                        ->content(function (Get $get): string {
                            $prev = $get('customer_id') ? (Customer::query()->find($get('customer_id'))?->current_balance ?? 0) : 0;

                            return Money::format($prev + $this->computeInvoiceTotal($get('items') ?? []));
                        }),
                    Placeholder::make('live_remaining_total')
                        ->label(__('erp.fields.remaining_debt'))
                        ->content(function (Get $get): string {
                            $prev = $get('customer_id') ? (Customer::query()->find($get('customer_id'))?->current_balance ?? 0) : 0;
                            $inv = $this->computeInvoiceTotal($get('items') ?? []);
                            $opt = $get('payment_option');
                            $recv = match ($opt) {
                                PaymentOption::Credit->value => 0,
                                PaymentOption::CurrentOnly->value => $inv,
                                PaymentOption::FullSettlement->value => max(0, $prev + $inv),
                                default => (int) ($get('amount_received') ?? 0),
                            };

                            return Money::format($prev + $inv - $recv);
                        }),
                    Textarea::make('notes')->label(__('erp.fields.notes'))->rows(2)->columnSpanFull(),
                ]),
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function computeInvoiceTotal(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $qty = number_format((float) ($item['quantity'] ?? 0), 3, '.', '');
            $price = (int) ($item['unit_price'] ?? 0);
            $disc = (int) ($item['discount_amount'] ?? 0);
            if ((float) $qty > 0 && $price > 0) {
                $total += max(0, Money::multiplyToIqd($qty, $price) - $disc);
            }
        }

        return $total;
    }

    public function confirmWholesaleSale(WholesaleSaleService $service): void
    {
        abort_unless(auth()->user()?->can('create_wholesale_sale'), 403);

        $state = $this->form->getState();
        $branchId = auth()->user()->branch_id ?? Branch::query()->where('is_default', true)->value('id');

        try {
            $sale = $service->confirm([
                'branch_id' => $branchId,
                'customer_id' => (int) $state['customer_id'],
                'sale_date' => $state['sale_date'],
                'payment_option' => $state['payment_option'],
                'amount_received' => (int) ($state['amount_received'] ?? 0),
                'financial_account_id' => $state['financial_account_id'] ? (int) $state['financial_account_id'] : null,
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $this->idempotencyKey,
                'items' => $state['items'],
            ]);

            Notification::make()
                ->title("Wholesale invoice {$sale->invoice_number} confirmed")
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
