<x-filament-panels::page>
    @php
        $preview = $this->summaryPreview;
        $currentMode = $this->data['purchase_category'] ?? 'market';
    @endphp

    <div style="max-width: 60rem; margin: 0 auto;" class="erp-stack-4">
        {{-- Clean Pill Tabs: Market & Butcher --}}
        <div class="erp-pill-tabs">
            @foreach ([
                'market' => __('erp.purchase_categories.market'),
                'butcher' => __('erp.purchase_categories.butcher'),
            ] as $modeKey => $modeLabel)
                <button
                    type="button"
                    wire:click="switchMode('{{ $modeKey }}')"
                    class="erp-pill-tab {{ $currentMode === $modeKey ? 'is-active' : '' }}"
                >
                    {{ $modeLabel }}
                </button>
            @endforeach
        </div>

        <form wire:submit="confirmPurchase" class="erp-stack-4">
            {{ $this->form }}

            <div class="erp-card">
                <div class="erp-grid-3" style="text-align: center;">
                    <div>
                        <div class="erp-kpi-label">{{ __('erp.fields.total_iqd') }}</div>
                        <div class="erp-kpi-value">{{ \App\Support\Money::format($preview['total_capitalized_cost']) }}</div>
                    </div>
                    <div>
                        <div class="erp-kpi-label">{{ __('erp.fields.cost_per_kg') }}</div>
                        <div class="erp-kpi-value erp-text-success">{{ \App\Support\Money::format($preview['cost_per_kg']) }}</div>
                    </div>
                    <div>
                        <div class="erp-kpi-label">{{ __('erp.fields.remaining_debt') }}</div>
                        <div class="erp-kpi-value {{ $preview['remaining_debt_iqd'] > 0 ? 'erp-text-danger' : 'erp-text-muted' }}">
                            {{ \App\Support\Money::format($preview['remaining_debt_iqd']) }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="erp-flex-between">
                <div>
                    @if ($lastPurchaseId)
                        <a
                            href="{{ route('erp.purchase.receipt', ['purchase' => $lastPurchaseId]) }}"
                            target="_blank"
                            class="erp-btn erp-btn-dark"
                        >
                            🖨 {{ __('erp.actions.print_receipt') }}
                        </a>
                    @endif
                </div>

                <x-filament::button type="submit" size="lg" color="primary">
                    {{ __('erp.actions.confirm') }}
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
