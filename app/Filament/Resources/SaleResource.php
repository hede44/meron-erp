<?php

namespace App\Filament\Resources;

use App\Domain\Sales\InvoiceCorrectionService;
use App\Domain\Sales\SaleReturnService;
use App\Enums\NavigationGroup;
use App\Enums\SaleChannel;
use App\Filament\Resources\SaleResource\Pages;
use App\Models\FinancialAccount;
use App\Models\Sale;
use App\Policies\SalePolicy;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.sales_invoices');
    }

    public static function getModelLabel(): string
    {
        return __('erp.nav_items.sales_invoices');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_sales') ?? false;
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
                TextColumn::make('sale_date')->label(__('erp.fields.date'))->dateTime()->sortable(),
                TextColumn::make('channel')->label('کەناڵ')->badge(),
                TextColumn::make('customer_name_snapshot')
                    ->label(__('erp.nav_groups.customers'))
                    ->formatStateUsing(static fn (Sale $record): string => $record->customer_free_name ?: (string) $record->customer_name_snapshot)
                    ->searchable(['customer_name_snapshot', 'customer_free_name']),
                TextColumn::make('revision_number')->label('وەشان')->badge()->color('gray'),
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
                Action::make('print_receipt')
                    ->label(__('erp.actions.print_receipt'))
                    ->icon('heroicon-o-printer')
                    ->url(static fn (Sale $record): string => $record->channel === SaleChannel::Wholesale
                        ? route('erp.wholesale.print', ['sale' => $record->id])
                        : route('erp.receipt.print', ['sale' => $record->id]))
                    ->openUrlInNewTab(),

                Action::make('history')
                    ->label(__('erp.fields.revision_history'))
                    ->icon('heroicon-o-clock')
                    ->color('gray')
                    ->modalHeading(__('erp.fields.revision_history'))
                    ->modalContent(static fn (Sale $record) => view('filament.components.sale-history-modal', [
                        'sale' => $record->load(['revisions.creator', 'returns.items', 'creditNotes', 'correctionOf', 'correctedBy']),
                    ]))
                    ->modalSubmitAction(false),

                Action::make('correct_invoice')
                    ->label('دەستکاریکردن')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->visible(static function (Sale $record): bool {
                        $user = auth()->user();

                        return $user ? app(SalePolicy::class)->correct($user, $record) : false;
                    })
                    ->schema(static fn (Sale $record): array => [
                        Textarea::make('reason')
                            ->label(__('erp.fields.correction_reason'))
                            ->required()
                            ->rows(2),
                        Repeater::make('items')
                            ->label(__('erp.nav_items.products'))
                            ->default($record->items->map(static fn ($item): array => [
                                'product_id' => $item->product_id,
                                'unit_id' => $item->unit_id,
                                'quantity' => (string) $item->quantity,
                                'unit_price' => (int) $item->unit_price,
                                'discount_amount' => (int) $item->discount_amount,
                            ])->all())
                            ->schema([
                                Select::make('product_id')
                                    ->relationship('items.product', 'name_ckb')
                                    ->options(\App\Models\Product::query()->pluck('name_ckb', 'id'))
                                    ->required(),
                                TextInput::make('quantity')->numeric()->step('0.001')->required(),
                                TextInput::make('unit_price')->numeric()->required(),
                                TextInput::make('discount_amount')->numeric()->default(0),
                            ])
                            ->columns(4)
                            ->required(),
                        TextInput::make('invoice_discount')
                            ->label(__('erp.pos.invoice_discount'))
                            ->numeric()
                            ->default((int) $record->invoice_discount_amount),
                    ])
                    ->action(static function (Sale $record, array $data, InvoiceCorrectionService $service): void {
                        try {
                            $replacement = $service->correctSale(
                                $record,
                                [
                                    'items' => $data['items'],
                                    'invoice_discount' => (int) ($data['invoice_discount'] ?? 0),
                                ],
                                (string) $data['reason'],
                                auth()->user(),
                            );
                            Notification::make()->title("Corrected -> {$replacement->invoice_number}")->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('erp.messages.operation_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),

                Action::make('return_items')
                    ->label(__('erp.nav_items.sales_returns'))
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(static fn (Sale $record): bool => (auth()->user()?->can('create_sale_return') ?? false) && $record->status->value === 'confirmed')
                    ->schema(static fn (Sale $record): array => [
                        Select::make('refund_method')
                            ->label(app()->getLocale() === 'ckb' ? 'شێوازی گەڕاندنەوە' : 'Refund Method')
                            ->options([
                                'customer_credit' => app()->getLocale() === 'ckb' ? 'کەمکردنەوە لە قەرزی کڕیار' : 'Customer Debt Credit',
                                'cash_refund' => app()->getLocale() === 'ckb' ? 'گەڕاندنەوەی پارەی کاش' : 'Cash Refund',
                                'credit_note' => app()->getLocale() === 'ckb' ? 'ئیشعاری قەرز (CN)' : 'Credit Note (CN)',
                            ])
                            ->default($record->customer_id ? 'customer_credit' : 'cash_refund')
                            ->required(),
                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                            ->default(fn () => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id')),
                        Textarea::make('reason')
                            ->label(__('erp.fields.reason'))
                            ->default(app()->getLocale() === 'ckb' ? 'گەڕانەوەی پسووڵە' : 'Invoice return')
                            ->rows(2),
                        Repeater::make('items')
                            ->label(__('erp.nav_items.products'))
                            ->default($record->items->map(static fn ($item): array => [
                                'sale_item_id' => $item->id,
                                'base_quantity' => (string) $item->base_quantity,
                                'is_resellable' => true,
                            ])->all())
                            ->schema([
                                Select::make('sale_item_id')
                                    ->label(__('erp.fields.product'))
                                    ->options($record->items->pluck('product_name_snapshot', 'id'))
                                    ->required(),
                                TextInput::make('base_quantity')
                                    ->label(app()->getLocale() === 'ckb' ? 'بڕی گەڕاوە (کگم / دانە)' : 'Return Qty')
                                    ->numeric()
                                    ->step('0.001')
                                    ->required(),
                                Checkbox::make('is_resellable')
                                    ->label(app()->getLocale() === 'ckb' ? 'گەڕانەوە بۆ کۆگا (شیاوی فرۆشتنەوە)' : 'Return to Stock (Resellable)')
                                    ->default(true),
                            ])
                            ->columns(3),
                    ])
                    ->action(static function (Sale $record, array $data, SaleReturnService $service): void {
                        try {
                            $ret = $service->confirmReturn(
                                sale: $record,
                                items: $data['items'],
                                refundMethod: $data['refund_method'],
                                financialAccountId: ! empty($data['financial_account_id']) ? (int) $data['financial_account_id'] : null,
                                reason: (string) ($data['reason'] ?? 'Invoice return'),
                                issueCreditNote: $data['refund_method'] === 'credit_note',
                            );
                            Notification::make()->title("Return {$ret->return_number} confirmed")->success()->send();
                        } catch (\Throwable $exception) {
                            Notification::make()->title(__('erp.messages.operation_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),

                Action::make('toggle_lock')
                    ->label(static fn (Sale $record): string => $record->is_locked ? 'Unlock' : 'Lock')
                    ->icon('heroicon-o-lock-closed')
                    ->color('gray')
                    ->visible(static fn (): bool => auth()->user()?->can('lock_invoices') ?? false)
                    ->action(static function (Sale $record): void {
                        $record->forceFill(['is_locked' => ! $record->is_locked])->save();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSales::route('/'),
        ];
    }
}
