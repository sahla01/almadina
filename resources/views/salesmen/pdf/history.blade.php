<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Visit History - {{ $salesman->user->name }}</title>

    <style>
        @page {
            margin: 18px;
        }

        body {
            background: #f5f6f8;
            color: #292929;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
        }

        .wrapper {
            padding: 8px;
        }

        .header {
            background: #252525;
            border-radius: 12px;
            color: #fff;
            margin-bottom: 12px;
            padding: 18px;
        }

        /* Header title and total visits */
        .header-top {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .header-top td {
            padding: 0;
            vertical-align: middle;
        }

        .heading {
            color: #e5b84b;
            font-size: 19px;
            font-weight: bold;
            margin: 0;
        }

        .total-visits {
            background: #e5b84b;
            border-radius: 5px;
            color: #252525;
            display: inline-block;
            font-size: 16px;
            font-weight: bold;
            margin-top: 0;
            padding: 9px 13px;
            text-align: center;
            white-space: nowrap;
        }

        /* Salesman details */
        .salesman-name {
            color: #ffffff;
            font-size: 15px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .header-info {
            color: #ffffff;
            font-size: 12px;
            font-weight: bold;
            margin-top: 7px;
        }

        /* Visit history list */
        .history-list {
            border-collapse: separate;
            border-spacing: 0 7px;
            width: 100%;
        }

        .history-list td {
            background: #fff;
            padding: 11px 8px;
            vertical-align: middle;
        }

        .history-list tr {
            page-break-inside: avoid;
        }

        .visit-number {
            border-radius: 6px 0 0 6px;
            color: #999;
            font-size: 7px;
            text-align: center;
            width: 28px;
        }

        .timeline-dot {
            color: #bd8b18;
            font-size: 12px;
            text-align: center;
            width: 18px;
        }

        .visit-time {
            color: #777;
            font-size: 8px;
            font-weight: bold;
            width: 68px;
        }

        .visit-details {
            border-radius: 0 6px 6px 0;
        }

        .customer-name {
            font-size: 9px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .visit-date {
            color: #999;
            font-size: 7px;
            margin-top: 5px;
        }

        /* Footer */
        .footer {
            color: #999;
            font-size: 7px;
            padding-top: 10px;
            text-align: center;
        }
    </style>
</head>

<body>

    <div class="wrapper">

        <div class="header">

            <!-- Header Title and Total Visits -->
            <table class="header-top">
                <tr>
                    <td align="left">
                        <div class="heading">
                            VISIT HISTORY
                        </div>
                    </td>

                    <td align="right">
                        <div class="total-visits">
                            TOTAL VISITS: {{ $history->count() }}
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Salesman Details -->
            <div class="salesman-name">
                {{ $salesman->user->name }}
            </div>

            <div class="header-info">
                Employee Code: {{ $salesman->employee_code }}
            </div>

            <div class="header-info">
                Date:
                {{ $startDate ? \Carbon\Carbon::parse($startDate)->format('d M Y') : 'Any' }}

                @if ($endDate && $endDate !== $startDate)
                    to {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}
                @endif
            </div>

        </div>

        <!-- Visit History -->
        <table class="history-list">
            <tbody>

                @foreach ($history as $index => $activity)
                    <tr>

                        <td class="visit-number">
                            {{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}
                        </td>

                        <td class="timeline-dot">
                            &bull;
                        </td>

                        <td class="visit-time">
                            {{ $activity['firstDate']?->format('h:i A') ?? '—' }}
                        </td>

                        <td class="visit-details">

                            <div class="customer-name">
                                {{ $activity['shopName'] }}
                            </div>

                            <div class="visit-date">
                                {{ $activity['firstDate']?->format('d-m-Y') ?? '—' }}
                            </div>

                        </td>

                    </tr>
                @endforeach

            </tbody>
        </table>

        <!-- Footer -->
        <div class="footer">
            Generated Visit History · {{ $generatedAt->format('d M Y, h:i A') }}
        </div>

    </div>

</body>

</html>
