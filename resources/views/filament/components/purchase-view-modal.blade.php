@php
    $isCkb = app()->getLocale() === 'ckb';
    $statusValue = $purchase->status instanceof \BackedEnum ? $purchase->status->value : (string) $purchase->status;
@endphp

<div class="space-y-4 text-sm">
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800">
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.invoice_number') }}</div>
            <div class="font-bold text-base text-[#A31621]">{{ $purchase->invoice_number }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.date') }}</div>
            <div class="font-semibold">{{ \App\Support\LocaleHelper::formatDate($purchase->purchase_date) }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.seller_name') }}</div>
            <div class="font-semibold">{{ $purchase->seller_name ?: ($purchase->supplier?->name ?? '-') }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.status') }}</div>
            <div class="font-semibold">{{ __("erp.document_statuses.{$statusValue}") }}</div>
        </div>
    </div>

    @if ($purchase->live_weight_kg || $purchase->animal_count || $purchase->usable_weight_kg)
        <div class="flex flex-wrap gap-4 p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 text-xs font-semibold">
            @if ($purchase->animal_count)
                <span>{{ __('erp.fields.animal_count') }}: {{ $purchase->animal_count }}</span>
            @endif
            @if ($purchase->live_weight_kg)
                <span>{{ __('erp.fields.live_weight_kg') }}: {{ rtrim(rtrim((string) $purchase->live_weight_kg, '0'), '.') ?: '0' }}</span>
            @endif
            @if ($purchase->usable_weight_kg)
                <span>{{ __('erp.fields.usable_weight_kg') }}: {{ rtrim(rtrim((string) $purchase->usable_weight_kg, '0'), '.') ?: '0' }}</span>
            @endif
        </div>
    @endif

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800">
        <table class="w-full text-start border-collapse">
            <thead class="bg-zinc-100 dark:bg-zinc-800 text-xs font-bold">
                <tr>
                    <th class="p-2.5 text-start">{{ __('erp.fields.product') }}</th>
                    <th class="p-2.5 text-center">{{ __('erp.fields.total_weight_kg') }}</th>
                    <th class="p-2.5 text-end">{{ __('erp.fields.cost_per_kg') }}</th>
                    <th class="p-2.5 text-end">{{ __('erp.fields.total_iqd') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($purchase->items as $item)
                    <tr>
                        <td class="p-2.5 font-medium">{{ $item->product_name_snapshot }}</td>
                        <td class="p-2.5 text-center">{{ rtrim(rtrim((string) $item->quantity, '0'), '.') ?: '0' }}</td>
                        <td class="p-2.5 text-end">{{ \App\Support\Money::format((int) round((float) $item->unit_cost)) }}</td>
                        <td class="p-2.5 text-end font-bold">{{ \App\Support\Money::format($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 p-4 rounded-xl bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800">
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.total_iqd') }}</div>
            <div class="font-extrabold text-base">{{ \App\Support\Money::format($purchase->total_amount) }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ $isCkb ? 'پارەی دراو' : 'Paid' }}</div>
            <div class="font-extrabold text-base text-emerald-600">{{ \App\Support\Money::format($purchase->paid_amount) }}</div>
        </div>
        <div>
            <div class="text-xs text-zinc-500">{{ __('erp.fields.remaining_debt') }}</div>
            <div class="font-extrabold text-base {{ $purchase->remaining_amount > 0 ? 'text-rose-600' : 'text-zinc-700 dark:text-zinc-200' }}">
                {{ \App\Support\Money::format($purchase->remaining_amount) }}
            </div>
        </div>
    </div>

    @if ($purchase->notes)
        <div class="p-3 rounded-xl border border-zinc-200 dark:border-zinc-800 text-xs">
            <strong>{{ __('erp.fields.notes') }}:</strong> {{ $purchase->notes }}
        </div>
    @endif

    <div class="flex justify-end pt-1">
        <a
            href="{{ route('erp.purchase.receipt', ['purchase' => $purchase->id]) }}"
            target="_blank"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#A31621] text-white text-xs font-bold hover:opacity-90 transition"
        >
            🖨 {{ __('erp.actions.print_receipt') }}
        </a>
    </div>
</div>
