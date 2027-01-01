<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\LocaleHelper::direction() }}">
<head>
    <meta charset="utf-8">
    <title>{{ app()->getLocale() === 'ckb' ? 'لیستی بەرهەم و PLU و بارکۆدەکان' : 'Products PLU & Barcode List' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'IBM Plex Sans Arabic', Tahoma, Arial, sans-serif;
            margin: 0;
            padding: 18px;
            font-size: 11.5px;
            line-height: 1.45;
            color: #18181b;
            background: #f4f4f5;
            font-variant-numeric: tabular-nums;
        }
        .sheet {
            max-width: 297mm;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.05);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding-bottom: 14px;
            border-bottom: 2.5px solid #A31621;
            margin-bottom: 14px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand img {
            height: 52px;
            width: auto;
        }
        .title {
            color: #A31621;
            font-size: 18px;
            font-weight: 700;
        }
        .subtitle {
            color: #52525b;
            font-size: 12px;
            font-weight: 600;
        }
        .meta {
            text-align: end;
            font-size: 11px;
            color: #52525b;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th {
            background: #18181b;
            color: #ffffff;
            padding: 8px 8px;
            font-size: 11px;
            font-weight: 700;
            text-align: start;
            white-space: nowrap;
        }
        td {
            padding: 7px 8px;
            border-bottom: 1px solid #e4e4e7;
            vertical-align: middle;
        }
        tr:nth-child(even) td {
            background: #fafafa;
        }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            direction: ltr;
            display: inline-block;
            font-weight: 600;
        }
        .badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 10.5px;
            font-weight: 700;
            background: #fef2f2;
            color: #A31621;
            border: 1px solid #fecdd3;
        }
        .actions {
            margin-top: 16px;
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        .btn {
            border: none;
            border-radius: 8px;
            padding: 9px 18px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-print {
            background: #A31621;
            color: #fff;
        }
        .btn-close {
            background: #e4e4e7;
            color: #18181b;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: none; box-shadow: none; padding: 0; max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
@php
    $isCkb = app()->getLocale() === 'ckb';
@endphp
<div class="sheet">
    <div class="header">
        <div class="brand">
            <img src="{{ asset('images/meron-logo.png') }}" alt="MERON">
            <div>
                <div class="title">{{ $business['business_name_ckb'] ?? 'گۆشتفرۆشی مێرۆن — MERON' }}</div>
                <div class="subtitle">{{ $isCkb ? 'لیستی تەواوی بەرهەمەکان، بارکۆد و کۆدی PLU تەرازوو' : 'Complete Products, Barcodes & Scale PLU List' }}</div>
            </div>
        </div>
        <div class="meta">
            <div><strong>{{ $isCkb ? 'کۆی بەرهەمەکان' : 'Total Products' }}:</strong> {{ $products->count() }}</div>
            <div><strong>{{ $isCkb ? 'بەروار' : 'Date' }}:</strong> {{ \App\Support\LocaleHelper::formatDateTime(now()) }}</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>{{ $isCkb ? 'ناوی بەرهەم' : 'Product Name' }}</th>
                <th>SKU</th>
                <th>{{ $isCkb ? 'پۆل' : 'Category' }}</th>
                <th>{{ $isCkb ? 'کۆگای گۆشت' : 'Pool' }}</th>
                <th>{{ $isCkb ? 'یەکەی فرۆشتن' : 'Selling Unit' }}</th>
                <th>{{ $isCkb ? 'نرخی تاک' : 'Retail' }}</th>
                <th>{{ $isCkb ? 'نرخی جوملە' : 'Wholesale' }}</th>
                <th>{{ $isCkb ? 'بارکۆدی سەرەکی' : 'Primary Barcode' }}</th>
                <th>{{ $isCkb ? 'PLU تەرازوو' : 'Scale PLU' }}</th>
                <th>{{ $isCkb ? 'کۆدی تەرازوو' : 'LFCode' }}</th>
                <th>{{ $isCkb ? 'هەموو بارکۆدەکان' : 'All Barcodes' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($products as $index => $product)
                @php
                    $scaleRow = $product->barcodes->firstWhere('is_scale_code', true);
                    $plu = $scaleRow?->scale_plu_code;
                    if (! $plu && $product->primary_barcode && ctype_digit($product->primary_barcode) && strlen($product->primary_barcode) >= 6 && str_starts_with($product->primary_barcode, '20')) {
                        $plu = substr($product->primary_barcode, 2, 5);
                    }
                    $lfCode = $plu ? (string) ((int) ltrim($plu, '0')) : '-';
                    $conv = ($product->default_selling_unit_id && $product->default_selling_unit_id !== $product->base_unit_id)
                        ? $product->unitConversions->firstWhere('from_unit_id', $product->default_selling_unit_id)?->to_base_factor
                        : null;
                    $unitSymbol = $product->defaultSellingUnit?->symbol_ckb ?? $product->baseUnit?->symbol_ckb ?? 'کگم';
                    $allBarcodes = $product->barcodes->pluck('barcode')->unique()->implode(', ');
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $product->name_ckb }}</strong>
                        @if ($product->name_en && $product->name_en !== $product->name_ckb)
                            <div style="font-size: 10px; color: #71717a;">{{ $product->name_en }}</div>
                        @endif
                    </td>
                    <td><span class="mono">{{ $product->sku }}</span></td>
                    <td>{{ $product->category?->name_ckb ?? '-' }}</td>
                    <td>{{ $product->meatStockPool?->name_ckb ?? '-' }}</td>
                    <td>
                        {{ $unitSymbol }}
                        @if ($conv)
                            <span style="font-size: 10px; color: #b45309;">({{ rtrim(rtrim((string) $conv, '0'), '.') }} کگم)</span>
                        @endif
                    </td>
                    <td>{{ \App\Support\Money::format($product->retail_price) }}</td>
                    <td>{{ \App\Support\Money::format($product->wholesale_price) }}</td>
                    <td><span class="mono">{{ $product->primary_barcode ?? '-' }}</span></td>
                    <td><span class="badge mono">{{ $plu ?? '-' }}</span></td>
                    <td><span class="mono">{{ $lfCode }}</span></td>
                    <td><span class="mono" style="font-size: 10.5px;">{{ $allBarcodes ?: ($product->primary_barcode ?? '-') }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="actions no-print">
        <button type="button" onclick="window.print()" class="btn btn-print">🖨 {{ $isCkb ? 'چاپکردن / PDF' : 'Print / PDF' }}</button>
        <button type="button" onclick="window.close()" class="btn btn-close">{{ $isCkb ? 'داخستن' : 'Close' }}</button>
    </div>
</div>
</body>
</html>
