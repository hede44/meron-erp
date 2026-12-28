<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ResetTransactionsCommand extends Command
{
    protected $signature = 'erp:reset-transactions {--force : Execute without interactive confirmation}';

    protected $description = 'Reset all receipts, purchases, stock batches, debts, cash movements, expenses, production, and journals while keeping products, prices, users, and settings.';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Reset all receipts, buying invoices, stock, debts, expenses, and journals?')) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $tablesToClear = [
            'deliveries',
            'invoice_revisions',
            'credit_note_items',
            'credit_notes',
            'sale_return_items',
            'sale_returns',
            'payment_allocations',
            'customer_payments',
            'customer_ledger_entries',
            'customer_price_history',
            'held_orders',
            'sale_items',
            'sales',
            'purchase_revisions',
            'purchase_return_items',
            'purchase_returns',
            'supplier_payment_allocations',
            'supplier_payments',
            'supplier_ledger_entries',
            'purchase_items',
            'purchases',
            'wastages',
            'production_inputs',
            'production_outputs',
            'production_batches',
            'stock_count_items',
            'stock_counts',
            'stock_movements',
            'inventory_batches',
            'expenses',
            'financial_transactions',
            'cash_register_sessions',
            'journal_entry_lines',
            'journal_entries',
            'activity_log',
        ];

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tablesToClear as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', 'is_lightweight')) {
                DB::table('suppliers')->where('is_lightweight', true)->delete();
            }

            if (Schema::hasTable('invoice_sequences')) {
                DB::table('invoice_sequences')->update(['current_number' => 0]);
            }

            if (Schema::hasTable('products')) {
                DB::table('products')->update([
                    'average_cost' => 0,
                    'last_purchase_cost' => 0,
                ]);
            }

            if (Schema::hasTable('meat_stock_pools')) {
                DB::table('meat_stock_pools')->update([
                    'average_cost' => 0,
                    'last_purchase_cost' => 0,
                ]);
            }

            if (Schema::hasTable('financial_accounts')) {
                DB::table('financial_accounts')->update(['opening_balance' => 0]);
            }

            if (Schema::hasTable('customers')) {
                DB::table('customers')->update(['opening_balance' => 0]);
            }

            if (Schema::hasTable('suppliers')) {
                DB::table('suppliers')->update(['opening_balance' => 0]);
            }

            if (Schema::hasTable('pos_terminals') && Schema::hasColumn('pos_terminals', 'display_state')) {
                DB::table('pos_terminals')->update(['display_state' => null]);
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->info('All receipts, buying invoices, stock batches, debts, and journal transactions have been reset cleanly.');

        return self::SUCCESS;
    }
}
