<?php

namespace App\Domain\Reporting;

use App\Domain\Settings\SettingService;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Wastage;
use App\Support\LocaleHelper;
use App\Support\Money;
use Mpdf\Mpdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class ReportExportService
{
    public function __construct(
        private readonly FinancialReportService $reportService,
        private readonly ProfitabilityPerKgService $profitabilityService,
        private readonly SettingService $settingService,
    ) {}

    /**
     * Build normalized headers & rows for supported ERP reports.
     *
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}
     */
    public function buildDataset(string $report, ?string $fromDate = null, ?string $toDate = null): array
    {
        $from = $fromDate ?? now()->startOfMonth()->toDateString();
        $to = $toDate ?? now()->toDateString();

        return match ($report) {
            'sales' => [
                'title' => 'Sales Report',
                'headers' => ['Invoice #', 'Date', 'Channel', 'Customer', 'Total (IQD)', 'Paid (IQD)', 'Remaining (IQD)', 'Status'],
                'rows' => Sale::query()
                    ->whereDate('sale_date', '>=', $from)
                    ->whereDate('sale_date', '<=', $to)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static fn (Sale $s): array => [
                        (string) $s->invoice_number,
                        LocaleHelper::formatDateTime($s->sale_date),
                        $s->channel->value,
                        (string) $s->customer_name_snapshot,
                        $s->total_amount,
                        $s->paid_amount,
                        $s->remaining_amount,
                        $s->payment_status->value,
                    ])->all(),
            ],
            'purchases' => [
                'title' => 'Purchases Report',
                'headers' => ['Invoice #', 'Date', 'Supplier', 'Currency', 'Original Total', 'Total (IQD)', 'Paid (IQD)', 'Remaining (IQD)'],
                'rows' => Purchase::query()
                    ->with('supplier')
                    ->whereDate('purchase_date', '>=', $from)
                    ->whereDate('purchase_date', '<=', $to)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static fn (Purchase $p): array => [
                        (string) $p->invoice_number,
                        LocaleHelper::formatDate($p->purchase_date),
                        (string) ($p->supplier?->name ?? '-'),
                        (string) ($p->currency_code ?? 'IQD'),
                        (string) ($p->original_total_amount ?? $p->total_amount),
                        $p->total_amount,
                        $p->paid_amount,
                        $p->remaining_amount,
                    ])->all(),
            ],
            'expenses' => [
                'title' => 'Expenses Report',
                'headers' => ['Expense #', 'Date', 'Category', 'Description', 'Currency', 'Original', 'Amount (IQD)'],
                'rows' => Expense::query()
                    ->with('category')
                    ->whereDate('expense_date', '>=', $from)
                    ->whereDate('expense_date', '<=', $to)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static fn (Expense $e): array => [
                        (string) $e->expense_number,
                        LocaleHelper::formatDate($e->expense_date),
                        (string) ($e->category?->name_en ?? '-'),
                        $e->description,
                        (string) ($e->currency_code ?? 'IQD'),
                        (string) ($e->original_amount ?? $e->amount),
                        $e->amount,
                    ])->all(),
            ],
            'inventory' => [
                'title' => 'Inventory Valuation Report',
                'headers' => ['Batch #', 'Product', 'Remaining Qty', 'Unit Cost (IQD)', 'Value (IQD)', 'Expiry'],
                'rows' => InventoryBatch::query()
                    ->with('product')
                    ->where('status', 'active')
                    ->get()
                    ->map(static fn (InventoryBatch $b): array => [
                        $b->batch_number,
                        (string) ($b->product?->name_ckb ?? '-'),
                        (string) $b->remaining_quantity,
                        (string) $b->unit_cost,
                        Money::multiplyToIqd((string) $b->remaining_quantity, (string) $b->unit_cost),
                        LocaleHelper::formatDate($b->expiry_date),
                    ])->all(),
            ],
            'customer_debts' => [
                'title' => 'Restaurant & Customer Debts',
                'headers' => ['Code', 'Business Name', 'Phone', 'Current Debt (IQD)'],
                'rows' => Customer::query()->get()
                    ->filter(static fn (Customer $c): bool => $c->current_balance > 0)
                    ->map(static fn (Customer $c): array => [
                        $c->code,
                        $c->business_name,
                        (string) ($c->phone ?? '-'),
                        $c->current_balance,
                    ])->values()->all(),
            ],
            'supplier_debts' => [
                'title' => 'Supplier Debts',
                'headers' => ['Code', 'Supplier Name', 'Phone', 'Current Balance (IQD)'],
                'rows' => Supplier::query()->get()
                    ->filter(static fn (Supplier $s): bool => $s->current_balance > 0)
                    ->map(static fn (Supplier $s): array => [
                        $s->code,
                        $s->name,
                        (string) ($s->phone ?? '-'),
                        $s->current_balance,
                    ])->values()->all(),
            ],
            'exchange_rates' => [
                'title' => 'USD / IQD Exchange Rate History',
                'headers' => ['Observed At', 'Location', 'Provider', '100 USD (IQD)', '1 USD (IQD)', 'Synced At'],
                'rows' => ExchangeRate::query()
                    ->orderByDesc('source_observed_at')
                    ->limit(200)
                    ->get()
                    ->map(static fn (ExchangeRate $r): array => [
                        LocaleHelper::formatDateTime($r->source_observed_at, true),
                        $r->location,
                        $r->provider,
                        $r->quoted_value,
                        (string) $r->rate_per_unit,
                        LocaleHelper::formatDateTime($r->fetched_at, true),
                    ])->all(),
            ],
            'profit_and_loss' => [
                'title' => "Profit & Loss ({$from} to {$to})",
                'headers' => ['Metric', 'Amount (IQD)'],
                'rows' => collect($this->reportService->profitAndLoss($from, $to))
                    ->map(static fn (int $val, string $key): array => [str_replace('_', ' ', ucfirst($key)), $val])
                    ->values()
                    ->all(),
            ],
            'profitability_per_kg' => [
                'title' => __('erp.reports.profit_per_kg_title'),
                'headers' => ['Product / Cut', 'Pool', 'Sold (kg)', 'Remaining (kg)', 'Avg Cost/kg', 'Realized COGS/kg', 'Net Revenue', 'Gross Profit', 'Profit/kg (IQD)', 'Margin %'],
                'rows' => collect($this->profitabilityService->weightBasedReport($from, $to)['rows'])
                    ->map(static fn (array $r): array => [
                        $r['name'],
                        (string) ($r['pool_name'] ?? '-'),
                        $r['sold_kg'],
                        $r['remaining_kg'],
                        $r['average_cost_per_kg'],
                        $r['actual_cogs_per_kg'],
                        $r['net_revenue'],
                        $r['total_gross_profit'],
                        $r['actual_gross_profit_per_kg'],
                        $r['gross_margin_percent'].'%',
                    ])->all(),
            ],
            'comprehensive_business' => $this->comprehensiveDataset($from, $to),
            'production' => [
                'title' => __('erp.nav_items.production_batches'),
                'headers' => ['Batch #', 'Type', 'Date', 'Input (kg)', 'Output (kg)', 'Waste (kg)', 'Yield %', 'Total Cost'],
                'rows' => ProductionBatch::query()
                    ->whereDate('production_date', '>=', $from)
                    ->whereDate('production_date', '<=', $to)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static fn (ProductionBatch $b): array => [
                        $b->batch_number,
                        $b->batch_type,
                        LocaleHelper::formatDate($b->production_date),
                        (string) $b->total_input_weight,
                        (string) $b->total_output_weight,
                        (string) $b->waste_weight,
                        (string) $b->yield_percentage.'%',
                        $b->total_input_cost,
                    ])->all(),
            ],
            'wastages' => [
                'title' => __('erp.nav_items.wastages'),
                'headers' => ['Date', 'Product', 'Quantity', 'Unit Cost', 'Total Cost (IQD)', 'Reason'],
                'rows' => Wastage::query()
                    ->with('product')
                    ->whereDate('wastage_date', '>=', $from)
                    ->whereDate('wastage_date', '<=', $to)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static fn (Wastage $w): array => [
                        LocaleHelper::formatDate($w->wastage_date),
                        (string) ($w->product?->localized_name ?? '-'),
                        (string) $w->quantity,
                        (string) $w->unit_cost,
                        $w->total_cost,
                        $w->reason,
                    ])->all(),
            ],
            'products_plu' => [
                'title' => app()->getLocale() === 'ckb' ? 'لیستی بەرهەم و کۆدی PLU و بارکۆدەکان' : 'Products PLU & Barcode List',
                'headers' => [
                    '#',
                    'SKU',
                    'ناوی کوردی',
                    'English Name',
                    'Category',
                    'Stock Pool',
                    'Selling Unit',
                    'Retail Price (IQD)',
                    'Wholesale Price (IQD)',
                    'Primary Barcode',
                    'Scale PLU (5-digit)',
                    'Scale Item Code',
                    'All Barcodes',
                ],
                'rows' => Product::query()
                    ->with(['category', 'meatStockPool', 'baseUnit', 'defaultSellingUnit', 'unitConversions', 'barcodes'])
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get()
                    ->values()
                    ->map(static function (Product $product, int $index): array {
                        $scaleBarcode = $product->barcodes->firstWhere('is_scale_code', true);
                        $plu = $scaleBarcode?->scale_plu_code;
                        if (! $plu && $product->primary_barcode && ctype_digit($product->primary_barcode) && strlen($product->primary_barcode) >= 6 && str_starts_with($product->primary_barcode, '20')) {
                            $plu = substr($product->primary_barcode, 2, 5);
                        }
                        $pluInt = $plu ? (string) ((int) ltrim($plu, '0')) : '-';
                        $conv = ($product->default_selling_unit_id && $product->default_selling_unit_id !== $product->base_unit_id)
                            ? $product->unitConversions->firstWhere('from_unit_id', $product->default_selling_unit_id)?->to_base_factor
                            : null;
                        $unitText = ($product->defaultSellingUnit?->symbol_ckb ?? $product->baseUnit?->symbol_ckb ?? 'کگم')
                            .($conv ? ' ('.rtrim(rtrim((string) $conv, '0'), '.').' کگم)' : '');

                        return [
                            $index + 1,
                            (string) $product->sku,
                            (string) $product->name_ckb,
                            (string) ($product->name_en ?? '-'),
                            (string) ($product->category?->name_ckb ?? '-'),
                            (string) ($product->meatStockPool?->name_ckb ?? 'تاکەبڕی سەربەخۆ'),
                            $unitText,
                            $product->retail_price,
                            $product->wholesale_price,
                            (string) ($product->primary_barcode ?? '-'),
                            (string) ($plu ?? '-'),
                            $pluInt,
                            $product->barcodes->pluck('barcode')->implode(', ') ?: (string) ($product->primary_barcode ?? '-'),
                        ];
                    })->all(),
            ],
            'accounts_payable' => [
                'title' => __('erp.quick_actions.our_debts'),
                'headers' => ['Code', 'Supplier / Seller', 'Phone', 'Current Payable (IQD)'],
                'rows' => Supplier::query()->get()
                    ->filter(static fn (Supplier $s): bool => $s->current_balance > 0)
                    ->map(static fn (Supplier $s): array => [
                        $s->code,
                        $s->name,
                        (string) ($s->phone ?? '-'),
                        $s->current_balance,
                    ])->values()->all(),
            ],
            default => throw new \InvalidArgumentException("Unsupported report type [{$report}]."),
        };
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}
     */
    private function comprehensiveDataset(string $from, string $to): array
    {
        $summary = $this->reportService->comprehensiveBusinessReport($from, $to);

        return [
            'title' => __('erp.reports.comprehensive_title')." ({$from} — {$to})",
            'headers' => [__('erp.fields.section'), __('erp.fields.metric'), __('erp.fields.value')],
            'rows' => [
                [__('erp.nav_groups.purchases'), __('erp.purchase_categories.market'), $summary['purchases']['market_total']],
                [__('erp.nav_groups.purchases'), __('erp.purchase_categories.butcher'), $summary['purchases']['butcher_total']],
                [__('erp.nav_groups.purchases'), __('erp.purchase_categories.clean_meat'), $summary['purchases']['clean_meat_total']],
                [__('erp.nav_groups.purchases'), __('erp.purchase_categories.packaged'), $summary['purchases']['packaged_total']],
                [__('erp.nav_groups.purchases'), __('erp.fields.total_kg'), $summary['purchases']['total_kg']],
                [__('erp.nav_groups.purchases'), __('erp.fields.total_iqd'), $summary['purchases']['total_value']],
                [__('erp.nav_groups.sales'), __('erp.dashboard.retail_sales'), $summary['sales']['retail_sales']],
                [__('erp.nav_groups.sales'), __('erp.dashboard.wholesale_sales'), $summary['sales']['wholesale_sales']],
                [__('erp.nav_groups.sales'), __('erp.fields.discount'), $summary['sales']['discounts']],
                [__('erp.nav_groups.sales'), __('erp.nav_items.sales_returns'), $summary['sales']['returns']],
                [__('erp.nav_groups.sales'), __('erp.dashboard.net_sales'), $summary['sales']['net_sales_revenue']],
                [__('erp.nav_groups.sales'), __('erp.fields.total_sold_kg'), $summary['sales']['total_sold_kg']],
                [__('erp.nav_groups.debts'), __('erp.dashboard.customer_debts'), $summary['debts']['customer_outstanding']],
                [__('erp.nav_groups.debts'), __('erp.dashboard.debt_collected'), $summary['debts']['payments_collected']],
                [__('erp.nav_groups.debts'), __('erp.quick_actions.our_debts'), $summary['debts']['our_outstanding_payables']],
                [__('erp.nav_items.inventory'), __('erp.dashboard.inventory_value'), $summary['inventory']['closing_valuation_iqd']],
                [__('erp.nav_groups.finance'), __('erp.dashboard.gross_profit'), $summary['finance']['gross_profit']],
                [__('erp.nav_groups.finance'), __('erp.dashboard.operating_expenses'), $summary['finance']['operating_expenses']],
                [__('erp.nav_groups.finance'), __('erp.dashboard.net_operating_profit'), $summary['finance']['net_operating_profit']],
                [__('erp.nav_groups.finance'), __('erp.dashboard.iqd_cash_balance'), $summary['finance']['iqd_balance']],
                [__('erp.nav_groups.finance'), __('erp.dashboard.usd_cash_balance'), $summary['finance']['usd_balance'].' USD'],
                [__('erp.nav_groups.production'), __('erp.fields.production_output_kg'), $summary['production']['output_kg']],
                [__('erp.nav_groups.production'), __('erp.fields.waste_kg'), $summary['production']['waste_kg']],
            ],
        ];
    }

    /**
     * Generate a Kurdish/Arabic RTL-capable PDF binary using mPDF.
     */
    public function generatePdf(string $report, ?string $fromDate = null, ?string $toDate = null): string
    {
        $dataset = $this->buildDataset($report, $fromDate, $toDate);

        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $dir = LocaleHelper::direction();
        $businessName = $this->settingService->get('business_name_ckb', 'MERON ERP', 'business');
        $businessPhone = $this->settingService->get('business_phone', '', 'business');

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->SetDirectionality($dir);
        $mpdf->SetFooter('{PAGENO} / {nbpg}');

        $align = $dir === 'rtl' ? 'right' : 'left';
        $html = "<html dir=\"{$dir}\"><head><style>
            body { font-family: dejavusans, sans-serif; font-size: 9.5pt; color: #18181b; }
            .header { border-bottom: 2px solid #A31621; padding-bottom: 8px; margin-bottom: 12px; }
            .brand { color: #A31621; font-size: 14pt; font-weight: bold; }
            h2 { margin: 6px 0 4px 0; font-size: 12pt; }
            .meta { font-size: 8.5pt; color: #52525b; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            th, td { border: 1px solid #d4d4d8; padding: 6px 7px; text-align: {$align}; }
            th { background-color: #A31621; color: #ffffff; font-weight: bold; }
            tr:nth-child(even) td { background-color: #fafafa; }
        </style></head><body>";

        $logoPath = public_path('images/meron-logo.png');
        $logoTag = is_file($logoPath) ? '<img src="'.$logoPath.'" style="height:46px; margin-bottom:4px;" />' : '';

        $html .= '<div class="header">'.$logoTag.'<div class="brand">'.e((string) $businessName).'</div>';
        if ($businessPhone) {
            $html .= '<div class="meta">'.e((string) $businessPhone).'</div>';
        }
        $html .= '<h2>'.e($dataset['title']).'</h2>';
        $html .= '<div class="meta">'.LocaleHelper::formatDateTime(now()).'</div></div>';
        $html .= '<table><thead><tr>';
        foreach ($dataset['headers'] as $header) {
            $html .= '<th>'.e($header).'</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($dataset['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>'.e((string) $cell).'</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table></body></html>';

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    /**
     * Generate an Excel (.xlsx) file using OpenSpout and return its temporary file path.
     */
    public function generateXlsx(string $report, ?string $fromDate = null, ?string $toDate = null): string
    {
        $dataset = $this->buildDataset($report, $fromDate, $toDate);
        $dir = storage_path('app/erp-exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $path = "{$dir}/{$report}_".now()->format('Ymd_His').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($dataset['headers']));

        foreach ($dataset['rows'] as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }
}
