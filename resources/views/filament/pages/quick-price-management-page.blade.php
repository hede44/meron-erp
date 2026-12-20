<x-filament-panels::page>
    <div class="erp-card erp-mb-4 erp-flex-between">
        <input
            wire:model.live.debounce.250ms="search"
            type="text"
            placeholder="گەڕان بە ناوی بەرهەم / کۆد..."
            class="erp-input"
            style="max-width: 20rem;"
        />
        <div class="erp-flex-wrap" style="flex: 1; max-width: 34rem;">
            <input
                wire:model="changeReason"
                type="text"
                placeholder="هۆکاری گۆڕینی نرخ (ئارەزوومەندانە)..."
                class="erp-input"
                style="flex: 1;"
            />
            <button type="button" wire:click="saveAllPrices" class="erp-btn erp-btn-brand">
                {{ __('erp.actions.confirm') }}
            </button>
        </div>
    </div>

    <div class="erp-card erp-mb-6">
        <div class="erp-table-wrap">
            <table class="erp-table">
                <thead>
                    <tr>
                        <th>{{ __('erp.nav_items.products') }}</th>
                        <th>{{ __('erp.fields.meat_pool') }}</th>
                        <th>تێچووی کڕین</th>
                        <th>دوایین کڕین</th>
                        <th>نرخی تاک (IQD)</th>
                        <th>نرخی جوملە (IQD)</th>
                        <th>کەمترین نرخ</th>
                        <th>قازانجی چاوەڕوانکراو</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->catalogRows as $row)
                        @php $p = $row['product']; @endphp
                        <tr wire:key="price-row-{{ $p->id }}">
                            <td>
                                <div style="font-weight: 700;">{{ $p->localized_name }}</div>
                                <div class="erp-text-muted" style="font-size: 0.75rem;">{{ $p->sku }}</div>
                            </td>
                            <td style="font-size: 0.8rem;">{{ $p->meatStockPool?->localized_name ?? '-' }}</td>
                            <td>{{ \App\Support\Money::format((int) round($row['avg_cost'])) }}</td>
                            <td>{{ \App\Support\Money::format((int) round($row['last_cost'])) }}</td>
                            <td>
                                <input type="number" wire:model.live="prices.{{ $p->id }}.retail_price" class="erp-input" style="width: 7.5rem; font-weight: 700;" />
                            </td>
                            <td>
                                <input type="number" wire:model.live="prices.{{ $p->id }}.wholesale_price" class="erp-input" style="width: 7.5rem;" />
                            </td>
                            <td>
                                <input type="number" wire:model.live="prices.{{ $p->id }}.min_selling_price" class="erp-input" style="width: 7.5rem;" />
                            </td>
                            <td style="font-weight: 700;" class="{{ $row['profit_per_unit'] >= 0 ? 'erp-text-success' : 'erp-text-danger' }}">
                                {{ \App\Support\Money::format($row['profit_per_unit']) }}
                                <span class="erp-text-muted" style="font-size: 0.75rem;">({{ $row['margin_pct'] }}%)</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($this->recentHistories->isNotEmpty())
        <div class="erp-card">
            <div class="erp-section-title">{{ __('erp.nav_items.price_history') }}</div>
            <div class="erp-table-wrap">
                <table class="erp-table">
                    <thead>
                        <tr>
                            <th>{{ __('erp.fields.date') }}</th>
                            <th>{{ __('erp.nav_items.products') }}</th>
                            <th>جۆر</th>
                            <th>نرخی پێشوو</th>
                            <th>نرخی نوێ</th>
                            <th>{{ __('erp.fields.causer') }}</th>
                            <th>{{ __('erp.fields.reason') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->recentHistories as $hist)
                            <tr>
                                <td>{{ \App\Support\LocaleHelper::formatDateTime($hist->changed_at) }}</td>
                                <td style="font-weight: 700;">{{ $hist->product?->localized_name }}</td>
                                <td style="font-size: 0.8rem;">{{ $hist->price_type }}</td>
                                <td>{{ \App\Support\Money::format($hist->old_price) }}</td>
                                <td class="erp-text-success" style="font-weight: 700;">{{ \App\Support\Money::format($hist->new_price) }}</td>
                                <td>{{ $hist->changedBy?->name ?? '-' }}</td>
                                <td style="font-size: 0.8rem;">{{ $hist->reason ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-filament-panels::page>
