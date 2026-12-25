<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('erp.receipt.title') }} {{ $sale->invoice_number }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body {
            margin: 0 auto;
            padding: 0;
            width: 72mm;
            max-width: 100%;
            background: #ffffff;
        }
        body {
            font-family: 'IBM Plex Sans Arabic', Tahoma, Arial, sans-serif;
            padding: 3mm 3mm 5mm 3mm;
            font-size: 11px;
            line-height: 1.38;
            color: #111827;
            font-variant-numeric: tabular-nums;
        }
        .receipt-sheet {
            width: 100%;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .header {
            text-align: center;
            padding-bottom: 6px;
            border-bottom: 2px solid #111827;
        }
        .logo {
            max-height: 44px;
            width: auto;
            margin: 0 auto 3px auto;
            display: block;
        }
        .shop-name {
            font-size: 15px;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: #000000;
        }
        .phone-pill {
            display: inline-block;
            margin-top: 3px;
            padding: 2px 8px;
            border: 1px solid #111827;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            direction: ltr;
            unicode-bidi: isolate;
        }
        .address {
            margin-top: 3px;
            font-size: 10.5px;
            color: #374151;
        }
        .meta-box {
            margin: 8px 0;
            padding: 6px 8px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #f9fafb;
            font-size: 11px;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
            padding: 1.5px 0;
        }
        .meta-label { color: #4b5563; }
        .meta-value { font-weight: 600; color: #111827; }
        table { width: 100%; border-collapse: collapse; }
        .items-table { margin-top: 6px; }
        .items-table thead th {
            padding: 5px 4px;
            font-size: 10.5px;
            font-weight: 700;
            text-align: start;
            background: #f3f4f6;
            border-top: 1px solid #111827;
            border-bottom: 1px solid #111827;
        }
        .items-table tbody td {
            padding: 5px 4px;
            font-size: 11px;
            vertical-align: top;
            border-bottom: 1px dashed #d1d5db;
        }
        .items-table tbody tr:last-child td {
            border-bottom: 1.5px solid #111827;
        }
        .num { text-align: end; white-space: nowrap; }
        .qty-cell { text-align: center; white-space: nowrap; }
        .totals-box {
            margin-top: 8px;
            font-size: 11.5px;
        }
        .totals-box td { padding: 2.5px 2px; }
        .grand-total-row td {
            padding: 6px 8px;
            background: #111827;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
        }
        .payment-box {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px dashed #9ca3af;
            font-size: 11px;
        }
        .payment-box td { padding: 2px 2px; }
        .muted { font-size: 10px; color: #4b5563; }
        .footer {
            margin-top: 10px;
            padding-top: 7px;
            border-top: 1.5px dashed #111827;
            text-align: center;
            font-size: 10.5px;
            color: #374151;
        }
        .print-actions {
            margin-top: 14px;
            text-align: center;
        }
        .print-btn {
            background: #A31621;
            color: #ffffff;
            border: 0;
            border-radius: 6px;
            padding: 8px 18px;
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }
        @media print {
            html, body {
                width: 72mm;
                height: auto;
                margin: 0;
                padding: 2mm 2.5mm 3mm 2.5mm;
            }
            .no-print { display: none !important; }
            .grand-total-row td {
                background: #000000 !important;
                color: #ffffff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .meta-box, .items-table thead th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body @if (request()->boolean('auto') && ! request()->boolean('iframe')) onload="setTimeout(function () { window.print(); }, 200)" @endif>
    @php
        $shopPhone = $sale->business_snapshot['business_phone'] ?? '750 999 9490 / 07767909990';
        $rate = $sale->applied_exchange_rate && (float) $sale->applied_exchange_rate > 0 ? (string) $sale->applied_exchange_rate : null;
        $usdEquivalent = $rate ? bcdiv((string) $sale->total_amount, $rate, 2) : null;
    @endphp

    <div class="receipt-sheet">
    <div class="header">
        <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="logo" />
        <div class="shop-name">{{ $sale->business_snapshot['business_name_ckb'] ?? __('erp.app_name') }}</div>
        @if (! empty($shopPhone))
            <div class="phone-pill">{{ $shopPhone }}</div>
        @endif
        @if (! empty($sale->business_snapshot['business_address']))
            <div class="address">{{ $sale->business_snapshot['business_address'] }}</div>
        @endif
    </div>

    <div class="meta-box">
        <div class="meta-row">
            <span class="meta-label">{{ __('erp.receipt.invoice_no') }}:</span>
            <span class="meta-value" dir="ltr">{{ $sale->invoice_number }}</span>
        </div>
        <div class="meta-row">
            <span class="meta-label">{{ __('erp.receipt.date') }}:</span>
            <span class="meta-value" dir="ltr">{{ \App\Support\LocaleHelper::formatDateTime($sale->sale_date) }}</span>
        </div>
        <div class="meta-row">
            <span class="meta-label">{{ __('erp.receipt.cashier') }}:</span>
            <span class="meta-value">{{ $sale->creator?->name ?? '-' }}</span>
        </div>
        @if (! empty($sale->customer_free_name))
            <div class="meta-row">
                <span class="meta-label">{{ __('erp.receipt.customer') }}:</span>
                <span class="meta-value">{{ $sale->customer_free_name }}</span>
            </div>
        @elseif ($sale->customer_id && $sale->customer_name_snapshot)
            <div class="meta-row">
                <span class="meta-label">{{ __('erp.receipt.customer') }}:</span>
                <span class="meta-value">{{ $sale->customer_name_snapshot }}</span>
            </div>
        @endif
    </div>

    <table class="items-table">
        <thead>
            <tr>
                <th>{{ __('erp.receipt.item') }}</th>
                <th class="qty-cell">{{ __('erp.receipt.qty') }}</th>
                <th class="num">{{ __('erp.receipt.unit_price') }}</th>
                <th class="num">{{ __('erp.receipt.total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td>
                        <div style="font-weight: 600;">{{ $item->product_name_snapshot }}</div>
                        @if ($item->discount_amount > 0)
                            <div class="muted">{{ __('erp.receipt.discount') }}: -{{ \App\Support\Money::format($item->discount_amount) }}</div>
                        @endif
                    </td>
                    <td class="qty-cell">{{ rtrim(rtrim((string) $item->quantity, '0'), '.') ?: '0' }} {{ $item->unit_name_snapshot }}</td>
                    <td class="num">{{ number_format((int) $item->unit_price) }}</td>
                    <td class="num" style="font-weight: 600;">{{ number_format((int) $item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-box">
        @if ($sale->discount_amount > 0)
            <tr>
                <td>{{ __('erp.receipt.subtotal') }}</td>
                <td class="num">{{ \App\Support\Money::format($sale->subtotal_amount) }}</td>
            </tr>
            <tr>
                <td>{{ __('erp.receipt.discount') }}</td>
                <td class="num">-{{ \App\Support\Money::format($sale->discount_amount) }}</td>
            </tr>
        @endif
        <tr class="grand-total-row">
            <td>{{ __('erp.receipt.grand_total') }}</td>
            <td class="num">{{ \App\Support\Money::format($sale->total_amount) }}</td>
        </tr>
        <tr>
            <td style="padding-top: 5px; font-weight: 600;">{{ __('erp.pos.usd_equivalent') }}</td>
            <td class="num" style="padding-top: 5px; font-weight: 700;">
                @if ($usdEquivalent !== null)
                    ${{ $usdEquivalent }}
                @else
                    <span class="muted">{{ __('erp.pos.usd_unavailable') }}</span>
                @endif
            </td>
        </tr>
        @if ($rate !== null)
            <tr class="muted">
                <td>{{ __('erp.receipt.applied_rate') }}</td>
                <td class="num" dir="ltr">1$ = {{ number_format((float) $rate, 2) }} IQD</td>
            </tr>
        @endif
    </table>

    <table class="payment-box">
        <tr>
            <td>{{ __('erp.receipt.paid_iqd') }}</td>
            <td class="num" style="font-weight: 600;">{{ \App\Support\Money::format($sale->received_cash) }}</td>
        </tr>
        @if ((float) $sale->received_usd_amount > 0)
            <tr>
                <td>{{ __('erp.receipt.paid_usd') }}</td>
                <td class="num" style="font-weight: 600;">${{ number_format((float) $sale->received_usd_amount, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td>{{ __('erp.receipt.change') }}</td>
            <td class="num" style="font-weight: 700;">{{ \App\Support\Money::format($sale->change_amount) }}</td>
        </tr>
    </table>

    <div class="footer">
        <div>{{ $sale->business_snapshot['receipt_footer'] ?? '' }}</div>
        @if (! empty($shopPhone))
            <div style="margin-top: 2px; font-weight: 600;" dir="ltr">{{ $shopPhone }}</div>
        @endif
    </div>
    </div>

    <div class="print-actions no-print">
        <button type="button" class="print-btn" onclick="window.print()">{{ __('erp.receipt.print') }}</button>
    </div>
</body>
</html>
