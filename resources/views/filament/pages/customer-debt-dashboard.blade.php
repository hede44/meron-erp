<x-filament-panels::page>
    <div class="erp-kpi-grid">
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.dashboard.customer_debts') }}</div>
            <div class="erp-kpi-value erp-text-danger">{{ \App\Support\Money::format($totalDebt) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.dashboard.overdue_debts') }}</div>
            <div class="erp-kpi-value erp-text-warning">{{ \App\Support\Money::format($totalOverdue) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.nav_items.restaurants') }}</div>
            <div class="erp-kpi-value">{{ $indebtedCount }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.dashboard.debt_collected') }}</div>
            <div class="erp-kpi-value erp-text-success" style="font-size: 1.15rem;">
                {{ \App\Support\Money::format($paymentsToday) }} / {{ \App\Support\Money::format($paymentsThisMonth) }}
            </div>
        </div>
    </div>

    <div class="erp-table-wrap">
        <table class="erp-table">
            <thead>
                <tr>
                    <th>{{ __('erp.nav_items.restaurants') }}</th>
                    <th class="text-center">{{ __('erp.nav_items.sales_invoices') }}</th>
                    <th class="text-end">{{ __('erp.dashboard.customer_debts') }}</th>
                    <th class="text-end">{{ __('erp.actions.switch_language') === 'گۆڕینی زمان' ? 'کردارەکان' : 'Actions' }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($indebtedCustomers as $customer)
                    <tr>
                        <td style="font-weight: 600;">{{ $customer->business_name }}</td>
                        <td class="text-center">{{ $customer->sales->count() }}</td>
                        <td class="text-end erp-text-danger" style="font-weight: 700;">{{ \App\Support\Money::format($customer->current_balance) }}</td>
                        <td class="text-end" style="white-space: nowrap;">
                            <x-filament::button size="xs" color="info" wire:click="selectCustomer({{ $customer->id }})">
                                {{ __('erp.nav_items.products') }}
                            </x-filament::button>
                            <x-filament::button size="xs" color="gray" tag="a" href="{{ route('erp.statement.print', ['customer' => $customer->id, 'type' => 'detailed']) }}" target="_blank">
                                {{ __('erp.nav_items.account_statements') }}
                            </x-filament::button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center erp-text-muted" style="padding: 2rem;">
                            {{ app()->getLocale() === 'ckb' ? 'هیچ قەرزێکی کڕیار تۆمار نەکراوە.' : 'No outstanding customer debts.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($selectedDetail)
        <div style="margin-top: 1.5rem; display: flex; flex-direction: column; gap: 1rem;">
            <h3 style="font-size: 1.1rem; font-weight: 700;">
                {{ __('erp.nav_items.sales_invoices') }} — {{ $selectedDetail['customer']->business_name }}
            </h3>

            @foreach ($selectedDetail['invoices'] as $invoice)
                <div class="erp-card">
                    <div class="erp-row" style="border-bottom: 1px solid #e2e8f0; padding-bottom: 0.75rem; margin-bottom: 0.75rem;">
                        <div style="font-weight: 700;">{{ $invoice['invoice_number'] }} ({{ \App\Support\LocaleHelper::formatDate($invoice['sale_date']) }})</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 1rem; font-size: 0.85rem;">
                            <span>{{ \App\Support\Money::format($invoice['total_amount']) }}</span>
                            <span class="erp-text-success">{{ \App\Support\Money::format($invoice['paid_amount']) }}</span>
                            <span class="erp-text-danger" style="font-weight: 700;">{{ \App\Support\Money::format($invoice['remaining_amount']) }}</span>
                        </div>
                    </div>
                    <table class="erp-table">
                        <thead>
                            <tr>
                                <th>{{ __('erp.nav_items.products') }}</th>
                                <th class="text-center">{{ __('erp.nav_items.units') }}</th>
                                <th class="text-end">{{ __('erp.nav_items.customer_prices') }}</th>
                                <th class="text-end">{{ __('erp.dashboard.net_sales') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoice['items'] as $item)
                                <tr>
                                    <td>{{ $item['product_name'] }}</td>
                                    <td class="text-center">{{ $item['quantity'] }} {{ $item['unit'] }}</td>
                                    <td class="text-end">{{ \App\Support\Money::format($item['unit_price']) }}</td>
                                    <td class="text-end" style="font-weight: 600;">{{ \App\Support\Money::format($item['line_total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
