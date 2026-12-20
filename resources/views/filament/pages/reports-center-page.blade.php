<x-filament-panels::page>
    @php
        $r = $this->reportData;
        $presets = [
            'today' => __('erp.reports.today'),
            'yesterday' => __('erp.reports.yesterday'),
            'daily' => __('erp.reports.daily'),
            'weekly' => __('erp.reports.weekly'),
            'monthly' => __('erp.reports.monthly'),
            'annual' => __('erp.reports.annual'),
        ];
        $sections = [
            'sales' => __('erp.nav_groups.sales'),
            'purchases' => __('erp.nav_groups.purchases'),
            'expenses' => __('erp.nav_items.expenses'),
            'inventory' => __('erp.nav_items.inventory'),
            'customer_debts' => __('erp.nav_items.restaurant_debts'),
            'accounts_payable' => __('erp.quick_actions.our_debts'),
            'profitability_per_kg' => __('erp.reports.profit_per_kg_title'),
            'production' => __('erp.nav_groups.production'),
            'wastages' => __('erp.nav_items.waste_losses'),
        ];
    @endphp

    <div class="erp-card erp-mb-6 erp-stack-4">
        {{-- Period Preset Pills + Date Pickers --}}
        <div class="erp-flex-between">
            <div class="erp-flex-wrap">
                @foreach ($presets as $key => $label)
                    <button
                        type="button"
                        wire:click="applyPreset('{{ $key }}')"
                        class="erp-btn {{ $preset === $key ? 'erp-btn-brand' : 'erp-btn-outline' }}"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <div class="erp-flex-wrap">
                <input type="date" wire:model.live="fromDate" class="erp-date-input" />
                <span>←</span>
                <input type="date" wire:model.live="toDate" class="erp-date-input" />
            </div>
        </div>

        {{-- Primary Comprehensive Business Downloads --}}
        <div class="erp-pt-4 erp-flex-wrap">
            <a
                href="{{ route('erp.reports.export', ['report' => 'comprehensive_business', 'format' => 'pdf', 'from' => $fromDate, 'to' => $toDate]) }}"
                target="_blank"
                class="erp-btn erp-btn-brand"
            >
                📄 {{ __('erp.reports.download_pdf') }} — {{ __('erp.reports.comprehensive_title') }}
            </a>
            <a
                href="{{ route('erp.reports.export', ['report' => 'comprehensive_business', 'format' => 'xlsx', 'from' => $fromDate, 'to' => $toDate]) }}"
                class="erp-btn erp-btn-success"
            >
                📊 {{ __('erp.reports.download_excel') }} — {{ __('erp.reports.comprehensive_title') }}
            </a>
        </div>

        {{-- Clean Sectional Download Cards --}}
        <div class="erp-pt-4">
            <div class="erp-kpi-label erp-mb-4">{{ __('erp.fields.section') }}</div>
            <div class="erp-grid-3">
                @foreach ($sections as $secKey => $secLabel)
                    <div class="erp-pool-card">
                        <div style="font-weight: 700; font-size: 0.9rem;">{{ $secLabel }}</div>
                        <div class="erp-flex-wrap" style="margin-top: 0.25rem;">
                            <a
                                href="{{ route('erp.reports.export', ['report' => $secKey, 'format' => 'pdf', 'from' => $fromDate, 'to' => $toDate]) }}"
                                target="_blank"
                                class="erp-btn erp-btn-outline"
                                style="padding: 0.35rem 0.7rem; font-size: 0.78rem;"
                            >
                                PDF
                            </a>
                            <a
                                href="{{ route('erp.reports.export', ['report' => $secKey, 'format' => 'xlsx', 'from' => $fromDate, 'to' => $toDate]) }}"
                                class="erp-btn erp-btn-outline"
                                style="padding: 0.35rem 0.7rem; font-size: 0.78rem;"
                            >
                                Excel
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Summary Report Cards Grid --}}
    <div class="erp-grid-2">
        <div class="erp-card">
            <div class="erp-section-title">{{ __('erp.nav_groups.sales') }}</div>
            <div class="erp-row"><span>{{ __('erp.dashboard.retail_sales') }}</span><strong>{{ \App\Support\Money::format($r['sales']['retail_sales']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.wholesale_sales') }}</span><strong>{{ \App\Support\Money::format($r['sales']['wholesale_sales']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.fields.discount') }}</span><strong>{{ \App\Support\Money::format($r['sales']['discounts']) }}</strong></div>
            <div class="erp-row erp-text-danger"><span>{{ __('erp.nav_items.sales_returns') }}</span><strong>-{{ \App\Support\Money::format($r['sales']['returns']) }}</strong></div>
            <div class="erp-row erp-row-border"><strong>{{ __('erp.dashboard.net_sales') }}</strong><strong class="erp-text-success">{{ \App\Support\Money::format($r['sales']['net_sales_revenue']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.fields.total_sold_kg') }}</span><strong>{{ $r['sales']['total_sold_kg'] }} کگم</strong></div>
        </div>

        <div class="erp-card">
            <div class="erp-section-title">{{ __('erp.nav_groups.purchases') }}</div>
            <div class="erp-row"><span>{{ __('erp.purchase_categories.market') }}</span><strong>{{ \App\Support\Money::format($r['purchases']['market_total']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.purchase_categories.butcher') }}</span><strong>{{ \App\Support\Money::format($r['purchases']['butcher_total']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.purchase_categories.packaged') }}</span><strong>{{ \App\Support\Money::format($r['purchases']['packaged_total']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.fields.total_kg') }}</span><strong>{{ $r['purchases']['total_kg'] }} کگم</strong></div>
            <div class="erp-row erp-row-border"><strong>{{ __('erp.fields.total_iqd') }}</strong><strong>{{ \App\Support\Money::format($r['purchases']['total_value']) }}</strong></div>
        </div>

        <div class="erp-card">
            <div class="erp-section-title">{{ __('erp.nav_groups.finance') }}</div>
            <div class="erp-row"><span>{{ __('erp.dashboard.gross_profit') }}</span><strong class="erp-text-success">{{ \App\Support\Money::format($r['finance']['gross_profit']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.operating_expenses') }}</span><strong class="erp-text-warning">{{ \App\Support\Money::format($r['finance']['operating_expenses']) }}</strong></div>
            <div class="erp-row erp-row-border"><strong>{{ __('erp.dashboard.net_operating_profit') }}</strong><strong class="{{ $r['finance']['net_operating_profit'] >= 0 ? 'erp-text-success' : 'erp-text-danger' }}">{{ \App\Support\Money::format($r['finance']['net_operating_profit']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.iqd_cash_balance') }}</span><strong>{{ \App\Support\Money::format($r['finance']['iqd_balance']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.usd_cash_balance') }}</span><strong>${{ $r['finance']['usd_balance'] }}</strong></div>
        </div>

        <div class="erp-card">
            <div class="erp-section-title">{{ __('erp.nav_groups.debts') }} · {{ __('erp.nav_groups.production') }}</div>
            <div class="erp-row"><span>{{ __('erp.dashboard.customer_debts') }}</span><strong class="erp-text-danger">{{ \App\Support\Money::format($r['debts']['customer_outstanding']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.dashboard.debt_collected') }}</span><strong class="erp-text-success">{{ \App\Support\Money::format($r['debts']['payments_collected']) }}</strong></div>
            <div class="erp-row"><span>{{ __('erp.quick_actions.our_debts') }}</span><strong class="erp-text-danger">{{ \App\Support\Money::format($r['debts']['our_outstanding_payables']) }}</strong></div>
            <div class="erp-row erp-row-border"><span>{{ __('erp.fields.production_output_kg') }}</span><strong>{{ $r['production']['output_kg'] }} کگم</strong></div>
            <div class="erp-row"><span>{{ __('erp.fields.waste_kg') }}</span><strong>{{ $r['production']['waste_kg'] }} کگم</strong></div>
        </div>
    </div>
</x-filament-panels::page>
