<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Incoming Containers Report</title>

    <style>
        @page {
            margin: 20px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
            color: #1f2937;
        }

        h2 {
            margin: 0 0 5px;
            text-align: center;
            color: #172554;
            font-size: 16px;
        }

        .report-date {
            margin-bottom: 12px;
            text-align: right;
            color: #64748b;
            font-size: 8px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
        }

        th,
        td {
            border: 1px solid #cbd5e1;
            padding: 4px;
            text-align: left;
            vertical-align: top;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }

        th {
            background-color: #1e3a5f;
            color: #fff;
            font-weight: bold;
        }

        tbody tr:nth-child(even) {
            background-color: #f1f5f9;
        }

        .center {
            text-align: center;
        }

        .note {
            white-space: pre-wrap;
        }
    </style>
</head>

<body>
    <h2>Incoming Containers Report</h2>

    {{-- <div class="report-date">
        Generated on: {{ now()->format('d-m-Y h:i A') }}
    </div> --}}

    <table>
        <colgroup>
            <col style="width: 3%">
            <col style="width: 10%">
            <col style="width: 6%">
            <col style="width: 12%">
            <col style="width: 12%">
            <col style="width: 6%">
            <col style="width: 11%">
            <col style="width: 8%">
            <col style="width: 6%">
            <col style="width: 5%">
            <col style="width: 7%">
            <col style="width: 14%">
        </colgroup>
        <thead>
            <tr>
                <th>#</th>
                <th>Container No.</th>
                <th>Branch</th>
                <th>Loading Date</th>
                <th>ETC Date</th>
                <th>Status</th>
                <th>Catalog</th>
                <th>Colour Codes</th>
                <th>Meter</th>
                <th>Rolls</th>
                <th>Total Rolls</th>
                <th>Note</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($containers as $container)
                @php
                    $items = $container->items ?? collect();
                    $detailRows = [];

                    foreach ($items as $item) {
                        $details = $item->colour_details ?? [];

                        if (is_string($details)) {
                            $details = json_decode($details, true) ?? [];
                        }

                        if (! is_array($details)) {
                            $details = [];
                        }

                        if ($details === []) {
                            $codes = $item->colour_codes ?? [];

                            if (is_string($codes)) {
                                $decodedCodes = json_decode($codes, true);
                                $codes = is_array($decodedCodes)
                                    ? $decodedCodes
                                    : (trim($codes) !== '' ? explode(',', $codes) : []);
                            }

                            if (! is_array($codes)) {
                                $codes = [];
                            }

                            $details = array_map(
                                fn ($code) => [
                                    'colour_code' => trim((string) $code),
                                    'meter' => '-',
                                    'rolls' => $item->rolls ?? 0,
                                ],
                                $codes,
                            );
                        }

                        if ($details === []) {
                            $details = [[
                                'colour_code' => '-',
                                'meter' => '-',
                                'rolls' => $item->rolls ?? 0,
                            ]];
                        }

                        foreach ($details as $detail) {
                            $detail = is_array($detail) ? $detail : ['colour_code' => $detail];
                            $detailRows[] = [
                                'catalog_name' => $item->catalog?->name ?? $item->catalog_id ?? '-',
                                'colour_code' => $detail['colour_code'] ?? '-',
                                'meter' => $detail['meter'] ?? '-',
                                'rolls' => $detail['rolls'] ?? $item->rolls ?? 0,
                            ];
                        }
                    }

                    $totalRolls = (int) $items->sum(fn ($item) => (int) ($item->rolls ?? 0));
                    $rowCount = count($detailRows);
                @endphp

                @if ($detailRows === [])
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td>{{ $container->container_no }}</td>
                        <td>{{ $container->branchDetails?->name ?? '-' }}</td>
                        <td>{{ $container->loading_date?->format('d-m-Y') ?? '-' }}</td>
                        <td>{{ $container->ETC_date?->format('d-m-Y') ?? '-' }}</td>
                        <td>{{ ucfirst(str_replace('_', ' ', $container->status ?? '')) }}</td>
                        <td colspan="4">No catalog items</td>
                        <td>{{ $totalRolls }}</td>
                        <td class="note">{{ $container->note ?? '-' }}</td>
                    </tr>
                @else
                    @foreach ($detailRows as $detailRow)
                        <tr>
                            @if ($loop->first)
                                <td rowspan="{{ $rowCount }}" class="center">{{ $loop->parent->iteration }}</td>
                                <td rowspan="{{ $rowCount }}">{{ $container->container_no }}</td>
                                <td rowspan="{{ $rowCount }}">{{ $container->branchDetails?->name ?? '-' }}</td>
                                <td rowspan="{{ $rowCount }}">{{ $container->loading_date?->format('d-m-Y') ?? '-' }}</td>
                                <td rowspan="{{ $rowCount }}">{{ $container->ETC_date?->format('d-m-Y') ?? '-' }}</td>
                                <td rowspan="{{ $rowCount }}">{{ ucfirst(str_replace('_', ' ', $container->status ?? '')) }}</td>
                            @endif
                            <td>{{ $detailRow['catalog_name'] }}</td>
                            <td>{{ $detailRow['colour_code'] }}</td>
                            <td>{{ $detailRow['meter'] }}</td>
                            <td>{{ $detailRow['rolls'] }}</td>
                            @if ($loop->first)
                                <td rowspan="{{ $rowCount }}">{{ $totalRolls }}</td>
                                <td rowspan="{{ $rowCount }}" class="note">{{ $container->note ?? '-' }}</td>
                            @endif
                        </tr>
                    @endforeach
                @endif
            @empty
                <tr>
                    <td colspan="12" class="center">
                        No containers found for the selected filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>

</html>
