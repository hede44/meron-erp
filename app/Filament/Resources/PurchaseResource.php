<?php

namespace App\Filament\Resources;

use App\Domain\Debts\SupplierPaymentService;
use App\Domain\Inventory\MeatStockPoolService;
use App\Domain\Purchasing\PurchaseReturnService;
use App\Enums\NavigationGroup;
use App\Filament\Resources\PurchaseResource\Pages;
use App\Models\FinancialAccount;
use App\Models\Purchase;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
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
            ->recordActions([
                Action::make('print_purchase')
                    ->label(__('erp.actions.print_receipt'))
                    ->icon('heroicon-o-printer')
                    ->url(static fn (Purchase $record): string => route('erp.purchase.receipt', ['purchase' => $record->id]))
                    ->openUrlInNewTab(),

                Action::make('record_yield')
                    ->label(__('erp.fields.record_yield'))
                    ->icon('heroicon-o-scale')
                    ->color('warning')
                    ->visible(static fn (Purchase $record): bool => ! $record->is_yield_processed && $record->status->value === 'confirmed')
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
                    ->visible(static fn (Purchase $record): bool => $record->remaining_amount > 0 && $record->supplier_id !== null && (auth()->user()?->can('make_supplier_payment') ?? false))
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
