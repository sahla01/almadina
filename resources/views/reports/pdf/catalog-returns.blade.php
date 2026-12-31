<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $reportTitle }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        .page { padding: 16px 18px 20px; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .header-brand {
            background-color: #5c1630;
            color: #ffffff;
            padding: 14px 16px;
            border-radius: 8px;
        }
        .header-title { font-size: 17px; font-weight: 700; margin: 0 0 4px; }
        .header-subtitle { font-size: 10px; color: #cbd5e1; margin: 0; }
        .header-meta { text-align: right; font-size: 9px; color: #64748b; vertical-align: top; padding-left: 12px; }
        .header-meta strong { color: #0f172a; display: block; margin-bottom: 2px; }
        .section-title {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin: 0 0 6px;
        }
        .filter-table, .kpi-table, .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .filter-table td {
            padding: 6px 8px;
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
            font-size: 9px;
        }
        .filter-label {
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            width: 14%;
        }
        .filter-value { color: #0f172a; font-weight: 600; }
        .kpi-table td {
            width: 25%;
            padding: 9px 8px;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            vertical-align: top;
        }
        .kpi-label {
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            margin-bottom: 3px;
        }
        .kpi-value { font-size: 13px; font-weight: 700; color: #0f172a; margin: 0; }
        .data-table th {
            background-color: #5c1630;
            color: #ffffff;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 7px 6px;
            border: 1px solid #0f172a;
            text-align: left;
        }
        .data-table td {
            padding: 6px;
            border: 1px solid #e2e8f0;
            font-size: 9px;
            vertical-align: top;
        }
        .data-table tbody tr:nth-child(even) td { background-color: #f8fafc; }
        .muted { color: #64748b; font-size: 8px; }
        .pill {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 9999px;
            font-size: 7.5px;
            font-weight: 700;
        }
        .pill-return { background-color: #e0f2fe; color: #0369a1; }
        .pill-godown { background-color: #fef3c7; color: #92400e; }
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .footer-table td {
            padding: 8px 10px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 10px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .mb-0 { margin-bottom: 0; }
    </style>
</head>
<body>
<div class="page">
    <table class="header-table">
        <tr>
            <td class="header-brand">
                <p class="header-title">{{ $reportTitle }}</p>
                <p class="header-subtitle">{{ $reportSubtitle }}</p>
            </td>
            <td class="header-meta">
                <strong>{{ $appName }}</strong>
                Generated: {{ $generatedAt }}<br>
                Records: {{ number_format($totalCount) }}
            </td>
        </tr>
    </table>

    <p class="section-title">Report Filters</p>
    <table class="filter-table">
        <tr>
            @foreach ($filterSummary as $index => $filter)
                @if ($index > 0 && $index % 2 === 0)
                    </tr><tr>
                @endif
                <td class="filter-label">{{ $filter['label'] }}</td>
                <td class="filter-value">{{ $filter['value'] }}</td>
            @endforeach
            @if (count($filterSummary) % 2 !== 0)
                <td class="filter-label"></td>
                <td class="filter-value"></td>
            @endif
        </tr>
    </table>

    <p class="section-title">Summary</p>
    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Total Records</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['total_records']) }}</p>
            </td>
            <td>
                <div class="kpi-label">Quantity Returned</div>
                <p class="kpi-value mb-0" style="color: #047857;">{{ number_format($kpis['total_quantity']) }}</p>
            </td>
            <td>
                <div class="kpi-label">Catalogs</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['unique_catalogs']) }}</p>
            </td>
            <td>
                <div class="kpi-label">Salesmen</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['unique_salesmen']) }}</p>
            </td>
        </tr>
    </table>

    <p class="section-title">Return Records</p>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 11%;">Date</th>
                <th style="width: 11%;">Code</th>
                <th style="width: 18%;">{{ $isGodown ? 'Destination' : 'Customer' }}</th>
                <th style="width: 14%;">Salesman</th>
                <th style="width: 18%;">Catalog</th>
                <th style="width: 11%;">Return Flow</th>
                <th style="width: 6%; text-align: right;">Qty</th>
                <th style="width: 11%;">Notes</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $return)
                @php
                    $target = $isGodown
                        ? 'Godown'
                        : ($return->customer?->shop_name ?: ($return->customer?->name ?: '—'));
                    $flowLabel = $isGodown ? 'Salesman -> Godown' : 'Customer -> Salesman';
                @endphp
                <tr>
                    <td>{{ $return->returned_at ? $return->returned_at->timezone($timezone)->format('d M Y, h:i A') : '—' }}</td>
                    <td><strong>{{ $return->code }}</strong></td>
                    <td>{{ $target }}</td>
                    <td>{{ $return->salesman?->user?->name ?? '—' }}</td>
                    <td>
                        <strong>{{ $return->catalog?->name ?? '—' }}</strong>
                        @if ($return->catalog?->code)
                            <br><span class="muted">{{ $return->catalog->code }}</span>
                        @endif
                    </td>
                    <td>
                        <span class="pill {{ $isGodown ? 'pill-godown' : 'pill-return' }}">
                            {!! $flowLabel !!}
                        </span>
                    </td>
                    <td class="text-right"><strong>{{ number_format($return->quantity) }}</strong></td>
                    <td>{{ $return->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center muted" style="padding: 16px;">No catalog return records found for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="footer-table">
        <tr>
            <td>
                <strong>Date Range:</strong> {{ $dateFrom }} to {{ $dateTo }}
            </td>
            <td class="text-right" style="width: 32%;">
                Total Records: {{ number_format($totalCount) }} &nbsp;|&nbsp; Total Quantity: {{ number_format($kpis['total_quantity']) }}
            </td>
        </tr>
    </table>
</div>
</body>
</html>
