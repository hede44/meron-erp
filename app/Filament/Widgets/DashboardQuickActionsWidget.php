<?php

namespace App\Filament\Widgets;

use App\Enums\PurchaseCategory;
use App\Filament\Pages\AccountsPayablePage;
use App\Filament\Pages\CustomerDebtDashboardPage;
use App\Filament\Pages\InventoryDashboardPage;
use App\Filament\Pages\MeatPurchasePage;
use App\Filament\Pages\QuickPriceManagementPage;
use App\Filament\Pages\ReceivePaymentPage;
use App\Filament\Pages\ReportsCenterPage;
use App\Filament\Resources\ExpenseResource;
use App\Filament\Resources\SaleResource;
use Filament\Widgets\Widget;

class DashboardQuickActionsWidget extends Widget
{
    protected string $view = 'filament.widgets.dashboard-quick-actions-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    /**
     * @return array<int, array{label: string, url: string, icon: string, style: string, new_tab: bool, visible: bool}>
     */
    public function getButtons(): array
    {
        $user = auth()->user();

        $items = [
            [
                'label' => __('erp.quick_actions.pos'),
                'url' => route('erp.pos'),
                'icon' => 'heroicon-o-calculator',
                'style' => 'is-pos',
                'new_tab' => true,
                'visible' => $user?->can('access_retail_pos') ?? false,
            ],
            [
                'label' => __('erp.quick_actions.market_purchase'),
                'url' => MeatPurchasePage::getUrl(['mode' => PurchaseCategory::Market->value]),
                'icon' => 'heroicon-o-truck',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => ($user?->can('create_market_purchase') || $user?->can('create_bulk_meat_purchase')) ?? false,
            ],
            [
                'label' => __('erp.quick_actions.butcher_purchase'),
                'url' => MeatPurchasePage::getUrl(['mode' => PurchaseCategory::Butcher->value]),
                'icon' => 'heroicon-o-shopping-bag',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => ($user?->can('create_butcher_purchase') || $user?->can('create_bulk_meat_purchase')) ?? false,
            ],
            [
                'label' => __('erp.quick_actions.expenses'),
                'url' => ExpenseResource::getUrl('create'),
                'icon' => 'heroicon-o-banknotes',
                'style' => 'is-amber',
                'new_tab' => false,
                'visible' => ($user?->can('view_dashboard') && $user?->can('manage_expenses')) ?? false,
            ],
            [
                'label' => __('erp.quick_actions.receive_payment'),
                'url' => ReceivePaymentPage::getUrl(),
                'icon' => 'heroicon-o-arrow-down-tray',
                'style' => 'is-emerald',
                'new_tab' => false,
                'visible' => $user?->can('receive_customer_payment') ?? false,
            ],
            [
                'label' => __('erp.quick_actions.restaurant_accounts'),
                'url' => CustomerDebtDashboardPage::getUrl(),
                'icon' => 'heroicon-o-building-storefront',
                'style' => 'is-amber',
                'new_tab' => false,
                'visible' => $user?->can('view_customer_debts') ?? false,
            ],
            [
                'label' => __('erp.quick_actions.our_debts'),
                'url' => AccountsPayablePage::getUrl(),
                'icon' => 'heroicon-o-credit-card',
                'style' => 'is-danger',
                'new_tab' => false,
                'visible' => ($user?->can('view_accounts_payable') || $user?->can('view_supplier_debts')) ?? false,
            ],
            [
                'label' => __('erp.quick_actions.price_management'),
                'url' => QuickPriceManagementPage::getUrl(),
                'icon' => 'heroicon-o-tag',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => ($user?->can('view_dashboard') && ($user?->can('manage_selling_prices') || $user?->can('manage_products'))) ?? false,
            ],
            [
                'label' => __('erp.quick_actions.inventory'),
                'url' => InventoryDashboardPage::getUrl(),
                'icon' => 'heroicon-o-cube',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => $user?->can('view_inventory') ?? false,
            ],
            [
                'label' => __('erp.quick_actions.invoices'),
                'url' => SaleResource::getUrl('index'),
                'icon' => 'heroicon-o-receipt-percent',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => $user?->can('view_sales') ?? false,
            ],
            [
                'label' => __('erp.quick_actions.reports'),
                'url' => ReportsCenterPage::getUrl(),
                'icon' => 'heroicon-o-document-chart-bar',
                'style' => 'is-brand',
                'new_tab' => false,
                'visible' => ($user?->can('view_financial_reports') || $user?->can('export_reports')) ?? false,
            ],
        ];

        return array_values(array_filter($items, static fn (array $btn): bool => $btn['visible']));
    }
}
