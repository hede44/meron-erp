<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>End of Day Shift Receipt #{{ $summary['session']->id }}</title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0 auto; padding: 0; width: 72mm; max-width: 100%; }
        body { font-family: 'IBM Plex Sans Arabic', Arial, sans-serif; padding: 3mm 3mm 5mm 3mm; font-size: 11px; color: #000; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #000; margin: 7px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 3px 0; font-size: 11.5px; }
        .end { text-align: end; }
        .bold { font-weight: 700; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="center">
        <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" style="max-height: 56px; width: auto; margin: 0 auto 4px auto; display: block;" />
        <div class="bold" style="font-size: 15px;">{{ $business['business_name_ckb'] ?? __('erp.app_name') }}</div>
        <div style="font-size: 12px; font-weight: 600;">
            {{ app()->getLocale() === 'ckb' ? 'پسووڵەی داخستنی سندوق (کۆتایی ڕۆژ)' : 'End-of-Day Cashier Closing Receipt (Z-Report)' }}
        </div>
    </div>

    <div class="line"></div>
    <table>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'ژمارەی شیفت' : 'Shift #' }}</td><td class="end bold">#{{ $summary['session']->id }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'سندوق' : 'Register' }}</td><td class="end">{{ $summary['session']->cashRegister?->name ?? '-' }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'کاشێر' : 'Cashier' }}</td><td class="end">{{ $summary['session']->user?->name ?? '-' }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'کردنەوە' : 'Opened' }}</td><td class="end">{{ \App\Support\LocaleHelper::formatDateTime($summary['session']->opened_at) }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'داخستن' : 'Closed' }}</td><td class="end">{{ \App\Support\LocaleHelper::formatDateTime($summary['session']->closed_at, false, 'OPEN') }}</td></tr>
    </table>

    <div class="line"></div>
    <table>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'ژمارەی پسووڵەکان' : 'Total Receipts' }}</td><td class="end bold">{{ $summary['sales_count'] }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'کۆی فرۆشتن' : 'Gross Sales' }}</td><td class="end">{{ \App\Support\Money::format($summary['gross_sales']) }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'داشکاندن' : 'Discounts' }}</td><td class="end">-{{ \App\Support\Money::format($summary['total_discounts']) }}</td></tr>
        <tr class="bold"><td>{{ app()->getLocale() === 'ckb' ? 'فرۆشتنی صافی' : 'Net Sales' }}</td><td class="end">{{ \App\Support\Money::format($summary['net_sales']) }}</td></tr>
    </table>

    <div class="line"></div>
    <table>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'پارەی سەرەتایی سندوق' : 'Opening Cash (IQD)' }}</td><td class="end">{{ \App\Support\Money::format($summary['opening_balance']) }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'پارەی هاتوو (کاش)' : 'Cash In (IQD)' }}</td><td class="end">+{{ \App\Support\Money::format($summary['cash_in']) }}</td></tr>
        <tr><td>{{ app()->getLocale() === 'ckb' ? 'پارەی دەرچوو' : 'Cash Out (IQD)' }}</td><td class="end">-{{ \App\Support\Money::format($summary['cash_out']) }}</td></tr>
        <tr class="bold"><td>{{ app()->getLocale() === 'ckb' ? 'کاشی چاوەڕوانکراو' : 'Expected Cash (IQD)' }}</td><td class="end">{{ \App\Support\Money::format($summary['expected_closing_balance']) }}</td></tr>
        @if ($summary['actual_counted_cash'] !== null)
            <tr class="bold"><td>{{ app()->getLocale() === 'ckb' ? 'کاشی ژمێردراو' : 'Counted Cash (IQD)' }}</td><td class="end">{{ \App\Support\Money::format($summary['actual_counted_cash']) }}</td></tr>
            <tr class="bold">
                <td>{{ app()->getLocale() === 'ckb' ? 'جیاوازی (زیاد/کەم)' : 'Discrepancy' }}</td>
                <td class="end">{{ $summary['discrepancy_amount'] >= 0 ? '+' : '' }}{{ \App\Support\Money::format($summary['discrepancy_amount']) }}</td>
            </tr>
        @endif
        @if ((float) $summary['usd_collected'] > 0)
            <tr><td colspan="2"><div class="line"></div></td></tr>
            <tr class="bold"><td>{{ app()->getLocale() === 'ckb' ? 'دۆلاری وەرگیراو (USD)' : 'USD Cash Collected' }}</td><td class="end">${{ $summary['usd_collected'] }}</td></tr>
            <tr><td>{{ app()->getLocale() === 'ckb' ? 'بەهای دۆلار بە دینار' : 'USD IQD Equivalent' }}</td><td class="end">{{ \App\Support\Money::format($summary['usd_iqd_equivalent']) }}</td></tr>
        @endif
    </table>

    <div class="line"></div>

    <div class="center" style="margin-top: 10px; font-size: 10px;">
        {{ \App\Support\LocaleHelper::formatDateTime(now(), true) }}
    </div>

    <div class="center no-print" style="margin-top: 14px;">
        <button onclick="window.print()" style="padding: 8px 16px; font-weight: bold; cursor: pointer;">
            {{ app()->getLocale() === 'ckb' ? 'چاپکردنی پسووڵەی کۆتایی ڕۆژ' : 'Print End-of-Day Receipt' }}
        </button>
    </div>
</body>
</html>
