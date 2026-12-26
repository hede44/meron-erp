<?php

namespace App\Filament\Resources;

use App\Domain\Debts\SupplierPaymentService;
use App\Domain\Inventory\MeatStockPoolService;
use App\Domain\Sales\InvoiceCorrectionService;
use App\Enums\DocumentStatus;
use App\Enums\NavigationGroup;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseMode;
use App\Filament\Resources\PurchaseResource\Pages;
use App\Models\FinancialAccount;
use App\Models\MeatStockPool;
use App\Models\Product;
use App\Models\Purchase;
use App\Policies\PurchasePolicy;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PurchaseResource extends Resource
{
    protected static ?string $model = Purchase::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Purchases;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.purchase_invoices');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.purchase_invoices');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_purchases') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('invoice_number')->label('ژ. پسووڵە')->searchable()->sortable()->badge(),
                TextColumn::make('purchase_date')->label(__('erp.fields.date'))->date()->sortable(),
                TextColumn::make('supplier.name')
                    ->label(__('erp.fields.seller_name'))
                    ->formatStateUsing(static fn (Purchase $record): string => $record->seller_name ?: ($record->supplier?->name ?? '-'))
                    ->searchable(['seller_name']),
                TextColumn::make('purchase_category')->label(__('erp.fields.section'))->badge(),
                TextColumn::make('total_amount')->label(__('erp.fields.total_iqd'))->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('paid_amount')->label('دراو')->formatStateUsing(static fn ($state): string => Money::format((int) $state)),
                TextColumn::make('remaining_amount')
                    ->label(__('erp.fields.remaining_debt'))
                    ->formatStateUsing(static fn ($state): string => Money::format((int) $state))
                    ->color(static fn ($state): string => (int) $state > 0 ? 'danger' : 'success'),
                TextColumn::make('payment_status')->label('دۆخی پارەدان')->badge(),
                TextColumn::make('status')->label('دۆخ')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('erp.fields.status'))
                    ->options([
                        DocumentStatus::Confirmed->value => __('erp.document_statuses.confirmed'),
                        DocumentStatus::Reversed->value => __('erp.document_statuses.reversed'),
                    ])
                    ->default(DocumentStatus::Confirmed->value),
            ])
            ->recordActions([
                Action::make('view_purchase')
                    ->label(app()->getLocale() === 'ckb' ? 'بینین' : 'View')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(static fn (Purchase $record): string => $record->invoice_number)
                    ->modalWidth('3xl')
                    ->modalContent(static fn (Purchase $record) => view('filament.components.purchase-view-modal', [
                        'purchase' => $record->load(['items', 'supplier', 'meatStockPool', 'creator']),
                    ]))
                    ->modalSubmitAction(false),

                Action::make('print_purchase')
                    ->label(__('erp.actions.print_receipt'))
                    ->icon('heroicon-o-printer')
                    ->url(static fn (Purchase $record): string => route('erp.purchase.receipt', ['purchase' => $record->id]))
                    ->openUrlInNewTab(),

                Action::make('edit_purchase')
                    ->label(app()->getLocale() === 'ckb' ? 'دەستکاریکردن' : 'Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->color('info')
                    ->visible(static function (Purchase $record): bool {
                        $user = auth()->user();

                        return $user !== null
                            && app(PurchasePolicy::class)->correct($user, $record)
                            && ! $record->returns()->exists()
                            && ! $record->paymentAllocations()->exists();
                    })
                    ->modalWidth('2xl')
                    ->fillForm(static function (Purchase $record): array {
                        $isUsd = strtoupper((string) $record->currency_code) === 'USD';

                        return [
                            'purchase_date' => $record->purchase_date?->toDateString() ?? now()->toDateString(),
                            'seller_name' => $record->seller_name ?: ($record->supplier?->name ?? ''),
                            'seller_phone' => $record->seller_phone ?: ($record->supplier?->phone ?? ''),
                            'meat_stock_pool_id' => $record->meat_stock_pool_id,
                            'product_id' => $record->items()->first()?->product_id,
                            'animal_count' => $record->animal_count,
                            'live_weight_kg' => $record->live_weight_kg,
                            'usable_weight_kg' => $record->usable_weight_kg ?? $record->items()->first()?->quantity,
                            'total_price' => $isUsd ? (float) $record->original_total_amount : (int) $record->total_amount,
                            'paid_amount' => $isUsd ? (float) $record->original_paid_amount : (int) $record->paid_amount,
                            'financial_account_id' => $record->financial_account_id ?? FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
                            'items' => $record->purchase_mode === PurchaseMode::PackagedIndividual
                                ? $record->items()->get()->map(static fn ($item): array => [
                                    'product_id' => $item->product_id,
                                    'unit_id' => $item->unit_id,
                                    'quantity' => (float) $item->quantity,
                                    'unit_cost' => (float) $item->unit_cost,
                                ])->all()
                                : [],
                            'notes' => $record->notes,
                            'reason' => app()->getLocale() === 'ckb' ? 'دەستکاریکردنی پسووڵەی کڕین' : 'Purchase receipt updated',
                        ];
                    })
                    ->schema(static function (Purchase $record): array {
                        $isPackaged = $record->purchase_mode === PurchaseMode::PackagedIndividual;
                        $isMarket = $record->purchase_category === PurchaseCategory::Market;
                        $currency = strtoupper((string) $record->currency_code);

                        $fields = [
                            DatePicker::make('purchase_date')
                                ->label(__('erp.fields.date'))
                                ->required(),
                            TextInput::make('seller_name')
                                ->label(__('erp.fields.seller_name'))
                                ->maxLength(255),
                            TextInput::make('seller_phone')
                                ->label(__('erp.fields.seller_phone'))
                                ->maxLength(50),
                        ];

                        if ($isPackaged) {
                            $fields[] = Repeater::make('items')
                                ->label(__('erp.nav_items.products'))
                                ->columns(3)
                                ->schema([
                                    Select::make('product_id')
                                        ->label(__('erp.fields.product'))
                                        ->options(fn () => Product::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                                        ->required(),
                                    TextInput::make('quantity')
                                        ->label(__('erp.fields.quantity'))
                                        ->numeric()
                                        ->step('0.001')
                                        ->required(),
                                    TextInput::make('unit_cost')
                                        ->label(__('erp.fields.cost_per_kg'))
                                        ->numeric()
                                        ->required(),
                                ])
                                ->minItems(1)
                                ->columnSpanFull();
                        } else {
                            if ($record->meat_stock_pool_id) {
                                $fields[] = Select::make('meat_stock_pool_id')
                                    ->label(__('erp.fields.meat_stock_pool'))
                                    ->options(fn () => MeatStockPool::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                                    ->required();
                            } else {
                                $fields[] = Select::make('product_id')
                                    ->label(__('erp.fields.product'))
                                    ->options(fn () => Product::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                                    ->required();
                            }

                            if ($isMarket) {
                                $fields[] = TextInput::make('animal_count')
                                    ->label(__('erp.fields.animal_count'))
                                    ->numeric()
                                    ->integer();
                                $fields[] = TextInput::make('live_weight_kg')
                                    ->label(__('erp.fields.live_weight_kg'))
                                    ->numeric()
                                    ->step('0.001');
                            }

                            $fields[] = TextInput::make('usable_weight_kg')
                                ->label($isMarket ? __('erp.fields.usable_weight_kg') : __('erp.fields.total_weight_kg'))
                                ->numeric()
                                ->step('0.001')
                                ->required(! $isMarket);

                            $fields[] = TextInput::make('total_price')
                                ->label(__('erp.fields.total_iqd')." ({$currency})")
                                ->numeric()
                                ->required();
                        }

                        $fields[] = TextInput::make('paid_amount')
                            ->label((app()->getLocale() === 'ckb' ? 'پارەی دراو' : 'Amount Paid')." ({$currency})")
                            ->numeric()
                            ->default(0)
                            ->required();
                        $fields[] = Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                            ->required();
                        $fields[] = Textarea::make('notes')
                            ->label(__('erp.fields.notes'))
                            ->rows(2)
                            ->columnSpanFull();
                        $fields[] = TextInput::make('reason')
                            ->label(app()->getLocale() === 'ckb' ? 'هۆکاری دەستکاریکردن' : 'Reason for Change')
                            ->required()
                            ->columnSpanFull();

                        return $fields;
                    })
                    ->action(static function (Purchase $record, array $data, InvoiceCorrectionService $correctionService): void {
                        try {
                            $currency = strtoupper((string) $record->currency_code);
                            $payload = [
                                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                                'seller_name' => $data['seller_name'] ?: null,
                                'seller_phone' => $data['seller_phone'] ?: null,
                                'financial_account_id' => (int) $data['financial_account_id'],
                                'currency_code' => $currency,
                                'notes' => $data['notes'] ?? null,
                            ];

                            if ($record->purchase_mode === PurchaseMode::PackagedIndividual) {
                                $payload['items'] = $data['items'] ?? [];
                                if ($currency === 'USD') {
                                    $payload['paid_amount_original'] = $data['paid_amount'] ?? 0;
                                } else {
                                    $payload['paid_amount_iqd'] = (int) round((float) ($data['paid_amount'] ?? 0));
                                }
                            } else {
                                if (! empty($data['meat_stock_pool_id'])) {
                                    $payload['meat_stock_pool_id'] = (int) $data['meat_stock_pool_id'];
                                }
                                if (! empty($data['product_id'])) {
                                    $payload['product_id'] = (int) $data['product_id'];
                                }
                                if (isset($data['animal_count']) && $data['animal_count'] !== '') {
                                    $payload['animal_count'] = (int) $data['animal_count'];
                                }
                                if (isset($data['live_weight_kg']) && $data['live_weight_kg'] !== '') {
                                    $payload['live_weight_kg'] = $data['live_weight_kg'];
                                }
                                if (isset($data['usable_weight_kg']) && $data['usable_weight_kg'] !== '') {
                                    $payload['usable_weight_kg'] = $data['usable_weight_kg'];
                                }

                                if ($currency === 'USD') {
                                    $payload['total_price_original'] = $data['total_price'];
                                    $payload['paid_amount_original'] = $data['paid_amount'] ?? 0;
                                } else {
                                    $payload['total_price_iqd'] = (int) round((float) $data['total_price']);
                                    $payload['paid_amount_iqd'] = (int) round((float) ($data['paid_amount'] ?? 0));
                                }
                            }

                            $updated = $correctionService->correctPurchase(
                                $record,
                                $payload,
                                (string) ($data['reason'] ?? 'Updated'),
                                auth()->user(),
                            );

                            Notification::make()
                                ->title(__('erp.messages.saved_successfully')." ({$updated->invoice_number})")
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title(__('erp.messages.operation_failed'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('delete_purchase')
                    ->label(app()->getLocale() === 'ckb' ? 'سڕینەوە' : 'Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(app()->getLocale() === 'ckb' ? 'سڕینەوەی پسووڵەی کڕین' : 'Delete Buying Receipt')
                    ->modalDescription(app()->getLocale() === 'ckb'
                        ? 'دڵنیایت لە سڕینەوەی ئەم پسووڵەی کڕینە؟ کۆگا و قەرزی دابینکەر و حیسابی پارە دەگەڕێنرێنەوە باری پێشوو.'
                        : 'Are you sure you want to delete/reverse this buying receipt? Inventory, supplier debt, and cash balances will be reversed atomically.')
                    ->visible(static function (Purchase $record): bool {
                        $user = auth()->user();

                        return $user !== null
                            && app(PurchasePolicy::class)->correct($user, $record)
                            && ! $record->returns()->exists()
                            && ! $record->paymentAllocations()->exists();
                    })
                    ->schema([
                        TextInput::make('reason')
                            ->label(app()->getLocale() === 'ckb' ? 'هۆکار' : 'Reason')
                            ->default(app()->getLocale() === 'ckb' ? 'سڕینەوەی پسووڵەی کڕین' : 'Deleted purchase receipt')
                            ->required(),
                    ])
                    ->action(static function (Purchase $record, array $data, InvoiceCorrectionService $correctionService): void {
                        try {
                            $correctionService->reversePurchase(
                                $record,
                                (string) ($data['reason'] ?? 'Deleted'),
                                auth()->user(),
                            );
                            Notification::make()
                                ->title(__('erp.messages.saved_successfully'))
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->title(__('erp.messages.operation_failed'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('record_yield')
                    ->label(__('erp.fields.record_yield'))
                    ->icon('heroicon-o-scale')
                    ->color('warning')
                    ->visible(static fn (Purchase $record): bool => ! $record->is_yield_processed && $record->status === DocumentStatus::Confirmed)
                    ->schema([
                        TextInput::make('carcass_weight_kg')->label(__('erp.fields.carcass_weight_kg'))->numeric()->step('0.001'),
                        TextInput::make('usable_weight_kg')->label(__('erp.fields.usable_weight_kg'))->numeric()->step('0.001')->required(),
                    ])
                    ->action(static function (Purchase $record, array $data, MeatStockPoolService $poolService): void {
                        try {
                            $poolService->recordMarketPurchaseYield($record, $data);
                            Notification::make()->title(__('erp.messages.saved_successfully'))->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('erp.messages.operation_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),

                Action::make('pay_purchase')
                    ->label(__('erp.nav_items.supplier_payments'))
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(static fn (Purchase $record): bool => $record->status === DocumentStatus::Confirmed && $record->remaining_amount > 0 && $record->supplier_id !== null && (auth()->user()?->can('make_supplier_payment') ?? false))
                    ->schema(static fn (Purchase $record): array => [
                        TextInput::make('amount')
                            ->label('Amount (IQD)')
                            ->numeric()
                            ->default($record->remaining_amount)
                            ->required(),
                        Select::make('financial_account_id')
                            ->label('Account')
                            ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                            ->default(fn () => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'))
                            ->required(),
                    ])
                    ->action(static function (Purchase $record, array $data, SupplierPaymentService $service): void {
                        try {
                            $pay = $service->paySupplier([
                                'branch_id' => $record->branch_id,
                                'supplier_id' => $record->supplier_id,
                                'amount' => (int) $data['amount'],
                                'financial_account_id' => (int) $data['financial_account_id'],
                                'allocation_mode' => 'manual',
                                'manual_allocations' => [$record->id => (int) $data['amount']],
                            ]);
                            Notification::make()->title("{$pay->receipt_number} confirmed")->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('erp.messages.operation_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),

                Action::make('purchase_history')
                    ->label(__('erp.fields.revision_history'))
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->modalHeading(__('erp.fields.revision_history'))
                    ->modalContent(static fn (Purchase $record) => view('filament.components.purchase-history-modal', [
                        'purchase' => $record->load(['revisions.creator', 'returns.items', 'paymentAllocations.payment', 'correctionOf', 'correctedBy']),
                    ]))
                    ->modalSubmitAction(false),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
        ];
    }
}
