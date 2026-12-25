<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>Statement - {{ $statement['customer']->business_name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: 'IBM Plex Sans Arabic', Arial, sans-serif; color: #111; font-size: 12px; margin: 0; padding: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px 8px; }
        th { background: #f3f4f6; }
        .end { text-align: end; }
        .bold { font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div style="display:flex; justify-content:space-between; border-bottom:2px solid #A31621; padding-bottom:10px;">
        <div style="display:flex; align-items:center; gap:12px;">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" style="max-height: 60px; width: auto;" />
            <div>
                <h2 style="margin:0; color:#A31621;">{{ $business['business_name_ckb'] ?? __('erp.app_name') }}</h2>
                <div>{{ $business['business_phone'] ?? '' }} · {{ $business['business_address'] ?? '' }}</div>
            </div>
        </div>
        <div class="end">
            <div class="bold">Account Statement ({{ strtoupper($type) }})</div>
            <div>Printed: {{ \App\Support\LocaleHelper::formatDateTime(now()) }}</div>
        </div>
    </div>

    <div style="margin-top:12px;">
        <strong>Customer:</strong> {{ $statement['customer']->business_name }} ({{ $statement['customer']->code }})
        @if ($statement['customer']->phone) · {{ $statement['customer']->phone }} @endif
    </div>

    @if ($type === 'outstanding')
        <p><strong>Current Ledger Balance:</strong> {{ \App\Support\Money::format($statement['ledger_balance']) }}</p>
        @foreach ($statement['invoices'] as $invoice)
            <h4>{{ $invoice['invoice_number'] }} ({{ \App\Support\LocaleHelper::formatDate($invoice['sale_date']) }}) — Total: {{ \App\Support\Money::format($invoice['total_amount']) }} | Paid: {{ \App\Support\Money::format($invoice['paid_amount']) }} | Remaining: {{ \App\Support\Money::format($invoice['remaining_amount']) }}</h4>
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th class="end">Unit Price</th>
                        <th class="end">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice['items'] as $item)
                        <tr>
                            <td>{{ $item['product_name'] }}</td>
                            <td>{{ $item['quantity'] }} {{ $item['unit'] }}</td>
                            <td class="end">{{ \App\Support\Money::format($item['unit_price']) }}</td>
                            <td class="end">{{ \App\Support\Money::format($item['line_total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @else
        <p>
            <strong>Opening Balance:</strong> {{ \App\Support\Money::format($statement['opening_balance']) }} |
            <strong>Closing Balance:</strong> {{ \App\Support\Money::format($statement['closing_balance']) }}
        </p>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ref</th>
                    <th>Type</th>
                    <th class="end">Debit</th>
                    <th class="end">Credit</th>
                    <th class="end">Running Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement['entries'] as $row)
                    <tr>
                        <td>{{ \App\Support\LocaleHelper::formatDateTime($row['date']) }}</td>
                        <td>{{ $row['reference_number'] }}</td>
                        <td>{{ $row['entry_type'] }}</td>
                        <td class="end">{{ \App\Support\Money::format($row['debit']) }}</td>
                        <td class="end">{{ \App\Support\Money::format($row['credit']) }}</td>
                        <td class="end bold">{{ \App\Support\Money::format($row['running_balance']) }}</td>
                    </tr>
                    @if ($type === 'detailed' && ! empty($row['items']))
                        <tr>
                            <td colspan="6" style="background:#fafafa;">
                                @foreach ($row['items'] as $item)
                                    <div>
                                        • {{ $item['product_name'] }}: {{ $item['quantity'] }} {{ $item['unit'] }} × {{ \App\Support\Money::format($item['unit_price']) }} = {{ \App\Support\Money::format($item['line_total']) }}
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="no-print" style="margin-top:16px;">
        <button onclick="window.print()">Print A4 Statement</button>
    </div>
</body>
</html>
