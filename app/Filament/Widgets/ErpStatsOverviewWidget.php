<?php

namespace App\Filament\Widgets;

use App\Domain\Reporting\FinancialReportService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ErpStatsOverviewWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return auth()->user()?->can('view_dashboard') ?? false;
    }

    protected function getStats(): array
    {
        $metrics = app(FinancialReportService::class)->dashboardMetrics(
            now()->startOfMonth()->toDateString(),
            now()->toDateString(),
        );

        $stats = [
            Stat::make(__('erp.dashboard.net_sales'), Money::format($metrics['net_sales_revenue']))
                ->description(__('erp.dashboard.retail_sales').': '.Money::format($metrics['retail_revenue']).' | '.__('erp.dashboard.wholesale_sales').': '.Money::format($metrics['wholesale_revenue']))
                ->color('success'),
            Stat::make(__('erp.dashboard.customer_debts'), Money::format($metrics['customer_outstanding_debt']))
                ->description(__('erp.dashboard.overdue_debts').': '.Money::format($metrics['overdue_debt']))
                ->color($metrics['customer_outstanding_debt'] > 0 ? 'danger' : 'success')
                ->url('/admin/customer-debt-dashboard-page'),
            Stat::make(__('erp.dashboard.supplier_debts'), Money::format($metrics['supplier_outstanding_debt']))
                ->color($metrics['supplier_outstanding_debt'] > 0 ? 'warning' : 'success')
                ->url('/admin/suppliers'),
            Stat::make(__('erp.dashboard.inventory_value'), Money::format($metrics['inventory_value']))
                ->description(__('erp.dashboard.meat_stock_kg').': '.$metrics['meat_stock_kg'].' kg')
                ->color('info')
                ->url('/admin/inventory-batches'),
            Stat::make(__('erp.dashboard.low_stock'), (string) $metrics['low_stock_count'])
                ->color($metrics['low_stock_count'] > 0 ? 'danger' : 'success')
                ->url('/admin/products'),
            Stat::make(__('erp.dashboard.expiring_soon'), (string) $metrics['expiring_soon_count'])
                ->color($metrics['expiring_soon_count'] > 0 ? 'warning' : 'success')
                ->url('/admin/inventory-batches'),
        ];

        if (auth()->user()?->can('view_profit')) {
            $stats[] = Stat::make(__('erp.dashboard.gross_profit'), Money::format($metrics['gross_profit']))
                ->description(__('erp.dashboard.operating_expenses').': '.Money::format($metrics['operating_expenses']))
                ->color('success');

            $stats[] = Stat::make(__('erp.dashboard.net_operating_profit'), Money::format($metrics['net_operating_profit']))
                ->description(__('erp.dashboard.cogs').': '.Money::format($metrics['cogs']))
                ->color($metrics['net_operating_profit'] >= 0 ? 'success' : 'danger');

            $stats[] = Stat::make(__('erp.dashboard.iqd_cash_balance'), Money::format($metrics['iqd_cash_balance']))
                ->description(__('erp.dashboard.usd_cash_balance').': $'.$metrics['usd_cash_balance'])
                ->color('info');
        }

        return $stats;
    }
}
