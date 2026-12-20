<x-filament-widgets::widget>
    <x-filament::section wire:poll.60s>
        @php
            $rate = $statusData['rate'];
            $status = $statusData['status'];
            $change = (int) ($statusData['change_per_100'] ?? 0);
            $badgeColor = match ($status) {
                'automatic' => 'success',
                'cached' => 'info',
                'stale' => 'warning',
                default => 'danger',
            };
        @endphp

        <div class="erp-rate-banner">
            <div>
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <span style="font-size: 0.9rem; font-weight: 700;">{{ __('erp.exchange_rate.title') }}</span>
                    <x-filament::badge :color="$badgeColor">
                        {{ __("erp.exchange_rate.{$status}") }}
                    </x-filament::badge>
                </div>

                @if ($rate)
                    <div class="erp-rate-figures">
                        <div class="erp-text-success" style="font-size: 1.5rem; font-weight: 700;">
                            {{ __('erp.exchange_rate.per_100_usd') }} = {{ \App\Support\Money::format($rate->quoted_value) }}
                        </div>
                        <div class="erp-text-muted" style="font-size: 0.9rem; font-weight: 600;">
                            ({{ __('erp.exchange_rate.per_1_usd') }} = {{ number_format((float) $rate->rate_per_unit, 2) }} IQD)
                        </div>
                        @if ($change !== 0)
                            <span style="font-size: 0.8rem; font-weight: 700;" class="{{ $change > 0 ? 'erp-text-danger' : 'erp-text-success' }}">
                                {{ $change > 0 ? '+' : '' }}{{ number_format($change) }} IQD
                            </span>
                        @endif
                    </div>
                    <div class="erp-rate-meta">
                        <span>{{ __('erp.exchange_rate.source') }} — {{ ucfirst($rate->location) }}</span>
                        <span>{{ __('erp.exchange_rate.observed_at') }}: {{ \App\Support\LocaleHelper::formatDateTime($rate->source_observed_at) }}</span>
                        <span>{{ __('erp.exchange_rate.synced_at') }}: {{ \App\Support\LocaleHelper::formatDateTime($rate->fetched_at) }}</span>
                    </div>
                @else
                    <div class="erp-text-danger" style="font-size: 0.9rem; font-weight: 600; margin-top: 0.35rem;">
                        {{ __('erp.exchange_rate.unavailable') }}
                    </div>
                @endif
            </div>

            @if ($canRefresh)
                <div>
                    <x-filament::button
                        wire:click="refreshRate"
                        wire:loading.attr="disabled"
                        icon="heroicon-o-arrow-path"
                        color="gray"
                        size="sm"
                    >
                        {{ __('erp.actions.refresh_rate') }}
                    </x-filament::button>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
