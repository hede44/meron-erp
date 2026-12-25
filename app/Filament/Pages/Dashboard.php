<?php

namespace App\Filament\Pages;

use App\Domain\Currency\ExchangeRateService;
use App\Domain\Finance\ExpenseService;
use App\Filament\Widgets\DailySalesChartWidget;
use App\Filament\Widgets\DashboardQuickActionsWidget;
use App\Filament\Widgets\ErpStatsOverviewWidget;
use App\Filament\Widgets\ExchangeRateHistoryChartWidget;
use App\Filament\Widgets\ExchangeRateWidget;
use App\Filament\Widgets\RevenueVsExpensesChartWidget;
use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function mount(): void
    {
        $user = auth()->user();

        if ($user && ! $user->can('view_dashboard') && $user->can('access_retail_pos')) {
            $this->redirect(route('erp.pos'));
        }
    }

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.dashboard');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.dashboard');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('quick_expense')
                ->label(__('erp.nav_items.quick_expense'))
                ->icon('heroicon-o-banknotes')
                ->color('warning')
                ->size('lg')
                ->visible(fn (): bool => auth()->user()?->can('manage_expenses') ?? false)
                ->schema([
                    Select::make('expense_category_id')
                        ->label(__('erp.nav_items.expense_categories'))
                        ->options(fn () => ExpenseCategory::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                        ->searchable()
                        ->required(),
                    Select::make('currency_code')
                        ->label(__('erp.fields.currency'))
                        ->options(['IQD' => __('erp.currencies.iqd'), 'USD' => __('erp.currencies.usd')])
                        ->default('IQD')
                        ->required()
                        ->live(),
                    TextInput::make('amount')
                        ->label(__('erp.fields.amount'))
                        ->numeric()
                        ->required()
                        ->helperText(fn ($get): string => ($get('currency_code') ?? 'IQD') === 'USD'
                            ? ((app(ExchangeRateService::class)->getLatestRate(null, false)?->rate_per_unit ?? __('erp.exchange_rate.unavailable')).' IQD/USD')
                            : 'IQD'),
                    Select::make('financial_account_id')
                        ->label(__('erp.fields.financial_account'))
                        ->options(fn () => FinancialAccount::query()->where('is_active', true)->pluck('name_ckb', 'id'))
                        ->default(fn () => FinancialAccount::query()->where('code', 'MAIN-CASH')->value('id'))
                        ->required(),
                    TextInput::make('description')
                        ->label(__('erp.fields.description'))
                        ->default(app()->getLocale() === 'ckb' ? 'خەرجی ڕۆژانە' : 'Expense')
                        ->maxLength(255),
                    FileUpload::make('receipt_path')
                        ->label('Receipt')
                        ->disk('public')
                        ->directory('expense-receipts'),
                    Textarea::make('notes')
                        ->label(__('erp.customer_fields.notes'))
                        ->rows(2),
                ])
                ->action(function (array $data, ExpenseService $expenseService): void {
                    $branchId = auth()->user()?->branch_id ?? Branch::query()->where('is_default', true)->value('id') ?? 1;
                    $currency = strtoupper((string) ($data['currency_code'] ?? 'IQD'));
                    $expense = $expenseService->recordExpense([
                        'branch_id' => $branchId,
                        'expense_category_id' => (int) $data['expense_category_id'],
                        'description' => $data['description'] ?: 'Expense',
                        'currency_code' => $currency,
                        'amount' => $currency === 'IQD' ? (int) $data['amount'] : null,
                        'original_amount' => $currency === 'USD' ? $data['amount'] : null,
                        'financial_account_id' => (int) $data['financial_account_id'],
                        'receipt_path' => $data['receipt_path'] ?? null,
                        'notes' => $data['notes'] ?? null,
                    ]);

                    Notification::make()
                        ->title("{$expense->expense_number} — ".Money::format($expense->amount))
                        ->success()
                        ->send();
                }),

            Action::make('open_pos')
                ->label(__('erp.actions.open_pos'))
                ->icon('heroicon-o-calculator')
                ->color('success')
                ->size('lg')
                ->url(fn (): string => route('erp.pos'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => auth()->user()?->can('access_retail_pos') ?? false),
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label(__('erp.fields.period'))
                ->options([
                    'today' => __('erp.reports.today'),
                    'yesterday' => __('erp.reports.yesterday'),
                    'this_week' => __('erp.reports.weekly'),
                    'this_month' => __('erp.reports.monthly'),
                    'last_month' => app()->getLocale() === 'ckb' ? 'مانگی ڕابردوو' : 'Last Month',
                    'this_year' => __('erp.reports.annual'),
                ])
                ->default('this_month'),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            DashboardQuickActionsWidget::class,
            ExchangeRateWidget::class,
            ErpStatsOverviewWidget::class,
            DailySalesChartWidget::class,
            RevenueVsExpensesChartWidget::class,
            ExchangeRateHistoryChartWidget::class,
        ];
    }
}
