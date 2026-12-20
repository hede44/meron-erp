<div class="space-y-4 text-sm">
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 p-3 rounded-lg bg-slate-50 dark:bg-zinc-900 border">
        <div><strong>Invoice:</strong> {{ $sale->invoice_number }}</div>
        <div><strong>Revision:</strong> #{{ $sale->revision_number }}</div>
        <div><strong>Total:</strong> {{ \App\Support\Money::format($sale->total_amount) }}</div>
        <div><strong>Status:</strong> {{ $sale->status->value }}</div>
    </div>

    @if ($sale->correctionOf)
        <div class="p-2 rounded bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-300">
            Replaces prior invoice: <strong>{{ $sale->correctionOf->invoice_number }}</strong>
        </div>
    @endif
    @if ($sale->correctedBy)
        <div class="p-2 rounded bg-rose-50 dark:bg-rose-950/30 text-rose-800 dark:text-rose-300">
            Superseded by corrected invoice: <strong>{{ $sale->correctedBy->invoice_number }}</strong>
        </div>
    @endif

    @forelse ($sale->revisions as $rev)
        <div class="p-3 rounded-lg border space-y-2">
            <div class="flex justify-between font-bold">
                <span>Revision #{{ $rev->revision_number }} — {{ $rev->creator?->name ?? 'System' }}</span>
                <span>{{ \App\Support\LocaleHelper::formatDateTime($rev->created_at) }}</span>
            </div>
            <div class="text-xs text-slate-600 dark:text-zinc-400">Reason: {{ $rev->reason ?? '-' }}</div>
            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="p-2 rounded bg-rose-50/50 dark:bg-rose-950/20">
                    <div class="font-bold mb-1">Before ({{ $rev->before_snapshot['invoice_number'] ?? '' }})</div>
                    <div>Total: {{ \App\Support\Money::format((int) ($rev->before_snapshot['total_amount'] ?? 0)) }}</div>
                    <div>Discount: {{ \App\Support\Money::format((int) ($rev->before_snapshot['discount_amount'] ?? 0)) }}</div>
                </div>
                <div class="p-2 rounded bg-emerald-50/50 dark:bg-emerald-950/20">
                    <div class="font-bold mb-1">After ({{ $rev->after_snapshot['invoice_number'] ?? '' }})</div>
                    <div>Total: {{ \App\Support\Money::format((int) ($rev->after_snapshot['total_amount'] ?? 0)) }}</div>
                    <div>Discount: {{ \App\Support\Money::format((int) ($rev->after_snapshot['discount_amount'] ?? 0)) }}</div>
                </div>
            </div>
        </div>
    @empty
        <div class="text-slate-500">Original invoice (no edits or corrections recorded).</div>
    @endforelse

    @if ($sale->returns->isNotEmpty() || $sale->creditNotes->isNotEmpty())
        <div class="p-3 rounded-lg border space-y-1">
            <div class="font-bold">Returns & Credit Notes</div>
            @foreach ($sale->returns as $ret)
                <div>{{ $ret->return_number }} — {{ \App\Support\Money::format($ret->total_amount) }} ({{ $ret->reason }})</div>
            @endforeach
            @foreach ($sale->creditNotes as $cn)
                <div>{{ $cn->credit_note_number }} — {{ \App\Support\Money::format($cn->total_amount) }}</div>
            @endforeach
        </div>
    @endif
</div>
