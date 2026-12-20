<?php

namespace App\Domain\Reporting;

use App\Domain\Currency\ExchangeRateService;
use App\Enums\DocumentStatus;
use App\Enums\SaleChannel;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\InventoryBatch;
use App\Models\JournalEntryLine;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Wastage;
use App\Support\Money;
use Carbon\Carbon;

class FinancialReportService
{
    public function __construct(
        private readonly ExchangeRateService $exchangeRateService,
    ) {}

    /**
     * Profit & Loss statement derived strictly from posted double-entry journal lines.
     *
     * @return array<string, int>
     */
    public function profitAndLoss(string $fromDate, string $toDate): array
    {
        $byCode = function (string $code, string $side) use ($fromDate, $toDate): int {
            return (int) JournalEntryLine::query()
                ->whereHas('account', fn ($q) => $q->where('code', $code))
                ->whereHas('journalEntry', fn ($q) => $q
                    ->where('status', 'posted')
                    ->whereDate('entry_date', '>=', $fromDate)
                    ->whereDate('entry_date', '<=', $toDate))
                ->sum($side);
        };

        $retailRevenue = $byCode('4000', 'credit') - $byCode('4000', 'debit');
        $wholesaleRevenue = $byCode('4010', 'credit') - $byCode('4010', 'debit');
        $salesReturns = $byCode('4100', 'debit') - $byCode('4100', 'credit');
        $netSalesRevenue = $retailRevenue + $wholesaleRevenue - $salesReturns;

        $cogs = $byCode('5000', 'debit') - $byCode('5000', 'credit');
        $grossProfit = $netSalesRevenue - $cogs;

        $operatingExpenses = $byCode('6000', 'debit') - $byCode('6000', 'credit');
        $inventoryWasteLoss = $byCode('5100', 'debit') - $byCode('5100', 'credit');
        $netOperatingProfit = $grossProfit - $operatingExpenses - $inventoryWasteLoss;

        return [
            'retail_revenue' => $retailRevenue,
            'wholesale_revenue' => $wholesaleRevenue,
            'sales_returns' => $salesReturns,
            'net_sales_revenue' => $netSalesRevenue,
            'cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'operating_expenses' => $operatingExpenses,
            'inventory_waste_loss' => $inventoryWasteLoss,
            'net_operating_profit' => $netOperatingProfit,
        ];
    }

    /**
     * Native-currency cash balances (IQD accounts in IQD, USD accounts in physical USD, plus consolidated IQD reporting equivalent).
     *
     * @return array{iqd_balance: int, usd_balance: string, usd_iqd_equivalent: int, consolidated_iqd: int}
     */
    public function currencyBalances(): array
    {
        $iqdAccountIds = FinancialAccount::query()->where('is_active', true)->where('currency_code', 'IQD')->pluck('id');
        $usdAccountIds = FinancialAccount::query()->where('is_active', true)->where('currency_code', 'USD')->pluck('id');

        $iqdOpening = (int) FinancialAccount::query()->whereIn('id', $iqdAccountIds)->sum('opening_balance');
        $iqdIn = (int) FinancialTransaction::query()->whereIn('financial_account_id', $iqdAccountIds)->where('direction', 'in')->sum('amount');
        $iqdOut = (int) FinancialTransaction::query()->whereIn('financial_account_id', $iqdAccountIds)->where('direction', 'out')->sum('amount');
        $iqdBalance = $iqdOpening + $iqdIn - $iqdOut;

        $usdIn = (string) FinancialTransaction::query()->whereIn('financial_account_id', $usdAccountIds)->where('direction', 'in')->sum('original_amount');
        $usdOut = (string) FinancialTransaction::query()->whereIn('financial_account_id', $usdAccountIds)->where('direction', 'out')->sum('original_amount');
        $usdBalance = bcsub(number_format((float) $usdIn, 2, '.', ''), number_format((float) $usdOut, 2, '.', ''), 2);

        $latestRate = $this->exchangeRateService->getLatestRate(null, false);
        $usdIqdEquivalent = ($latestRate && bccomp($usdBalance, '0', 2) !== 0)
            ? Money::multiplyToIqd($usdBalance, (string) $latestRate->rate_per_unit)
            : 0;

        return [
            'iqd_balance' => $iqdBalance,
            'usd_balance' => $usdBalance,
            'usd_iqd_equivalent' => $usdIqdEquivalent,
            'consolidated_iqd' => $iqdBalance + $usdIqdEquivalent,
        ];
    }

    /**
     * Full reconciliation proving Trial Balance, AR, AP, and Inventory integrity.
     *
     * @return array<string, mixed>
     */
    public function reconciliationReport(): array
    {
        $totalDebits = (int) JournalEntryLine::query()
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->sum('debit');

        $totalCredits = (int) JournalEntryLine::query()
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
            ->sum('credit');

        $glBalance = function (string $code, string $normal): int {
            $debit = (int) JournalEntryLine::query()
                ->whereHas('account', fn ($q) => $q->where('code', $code))
                ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
                ->sum('debit');
            $credit = (int) JournalEntryLine::query()
                ->whereHas('account', fn ($q) => $q->where('code', $code))
                ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
                ->sum('credit');

            return $normal === 'debit' ? ($debit - $credit) : ($credit - $debit);
        };

        $batchInventoryValue = 0;
        foreach (InventoryBatch::query()->where('status', 'active')->get() as $batch) {
            $batchInventoryValue += Money::multiplyToIqd((string) $batch->remaining_quantity, (string) $batch->unit_cost);
        }

        foreach (Purchase::query()->where('status', DocumentStatus::Confirmed->value)->where('is_yield_processed', false)->get() as $unprocessed) {
            $batchInventoryValue += $unprocessed->total_amount + $unprocessed->acquisition_expenses_total;
        }

        $customerSubledgerTotal = Customer::query()->get()->sum(static fn (Customer $c): int => $c->current_balance);
        $supplierSubledgerTotal = Supplier::query()->get()->sum(static fn (Supplier $s): int => $s->current_balance);

        return [
            'trial_balance' => [
                'total_debits' => $totalDebits,
                'total_credits' => $totalCredits,
                'is_balanced' => $totalDebits === $totalCredits,
            ],
            'inventory' => [
                'gl_balance' => $glBalance('1200', 'debit'),
                'batch_valuation' => $batchInventoryValue,
            ],
            'accounts_receivable' => [
                'gl_balance' => $glBalance('1100', 'debit'),
                'customer_subledger' => $customerSubledgerTotal,
            ],
            'accounts_payable' => [
                'gl_balance' => $glBalance('2000', 'credit'),
                'supplier_subledger' => $supplierSubledgerTotal,
            ],
        ];
    }

    /**
     * Real-time Dashboard KPIs computed strictly from confirmed transactions (zero hardcoded values).
     *
     * @return array<string, mixed>
     */
    public function dashboardMetrics(?string $fromDate = null, ?string $toDate = null): array
    {
        $from = $fromDate ?? now()->toDateString();
        $to = $toDate ?? now()->toDateString();
        $pnl = $this->profitAndLoss($from, $to);
        $balances = $this->currencyBalances();

        $customerDebt = Customer::query()->get()->sum(static fn (Customer $c): int => max(0, $c->current_balance));
        $supplierDebt = Supplier::query()->get()->sum(static fn (Supplier $s): int => max(0, $s->current_balance));
        $overdueDebt = (int) Sale::query()
            ->where('status', DocumentStatus::Confirmed->value)
            ->where('remaining_amount', '>', 0)
            ->whereDate('due_date', '<', now()->toDateString())
            ->sum('remaining_amount');

        $debtCollected = (int) CustomerPayment::query()
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to)
            ->sum('amount');

        $inventoryValue = 0;
        $meatStockKg = '0.000';
        foreach (InventoryBatch::query()->with('product.baseUnit')->where('status', 'active')->get() as $batch) {
            $inventoryValue += Money::multiplyToIqd((string) $batch->remaining_quantity, (string) $batch->unit_cost);
            if ($batch->product?->baseUnit?->is_weight) {
                $meatStockKg = bcadd($meatStockKg, (string) $batch->remaining_quantity, 3);
            }
        }
        foreach (Purchase::query()->where('status', DocumentStatus::Confirmed->value)->where('is_yield_processed', false)->get() as $unprocessed) {
            $inventoryValue += $unprocessed->total_amount + $unprocessed->acquisition_expenses_total;
        }

        $lowStockCount = Product::query()->where('is_active', true)->where('track_inventory', true)
            ->with(['inventoryBatches', 'meatStockPool'])
            ->get()
            ->filter(static fn (Product $p): bool => (float) $p->getCurrentStock() <= (float) $p->min_stock_level)
            ->count();

        $expiringSoonCount = InventoryBatch::query()
            ->where('status', 'active')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(7)->toDateString())
            ->count();

        $wastedKg = (float) Wastage::query()
            ->whereDate('wastage_date', '>=', $from)
            ->whereDate('wastage_date', '<=', $to)
            ->sum('quantity');

        return array_merge($pnl, [
            'customer_outstanding_debt' => $customerDebt,
            'supplier_outstanding_debt' => $supplierDebt,
            'overdue_debt' => $overdueDebt,
            'debt_collected' => $debtCollected,
            'cash_balance' => $balances['iqd_balance'],
            'iqd_cash_balance' => $balances['iqd_balance'],
            'usd_cash_balance' => $balances['usd_balance'],
            'consolidated_iqd_balance' => $balances['consolidated_iqd'],
            'inventory_value' => $inventoryValue,
            'meat_stock_kg' => $meatStockKg,
            'low_stock_count' => $lowStockCount,
            'expiring_soon_count' => $expiringSoonCount,
            'wasted_kg' => number_format($wastedKg, 3, '.', ''),
            'confirmed_sales_count' => Sale::query()
                ->where('status', DocumentStatus::Confirmed->value)
                ->whereDate('sale_date', '>=', $from)
                ->whereDate('sale_date', '<=', $to)
                ->count(),
        ]);
    }

    /**
     * Real confirmed daily retail & wholesale sales series for dashboard charts.
     *
     * @return array{labels: array<int, string>, retail: array<int, int>, wholesale: array<int, int>}
     */
    public function dailySalesSeries(int $days = 14): array
    {
        $labels = [];
        $retail = [];
        $wholesale = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i)->toDateString();
            $labels[] = $date;
            $retail[] = (int) Sale::query()
                ->where('status', DocumentStatus::Confirmed->value)
                ->where('channel', SaleChannel::RetailPos->value)
                ->whereDate('sale_date', $date)
                ->sum('total_amount');
            $wholesale[] = (int) Sale::query()
                ->where('status', DocumentStatus::Confirmed->value)
                ->where('channel', SaleChannel::Wholesale->value)
                ->whereDate('sale_date', $date)
                ->sum('total_amount');
        }

        return compact('labels', 'retail', 'wholesale');
    }

    /**
     * Real exchange rate history series for dashboard chart.
     *
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public function exchangeRateSeries(int $limit = 15): array
    {
        $rates = ExchangeRate::query()
            ->where('location', $this->exchangeRateService->activeLocation())
            ->orderByDesc('source_observed_at')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return [
            'labels' => $rates->map(static fn (ExchangeRate $r): string => $r->source_observed_at->format('d-m H:i'))->all(),
            'values' => $rates->map(static fn (ExchangeRate $r): int => $r->quoted_value)->all(),
        ];
    }

    /**
     * Comprehensive business report for daily, weekly, monthly, annual, or custom period.
     * Aggregates real confirmed purchases, sales, debts, inventory, finance, and production metrics.
     *
     * @return array<string, mixed>
     */
    public function comprehensiveBusinessReport(string $fromDate, string $toDate): array
    {
        $pnl = $this->profitAndLoss($fromDate, $toDate);
        $balances = $this->currencyBalances();

        $purchases = Purchase::query()
            ->with('items')
            ->where('status', DocumentStatus::Confirmed->value)
            ->whereDate('purchase_date', '>=', $fromDate)
            ->whereDate('purchase_date', '<=', $toDate)
            ->get();

        $purchaseSummary = [
            'market_total' => 0,
            'butcher_total' => 0,
            'clean_meat_total' => 0,
            'packaged_total' => 0,
            'total_kg' => '0.000',
            'total_value' => 0,
            'acquisition_expenses' => 0,
            'new_supplier_debts' => 0,
        ];

        foreach ($purchases as $purchase) {
            $cat = $purchase->purchase_category?->value ?? 'packaged';
            $val = $purchase->total_amount;
            $purchaseSummary['total_value'] += $val;
            $purchaseSummary['acquisition_expenses'] += $purchase->acquisition_expenses_total;
            $purchaseSummary['new_supplier_debts'] += $purchase->remaining_amount;
            match ($cat) {
                'market' => $purchaseSummary['market_total'] += $val,
                'butcher' => $purchaseSummary['butcher_total'] += $val,
                'clean_meat' => $purchaseSummary['clean_meat_total'] += $val,
                default => $purchaseSummary['packaged_total'] += $val,
            };
            foreach ($purchase->items as $item) {
                $purchaseSummary['total_kg'] = bcadd($purchaseSummary['total_kg'], (string) $item->base_quantity, 3);
            }
        }

        $supplierPaidInPeriod = (int) SupplierPayment::query()
            ->whereDate('payment_date', '>=', $fromDate)
            ->whereDate('payment_date', '<=', $toDate)
            ->sum('amount');

        $sales = Sale::query()
            ->with('items.product.baseUnit')
            ->where('status', DocumentStatus::Confirmed->value)
            ->whereDate('sale_date', '>=', $fromDate)
            ->whereDate('sale_date', '<=', $toDate)
            ->get();

        $totalSoldKg = '0.000';
        $totalDiscounts = 0;
        foreach ($sales as $sale) {
            $totalDiscounts += $sale->discount_amount;
            foreach ($sale->items as $item) {
                if ($item->product?->baseUnit?->is_weight) {
                    $totalSoldKg = bcadd($totalSoldKg, (string) $item->base_quantity, 3);
                }
            }
        }

        $returnsTotal = (int) SaleReturn::query()
            ->whereDate('return_date', '>=', $fromDate)
            ->whereDate('return_date', '<=', $toDate)
            ->sum('total_amount');

        $customerDebtCollected = (int) CustomerPayment::query()
            ->whereDate('payment_date', '>=', $fromDate)
            ->whereDate('payment_date', '<=', $toDate)
            ->sum('amount');

        $productionBatches = ProductionBatch::query()
            ->where('status', DocumentStatus::Confirmed->value)
            ->whereDate('production_date', '>=', $fromDate)
            ->whereDate('production_date', '<=', $toDate)
            ->get();

        $productionInputKg = '0.000';
        $productionOutputKg = '0.000';
        $productionWasteKg = '0.000';
        foreach ($productionBatches as $batch) {
            $productionInputKg = bcadd($productionInputKg, (string) $batch->total_input_weight, 3);
            $productionOutputKg = bcadd($productionOutputKg, (string) $batch->total_output_weight, 3);
            $productionWasteKg = bcadd($productionWasteKg, (string) $batch->waste_weight, 3);
        }

        $standaloneWasteKg = number_format((float) Wastage::query()
            ->where('is_embedded_in_production_cost', false)
            ->whereDate('wastage_date', '>=', $fromDate)
            ->whereDate('wastage_date', '<=', $toDate)
            ->sum('quantity'), 3, '.', '');

        $inventoryValue = 0;
        foreach (InventoryBatch::query()->where('status', 'active')->get() as $batch) {
            $inventoryValue += Money::multiplyToIqd((string) $batch->remaining_quantity, (string) $batch->unit_cost);
        }

        $expensesByCategory = Expense::query()
            ->with('category')
            ->whereDate('expense_date', '>=', $fromDate)
            ->whereDate('expense_date', '<=', $toDate)
            ->get()
            ->groupBy(fn (Expense $e): string => $e->category?->localized_name ?? '-')
            ->map(fn ($group): int => (int) $group->sum('amount'))
            ->all();

        $customerReceivables = Customer::query()->get()->sum(static fn (Customer $c): int => max(0, $c->current_balance));
        $supplierPayables = Supplier::query()->get()->sum(static fn (Supplier $s): int => max(0, $s->current_balance));

        return [
            'period' => ['from' => $fromDate, 'to' => $toDate],
            'purchases' => array_merge($purchaseSummary, ['supplier_payments' => $supplierPaidInPeriod]),
            'sales' => [
                'retail_sales' => $pnl['retail_revenue'],
                'wholesale_sales' => $pnl['wholesale_revenue'],
                'discounts' => $totalDiscounts,
                'returns' => $returnsTotal,
                'net_sales_revenue' => $pnl['net_sales_revenue'],
                'total_sold_kg' => $totalSoldKg,
                'invoice_count' => $sales->count(),
            ],
            'debts' => [
                'customer_outstanding' => $customerReceivables,
                'payments_collected' => $customerDebtCollected,
                'our_outstanding_payables' => $supplierPayables,
                'supplier_payments_made' => $supplierPaidInPeriod,
            ],
            'inventory' => [
                'closing_valuation_iqd' => $inventoryValue,
                'standalone_waste_kg' => $standaloneWasteKg,
            ],
            'finance' => array_merge($pnl, $balances, [
                'expenses_by_category' => $expensesByCategory,
            ]),
            'production' => [
                'batches_count' => $productionBatches->count(),
                'input_kg' => $productionInputKg,
                'output_kg' => $productionOutputKg,
                'waste_kg' => $productionWasteKg,
            ],
        ];
    }
}
