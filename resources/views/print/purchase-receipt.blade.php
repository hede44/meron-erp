<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('erp.nav_items.purchase_invoices') }} {{ $purchase->invoice_number }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'IBM Plex Sans Arabic', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 20px;
            font-size: 12px;
            line-height: 1.5;
            color: #18181b;
            background: #f4f4f5;
            font-variant-numeric: tabular-nums;
        }
        .sheet {
            max-width: 210mm;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 14px;
            padding: 24px 28px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.05);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 16px;
            border-bottom: 2.5px solid #A31621;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .logo {
            max-height: 64px;
            width: auto;
            object-fit: contain;
        }
        .shop-name {
            color: #A31621;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.25;
        }
        .doc-subtitle {
            font-size: 13px;
            font-weight: 600;
            color: #27272a;
            margin-top: 2px;
        }
        .phone-line {
            margin-top: 4px;
            font-size: 11.5px;
            font-weight: 600;
            color: #52525b;
            direction: ltr;
            display: inline-block;
        }
        .invoice-meta {
            text-align: end;
        }
        .invoice-badge {
            display: inline-block;
            background: #A31621;
            color: #ffffff;
            padding: 4px 14px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 700;
            direction: ltr;
        }
        .status-badge {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }
        .status-confirmed { background: #dcfce7; color: #166534; }
        .status-reversed { background: #fee2e2; color: #991b1b; }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 16px;
        }
        .info-card {
            background: #fafafa;
            border: 1px solid #e4e4e7;
            border-radius: 10px;
            padding: 12px 14px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 2.5px 0;
            font-size: 12px;
        }
        .info-label { color: #71717a; }
        .info-val { font-weight: 600; color: #18181b; }
        .yield-strip {
            margin-top: 12px;
            padding: 9px 14px;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            font-size: 12px;
            font-weight: 600;
            color: #92400e;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .items-table thead th {
            background: #18181b;
            color: #ffffff;
            padding: 9px 10px;
            font-size: 12px;
            font-weight: 700;
            text-align: start;
        }
        .items-table thead th:first-child { border-start-start-radius: 8px; }
        .items-table thead th:last-child { border-start-end-radius: 8px; }
        .items-table tbody td {
            border-bottom: 1px solid #e4e4e7;
            padding: 9px 10px;
            font-size: 12.5px;
        }
        .items-table tbody tr:nth-child(even) td { background: #fafafa; }
        .end { text-align: end; }
        .center { text-align: center; }
        .summary-wrap {
            display: grid;
            grid-template-columns: 1fr 310px;
            gap: 16px;
            margin-top: 16px;
            align-items: start;
        }
        .notes-card {
            background: #fafafa;
            border: 1px solid #e4e4e7;
            border-radius: 10px;
            padding: 12px 14px;
            min-height: 76px;
            font-size: 12px;
        }
        .totals-card {
            border: 1px solid #e4e4e7;
            border-radius: 10px;
            overflow: hidden;
        }
        .totals-card table { margin-top: 0; }
        .totals-card td {
            padding: 7px 12px;
            border-bottom: 1px solid #f4f4f5;
            font-size: 12px;
        }
        .totals-card tr.total-main td {
            background: #18181b;
            color: #ffffff;
            font-weight: 700;
            font-size: 13.5px;
        }
        .totals-card tr.paid-row td {
            color: #15803d;
            font-weight: 700;
        }
        .totals-card tr.debt-row td {
            color: #b91c1c;
            font-weight: 700;
            background: #fef2f2;
            border-bottom: 0;
        }
        .footer {
            margin-top: 22px;
            padding-top: 12px;
            border-top: 1px dashed #d4d4d8;
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: #71717a;
        }
        .actions {
            margin-top: 18px;
            display: flex;
            justify-content: center;
            gap: 10px;
        }
        .btn-print {
            background: #A31621;
            color: #ffffff;
            border: 0;
            border-radius: 8px;
            padding: 9px 22px;
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { border: 0; box-shadow: none; padding: 0; }
            .no-print { display: none !important; }
            .items-table thead th,
            .totals-card tr.total-main td,
            .totals-card tr.debt-row td,
            .invoice-badge,
            .status-badge {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    @php
        $isCkb = app()->getLocale() === 'ckb';
        $shopPhone = $business['business_phone'] ?? '750 999 9490 / 07767909990';
        $statusValue = $purchase->status instanceof \BackedEnum ? $purchase->status->value : (string) $purchase->status;
        $isReversed = in_array($statusValue, ['reversed', 'cancelled'], true);
    @endphp

    <div class="sheet">
        <div class="header">
            <div class="brand-wrap">
                <img src="{{ asset('images/meron-logo.png') }}" alt="MERON" class="logo" />
                <div>
                    <div class="shop-name">{{ $business['business_name_ckb'] ?? __('erp.app_name') }}</div>
                    <div class="doc-subtitle">{{ __('erp.nav_items.purchase_invoices') }}</div>
                    @if (! empty($shopPhone))
                        <div class="phone-line">{{ $shopPhone }}</div>
                    @endif
                </div>
            </div>
            <div class="invoice-meta">
                <div class="invoice-badge">{{ $purchase->invoice_number }}</div>
                <div style="margin-top: 6px; font-size: 12px;">
                    <span style="color: #71717a;">{{ __('erp.fields.date') }}:</span>
                    <strong dir="ltr">{{ \App\Support\LocaleHelper::formatDate($purchase->purchase_date) }}</strong>
                </div>
                <span class="status-badge {{ $isReversed ? 'status-reversed' : 'status-confirmed' }}">
                    {{ __("erp.document_statuses.{$statusValue}") }}
                </span>
            </div>
        </div>

        <div class="info-grid">
            <div class="info-card">
                <div class="info-row">
                    <span class="info-label">{{ __('erp.fields.seller_name') }}:</span>
                    <span class="info-val">{{ $purchase->seller_name ?: ($purchase->supplier?->name ?? '-') }}</span>
                </div>
                @if ($purchase->seller_phone ?: $purchase->supplier?->phone)
                    <div class="info-row">
                        <span class="info-label">{{ __('erp.fields.seller_phone') }}:</span>
                        <span class="info-val" dir="ltr">{{ $purchase->seller_phone ?: $purchase->supplier?->phone }}</span>
                    </div>
                @endif
                <div class="info-row">
                    <span class="info-label">{{ __('erp.fields.section') }}:</span>
                    <span class="info-val">{{ $purchase->purchase_category?->getLabel() ?? $purchase->purchase_mode?->getLabel() }}</span>
                </div>
            </div>

            <div class="info-card">
                @if ($purchase->meatStockPool)
                    <div class="info-row">
                        <span class="info-label">{{ __('erp.fields.meat_stock_pool') }}:</span>
                        <span class="info-val">{{ $purchase->meatStockPool->localized_name }}</span>
                    </div>
                @endif
                <div class="info-row">
                    <span class="info-label">{{ __('erp.fields.currency') }}:</span>
                    <span class="info-val">{{ $purchase->currency_code }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">{{ __('erp.fields.employee') }}:</span>
                    <span class="info-val">{{ $purchase->creator?->name ?? '-' }}</span>
                </div>
            </div>
        </div>

        @if ($purchase->live_weight_kg || $purchase->animal_count || $purchase->carcass_weight_kg)
            <div class="yield-strip">
                @if ($purchase->animal_count)
                    <span>{{ __('erp.fields.animal_count') }}: {{ $purchase->animal_count }}</span>
                @endif
                @if ($purchase->live_weight_kg)
                    <span>{{ __('erp.fields.live_weight_kg') }}: {{ rtrim(rtrim((string) $purchase->live_weight_kg, '0'), '.') ?: '0' }} {{ $isCkb ? 'کگم' : 'kg' }}</span>
                @endif
                @if ($purchase->carcass_weight_kg)
                    <span>{{ __('erp.fields.carcass_weight_kg') }}: {{ rtrim(rtrim((string) $purchase->carcass_weight_kg, '0'), '.') ?: '0' }} {{ $isCkb ? 'کگم' : 'kg' }}</span>
                @endif
                @if ($purchase->usable_weight_kg)
                    <span>{{ __('erp.fields.usable_weight_kg') }}: {{ rtrim(rtrim((string) $purchase->usable_weight_kg, '0'), '.') ?: '0' }} {{ $isCkb ? 'کگم' : 'kg' }}</span>
                @endif
            </div>
        @endif

        <table class="items-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('erp.fields.product') }}</th>
                    <th class="center">{{ __('erp.fields.total_weight_kg') }}</th>
                    <th class="end">{{ __('erp.fields.cost_per_kg') }}</th>
                    <th class="end">{{ __('erp.fields.total_iqd') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($purchase->items as $idx => $item)
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td style="font-weight: 600;">{{ $item->product_name_snapshot }}</td>
                        <td class="center">{{ rtrim(rtrim((string) $item->quantity, '0'), '.') ?: '0' }}</td>
                        <td class="end">{{ \App\Support\Money::format((int) round((float) $item->unit_cost)) }}</td>
                        <td class="end" style="font-weight: 700;">{{ \App\Support\Money::format($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="summary-wrap">
            <div class="notes-card">
                <div style="font-weight: 700; color: #52525b; margin-bottom: 4px;">{{ __('erp.fields.notes') }}:</div>
                <div>{{ $purchase->notes ?: '—' }}</div>
            </div>

            <div class="totals-card">
                <table>
                    @if ($purchase->currency_code === 'USD' && $purchase->original_total_amount !== null)
                        <tr>
                            <td>{{ $isCkb ? 'کۆی گشتی (USD)' : 'Original USD Total' }}</td>
                            <td class="end" dir="ltr">${{ number_format((float) $purchase->original_total_amount, 2) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __('erp.fields.exchange_rate') }}</td>
                            <td class="end" dir="ltr">{{ number_format((float) $purchase->applied_exchange_rate, 2) }} IQD/$</td>
                        </tr>
                    @endif
                    <tr class="total-main">
                        <td>{{ __('erp.fields.total_iqd') }}</td>
                        <td class="end">{{ \App\Support\Money::format($purchase->total_amount) }}</td>
                    </tr>
                    @if ($purchase->acquisition_expenses_total > 0)
                        <tr>
                            <td>{{ $isCkb ? 'خەرجی زیادە (گواستنەوە/بڕین)' : 'Acquisition Expenses' }}</td>
                            <td class="end">{{ \App\Support\Money::format($purchase->acquisition_expenses_total) }}</td>
                        </tr>
                    @endif
                    <tr class="paid-row">
                        <td>{{ $isCkb ? 'پارەی دراو' : 'Paid Now' }}</td>
                        <td class="end">{{ \App\Support\Money::format($purchase->paid_amount) }}</td>
                    </tr>
                    <tr class="debt-row">
                        <td>{{ __('erp.fields.remaining_debt') }}</td>
                        <td class="end">{{ \App\Support\Money::format($purchase->remaining_amount) }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="footer">
            <span>{{ $business['business_address'] ?? '' }}</span>
            <span dir="ltr">{{ \App\Support\LocaleHelper::formatDateTime(now()) }}</span>
        </div>

        <div class="actions no-print">
            <button type="button" class="btn-print" onclick="window.print()">
                🖨 {{ __('erp.actions.print_receipt') }}
            </button>
        </div>
    </div>
</body>
</html>
