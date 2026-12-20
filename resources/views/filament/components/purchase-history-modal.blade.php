<div class="space-y-4 text-sm">
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 p-3 rounded-lg bg-slate-50 dark:bg-zinc-900 border">
        <div><strong>Invoice:</strong> {{ $purchase->invoice_number }}</div>
        <div><strong>Revision:</strong> #{{ $purchase->revision_number }}</div>
        <div><strong>Total:</strong> {{ \App\Support\Money::format($purchase->total_amount) }}</div>
        <div><strong>Status:</strong> {{ $purchase->status->value }}</div>
    </div>

    @forelse ($purchase->revisions as $rev)
        <div class="p-3 rounded-lg border space-y-1">
            <div class="flex justify-between font-bold">
                <span>Revision #{{ $rev->revision_number }} — {{ $rev->creator?->name ?? 'System' }}</span>
                <span>{{ \App\Support\LocaleHelper::formatDateTime($rev->created_at) }}</span>
            </div>
            <div class="text-xs">Reason: {{ $rev->reason ?? '-' }}</div>
        </div>
    @empty
        <div class="text-slate-500">Original purchase invoice (no corrections recorded).</div>
    @endforelse

    @if ($purchase->paymentAllocations->isNotEmpty())
        <div class="p-3 rounded-lg border space-y-1">
            <div class="font-bold">Payments Applied</div>
            @foreach ($purchase->paymentAllocations as $alloc)
                <div>{{ $alloc->payment?->receipt_number }} — {{ \App\Support\Money::format($alloc->allocated_amount) }}</div>
            @endforeach
        </div>
    @endif
</div>
