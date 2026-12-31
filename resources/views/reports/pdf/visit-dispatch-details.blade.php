<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Detailed Dispatch Log</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            line-height: 1.45;
        }

        .page {
            padding: 18px 20px 24px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .header-brand {
            background-color: #5c1630;
            color: #ffffff;
            padding: 16px 18px;
            border-radius: 8px;
        }

        .header-title {
            font-size: 18px;
            font-weight: 700;
            margin: 0 0 4px;
            letter-spacing: -0.02em;
        }

        .header-subtitle {
            font-size: 11px;
            color: #cbd5e1;
            margin: 0;
        }

        .header-meta {
            text-align: right;
            font-size: 10px;
            color: #64748b;
            vertical-align: top;
            padding-left: 12px;
        }

        .header-meta strong {
            color: #0f172a;
            display: block;
            margin-bottom: 2px;
        }

        .section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin: 0 0 8px;
        }

        .filter-table,
        .kpi-table,
        .data-table {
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

        .filter-value {
            color: #0f172a;
            font-weight: 600;
        }

        .kpi-table td {
            width: 25%;
            padding: 12px 10px;
            border: 1px solid #e2e8f0;
            background-color: #ffffff;
            vertical-align: top;
        }

        .kpi-label {
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin-bottom: 4px;
        }

        .kpi-value {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .data-table {
            table-layout: fixed;
        }

        .data-table th {
            background-color: #5c1630;
            color: #ffffff;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 9px 7px;
            border: 1px solid #0f172a;
            text-align: left;
        }

        .data-table th.text-right {
            text-align: right;
        }

        .data-table td {
            padding: 8px 7px;
            border: 1px solid #e2e8f0;
            font-size: 9px;
            vertical-align: top;
            word-wrap: break-word;
        }

        .data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }

        .muted {
            color: #64748b;
            font-size: 8px;
        }

        .quantity {
            font-weight: 700;
            color: #0f172a;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .footer-table td {
            padding: 10px 12px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 11px;
        }

        .footer-total {
            font-size: 12px;
            font-weight: 700;
            color: #0f172a;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .mb-0 {
            margin-bottom: 0;
        }
    </style>
</head>

<body>

<div class="page">

    {{-- Header --}}
    <table class="header-table">
        <tr>
            <td class="header-brand">
                <p class="header-title">Dispatch Report</p>
                <p class="header-subtitle">Detailed Dispatch Log</p>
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

    <p class="section-title">Dispatch Summary</p>
    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Total Dispatches</div>
                <p class="kpi-value mb-0">{{ number_format($totalDispatches ?? $totalCount) }}</p>
            </td>
            <td>
                <div class="kpi-label">Dispatched Quantity</div>
                <p class="kpi-value mb-0">{{ number_format($totalQuantity ?? 0) }} pcs</p>
            </td>
            <td>
                <div class="kpi-label">Customers</div>
                <p class="kpi-value mb-0">{{ number_format($totalCustomers ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Catalogs</div>
                <p class="kpi-value mb-0">{{ number_format($totalCatalogs ?? 0) }}</p>
            </td>
        </tr>
        <tr>
            <td>
                <div class="kpi-label">Customer Returns</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['customer_returned_quantity']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Godown Returns</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['godown_returned_quantity']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Damaged</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['damaged_quantity']['value'] ?? 0) }}</p>
            </td>
            <td>
                <div class="kpi-label">Lost</div>
                <p class="kpi-value mb-0">{{ number_format($kpis['lost_quantity']['value'] ?? 0) }}</p>
            </td>
        </tr>
    </table>

    <p class="section-title">Detailed Dispatch Log</p>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 11%;">Code</th>
                <th style="width: 10%;">Date</th>
                <th style="width: 15%;">Catalog</th>
                <th style="width: 18%;">Shop Name</th>
                <th style="width: 14%;">Salesman</th>
                <th style="width: 11%;">Branch</th>
                <th style="width: 8%;" class="text-right">Qty</th>
                <th style="width: 13%;">Notes</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($items as $dispatch)
            <tr>
                <td>
                    <strong>{{ !empty($dispatch['code']) ? $dispatch['code'] : ('D' . str_pad((string)($dispatch['id'] ?? 0), 5, '0', STR_PAD_LEFT)) }}</strong>
                </td>
                <td>{{ $dispatch['dispatched_at'] ?? '—' }}</td>
                <td>
                    <strong>{{ $dispatch['catalog'] ?? '—' }}</strong>
                    @if (!empty($dispatch['catalog_code']) || !empty($dispatch['batch_number']))
                        <br>
                        <span class="muted">{{ $dispatch['catalog_code'] ?? $dispatch['batch_number'] }}</span>
                    @endif
                </td>
                <td>
                    <strong>{{ $dispatch['shop_name'] ?? $dispatch['customer'] ?? '—' }}</strong>
                    @if (!empty($dispatch['customer_code']))
                        <br>
                        <span class="muted">{{ $dispatch['customer_code'] }}</span>
                    @endif
                </td>
                <td>{{ $dispatch['salesman'] ?? '—' }}</td>
                <td>{{ $dispatch['branch'] ?? '—' }}</td>
                <td class="text-right">
                    <span class="quantity">{{ number_format($dispatch['quantity'] ?? 0) }}</span>
                </td>
                <td>
                    @if (!empty($dispatch['notes']))
                        {{ $dispatch['notes'] }}
                    @else
                        <span class="muted">—</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center muted" style="padding: 18px;">
                    No dispatch records found for the selected filters.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>


    {{-- Footer --}}
    <table class="footer-table">

        <tr>

            <td>
                <strong>
                    Date Range:
                </strong>

                {{ $dateFrom }} to {{ $dateTo }}
            </td>

            <td
                class="text-right footer-total"
                style="width: 32%;">

                Total Dispatches:
                {{ number_format($totalCount) }}

            </td>

        </tr>

    </table>

</div>

</body>
</html>
