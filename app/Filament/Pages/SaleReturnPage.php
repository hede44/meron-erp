<?php

namespace App\Filament\Pages;

use App\Domain\Sales\SaleReturnService;
use App\Enums\DocumentStatus;
use App\Enums\NavigationGroup;
use App\Models\FinancialAccount;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Support\Money;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use UnitEnum;

class SaleReturnPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.sale-return-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return app()->getLocale() === 'ckb' ? 'گەڕانەوەی پسووڵە' : __('erp.nav_items.sales_returns');
    }

    public function getTitle(): string
    {
        return app()->getLocale() === 'ckb' ? 'گەڕانەوەی پسووڵە' : __('erp.nav_items.sales_returns');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create_sale_return') && (auth()->user()?->can('view_dashboard') ?? false);
    }

    public function mount(): void
    {
        $this->form->fill([
            'sale_id' => null,
            'refund_method' => 'cash_refund',
            'financial_account_id' => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
            'reason' => app()->getLocale() === 'ckb' ? 'گەڕانەوەی پسووڵە' : 'Invoice return',
            'items' => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $isCkb = app()->getLocale() === 'ckb';

        return $schema
            ->statePath('data')
            ->components([
                Section::make($isCkb ? 'گەڕانەوەی پسووڵە بۆ کۆگا' : 'Return Sales Invoice to Stock')
                    ->columns(2)
                    ->schema([
                        Select::make('sale_id')
                            ->label(__('erp.fields.invoice_number'))
                            ->placeholder($isCkb ? 'پسووڵە هەڵبژێرە (RT / WS)...' : 'Select invoice...')
                            ->options(fn () => Sale::query()
                                ->where('status', DocumentStatus::Confirmed->value)
                                ->orderByDesc('id')
                                ->limit(100)
                                ->get()
                                ->mapWithKeys(static fn (Sale $sale): array => [
                                    $sale->id => "{$sale->invoice_number} — {$sale->customer_name_snapshot} (".Money::format($sale->total_amount).')',
                                ]))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set): void {
                                if (! $state) {
                                    $set('items', []);

                                    return;
                                }

                                $sale = Sale::query()->with('items.product.baseUnit')->find($state);
                                if (! $sale) {
                                    $set('items', []);

                                    return;
                                }

                                $set('refund_method', $sale->customer_id ? 'customer_credit' : 'cash_refund');

                                $lines = [];
                                foreach ($sale->items as $item) {
                                    $alreadyReturned = (float) SaleReturnItem::query()
                                        ->where('sale_item_id', $item->id)
                                        ->sum('base_quantity');
                                    $remaining = max(0, (float) $item->base_quantity - $alreadyReturned);

                                    if ($remaining <= 0) {
                                        continue;
                                    }

                                    $lines[] = [
                                        'sale_item_id' => $item->id,
                                        'product_name' => $item->product_name_snapshot.' ('.($item->product?->baseUnit?->localized_symbol ?? $item->unit_name_snapshot ?? 'کگم').')',
                                        'base_quantity' => number_format($remaining, 3, '.', ''),
                                        'is_resellable' => true,
                                    ];
                                }

                                $set('items', $lines);
                            }),

                        Select::make('refund_method')
                            ->label($isCkb ? 'شێوازی گەڕاندنەوە' : 'Refund Method')
                            ->options([
                                'cash_refund' => $isCkb ? 'گەڕاندنەوەی پارەی کاش' : 'Cash Refund',
                                'customer_credit' => $isCkb ? 'کەمکردنەوە لە قەرزی کڕیار' : 'Customer Debt Credit',
                                'credit_note' => $isCkb ? 'ئیشعاری قەرز (CN)' : 'Credit Note (CN)',
                            ])
                            ->default('cash_refund')
                            ->required()
                            ->live(),

                        Select::make('financial_account_id')
                            ->label(__('erp.fields.financial_account'))
                            ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                            ->default(fn () => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'))
                            ->visible(fn ($get): bool => ($get('refund_method') ?? 'cash_refund') === 'cash_refund'),

                        Textarea::make('reason')
                            ->label(__('erp.fields.reason'))
                            ->rows(1),

                        Repeater::make('items')
                            ->label(__('erp.nav_items.products'))
                            ->schema([
                                Select::make('sale_item_id')
                                    ->label(__('erp.fields.product'))
                                    ->options(function ($get): array {
                                        $saleId = $get('../../sale_id');
                                        if (! $saleId) {
                                            return [];
                                        }

                                        return Sale::query()->with('items')->find($saleId)?->items->pluck('product_name_snapshot', 'id')->all() ?? [];
                                    })
                                    ->required(),
                                TextInput::make('base_quantity')
                                    ->label($isCkb ? 'بڕی گەڕاوە (کگم / دانە)' : 'Return Quantity (kg/pcs)')
                                    ->numeric()
                                    ->step('0.001')
                                    ->minValue(0.001)
                                    ->required(),
                                Checkbox::make('is_resellable')
                                    ->label($isCkb ? 'گەڕانەوە بۆ کۆگا (شیاوی فرۆشتنەوەیە)' : 'Return to Stock (Resellable)')
                                    ->default(true),
                            ])
                            ->columns(3)
                            ->minItems(1)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function confirmReturn(SaleReturnService $returnService): void
    {
        $state = $this->form->getState();

        try {
            $sale = Sale::query()->findOrFail($state['sale_id']);
            $ret = $returnService->confirmReturn(
                sale: $sale,
                items: $state['items'] ?? [],
                refundMethod: (string) ($state['refund_method'] ?? 'cash_refund'),
                financialAccountId: ! empty($state['financial_account_id']) ? (int) $state['financial_account_id'] : null,
                reason: (string) ($state['reason'] ?? 'گەڕانەوەی پسووڵە'),
                issueCreditNote: ($state['refund_method'] ?? '') === 'credit_note',
            );

            Notification::make()
                ->title("{$ret->return_number} — ".Money::format($ret->total_amount))
                ->success()
                ->send();

            $this->form->fill([
                'sale_id' => null,
                'refund_method' => 'cash_refund',
                'financial_account_id' => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'),
                'reason' => app()->getLocale() === 'ckb' ? 'گەڕانەوەی پسووڵە' : 'Invoice return',
                'items' => [],
            ]);
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('erp.messages.operation_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getRecentReturnsProperty(): Collection
    {
        return SaleReturn::query()
            ->with(['sale', 'items.product.baseUnit'])
            ->orderByDesc('id')
            ->limit(25)
            ->get();
    }
}
