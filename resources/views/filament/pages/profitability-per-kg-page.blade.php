<x-filament-panels::page>
    @php
        $a = $this->analysis;
    @endphp

    <div class="erp-card mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-2">
            <input type="date" wire:model.live="fromDate" class="rounded-lg border px-3 py-1.5 text-sm bg-transparent" />
            <span>→</span>
            <input type="date" wire:model.live="toDate" class="rounded-lg border px-3 py-1.5 text-sm bg-transparent" />
        </div>
        <div class="flex gap-2">
            <a href="{{ route('erp.reports.export', ['report' => 'profitability_per_kg', 'format' => 'pdf', 'from' => $fromDate, 'to' => $toDate]) }}" target="_blank" class="px-3 py-1.5 rounded-lg text-white text-xs font-bold" style="background:#A31621;">
                {{ __('erp.reports.download_pdf') }}
            </a>
            <a href="{{ route('erp.reports.export', ['report' => 'profitability_per_kg', 'format' => 'xlsx', 'from' => $fromDate, 'to' => $toDate]) }}" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-bold">
                {{ __('erp.reports.download_excel') }}
            </a>
        </div>
    </div>

    {{-- Blended Business Metric Disclaimer Banner --}}
    <div class="erp-kpi-grid">
        <div class="erp-card">
            <div class="erp-kpi-label">Total Sold (Weight-Based)</div>
            <div class="erp-kpi-value">{{ $a['totals']['sold_kg'] }} kg</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">Realized Gross Profit</div>
            <div class="erp-kpi-value text-emerald-600">{{ \App\Support\Money::format($a['totals']['gross_profit']) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">Business Net Operating Profit</div>
            <div class="erp-kpi-value">{{ \App\Support\Money::format($a['blended_net_operating_profit']) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">Allocated Blended Operating Profit / kg</div>
            <div class="erp-kpi-value text-sky-600">{{ \App\Support\Money::format($a['blended_net_operating_profit_per_kg']) }} / kg</div>
        </div>
    </div>

    {{-- Weight-Based Product / Cut Table --}}
    <div class="erp-card mb-6">
        <h3 class="font-bold text-base mb-3" style="color:#A31621;">{{ __('erp.reports.profit_per_kg_title') }}</h3>
        <div class="erp-table-wrap">
            <table class="erp-table">
                <thead>
                    <tr>
                        <th>Product / Cut</th>
                        <th>Pool</th>
                        <th>Sold kg</th>
                        <th>Remaining kg</th>
                        <th>Avg Cost/kg</th>
                        <th>Realized COGS/kg</th>
                        <th>Avg Sell/kg</th>
                        <th>Realized Profit/kg</th>
                        <th>Est. Profit/kg</th>
                        <th>Total Gross Profit</th>
                        <th>Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($a['rows'] as $row)
                        <tr>
                            <td class="font-bold">{{ $row['name'] }}</td>
                            <td class="text-xs">{{ $row['pool_name'] ?? '-' }}</td>
                            <td>{{ $row['sold_kg'] }}</td>
                            <td>{{ $row['remaining_kg'] }}</td>
                            <td>{{ \App\Support\Money::format((int) round($row['average_cost_per_kg'])) }}</td>
                            <td>{{ \App\Support\Money::format($row['actual_cogs_per_kg']) }}</td>
                            <td>{{ \App\Support\Money::format($row['average_selling_price_per_kg']) }}</td>
                            <td class="font-bold {{ $row['actual_gross_profit_per_kg'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ \App\Support\Money::format($row['actual_gross_profit_per_kg']) }}
                            </td>
                            <td class="text-slate-500">{{ \App\Support\Money::format($row['estimated_gross_profit_per_kg']) }}</td>
                            <td class="font-bold">{{ \App\Support\Money::format($row['total_gross_profit']) }}</td>
                            <td>{{ $row['gross_margin_percent'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Packaged / Piece Product Profitability --}}
    @if (! empty($a['packaged']))
        <div class="erp-card">
            <h3 class="font-bold text-base mb-3">Packaged & Piece Unit Profitability</h3>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Sold</th>
                            <th>Remaining</th>
                            <th>Net Revenue</th>
                            <th>Actual COGS</th>
                            <th>Gross Profit</th>
                            <th>Profit / Unit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($a['packaged'] as $pkg)
                            <tr>
                                <td class="font-bold">{{ $pkg['name'] }}</td>
                                <td>{{ $pkg['sold_qty'] }} {{ $pkg['unit'] }}</td>
                                <td>{{ $pkg['remaining_qty'] }} {{ $pkg['unit'] }}</td>
                                <td>{{ \App\Support\Money::format($pkg['net_revenue']) }}</td>
                                <td>{{ \App\Support\Money::format($pkg['actual_cogs']) }}</td>
                                <td class="font-bold text-emerald-600">{{ \App\Support\Money::format($pkg['gross_profit']) }}</td>
                                <td>{{ \App\Support\Money::format($pkg['profit_per_unit']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
