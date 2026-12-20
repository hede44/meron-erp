<x-filament-panels::page>
    <div class="erp-toolbar">
        <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end;">
            <div>
                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ app()->getLocale() === 'ckb' ? 'لە بەرواری' : 'From Date' }}</label>
                <input type="date" wire:model.live="fromDate" class="erp-date-input" />
            </div>
            <div>
                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ app()->getLocale() === 'ckb' ? 'تا بەرواری' : 'To Date' }}</label>
                <input type="date" wire:model.live="toDate" class="erp-date-input" />
            </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
            <x-filament::button tag="a" size="sm" color="danger" href="{{ route('erp.reports.export', ['report' => 'profit_and_loss', 'format' => 'pdf', 'from' => $fromDate, 'to' => $toDate]) }}" target="_blank">
                {{ __('erp.actions.download_pdf') }}
            </x-filament::button>
            <x-filament::button tag="a" size="sm" color="success" href="{{ route('erp.reports.export', ['report' => 'profit_and_loss', 'format' => 'xlsx', 'from' => $fromDate, 'to' => $toDate]) }}" target="_blank">
                {{ __('erp.actions.download_excel') }}
            </x-filament::button>
            <x-filament::button tag="a" size="sm" color="primary" href="{{ route('erp.reports.export', ['report' => 'profitability_per_kg', 'format' => 'pdf', 'from' => $fromDate, 'to' => $toDate]) }}" target="_blank">
                PDF: {{ __('erp.reports.profit_per_kg_title') }}
            </x-filament::button>
            <x-filament::button tag="a" size="sm" color="gray" href="{{ route('erp.reports.export', ['report' => 'profitability_per_kg', 'format' => 'xlsx', 'from' => $fromDate, 'to' => $toDate]) }}" target="_blank">
                Excel: {{ __('erp.reports.profit_per_kg_title') }}
            </x-filament::button>
        </div>
    </div>

    <div class="erp-grid-2" style="margin-bottom: 1.5rem;">
        <div class="erp-card">
            <h3 style="font-size: 1.1rem; font-weight: 700; margin-bottom: 0.75rem;">{{ __('erp.nav_items.profit_loss') }}</h3>
            <div class="erp-row"><span>{{ __('erp.dashboard.retail_sales') }}</span><span>{{ \App\Support\Money::format($pnl['retail_revenue']) }}</span></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.wholesale_sales') }}</span><span>{{ \App\Support\Money::format($pnl['wholesale_revenue']) }}</span></div>
            <div class="erp-row erp-text-danger"><span>{{ __('erp.nav_items.sales_returns') }}</span><span>-{{ \App\Support\Money::format($pnl['sales_returns']) }}</span></div>
            <div class="erp-row erp-row-border" style="font-weight: 700;"><span>{{ __('erp.dashboard.net_sales') }}</span><span>{{ \App\Support\Money::format($pnl['net_sales_revenue']) }}</span></div>
            <div class="erp-row erp-text-warning"><span>{{ __('erp.dashboard.cogs') }}</span><span>-{{ \App\Support\Money::format($pnl['cogs']) }}</span></div>
            <div class="erp-row erp-row-border erp-text-success" style="font-weight: 700;"><span>{{ __('erp.dashboard.gross_profit') }}</span><span>{{ \App\Support\Money::format($pnl['gross_profit']) }}</span></div>
            <div class="erp-row erp-text-danger"><span>{{ __('erp.dashboard.operating_expenses') }}</span><span>-{{ \App\Support\Money::format($pnl['operating_expenses']) }}</span></div>
            <div class="erp-row erp-text-danger"><span>{{ __('erp.nav_items.waste_losses') }}</span><span>-{{ \App\Support\Money::format($pnl['inventory_waste_loss']) }}</span></div>
            <div class="erp-row erp-row-border {{ $pnl['net_operating_profit'] >= 0 ? 'erp-text-success' : 'erp-text-danger' }}" style="font-size: 1.1rem; font-weight: 700;">
                <span>{{ __('erp.dashboard.net_operating_profit') }}</span>
                <span>{{ \App\Support\Money::format($pnl['net_operating_profit']) }}</span>
            </div>
        </div>

        <div class="erp-card">
            <h3 style="font-size: 1.1rem; font-weight: 700; margin-bottom: 0.75rem;">{{ __('erp.nav_items.financial_reports') }}</h3>
            <div class="erp-row">
                <span>{{ app()->getLocale() === 'ckb' ? 'هاوسەنگی ژمێریاری' : 'Trial Balance' }}</span>
                <span style="font-weight: 700;" class="{{ $reconciliation['trial_balance']['is_balanced'] ? 'erp-text-success' : 'erp-text-danger' }}">
                    {{ $reconciliation['trial_balance']['is_balanced'] ? (app()->getLocale() === 'ckb' ? 'هاوسەنگە ✓' : 'BALANCED ✓') : 'UNBALANCED' }}
                </span>
            </div>
            <div class="erp-row"><span>{{ app()->getLocale() === 'ckb' ? 'کۆی قەرز / دابین' : 'Total Debits / Credits' }}</span><span>{{ \App\Support\Money::format($reconciliation['trial_balance']['total_debits']) }}</span></div>
            <div class="erp-row erp-row-border"><span>{{ __('erp.dashboard.inventory_value') }}</span><span>{{ \App\Support\Money::format($reconciliation['inventory']['gl_balance']) }} / {{ \App\Support\Money::format($reconciliation['inventory']['batch_valuation']) }}</span></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.customer_debts') }}</span><span>{{ \App\Support\Money::format($reconciliation['accounts_receivable']['gl_balance']) }} / {{ \App\Support\Money::format($reconciliation['accounts_receivable']['customer_subledger']) }}</span></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.supplier_debts') }}</span><span>{{ \App\Support\Money::format($reconciliation['accounts_payable']['gl_balance']) }} / {{ \App\Support\Money::format($reconciliation['accounts_payable']['supplier_subledger']) }}</span></div>
        </div>
    </div>

    {{-- Integrated Profit & Loss per Kilogram Section --}}
    <div class="erp-card" style="margin-bottom: 1.5rem;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1rem;">
            <h3 style="font-size: 1.1rem; font-weight: 700; color: #A31621;">
                {{ __('erp.reports.profit_per_kg_title') }}
            </h3>
            <div style="display: flex; gap: 1.25rem; font-size: 0.875rem;">
                <span>{{ __('erp.fields.total_sold_kg') }}: <strong>{{ $perKg['totals']['sold_kg'] }} kg</strong></span>
                <span>{{ __('erp.dashboard.gross_profit') }}: <strong class="text-emerald-600">{{ \App\Support\Money::format($perKg['totals']['gross_profit']) }}</strong></span>
                <span>{{ app()->getLocale() === 'ckb' ? 'قازانجی صافی / ١ کگم (تێکڕا)' : 'Blended Net Profit / kg' }}: <strong>{{ \App\Support\Money::format($blendedPerKg) }}</strong></span>
            </div>
        </div>

        <div class="erp-table-wrap">
            <table class="erp-table">
                <thead>
                    <tr>
                        <th>{{ __('erp.nav_items.products') }}</th>
                        <th>{{ __('erp.fields.meat_pool') }}</th>
                        <th>{{ __('erp.fields.total_sold_kg') }}</th>
                        <th>{{ app()->getLocale() === 'ckb' ? 'ماوە (کگم)' : 'Remaining (kg)' }}</th>
                        <th>{{ app()->getLocale() === 'ckb' ? 'تێچووی کڕین/کگم' : 'Avg Cost/kg' }}</th>
                        <th>{{ app()->getLocale() === 'ckb' ? 'تێچووی فرۆشراو/کگم' : 'COGS/kg' }}</th>
                        <th>{{ app()->getLocale() === 'ckb' ? 'نرخی فرۆشتن/کگم' : 'Avg Sell/kg' }}</th>
                        <th>{{ app()->getLocale() === 'ckb' ? 'قازانج / ١ کگم' : 'Profit / kg' }}</th>
                        <th>{{ __('erp.dashboard.gross_profit') }}</th>
                        <th>%</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($perKg['rows'] as $row)
                        <tr>
                            <td style="font-weight: 700;">{{ $row['name'] }}</td>
                            <td style="font-size: 0.8rem;">{{ $row['pool_name'] ?? '-' }}</td>
                            <td>{{ $row['sold_kg'] }}</td>
                            <td>{{ $row['remaining_kg'] }}</td>
                            <td>{{ \App\Support\Money::format((int) round($row['average_cost_per_kg'])) }}</td>
                            <td>{{ \App\Support\Money::format($row['actual_cogs_per_kg']) }}</td>
                            <td>{{ \App\Support\Money::format($row['average_selling_price_per_kg']) }}</td>
                            <td style="font-weight: 700;" class="{{ $row['actual_gross_profit_per_kg'] >= 0 ? 'erp-text-success' : 'erp-text-danger' }}">
                                {{ \App\Support\Money::format($row['actual_gross_profit_per_kg']) }}
                            </td>
                            <td style="font-weight: 700;">{{ \App\Support\Money::format($row['total_gross_profit']) }}</td>
                            <td>{{ $row['gross_margin_percent'] }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" style="text-align: center; color: #71717a;">
                                {{ app()->getLocale() === 'ckb' ? 'هیچ فرۆشتنێک بەپێی کێش لەم ماوەیەدا نییە' : 'No weight-based sales in this period' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if (! empty($perKg['packaged']))
        <div class="erp-card">
            <h3 style="font-size: 1rem; font-weight: 700; margin-bottom: 0.75rem;">
                {{ app()->getLocale() === 'ckb' ? 'قازانجی بەرهەمە پاکەتکراوەکان (بەپێی دانە / پاکەت)' : 'Packaged & Piece Unit Profitability' }}
            </h3>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>{{ __('erp.nav_items.products') }}</th>
                            <th>{{ app()->getLocale() === 'ckb' ? 'فرۆشراو' : 'Sold' }}</th>
                            <th>{{ app()->getLocale() === 'ckb' ? 'ماوە' : 'Remaining' }}</th>
                            <th>{{ __('erp.dashboard.net_sales') }}</th>
                            <th>{{ __('erp.dashboard.gross_profit') }}</th>
                            <th>{{ app()->getLocale() === 'ckb' ? 'قازانج / دانە' : 'Profit / Unit' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($perKg['packaged'] as $pkg)
                            <tr>
                                <td style="font-weight: 700;">{{ $pkg['name'] }}</td>
                                <td>{{ $pkg['sold_qty'] }} {{ $pkg['unit'] }}</td>
                                <td>{{ $pkg['remaining_qty'] }} {{ $pkg['unit'] }}</td>
                                <td>{{ \App\Support\Money::format($pkg['net_revenue']) }}</td>
                                <td class="erp-text-success" style="font-weight: 700;">{{ \App\Support\Money::format($pkg['gross_profit']) }}</td>
                                <td>{{ \App\Support\Money::format($pkg['profit_per_unit']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
