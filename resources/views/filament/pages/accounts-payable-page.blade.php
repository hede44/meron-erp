<x-filament-panels::page>
    @php
        $data = $this->payablesData;
        $totals = $data['totals'];
    @endphp

    <div class="erp-kpi-grid">
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.quick_actions.our_debts') }}</div>
            <div class="erp-kpi-value erp-text-danger">{{ \App\Support\Money::format($totals['total_payable']) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.dashboard.overdue_debts') }}</div>
            <div class="erp-kpi-value erp-text-warning">{{ \App\Support\Money::format($totals['total_overdue']) }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.nav_items.suppliers') }}</div>
            <div class="erp-kpi-value">{{ $totals['indebted_suppliers'] }}</div>
        </div>
        <div class="erp-card">
            <div class="erp-kpi-label">{{ __('erp.nav_items.purchase_invoices') }}</div>
            <div class="erp-kpi-value">{{ $totals['unpaid_invoices'] }}</div>
        </div>
    </div>

    <div class="erp-card erp-mb-4">
        <input
            wire:model.live.debounce.250ms="search"
            type="text"
            placeholder="{{ __('erp.fields.seller_name') }}..."
            class="erp-input"
            style="max-width: 24rem;"
        />
    </div>

    <div class="erp-stack-4">
        @forelse ($data['rows'] as $row)
            @php $supplier = $row['supplier']; @endphp
            <div class="erp-card">
                <div class="erp-flex-between">
                    <div>
                        <div style="font-weight: 700; font-size: 1.05rem;">{{ $supplier->name }}</div>
                        <div class="erp-kpi-label">
                            {{ $supplier->code }} · {{ $supplier->phone ?? '-' }}
                            @if (!empty($row['categories']))
                                · {{ implode('، ', array_map(fn ($c) => __("erp.purchase_categories.{$c}"), $row['categories'])) }}
                            @endif
                        </div>
                    </div>
                    <div class="erp-flex-wrap">
                        <div style="text-align: end;">
                            <div class="erp-kpi-label">{{ __('erp.supplier_fields.outstanding_debt') }}</div>
                            <div class="erp-text-danger" style="font-weight: 700; font-size: 1.15rem;">{{ \App\Support\Money::format($row['balance']) }}</div>
                        </div>
                        <button
                            type="button"
                            wire:click="selectSupplier({{ $supplier->id }})"
                            class="erp-btn erp-btn-brand"
                        >
                            {{ $selectedSupplierId === $supplier->id ? 'شاردنەوە' : __('erp.nav_items.supplier_payments') }}
                        </button>
                    </div>
                </div>

                @if ($selectedSupplierId === $supplier->id)
                    <div class="erp-mt-4 erp-pt-4 erp-stack-4">
                        <div class="erp-table-wrap">
                            <table class="erp-table">
                                <thead>
                                    <tr>
                                        <th>هەڵبژاردن</th>
                                        <th>ژ. پسووڵە</th>
                                        <th>{{ __('erp.fields.date') }}</th>
                                        <th>{{ __('erp.nav_items.products') }}</th>
                                        <th>{{ __('erp.fields.total_iqd') }}</th>
                                        <th>دراو</th>
                                        <th>{{ __('erp.fields.remaining_debt') }}</th>
                                        <th>چاپ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($row['unpaid_purchases'] as $inv)
                                        <tr>
                                            <td><input type="checkbox" wire:model="selectedInvoiceIds" value="{{ $inv->id }}" /></td>
                                            <td style="font-weight: 700;">{{ $inv->invoice_number }}</td>
                                            <td>{{ \App\Support\LocaleHelper::formatDate($inv->purchase_date) }}</td>
                                            <td>
                                                @foreach ($inv->items as $item)
                                                    <div>{{ $item->product_name_snapshot }} ({{ $item->quantity }} × {{ \App\Support\Money::format((int) $item->unit_cost) }})</div>
                                                @endforeach
                                            </td>
                                            <td>{{ \App\Support\Money::format($inv->total_amount) }}</td>
                                            <td>{{ \App\Support\Money::format($inv->paid_amount) }}</td>
                                            <td class="erp-text-danger" style="font-weight: 700;">{{ \App\Support\Money::format($inv->remaining_amount) }}</td>
                                            <td>
                                                <a href="{{ route('erp.purchase.receipt', ['purchase' => $inv->id]) }}" target="_blank" class="erp-btn erp-btn-outline" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;">
                                                    {{ __('erp.actions.print_receipt') }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="erp-grid-5" style="align-items: end;">
                            <div>
                                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.allocation_mode') }}</label>
                                <select wire:model="allocationMode" class="erp-input">
                                    <option value="auto_oldest">پسووڵە کۆنەکان سەرەتا</option>
                                    <option value="manual">تەنها پسووڵە دیاریکراوەکان</option>
                                </select>
                            </div>
                            <div>
                                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.currency') }}</label>
                                <select wire:model="currencyCode" class="erp-input">
                                    <option value="IQD">IQD</option>
                                    <option value="USD">USD</option>
                                </select>
                            </div>
                            <div>
                                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.amount') }} ({{ $currencyCode }})</label>
                                <input wire:model="paymentAmount" type="number" step="0.01" class="erp-input" />
                            </div>
                            <div>
                                <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.financial_account') }}</label>
                                <select wire:model="financialAccountId" class="erp-input">
                                    @foreach ($data['accounts'] as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->localized_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <button type="button" wire:click="settleSelectedInvoices" class="erp-btn erp-btn-success" style="width: 100%; padding: 0.58rem;">
                                    {{ __('erp.actions.confirm') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="erp-card" style="text-align: center; padding: 2.5rem;">
                <span class="erp-text-muted">هیچ قەرزێکی خۆمان نییە.</span>
            </div>
        @endforelse
    </div>
</x-filament-panels::page>
