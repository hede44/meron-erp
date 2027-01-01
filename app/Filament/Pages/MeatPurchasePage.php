<?php

namespace App\Filament\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Purchasing\MeatPurchaseService;
use App\Domain\Purchasing\SellerLookupService;
use App\Enums\CurrencyCode;
use App\Enums\NavigationGroup;
use App\Enums\PurchaseCategory;
use App\Models\Branch;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Support\LocaleHelper;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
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

class MeatPurchasePage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Purchases;

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.meat-purchase-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public ?int $lastPurchaseId = null;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.meat_purchasing');
    }

    public function getTitle(): string
    {
        $category = $this->data['purchase_category'] ?? PurchaseCategory::Market->value;

        return __("erp.purchase_categories.{$category}");
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->can('create_market_purchase')
            || $user?->can('create_butcher_purchase')
            || $user?->can('create_clean_meat_purchase')
            || $user?->can('create_bulk_meat_purchase')
            || false;
    }

    public function mount(): void
    {
        $requestedMode = (string) request()->query('mode', PurchaseCategory::Market->value);
        $validMode = $requestedMode === PurchaseCategory::Butcher->value
            ? PurchaseCategory::Butcher->value
            : PurchaseCategory::Market->value;
        $defaultPool = MeatStockPool::query()->where('is_active', true)->orderBy('id')->first();

        $this->form->fill([
            'purchase_category' => $validMode,
            'meat_stock_pool_id' => $defaultPool?->id,
            'category_id' => null,
            'product_id' => null,
            'has_usable_weight' => false,
            'currency_code' => CurrencyCode::Iqd->value,
            'payment_mode' => 'paid_all',
            'purchase_date' => now()->toDateString(),
            'paid_amount' => 0,
            'transportation_cost' => 0,
            'preparation_cost' => 0,
            'other_acquisition_cost' => 0,
            'financial_account_id' => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function switchMode(string $mode): void
    {
        if (PurchaseCategory::tryFrom($mode)) {
            $this->data['purchase_category'] = $mode;
            if ($mode === PurchaseCategory::Market->value) {
                $this->data['seller_name'] = null;
                $this->data['seller_phone'] = null;
            }
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                // Essential Daily Entry Card — minimal fields only
                Section::make()
                    ->columns(2)
                    ->schema([
                        Select::make('meat_stock_pool_id')
                            ->label(__('erp.fields.meat_pool'))
                            ->options(fn () => MeatStockPool::query()
                                ->where('is_active', true)
                                ->get()
                                ->pluck(LocaleHelper::current() === 'en' ? 'name_en' : 'name_ckb', 'id'))
                            ->searchable()
                            ->required(fn (Get $get): bool => empty($get('product_id')))
                            ->live()
                            ->afterStateUpdated(function ($state, callable $get, callable $set): void {
                                $selectedProductId = $get('product_id');
                                if ($selectedProductId) {
                                    $productPoolId = Product::query()->whereKey($selectedProductId)->value('meat_stock_pool_id');
                                    if ($productPoolId && (int) $productPoolId !== (int) $state) {
                                        $set('product_id', null);
                                    }
                                }

                                $selectedCatId = $get('category_id');
                                if ($selectedCatId) {
                                    $catDefaultPoolId = Product::defaultPoolIdForCategory((int) $selectedCatId);
                                    if ($catDefaultPoolId && (int) $catDefaultPoolId !== (int) $state) {
                                        $set('category_id', null);
                                    }
                                }
                            }),

                        Select::make('category_id')
                            ->label(__('erp.nav_items.categories'))
                            ->placeholder(__('erp.fields.all_categories_option'))
                            ->options(function () {
                                $nameColumn = match (LocaleHelper::current()) {
                                    'en' => 'name_en',
                                    'ar' => 'name_ar',
                                    default => 'name_ckb',
                                };

                                return Category::query()
                                    ->where('is_active', true)
                                    ->whereHas('products', fn ($query) => $query->where('is_active', true))
                                    ->orderBy('sort_order')
                                    ->pluck($nameColumn, 'id');
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $get, callable $set): void {
                                if ($state) {
                                    $poolId = Product::defaultPoolIdForCategory((int) $state);
                                    if ($poolId) {
                                        $set('meat_stock_pool_id', $poolId);
                                    }
                                }

                                $selectedProductId = $get('product_id');
                                if ($selectedProductId && $state) {
                                    $productCategoryId = Product::query()->whereKey($selectedProductId)->value('category_id');
                                    if ($productCategoryId && (int) $productCategoryId !== (int) $state) {
                                        $set('product_id', null);
                                    }
                                }
                            }),

                        Select::make('product_id')
                            ->label(__('erp.fields.product'))
                            ->placeholder(__('erp.fields.general_pool_option'))
                            ->options(function (Get $get): array {
                                $nameColumn = match (LocaleHelper::current()) {
                                    'en' => 'name_en',
                                    'ar' => 'name_ar',
                                    default => 'name_ckb',
                                };
                                $categoryId = $get('category_id');
                                $poolId = $get('meat_stock_pool_id');

                                $baseQuery = Product::query()->where('is_active', true);

                                if ($categoryId) {
                                    return (clone $baseQuery)
                                        ->where('category_id', $categoryId)
                                        ->orderBy('id')
                                        ->pluck($nameColumn, 'id')
                                        ->all();
                                }

                                if ($poolId) {
                                    $poolProducts = (clone $baseQuery)
                                        ->where('meat_stock_pool_id', $poolId)
                                        ->orderBy('id')
                                        ->pluck($nameColumn, 'id')
                                        ->all();

                                    if ($poolProducts !== []) {
                                        return $poolProducts;
                                    }
                                }

                                return $baseQuery->orderBy('id')->pluck($nameColumn, 'id')->all();
                            })
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set): void {
                                if (! $state) {
                                    return;
                                }

                                $product = Product::query()->find($state);
                                if ($product?->meat_stock_pool_id) {
                                    $set('meat_stock_pool_id', $product->meat_stock_pool_id);
                                }
                                if ($product?->category_id) {
                                    $set('category_id', $product->category_id);
                                }
                            }),

                        Select::make('seller_name')
                            ->label(fn (Get $get): string => ($get('purchase_category') ?? '') === PurchaseCategory::Butcher->value
                                ? 'ناوی قەساب'
                                : __('erp.fields.seller_name'))
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') !== PurchaseCategory::Market->value)
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => app(SellerLookupService::class)->searchSuggestions($search))
                            ->getOptionLabelUsing(fn ($value): ?string => $value)
                            ->createOptionUsing(fn (array $data): string => $data['name'])
                            ->createOptionForm([
                                TextInput::make('name')->label(__('erp.fields.seller_name'))->required(),
                            ]),

                        // Market fields
                        TextInput::make('animal_count')
                            ->label(__('erp.fields.animal_count'))
                            ->numeric()
                            ->minValue(1)
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') === PurchaseCategory::Market->value),

                        TextInput::make('live_weight_kg')
                            ->label(__('erp.fields.live_weight_kg'))
                            ->numeric()
                            ->step('0.001')
                            ->suffix('kg')
                            ->live(onBlur: true)
                            ->required(fn (Get $get): bool => ($get('purchase_category') ?? '') === PurchaseCategory::Market->value && ! ($get('has_usable_weight') ?? false))
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') === PurchaseCategory::Market->value),

                        Checkbox::make('has_usable_weight')
                            ->label(__('erp.fields.usable_ready'))
                            ->live()
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') === PurchaseCategory::Market->value),

                        // Usable weight or piece quantity (Butcher & Clean Meat, or Market if usable_ready checked)
                        TextInput::make('usable_weight_kg')
                            ->label(function (Get $get): string {
                                $productId = $get('product_id');
                                if ($productId) {
                                    $product = Product::query()->with('baseUnit')->find($productId);
                                    if ($product && ! ($product->baseUnit?->is_weight ?? true)) {
                                        return __('erp.fields.quantity');
                                    }
                                }

                                return ($get('purchase_category') ?? '') === PurchaseCategory::CleanMeat->value
                                    ? __('erp.fields.usable_weight_kg')
                                    : __('erp.fields.meat_weight_kg');
                            })
                            ->numeric()
                            ->step(function (Get $get): string {
                                $productId = $get('product_id');
                                if ($productId) {
                                    $product = Product::query()->with('baseUnit')->find($productId);
                                    if ($product && ! ($product->baseUnit?->is_weight ?? true)) {
                                        return '1';
                                    }
                                }

                                return '0.001';
                            })
                            ->suffix(function (Get $get): string {
                                $productId = $get('product_id');
                                if ($productId) {
                                    $product = Product::query()->with('baseUnit')->find($productId);
                                    if ($product && $product->baseUnit) {
                                        return $product->baseUnit->localized_symbol;
                                    }
                                }

                                return 'kg';
                            })
                            ->live(onBlur: true)
                            ->required(fn (Get $get): bool => ($get('purchase_category') ?? '') !== PurchaseCategory::Market->value)
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') !== PurchaseCategory::Market->value || (bool) ($get('has_usable_weight') ?? false)),

                        Select::make('currency_code')
                            ->label(__('erp.fields.currency'))
                            ->options([
                                CurrencyCode::Iqd->value => CurrencyCode::Iqd->getLabel(),
                                CurrencyCode::Usd->value => CurrencyCode::Usd->getLabel(),
                            ])
                            ->default(CurrencyCode::Iqd->value)
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set): void {
                                $accountCode = $state === 'USD' ? 'USD-CASH' : 'MAIN-CASH';
                                $accountId = FinancialAccount::query()->where('code', $accountCode)->value('id');
                                if ($accountId) {
                                    $set('financial_account_id', $accountId);
                                }
                            }),

                        TextInput::make('total_price')
                            ->label(fn (Get $get): string => ($get('currency_code') ?? 'IQD') === 'USD'
                                ? __('erp.fields.total_price_usd')
                                : __('erp.fields.total_price'))
                            ->numeric()
                            ->suffix(fn (Get $get): string => ($get('currency_code') ?? 'IQD') === 'USD' ? '$' : 'IQD')
                            ->required()
                            ->live(onBlur: true),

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

                        TextInput::make('paid_amount')
                            ->label(fn (Get $get): string => ($get('currency_code') ?? 'IQD') === 'USD'
                                ? __('erp.fields.paid_now_usd')
                                : __('erp.fields.paid_now'))
                            ->numeric()
                            ->suffix(fn (Get $get): string => ($get('currency_code') ?? 'IQD') === 'USD' ? '$' : 'IQD')
                            ->default(0)
                            ->live(onBlur: true)
                            ->visible(fn (Get $get): bool => ($get('payment_mode') ?? 'paid_all') === 'partial'),

                        Placeholder::make('live_rate_note')
                            ->label(__('erp.exchange_rate.title'))
                            ->visible(fn (Get $get): bool => ($get('currency_code') ?? 'IQD') === 'USD')
                            ->content(function (): string {
                                $rate = app(ExchangeRateService::class)->getLatestRate(null, false);

                                return $rate
                                    ? '1 USD = '.number_format((float) $rate->rate_per_unit, 2).' IQD'
                                    : __('erp.exchange_rate.unavailable');
                            }),

                        // Progressive extra direct acquisition costs moved into Optional Details section
                    ]),

                // Progressive disclosure: optional fields collapsed by default
                Section::make(__('erp.fields.optional_details'))
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        DatePicker::make('purchase_date')
                            ->label(__('erp.fields.date'))
                            ->required(),

                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id')),

                        TextInput::make('seller_phone')
                            ->label(__('erp.fields.seller_phone'))
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') !== PurchaseCategory::Market->value)
                            ->maxLength(32),

                        TextInput::make('carcass_weight_kg')
                            ->label(__('erp.fields.carcass_weight_kg'))
                            ->numeric()
                            ->step('0.001')
                            ->visible(fn (Get $get): bool => ($get('purchase_category') ?? '') === PurchaseCategory::Market->value),

                        TextInput::make('other_acquisition_cost')
                            ->label(__('erp.fields.other_acquisition_cost'))
                            ->numeric()
                            ->default(0)
                            ->live(onBlur: true),

                        DatePicker::make('expiry_date')
                            ->label(__('erp.fields.expiry_date')),

                        FileUpload::make('receipt_path')
                            ->label(__('erp.fields.receipt'))
                            ->disk('public')
                            ->directory('purchase-receipts'),

                        Textarea::make('notes')
                            ->label(__('erp.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function getSummaryPreviewProperty(): array
    {
        $currency = strtoupper((string) ($this->data['currency_code'] ?? 'IQD'));
        $rawTotal = (float) ($this->data['total_price'] ?? 0);
        $paymentMode = $this->data['payment_mode'] ?? 'paid_all';
        $rawPaid = match ($paymentMode) {
            'paid_all' => $rawTotal,
            'unpaid' => 0.0,
            default => (float) ($this->data['paid_amount'] ?? 0),
        };
        $acqTotal = max(0, (int) ($this->data['transportation_cost'] ?? 0))
            + max(0, (int) ($this->data['preparation_cost'] ?? 0))
            + max(0, (int) ($this->data['other_acquisition_cost'] ?? 0));

        if ($currency === 'USD') {
            $rate = app(ExchangeRateService::class)->getLatestRate(null, false);
            $purchaseIqd = $rate ? app(ExchangeRateService::class)->convertUsdToIqd($rawTotal, $rate)['iqd_amount'] : 0;
            $paidIqd = $rate ? app(ExchangeRateService::class)->convertUsdToIqd($rawPaid, $rate)['iqd_amount'] : 0;
        } else {
            $purchaseIqd = (int) $rawTotal;
            $paidIqd = (int) $rawPaid;
        }

        $totalCapitalized = $purchaseIqd + $acqTotal;
        $weight = (float) ($this->data['usable_weight_kg'] ?? $this->data['live_weight_kg'] ?? 0);

        return [
            'total_capitalized_cost' => $totalCapitalized,
            'cost_per_kg' => $weight > 0 ? round($totalCapitalized / $weight) : 0,
            'remaining_debt_iqd' => max(0, $purchaseIqd - $paidIqd),
        ];
    }

    public function confirmPurchase(MeatPurchaseService $service): void
    {
        $state = $this->form->getState();
        $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id');
        $currency = strtoupper((string) ($state['currency_code'] ?? 'IQD'));
        $category = $this->data['purchase_category'] ?? PurchaseCategory::Market->value;
        $paymentMode = $state['payment_mode'] ?? 'paid_all';
        $resolvedPaid = match ($paymentMode) {
            'paid_all' => $state['total_price'],
            'unpaid' => 0,
            default => $state['paid_amount'] ?? 0,
        };

        try {
            $usableWeight = ($category === PurchaseCategory::Market->value && ! ($state['has_usable_weight'] ?? false))
                ? null
                : ($state['usable_weight_kg'] ?? null);

            $purchase = $service->confirm([
                'branch_id' => $branchId,
                'purchase_category' => $category,
                'meat_stock_pool_id' => $state['meat_stock_pool_id'] ?? null,
                'product_id' => $state['product_id'] ?? null,
                'seller_name' => $state['seller_name'] ?? null,
                'seller_phone' => $state['seller_phone'] ?? null,
                'animal_count' => $state['animal_count'] ?? null,
                'live_weight_kg' => $state['live_weight_kg'] ?? null,
                'carcass_weight_kg' => $state['carcass_weight_kg'] ?? null,
                'usable_weight_kg' => $usableWeight,
                'total_weight_kg' => $usableWeight,
                'currency_code' => $currency,
                'total_price_iqd' => $currency === 'IQD' ? (int) $state['total_price'] : null,
                'total_price_original' => $currency === 'USD' ? $state['total_price'] : null,
                'paid_amount_iqd' => $currency === 'IQD' ? (int) $resolvedPaid : null,
                'paid_amount_original' => $currency === 'USD' ? $resolvedPaid : null,
                'transportation_cost' => (int) ($state['transportation_cost'] ?? 0),
                'preparation_cost' => (int) ($state['preparation_cost'] ?? 0),
                'other_acquisition_cost' => (int) ($state['other_acquisition_cost'] ?? 0),
                'financial_account_id' => $state['financial_account_id'] ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
                'purchase_date' => $state['purchase_date'] ?? now()->toDateString(),
                'expiry_date' => $state['expiry_date'] ?? null,
                'receipt_path' => $state['receipt_path'] ?? null,
                'notes' => $state['notes'] ?? null,
                'idempotency_key' => $state['idempotency_key'] ?? (string) Str::uuid(),
            ]);

            $this->lastPurchaseId = $purchase->id;

            Notification::make()
                ->title("{$purchase->invoice_number} — ".Money::format($purchase->total_amount))
                ->success()
                ->send();

            $this->form->fill([
                'purchase_category' => $category,
                'meat_stock_pool_id' => $state['meat_stock_pool_id'] ?? null,
                'category_id' => null,
                'product_id' => null,
                'has_usable_weight' => false,
                'currency_code' => CurrencyCode::Iqd->value,
                'payment_mode' => 'paid_all',
                'purchase_date' => now()->toDateString(),
                'paid_amount' => 0,
                'transportation_cost' => 0,
                'preparation_cost' => 0,
                'other_acquisition_cost' => 0,
                'financial_account_id' => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
                'idempotency_key' => (string) Str::uuid(),
            ]);
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
