<?php

namespace App\Filament\Pages;

use App\Domain\Debts\StatementService;
use App\Enums\DocumentStatus;
use App\Enums\NavigationGroup;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Sale;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class CustomerDebtDashboardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Debts;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.customer-debt-dashboard';

    public ?int $selectedCustomerId = null;

    public static function getNavigationLabel(): string
    {
        return __('erp.nav_items.restaurant_debts');
    }

    public function getTitle(): string
    {
        return __('erp.nav_items.restaurant_debts');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_customer_debts') ?? false;
    }

    public function selectCustomer(int $customerId): void
    {
        $this->selectedCustomerId = $this->selectedCustomerId === $customerId ? null : $customerId;
    }

    public function getViewData(): array
    {
        $customers = Customer::query()->with(['sales' => function ($q): void {
            $q->where('status', DocumentStatus::Confirmed->value)->where('remaining_amount', '>', 0);
        }])->get();

        $indebted = $customers->filter(static fn (Customer $customer): bool => $customer->current_balance > 0);
        $totalDebt = $indebted->sum(static fn (Customer $customer): int => $customer->current_balance);

        $overdueSales = Sale::query()
            ->where('status', DocumentStatus::Confirmed->value)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<', now()->toDateString())
            ->get();

        $paymentsToday = (int) CustomerPayment::query()
            ->whereDate('payment_date', now()->toDateString())
            ->sum('amount');

        $paymentsThisMonth = (int) CustomerPayment::query()
            ->whereMonth('payment_date', now()->month)
            ->whereYear('payment_date', now()->year)
            ->sum('amount');

        $selectedDetail = null;
        if ($this->selectedCustomerId) {
            $selectedCustomer = Customer::query()->find($this->selectedCustomerId);
            if ($selectedCustomer) {
                $selectedDetail = app(StatementService::class)->outstandingDebtStatement($selectedCustomer);
            }
        }

        return [
            'totalDebt' => $totalDebt,
            'totalOverdue' => (int) $overdueSales->sum('remaining_amount'),
            'indebtedCount' => $indebted->count(),
            'paymentsToday' => $paymentsToday,
            'paymentsThisMonth' => $paymentsThisMonth,
            'indebtedCustomers' => $indebted,
            'selectedDetail' => $selectedDetail,
        ];
    }
}
