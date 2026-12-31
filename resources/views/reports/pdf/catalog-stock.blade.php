<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Catalog Stock Report</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            line-height: 1.45;
        }
        .page { padding: 18px 20px 24px; }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .header-brand {
            background-color: #5c1630;
            color: #ffffff;
            padding: 16px 18px;
            border-radius: 8px;
        }
        .header-title { font-size: 18px; font-weight: 700; margin: 0 0 4px; }
        .header-subtitle { font-size: 11px; color: #cbd5e1; margin: 0; }
        .header-meta { text-align: right; font-size: 10px; color: #64748b; vertical-align: top; padding-left: 12px; }
        .header-meta strong { color: #0f172a; display: block; margin-bottom: 2px; }
        .section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin: 0 0 8px;
        }
        .filter-table, .kpi-table, .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .filter-table td {
            padding: 7px 10px;
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
            font-size: 10px;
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
            width: 12.5%;
            padding: 10px 8px;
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
            margin-bottom: 4px;
        }
        .kpi-value { font-size: 13px; font-weight: 700; color: #0f172a; margin: 0; }
        .data-table th {
            background-color: #5c1630;
            color: #ffffff;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 9px 8px;
            border: 1px solid #0f172a;
            text-align: left;
        }
        .data-table td {
            padding: 8px;
            border: 1px solid #e2e8f0;
            font-size: 10px;
            vertical-align: top;
        }
        .data-table tbody tr:nth-child(even) td { background-color: #f8fafc; }
        .muted { color: #64748b; font-size: 8px; }
        .status-pill {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 100px;
            font-size: 8px;
            font-weight: 700;
        }
        .footer-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .footer-table td {
            padding: 10px 12px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 11px;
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
                <p class="header-title">Catalog Stock Report</p>
                <p class="header-subtitle">Current inventory position, health, and aging by stock line</p>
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

    <p class="section-title">Stock Position</p>
    <table class="kpi-table">
        <tr>
            {{-- <td>
                <div class="kpi-label">On Hand</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['on_hand']['value'] ?? 0) }}</p>
            </td> --}}
            <td>
                <div class="kpi-label">Current Stock</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['current_stock']['value'] ?? $kpis['available_stock']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Allocated</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['allocated_stock']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Utilization</div>
                <p class="kpi-value mb-0">{{ $kpis['utilization_pct']['value'] ?? 0 }}%</p>
            </td>
            <td>
                <div class="kpi-label">Catalogs</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['catalogs_tracked']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Returned</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['returned']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Damage / Loss</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['damaged']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Out of Stock</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['out_of_stock']['value'] ?? 0) }}</p>
            </td>
            {{-- <td>
                <div class="kpi-label">Low / Critical</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['low_stock_lines']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Aging 90+</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['aging_stock']['value'] ?? 0) }}</p>
            </td> --}}
        </tr>
    </table>

    <p class="section-title">Stock Lines</p>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 20%;">Catalog</th>
                <th style="width: 12%;">Category</th>
                <th style="width: 14%;">Branch</th>
                <th style="width: 12%;">Batch</th>
                <th style="width: 8%;">Current Stock</th>
                <th style="width: 8%;">Allocated</th>
                {{-- <th style="width: 8%;">On Hand</th>
                <th style="width: 8%;">Age</th>
                <th style="width: 10%;">Health</th> --}}
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                @php
                    $health = $item['health'] ?? 'healthy';
                    $pill = match ($health) {
                        'out', 'critical' => ['#ffe4e6', '#9f1239'],
                        'low' => ['#fef3c7', '#92400e'],
                        'fully_allocated' => ['#ede9fe', '#5b21b6'],
                        default => ['#d1fae5', '#065f46'],
                    };
                @endphp
                <tr>
                    <td>
                        <strong>{{ $item['catalog'] ?? '—' }}</strong><br>
                        <span class="muted">{{ $item['catalog_code'] ?? '—' }}</span>
                    </td>
                    <td>{{ $item['category'] ?? '—' }}</td>
                    <td>{{ $item['branch'] ?? '—' }}</td>
                    <td>{{ $item['batch_number'] ?? '—' }}</td>
                    <td>{{ $item['current_stock'] ?? $item['available_stock'] ?? 0 }}</td>
                    <td>{{ $item['allocated_stock'] ?? 0 }}</td>
                    {{-- <td>{{ $item['on_hand'] ?? 0 }}</td>
                    <td>{{ $item['age_days'] === null ? '—' : $item['age_days'].'d' }}</td>
                    <td>
                        <span class="status-pill" style="background-color: {{ $pill[0] }}; color: {{ $pill[1] }};">
                            {{ $item['health_label'] ?? 'Healthy' }}
                        </span>
                    </td> --}}
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center muted" style="padding: 18px;">No stock lines found for the selected filters.</td>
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
                Total Records: {{ number_format($totalCount) }}
            </td>
        </tr>
    </table>
</div>
</body>
</html>
