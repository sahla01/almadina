<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Visit History - {{ $salesman->user->name }}</title>
    <style>
        body {
            color: #18181b;
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
        }

        h1 {
            color: #27272a;
            font-size: 18px;
            margin: 0 0 5px;
        }

        .meta {
            color: #52525b;
            line-height: 1.6;
            margin-bottom: 16px;
        }

        .summary {
            background: #f4f4f5;
            margin-bottom: 12px;
            padding: 8px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th,
        td {
            border: 1px solid #d4d4d8;
            padding: 7px;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #27272a;
            color: #fff;
            font-size: 9px;
        }

        tr:nth-child(even) td {
            background: #fafafa;
        }
    </style>
</head>

<body>
    <h1>Visit History</h1>
    <div class="meta">
        <strong>{{ $salesman->user->name }}</strong>
        &middot; {{ $salesman->employee_code }}
        @if ($salesman->branch)
            &middot; {{ $salesman->branch->name }}
        @endif
        <br>
        Generated {{ $generatedAt->format('d M Y, h:i A') }}
    </div>

    <div class="summary">
        <strong>{{ $visits->count() }}</strong> visits
        @if ($search !== '')
            &middot; Search: {{ $search }}
        @endif
        @if ($startDate)
            &middot; From: {{ \Illuminate\Support\Carbon::parse($startDate)->format('d M Y') }}
        @endif
        @if ($endDate)
            &middot; To: {{ \Illuminate\Support\Carbon::parse($endDate)->format('d M Y') }}
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Visit Code</th>
                <th>Customer</th>
                <th>Customer Code</th>
                <th>Date</th>
                <th>Type</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($visits as $visit)
                <tr>
                    <td>{{ $visit->code }}</td>
                    <td>{{ $visit->customer?->name ?? $visit->customer?->shop_name ?? '—' }}</td>
                    <td>{{ $visit->customer?->code ?? '—' }}</td>
                    <td>{{ $visit->visit_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ str($visit->visit_type)->replace('_', ' ')->title() ?: '—' }}</td>
                    <td>{{ $visit->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">No visits match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>

</html>
