<x-filament-panels::page>
    @php
        $data = $this->dashboardData;
    @endphp

    <div class="erp-card erp-mb-4 erp-flex-between">
        <div>
            <div class="erp-kpi-label">{{ __('erp.dashboard.inventory_value') }}</div>
            <div class="erp-kpi-value erp-text-success">{{ \App\Support\Money::format($data['total_value']) }}</div>
        </div>
        <div class="erp-kpi-label">
            {{ count($data['pools']) }} {{ __('erp.fields.meat_pool') }} · {{ count($data['individual_products']) }} {{ __('erp.nav_items.products') }}
        </div>
    </div>

    {{-- Shared Meat Pools --}}
    <div class="erp-card erp-mb-6">
        <div class="erp-section-title">{{ __('erp.inventory_modes.shared_pool') }}</div>
        <div class="erp-grid-5">
            @foreach ($data['pools'] as $row)
                @php $pool = $row['pool']; @endphp
                <div class="erp-pool-card">
                    <div class="erp-flex-between">
                        <strong style="font-size: 0.95rem;">{{ $pool->localized_name }}</strong>
                        @if ($row['is_low_stock'])
                            <span class="erp-badge-danger">کەمە</span>
                        @endif
                    </div>
                    <div class="{{ $row['is_low_stock'] ? 'erp-text-danger' : 'erp-text-success' }}" style="font-size: 1.35rem; font-weight: 800;">
                        {{ $row['remaining_kg'] }} {{ $pool->unit?->localized_symbol ?? 'کگم' }}
                    </div>
                    <div class="erp-kpi-label" style="line-height: 1.6;">
                        <div>تێچووی کڕین: <strong>{{ \App\Support\Money::format((int) round((float) $row['average_cost'])) }}/کگم</strong></div>
                        <div>دوایین نرخ: <strong>{{ \App\Support\Money::format((int) round((float) $row['last_purchase_cost'])) }}/کگم</strong></div>
                        <div>بەها: <strong>{{ \App\Support\Money::format($row['inventory_value']) }}</strong></div>
                    </div>
                    @if (! empty($row['cut_sales']))
                        <div class="erp-pt-4" style="font-size: 0.78rem;">
                            <div style="font-weight: 700; margin-bottom: 0.25rem;">فرۆشتن بەپێی پارچە:</div>
                            @foreach ($row['cut_sales'] as $cs)
                                <div class="erp-flex-between" style="padding: 0.1rem 0;">
                                    <span>{{ $cs['product_name'] }}</span>
                                    <strong>{{ $cs['sold_kg'] }} کگم</strong>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Unprocessed Live Livestock from Market Purchasing --}}
    @if ($data['unprocessed_market_purchases']->isNotEmpty())
        <div class="erp-card erp-mb-6" style="border-color: #d97706;">
            <div class="erp-section-title erp-text-warning">
                {{ __('erp.purchase_categories.market') }} — چاوەڕێی کێشکردنی گۆشتی سافی
            </div>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>ژ. پسووڵە</th>
                            <th>{{ __('erp.fields.meat_pool') }}</th>
                            <th>{{ __('erp.fields.animal_count') }}</th>
                            <th>{{ __('erp.fields.live_weight_kg') }}</th>
                            <th>{{ __('erp.fields.total_iqd') }}</th>
                            <th>کردار</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data['unprocessed_market_purchases'] as $mp)
                            <tr>
                                <td style="font-weight: 700;">{{ $mp->invoice_number }}</td>
                                <td>{{ $mp->meatStockPool?->localized_name ?? $mp->items->first()?->product_name_snapshot }}</td>
                                <td>{{ $mp->animal_count ?? '-' }}</td>
                                <td>{{ $mp->live_weight_kg }} کگم</td>
                                <td>{{ \App\Support\Money::format($mp->total_amount + $mp->acquisition_expenses_total) }}</td>
                                <td>
                                    <button type="button" wire:click="openYieldForm({{ $mp->id }})" class="erp-btn erp-btn-amber" style="padding: 0.35rem 0.7rem; font-size: 0.78rem;">
                                        {{ __('erp.fields.record_yield') }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($yieldPurchaseId)
                <div class="erp-mt-4 erp-pt-4 erp-grid-3" style="align-items: end;">
                    <div>
                        <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.carcass_weight_kg') }}</label>
                        <input wire:model="yieldCarcassKg" type="number" step="0.001" class="erp-input" />
                    </div>
                    <div>
                        <label class="erp-kpi-label" style="display: block; margin-bottom: 0.25rem;">{{ __('erp.fields.usable_weight_kg') }}</label>
                        <input wire:model="yieldUsableKg" type="number" step="0.001" class="erp-input" />
                    </div>
                    <div class="erp-flex-wrap">
                        <button type="button" wire:click="submitMarketYield" class="erp-btn erp-btn-success">{{ __('erp.actions.confirm') }}</button>
                        <button type="button" wire:click="$set('yieldPurchaseId', null)" class="erp-btn erp-btn-outline">پاشگەزبوونەوە</button>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Individual Cuts, Frozen & Packaged Stock --}}
    <div class="erp-card erp-mb-6">
        <div class="erp-section-title">{{ __('erp.inventory_modes.individual') }}</div>
        <div class="erp-table-wrap">
            <table class="erp-table">
                <thead>
                    <tr>
                        <th>کۆد</th>
                        <th>{{ __('erp.nav_items.products') }}</th>
                        <th>{{ __('erp.messages.available_stock') }}</th>
                        <th>تێچووی تێکڕا</th>
                        <th>دوایین کڕین</th>
                        <th>بەهای کۆگا</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['individual_products'] as $row)
                        <tr>
                            <td class="erp-text-muted" style="font-size: 0.78rem;">{{ $row['product']->sku }}</td>
                            <td style="font-weight: 700;">{{ $row['product']->localized_name }}</td>
                            <td style="font-weight: 700;" class="{{ $row['is_low'] ? 'erp-text-danger' : 'erp-text-success' }}">
                                {{ $row['remaining'] }} {{ $row['unit'] }}
                            </td>
                            <td>{{ \App\Support\Money::format((int) round((float) $row['avg_cost'])) }}</td>
                            <td>{{ \App\Support\Money::format((int) round((float) $row['last_cost'])) }}</td>
                            <td>{{ \App\Support\Money::format($row['value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Expiry Warnings --}}
    @if ($data['expiring_batches']->isNotEmpty())
        <div class="erp-card" style="border-color: #dc2626;">
            <div class="erp-section-title erp-text-danger">{{ __('erp.dashboard.expiring_soon') }}</div>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>کۆدی بەش</th>
                            <th>{{ __('erp.nav_items.products') }}</th>
                            <th>{{ __('erp.messages.available_stock') }}</th>
                            <th>{{ __('erp.fields.expiry_date') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data['expiring_batches'] as $batch)
                            <tr>
                                <td>{{ $batch->batch_number }}</td>
                                <td>{{ $batch->meatStockPool?->localized_name ?? $batch->product?->localized_name }}</td>
                                <td>{{ $batch->remaining_quantity }}</td>
                                <td class="erp-text-danger" style="font-weight: 700;">{{ \App\Support\LocaleHelper::formatDate($batch->expiry_date) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
