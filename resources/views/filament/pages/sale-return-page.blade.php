<x-filament-panels::page>
    <div class="erp-stack-4" style="max-width: 66rem; margin: 0 auto;">
        <form wire:submit="confirmReturn" class="erp-stack-4">
            {{ $this->form }}

            <div style="display: flex; justify-content: flex-end;">
                <x-filament::button type="submit" size="lg" color="primary">
                    {{ __('erp.actions.confirm') }}
                </x-filament::button>
            </div>
        </form>

        <div class="erp-card">
            <h3 class="erp-card-title" style="margin-bottom: 0.75rem;">
                {{ app()->getLocale() === 'ckb' ? 'دوایین گەڕانەوەکانی پسووڵە' : 'Recent Invoice Returns' }}
            </h3>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid #e4e4e7; text-align: start;">
                            <th style="padding: 0.5rem;">{{ __('erp.fields.invoice_number') }}</th>
                            <th style="padding: 0.5rem;">{{ __('erp.fields.date') }}</th>
                            <th style="padding: 0.5rem;">{{ __('erp.nav_items.sales_invoices') }}</th>
                            <th style="padding: 0.5rem;">{{ __('erp.nav_items.products') }}</th>
                            <th style="padding: 0.5rem;">{{ __('erp.fields.total_iqd') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->recentReturns as $ret)
                            <tr style="border-bottom: 1px solid #f4f4f5;">
                                <td style="padding: 0.5rem; font-weight: 700;">{{ $ret->return_number }}</td>
                                <td style="padding: 0.5rem;">{{ \App\Support\LocaleHelper::formatDate($ret->return_date) }}</td>
                                <td style="padding: 0.5rem;">{{ $ret->sale?->invoice_number ?? '-' }}</td>
                                <td style="padding: 0.5rem;">
                                    @foreach ($ret->items as $item)
                                        <div>
                                            {{ $item->product?->name_ckb ?? '-' }}:
                                            {{ rtrim(rtrim((string) $item->base_quantity, '0'), '.') ?: '0' }}
                                            {{ $item->product?->baseUnit?->localized_symbol ?? 'کگم' }}
                                            ({{ $item->is_resellable ? 'گەڕاوە بۆ کۆگا' : 'بەفیڕۆچوو' }})
                                        </div>
                                    @endforeach
                                </td>
                                <td style="padding: 0.5rem; font-weight: 700;">{{ \App\Support\Money::format($ret->total_amount) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="padding: 1rem; text-align: center; color: #71717a;">
                                    {{ app()->getLocale() === 'ckb' ? 'هیچ گەڕانەوەیەک نییە' : 'No returns recorded yet.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
