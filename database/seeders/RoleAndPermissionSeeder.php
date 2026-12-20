<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Complete granular permission catalog for server-side authorization.
     *
     * @return array<int, string>
     */
    public static function allPermissions(): array
    {
        return [
            // Dashboard & Reports
            'view_dashboard',
            'view_financial_reports',
            'view_profit',
            'view_purchase_costs',
            'export_reports',

            // Products & Inventory
            'manage_products',
            'view_products',
            'manage_categories',
            'manage_units',
            'view_inventory',
            'manage_stock_counts',
            'adjust_stock',
            'approve_stock_adjustments',

            // Purchases & Suppliers
            'manage_suppliers',
            'create_bulk_meat_purchase',
            'create_market_purchase',
            'create_butcher_purchase',
            'create_clean_meat_purchase',
            'create_packaged_purchase',
            'view_purchases',
            'cancel_confirmed_purchase',
            'edit_any_purchase',
            'create_purchase_return',
            'view_accounts_payable',

            // Sales & POS
            'access_retail_pos',
            'create_wholesale_sale',
            'view_sales',
            'manage_selling_prices',
            'sell_below_min_price',
            'override_customer_price',
            'give_unauthorized_discount',
            'apply_unlimited_pos_discount',
            'edit_own_recent_invoice',
            'edit_any_invoice',
            'lock_invoices',
            'cancel_confirmed_invoice',
            'change_historical_date',
            'create_sale_return',
            'issue_credit_note',
            'manage_deliveries',
            'manage_stock_pools',

            // Customers & Debts
            'manage_customers',
            'view_customers',
            'exceed_credit_limit',
            'view_customer_debts',
            'receive_customer_payment',
            'reverse_payment',
            'view_supplier_debts',
            'make_supplier_payment',
            'view_account_statements',

            // Production & Waste
            'manage_recipes',
            'manage_production',
            'create_production_batch',
            'record_meat_cutting',
            'record_wastage',

            // Finance & Accounting
            'manage_expenses',
            'approve_expenses',
            'manage_cash_registers',
            'open_close_cash_register',
            'approve_register_discrepancy',
            'manage_account_transfers',
            'view_accounting_ledger',

            // Currency & Exchange Rates
            'view_exchange_rates',
            'refresh_exchange_rates',
            'configure_exchange_rates',
            'manage_usd_accounts',
            'receive_foreign_currency_payments',
            'view_fx_reports',

            // System
            'manage_users',
            'manage_roles',
            'view_activity_logs',
            'manage_settings',
            'manage_backups',
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::allPermissions() as $permissionName) {
            Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $roleMatrix = [
            UserRole::SuperAdmin->value => self::allPermissions(),

            UserRole::Owner->value => self::allPermissions(),

            UserRole::Manager->value => [
                'view_dashboard',
                'view_purchase_costs',
                'export_reports',
                'manage_products',
                'view_products',
                'manage_categories',
                'manage_units',
                'view_inventory',
                'manage_stock_pools',
                'manage_stock_counts',
                'adjust_stock',
                'approve_stock_adjustments',
                'manage_suppliers',
                'create_bulk_meat_purchase',
                'create_market_purchase',
                'create_butcher_purchase',
                'create_clean_meat_purchase',
                'create_packaged_purchase',
                'view_purchases',
                'edit_any_purchase',
                'create_purchase_return',
                'view_accounts_payable',
                'access_retail_pos',
                'create_wholesale_sale',
                'view_sales',
                'manage_selling_prices',
                'override_customer_price',
                'apply_unlimited_pos_discount',
                'edit_own_recent_invoice',
                'edit_any_invoice',
                'lock_invoices',
                'create_sale_return',
                'issue_credit_note',
                'manage_deliveries',
                'manage_customers',
                'view_customers',
                'view_customer_debts',
                'receive_customer_payment',
                'view_supplier_debts',
                'make_supplier_payment',
                'view_account_statements',
                'manage_recipes',
                'create_production_batch',
                'record_meat_cutting',
                'record_wastage',
                'manage_expenses',
                'open_close_cash_register',
                'approve_register_discrepancy',
                'view_activity_logs',
            ],

            UserRole::Accountant->value => [
                'view_dashboard',
                'view_financial_reports',
                'view_profit',
                'view_purchase_costs',
                'export_reports',
                'view_products',
                'view_inventory',
                'view_purchases',
                'view_accounts_payable',
                'view_sales',
                'lock_invoices',
                'view_customers',
                'view_customer_debts',
                'receive_customer_payment',
                'reverse_payment',
                'view_supplier_debts',
                'make_supplier_payment',
                'view_account_statements',
                'manage_expenses',
                'approve_expenses',
                'manage_cash_registers',
                'approve_register_discrepancy',
                'manage_account_transfers',
                'view_accounting_ledger',
                'view_fx_reports',
                'view_activity_logs',
            ],

            UserRole::Cashier->value => [
                'access_retail_pos',
                'view_products',
                'view_sales',
                'edit_own_recent_invoice',
                'create_sale_return',
                'open_close_cash_register',
                'view_exchange_rates',
                'receive_foreign_currency_payments',
            ],

            UserRole::WholesaleSales->value => [
                'view_dashboard',
                'view_products',
                'view_inventory',
                'create_wholesale_sale',
                'view_sales',
                'edit_own_recent_invoice',
                'manage_deliveries',
                'view_customers',
                'view_customer_debts',
                'receive_customer_payment',
                'view_account_statements',
            ],

            UserRole::InventoryEmployee->value => [
                'view_products',
                'view_inventory',
                'manage_stock_pools',
                'manage_stock_counts',
                'create_bulk_meat_purchase',
                'create_market_purchase',
                'create_butcher_purchase',
                'create_clean_meat_purchase',
                'create_packaged_purchase',
                'view_purchases',
                'record_wastage',
            ],

            UserRole::ButcherProduction->value => [
                'view_products',
                'view_inventory',
                'manage_recipes',
                'create_production_batch',
                'record_meat_cutting',
                'record_wastage',
            ],
        ];

        foreach ($roleMatrix as $roleName => $permissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($permissions);
        }
    }
}
