<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>Wholesale Invoice {{ $sale->invoice_number }}</title>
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
        .totals { width: 52%; margin-inline-start: auto; margin-top: 12px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="header">
        <div style="display:flex; align-items:center; gap:12px;">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" style="max-height: 60px; width: auto;" />
            <div>
                <div class="brand">{{ $sale->business_snapshot['business_name_ckb'] ?? __('erp.app_name') }}</div>
                <div>{{ $sale->business_snapshot['business_phone'] ?? '' }}</div>
                <div>{{ $sale->business_snapshot['business_address'] ?? '' }}</div>
            </div>
        </div>
        <div class="end">
            <div style="font-size: 16px; font-weight: bold;">{{ $sale->invoice_number }}</div>
            <div>Date: {{ \App\Support\LocaleHelper::formatDateTime($sale->sale_date) }}</div>
            <div>Status: {{ $sale->status->value }} (Rev #{{ $sale->revision_number }})</div>
        </div>
    </div>

    <div style="margin-bottom: 10px;">
        <strong>Restaurant / Customer:</strong> {{ $sale->customer_name_snapshot }}
        @if ($sale->customer_phone_snapshot) · {{ $sale->customer_phone_snapshot }} @endif
        @if ($sale->customer_address_snapshot) · {{ $sale->customer_address_snapshot }} @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Product</th>
                <th>Qty</th>
                <th class="end">Unit Price (IQD)</th>
                <th class="end">Discount</th>
                <th class="end">Line Total (IQD)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $item->product_name_snapshot }}</td>
                    <td>{{ $item->quantity }} {{ $item->unit_name_snapshot }}</td>
                    <td class="end">{{ \App\Support\Money::format($item->unit_price) }}</td>
                    <td class="end">{{ \App\Support\Money::format($item->discount_amount) }}</td>
                    <td class="end">{{ \App\Support\Money::format($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $rate = $sale->applied_exchange_rate && (float) $sale->applied_exchange_rate > 0 ? (string) $sale->applied_exchange_rate : null;
        $usdEquivalent = $rate ? bcdiv((string) $sale->total_amount, $rate, 2) : null;
    @endphp
    <table class="totals">
        <tr><td>Subtotal</td><td class="end">{{ \App\Support\Money::format($sale->subtotal_amount) }}</td></tr>
        @if ($sale->discount_amount > 0)
            <tr><td>Discount</td><td class="end">-{{ \App\Support\Money::format($sale->discount_amount) }}</td></tr>
        @endif
        <tr><td><strong>Total (IQD)</strong></td><td class="end"><strong>{{ \App\Support\Money::format($sale->total_amount) }}</strong></td></tr>
        <tr>
            <td>{{ __('erp.pos.usd_equivalent') }}</td>
            <td class="end">{{ $usdEquivalent !== null ? '$'.$usdEquivalent.' (@ '.number_format((float) $rate, 2).')' : __('erp.pos.usd_unavailable') }}</td>
        </tr>
        <tr><td>Previous Balance at Issue</td><td class="end">{{ \App\Support\Money::format($sale->previous_balance_at_issue) }}</td></tr>
        <tr><td>Paid at Issue</td><td class="end">{{ \App\Support\Money::format($sale->payment_received_at_issue) }}</td></tr>
        <tr><td>Current Paid / Remaining</td><td class="end">{{ \App\Support\Money::format($sale->paid_amount) }} / <strong>{{ \App\Support\Money::format($sale->remaining_amount) }}</strong></td></tr>
    </table>

    <div class="no-print" style="margin-top: 16px;">
        <button onclick="window.print()">Print A4 Invoice</button>
    </div>
</body>
</html>
