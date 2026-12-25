<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>Purchase Receipt {{ $purchase->invoice_number }}</title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 14mm; }
        body { font-family: 'IBM Plex Sans Arabic', Arial, sans-serif; font-size: 12px; color: #18181b; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #A31621; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { color: #A31621; font-size: 18px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d4d4d8; padding: 7px 8px; text-align: start; }
        th { background: #f4f4f5; }
        .end { text-align: end; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="header">
        <div style="display:flex; align-items:center; gap:12px;">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" style="max-height: 60px; width: auto;" />
            <div>
                <div class="brand">{{ $business['business_name_ckb'] ?? __('erp.app_name') }}</div>
                <div>{{ __('erp.nav_items.purchase_invoices') }}</div>
            </div>
        </div>
        <div class="end">
            <div style="font-size: 16px; font-weight: bold;">{{ $purchase->invoice_number }}</div>
            <div>Date: {{ \App\Support\LocaleHelper::formatDate($purchase->purchase_date) }}</div>
            <div>Category: {{ $purchase->purchase_category?->getLabel() ?? $purchase->purchase_mode?->getLabel() }}</div>
        </div>
    </div>

    <div>
        <strong>{{ __('erp.fields.seller_name') }}:</strong> {{ $purchase->seller_name ?? $purchase->supplier?->name ?? '-' }}
        @if ($purchase->seller_phone) · {{ $purchase->seller_phone }} @endif
        @if ($purchase->meatStockPool) · Pool: {{ $purchase->meatStockPool->localized_name }} @endif
    </div>

    @if ($purchase->live_weight_kg || $purchase->animal_count)
        <div style="margin-top:6px;">
            @if ($purchase->animal_count) Animals: {{ $purchase->animal_count }} · @endif
            @if ($purchase->live_weight_kg) Live: {{ $purchase->live_weight_kg }} kg · @endif
            @if ($purchase->carcass_weight_kg) Carcass: {{ $purchase->carcass_weight_kg }} kg · @endif
            @if ($purchase->usable_weight_kg) Usable: {{ $purchase->usable_weight_kg }} kg @endif
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th>Product</th>
                <th>Qty / Weight</th>
                <th class="end">Cost / Unit (IQD)</th>
                <th class="end">Total (IQD)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($purchase->items as $item)
                <tr>
                    <td>{{ $item->product_name_snapshot }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td class="end">{{ \App\Support\Money::format((int) round((float) $item->unit_cost)) }}</td>
                    <td class="end">{{ \App\Support\Money::format($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="width: 55%; margin-inline-start: auto; margin-top: 12px;">
        <tr><td>Purchase Currency</td><td class="end">{{ $purchase->currency_code }}</td></tr>
        @if ($purchase->currency_code === 'USD' && $purchase->original_total_amount !== null)
            <tr><td>Original USD Total</td><td class="end">${{ number_format((float) $purchase->original_total_amount, 2) }} (@ {{ number_format((float) $purchase->applied_exchange_rate, 2) }})</td></tr>
        @endif
        <tr><td>Purchase Total (IQD)</td><td class="end">{{ \App\Support\Money::format($purchase->total_amount) }}</td></tr>
        @if ($purchase->acquisition_expenses_total > 0)
            <tr><td>Direct Acquisition Expenses (Capitalized)</td><td class="end">{{ \App\Support\Money::format($purchase->acquisition_expenses_total) }}</td></tr>
        @endif
        <tr><td>Paid Now (IQD)</td><td class="end">{{ \App\Support\Money::format($purchase->paid_amount) }}</td></tr>
        <tr><td><strong>Remaining Debt (IQD)</strong></td><td class="end"><strong>{{ \App\Support\Money::format($purchase->remaining_amount) }}</strong></td></tr>
    </table>

    <div class="no-print" style="margin-top: 16px;">
        <button onclick="window.print()">Print Purchase Receipt</button>
    </div>
</body>
</html>
