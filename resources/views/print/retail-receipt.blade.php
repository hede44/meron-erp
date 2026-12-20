<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $sale->invoice_number }}</title>
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        body { font-family: 'IBM Plex Sans Arabic', Arial, sans-serif; width: 76mm; margin: 0 auto; font-size: 12px; color: #000; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 3px 0; font-size: 11px; }
        .end { text-align: end; }
        .bold { font-weight: bold; }
        .muted { font-size: 10px; color: #333; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body @if (request()->boolean('auto')) onload="window.print()" @endif>
    <div class="center">
        <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" style="max-height: 56px; width: auto; margin: 0 auto 4px auto; display: block;" />
        <div class="bold" style="font-size: 15px;">{{ $sale->business_snapshot['business_name_ckb'] ?? __('erp.app_name') }}</div>
        <div>{{ $sale->business_snapshot['business_phone'] ?? '' }}</div>
        <div>{{ $sale->business_snapshot['business_address'] ?? '' }}</div>
    </div>

    <div class="line"></div>
    <div>Invoice: <span class="bold">{{ $sale->invoice_number }}</span></div>
    <div>Date: {{ \App\Support\LocaleHelper::formatDateTime($sale->sale_date) }}</div>
    <div>Cashier: {{ $sale->creator?->name ?? '-' }}</div>
    @if (! empty($sale->customer_free_name))
        <div>{{ __('erp.pos.customer_free_name') }}: <span class="bold">{{ $sale->customer_free_name }}</span></div>
    @elseif ($sale->customer_id && $sale->customer_name_snapshot)
        <div>Customer: <span class="bold">{{ $sale->customer_name_snapshot }}</span></div>
    @endif
    <div class="line"></div>

    <table>
        <thead>
            <tr>
                <th style="text-align: start;">Item</th>
                <th>Qty</th>
                <th class="end">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td>
                        {{ $item->product_name_snapshot }}
                        @if ($item->discount_amount > 0)
                            <div class="muted">(-{{ \App\Support\Money::format($item->discount_amount) }})</div>
                        @endif
                    </td>
                    <td class="center">{{ $item->quantity }} {{ $item->unit_name_snapshot }}</td>
                    <td class="end">{{ \App\Support\Money::format($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="line"></div>
    @php
        $rate = $sale->applied_exchange_rate && (float) $sale->applied_exchange_rate > 0 ? (string) $sale->applied_exchange_rate : null;
        $usdEquivalent = $rate ? bcdiv((string) $sale->total_amount, $rate, 2) : null;
    @endphp
    <table>
        <tr><td>Subtotal</td><td class="end">{{ \App\Support\Money::format($sale->subtotal_amount) }}</td></tr>
        @if ($sale->discount_amount > 0)
            <tr><td>Discount</td><td class="end">-{{ \App\Support\Money::format($sale->discount_amount) }}</td></tr>
        @endif
        <tr class="bold"><td>Total (IQD)</td><td class="end">{{ \App\Support\Money::format($sale->total_amount) }}</td></tr>
        <tr>
            <td>{{ __('erp.pos.usd_equivalent') }}</td>
            <td class="end bold">
                @if ($usdEquivalent !== null)
                    ${{ $usdEquivalent }}
                @else
                    <span class="muted">{{ __('erp.pos.usd_unavailable') }}</span>
                @endif
            </td>
        </tr>
        @if ($rate !== null)
            <tr class="muted"><td>Applied Rate</td><td class="end">{{ number_format((float) $rate, 2) }} IQD/$</td></tr>
        @endif
        <tr><td>Paid IQD</td><td class="end">{{ \App\Support\Money::format($sale->received_cash) }}</td></tr>
        @if ((float) $sale->received_usd_amount > 0)
            <tr><td>Paid USD (Actual)</td><td class="end">${{ number_format((float) $sale->received_usd_amount, 2) }}</td></tr>
        @endif
        <tr><td>Change (IQD)</td><td class="end">{{ \App\Support\Money::format($sale->change_amount) }}</td></tr>
    </table>

    <div class="line"></div>
    <div class="center" style="font-size: 11px;">
        {{ $sale->business_snapshot['receipt_footer'] ?? '' }}
    </div>

    <div class="center no-print" style="margin-top: 12px;">
        <button onclick="window.print()">Print Receipt</button>
    </div>
</body>
</html>
