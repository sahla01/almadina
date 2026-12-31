@extends('layouts.admin')

@section('title', 'Daily Stock-Out Update')
@section('subtitle', 'Track daily colour availability')

@section('content')
    @php
        $isNumericCatalog = ($selectedCatalog?->colour_code_type ?? 'numeric') !== 'alphanumeric';
        $normalizeColourCode = fn($code) => $isNumericCatalog ? (int) $code : strtoupper(trim((string) $code));
        $todayCodes = array_map($normalizeColourCode, $outCodes ?? []);
        $previousCodes = array_map($normalizeColourCode, $previousCodes ?? []);
        $paletteCodes = array_values(array_intersect($todayUpdate ? $todayCodes : $previousCodes, $allCodes));
        $oldOutOfStockCodes = old('out_of_stock_codes');

        if (is_string($oldOutOfStockCodes)) {
            $oldCodes = array_map($normalizeColourCode, preg_split('/[-,]+/', trim($oldOutOfStockCodes)) ?: []);
            $paletteCodes = array_values(array_filter($oldCodes, fn($code) => in_array($code, $allCodes, true)));
        }

        $catalogId = $selectedCatalog?->id;
        $selectedBranchId = $selectedBranchId ?? request('branch_id');
    @endphp

    <style>
        .stock-page {
            color: #2a1520;
            font-size: 12px;
            max-width: 1600px;
            margin: 0 auto;
        }

        .stock-page * {
            box-sizing: border-box
        }

        .stock-page .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px
        }

        .stock-page .date-label {
            color: #7a6a70;
            font-size: 11px;
            margin-bottom: 3px;
            font-weight: 500
        }

        .stock-page .page-title {
            font-size: 21px;
            font-weight: 750;
            margin: 0;
            color: #2a1520
        }

        .stock-page .btn {
            border-radius: 9px;
            padding: 4px 15px;
            font-size: 11px;
            font-weight: 650;
            cursor: pointer;
            border: 1px solid #eadfe4;
            background: white;
            color: #2a1520;
            transition: .15s
        }

        .stock-page .btn:hover {
            border-color: #c9a227;
            color: #5c1630;
            background: #fdfbf7
        }

        .stock-page .btn-primary {
            background: #5c1630;
            border-color: #5c1630;
            color: white
        }

        .stock-page .btn-primary:hover {
            background: #451124;
            border-color: #451124;
            color: white
        }

        .stock-page .workspace {
            display: grid;
            grid-template-columns: 210px minmax(0, 1fr);
            gap: 15px;
            align-items: start
        }

        .stock-page .panel {
            background: white;
            border: 1px solid #eadfe4;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(42, 21, 32, .04)
        }

        .stock-page .catalog-search {
            padding: 10px;
            border-bottom: 1px solid #f2edf0
        }

        .stock-page input,
        .stock-page textarea,
        .stock-page select {
            font: inherit;
            color: #2a1520
        }

        .stock-page .search-input,
        .stock-page .quick-input {
            width: 100%;
            border: 1px solid #eadfe4;
            border-radius: 9px;
            padding: 6px 10px;
            outline: none;
            background: white;
            transition: .15s
        }

        .stock-page .search-input:focus,
        .stock-page .quick-input:focus {
            border-color: #c9a227;
            box-shadow: 0 0 0 2px rgba(201, 162, 39, .18)
        }

        .stock-page .catalog-row {
            text-decoration: none;
            box-sizing: border-box;
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
            text-align: left;
            padding: 12px;
            min-height: 36px;
            border: 0;
            border-bottom: 1px solid #f2edf0;
            background: white;
            cursor: pointer;
            color: #2a1520;
            transition: .12s
        }

        .stock-page .catalog-row:hover {
            text-decoration: none;
            background: #faf7f8
        }

        .stock-page .catalog-row.active {
            background: #fbf7f8;
            border-left: 3px solid #5c1630;
            padding-left: 9px;
            color: #5c1630;
            font-weight: 700
        }

        .stock-page .catalog-name {
            font-weight: 750;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
            min-width: 0
        }

        .stock-page .catalog-count {
            color: #7a6a70;
            font-size: 10px;
            white-space: nowrap
        }

        .stock-page .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #d4d4d8;
            flex-shrink: 0
        }

        .stock-page .status-dot.updated {
            background: #16a34a
        }

        .stock-page .catalog-foot {
            padding: 10px 12px;
            color: #7a6a70;
            font-size: 10px;
            border-top: 1px solid #f2edf0
        }

        .stock-page .main-column {
            min-width: 0;
            display: grid;
            gap: 12px
        }

        .stock-page .entry-panel {
            padding: 16px
        }

        .stock-page .catalog-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 13px
        }

        .stock-page .catalog-heading h2 {
            font-size: 15px;
            font-weight: 750;
            margin: 0;
            color: #2a1520
        }

        .stock-page .catalog-heading h2 span {
            color: #5c1630
        }

        .stock-page .meta {
            color: #7a6a70;
            font-size: 10px
        }

        .stock-page .field-label {
            display: block;
            font-size: 10px;
            font-weight: 750;
            margin-bottom: 6px;
            color: #2a1520;
            text-transform: uppercase;
            letter-spacing: .3px
        }

        .stock-page .quick-row {
            display: flex;
            gap: 6px
        }

        .stock-page .quick-input {
            min-width: 0;
            flex: 1;
            padding: 10px;
            font-weight: 600
        }

        .stock-page .help-text {
            font-size: 10px;
            color: #7a6a70;
            margin-top: 6px
        }

        .stock-page .code-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(58px, 1fr));
            gap: 6px;
            margin-top: 12px
        }

        /* .stock-page .code-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(75px, 1fr));
                gap: 8px;
                margin-top: 12px;
            } */

        .stock-page .code-label {
            display: block;
            cursor: pointer;
            min-width: 0
        }

        .stock-page .code-checkbox {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px
        }

        .stock-page .code-tile {
            min-height: 45px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            border: 1px solid #eadfe4;
            border-radius: 10px;
            background: white;
            color: #2a1520;
            transition: .12s
        }

        /* .stock-page .code-tile {
                min-height: 45px;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 2px;
                border: 1px solid #eadfe4;
                border-radius: 12px;
                background: white;
                color: #2a1520;
                transition: .12s;
                padding: 8px 5px;
            } */

        .stock-page .code-number {
            font-size: 12px;
            font-weight: 800
        }

        .stock-page .code-state {
            font-size: 8px;
            font-weight: 800;
            color: #7a6a70
        }

        /* .stock-page .code-number {
                        font-size: 16px;
                        font-weight: 800;
                    }

                    .stock-page .code-state {
                        font-size: 10px;
                        font-weight: 800;
                        color: #7a6a70;
                    } */

        .stock-page .code-checkbox:checked+.code-tile {
            background: #5c1630;
            border-color: #5c1630;
            color: white
        }

        .stock-page .code-checkbox:checked+.code-tile .code-state {
            color: #f0d78c
        }

        .stock-page .code-checkbox:focus-visible+.code-tile {
            outline: 2px solid #c9a227;
            outline-offset: 2px
        }

        .stock-page .code-label:hover .code-tile {
            border-color: #5c1630
        }

        .stock-page .summary-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 12px
        }

        .stock-page .summary-box {
            border-radius: 10px;
            padding: 11px;
            min-width: 0
        }

        .stock-page .summary-box h3 {
            font-size: 10px;
            font-weight: 800;
            margin: 0 0 4px
        }

        .stock-page .summary-box p {
            font-size: 10px;
            margin: 0;
            overflow-wrap: anywhere;
            line-height: 1.5
        }

        .stock-page .summary-red {
            background: #fdf2f4;
            color: #5c1630;
            border: 1px solid #f5d0d8
        }

        .stock-page .summary-blue {
            background: #fdfbf7;
            color: #78350f;
            border: 1px solid #f5ebd2
        }

        .stock-page .history-heading {
            padding: 14px 16px;
            font-weight: 750;
            font-size: 13px;
            color: #2a1520;
            border-bottom: 1px solid #f2edf0
        }

        .stock-page .history-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left
        }

        .stock-page .history-table th {
            color: #7a6a70;
            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .4px;
            border-bottom: 1px solid #f2edf0;
            padding: 10px 12px;
            background: #faf7f8
        }

        .stock-page .history-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #f2edf0;
            font-size: 11px;
            overflow-wrap: anywhere;
            color: #2a1520
        }

        .stock-page .history-scroll {
            overflow-x: auto;
            padding: 0
        }

        .stock-page .save-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 12px
        }

        .stock-page .error-message {
            background: #fff1f2;
            color: #9f1239;
            border: 1px solid #fecdd3;
            border-radius: 9px;
            padding: 10px 14px;
            margin-bottom: 12px;
            font-size: 12px
        }

        .stock-page .success-message {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            border-radius: 9px;
            padding: 10px 14px;
            margin-bottom: 12px;
            font-size: 12px
        }

        .branch-selector-card {
            background: #fff;
            border: 1px solid #dfe2e9;
            border-radius: 13px;
            padding: 16px;
            margin-bottom: 18px;
        }

        .branch-selector-heading {
            margin-bottom: 12px;
        }

        .branch-selector-heading h3 {
            margin: 0 0 4px;
            font-size: 16px;
            font-weight: 700;
            color: #20212a;
        }

        .branch-selector-heading p {
            margin: 0;
            font-size: 12px;
            color: #62687a;
        }

        .branch-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .branch-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border: 1px solid #d5dae5;
            border-radius: 9px;
            background: #fff;
            color: #34394a;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: background .15s, border-color .15s;
        }

        .branch-button:hover {
            background: #f4f6fc;
            border-color: #303f98;
            color: #303f98;
        }

        .branch-button.active {
            background: #303f98;
            border-color: #303f98;
            color: #fff;
        }

        .branch-status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #aab1c0;
            flex-shrink: 0;
        }

        .branch-button.active .branch-status-dot {
            background: #6ee7b7;
        }

        .branch-selected-mark {
            font-size: 13px;
            margin-left: 2px;
        }

        .branch-empty {
            margin: 0;
            font-size: 12px;
            color: #a33;
        }

        @media (max-width: 700px) {
            .branch-buttons {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .branch-button {
                justify-content: center;
                padding: 10px 8px;
            }
        }

        @media (max-width:800px) {
            .stock-page .workspace {
                grid-template-columns: 1fr
            }

            .stock-page .catalog-list {
                display: flex;
                overflow-x: auto;
                padding-bottom: 2px
            }

            .stock-page .catalog-row {
                min-width: 135px;
                border-right: 1px solid #f2edf0;
                border-bottom: 0
            }

            .stock-page .catalog-search {
                border-bottom: 1px solid #f2edf0
            }

            .stock-page .code-grid {
                grid-template-columns: repeat(6, minmax(0, 1fr))
            }
        }

        @media (max-width:480px) {
            .stock-page .page-title {
                font-size: 19px
            }

            .stock-page .entry-panel {
                padding: 12px
            }

            /* .stock-page .code-grid {
                                grid-template-columns: repeat(5, minmax(0, 1fr))
                            } */
            .stock-page .code-grid {
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 10px;
            }

            .stock-page .summary-grid {
                grid-template-columns: 1fr
            }
        }
    </style>

    <div class="stock-page">
        <div class="page-heading">
            <div>
                <div class="date-label">{{ \Carbon\Carbon::parse($today)->format('l, j F Y') }}</div>
                <h1 class="page-title">Daily stock-out update</h1>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                {{-- <button type="button" class="btn" id="copyYesterday">Copy yesterday</button> --}}
                <button type="submit" form="stockOutForm" class="btn btn-primary" style="padding: 4px 10px">Save &amp;
                    publish</button>
            </div>
        </div>

        @if (session('success'))
            <div class="success-message">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="error-message">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="workspace">
            <aside class="panel">
                <div class="catalog-search"><input type="search" id="catalogSearch" class="search-input"
                        placeholder="⌕   Find catalog"></div>
                <div class="catalog-list" id="catalogList">
                    @foreach ($catalogs as $item)
                        @php
                            $latestForCatalog = \App\Models\DailyStockOutUpdate::where('catalog_id', $item->id)
                                ->where('branch_id', $selectedBranchId)
                                ->orderByDesc('update_date')
                                ->orderByDesc('updated_at')
                                ->first();

                            $countForCatalog = count($latestForCatalog?->out_of_stock_codes ?? []);

                            $updatedToday =
                                $latestForCatalog &&
                                \Carbon\Carbon::parse($latestForCatalog->update_date)->toDateString() === $today;
                        @endphp
                        {{-- <button type="button"
                            class="catalog-row {{ (string) $item->id === (string) $catalogId ? 'active' : '' }}"
                            data-catalog-name="{{ strtolower($item->name) }}"
                            onclick="window.location.href='{{ route('daily-stock-out.index', ['catalog_id' => $item->id]) }}'">
                            <span class="catalog-name">{{ $item->name }}</span>
                            <span
                                class="catalog-count">{{ $latestForCatalog ? $countForCatalog . ' out' : 'All in' }}</span>
                            <span class="status-dot {{ $updatedToday ? 'updated' : '' }}"></span>
                        </button> --}}

                        <a href="{{ route('daily-stock-out.index', [
                            'branch_id' => $selectedBranchId,
                            'catalog_id' => $item->id,
                            'date' => $selectedDate,
                        ]) }}"
                            class="catalog-row {{ (string) $item->id === (string) $catalogId ? 'active' : '' }}"
                            data-catalog-name="{{ strtolower($item->name) }}">

                            <span class="catalog-name">{{ $item->name }}</span>

                            <span class="catalog-count">
                                {{ $latestForCatalog ? $countForCatalog . ' out' : 'All in' }}
                            </span>

                            <span class="status-dot {{ $updatedToday ? 'updated' : '' }}"></span>
                        </a>
                    @endforeach
                </div>
                <div class="catalog-foot">Green dot = updated today</div>
            </aside>

            <div class="main-column">
                <section class="panel entry-panel">
                    {{-- Branch selector --}}
                    <div class="branch-selector-card">
                        <div class="branch-selector-heading">
                            <div>
                                <h3>Select Branch</h3>
                                <p>Choose a branch to view and update its stock-out status.</p>
                            </div>
                        </div>

                        <div class="branch-buttons">
                            @forelse ($branches as $branch)
                                @php
                                    $branchId = is_array($branch) ? $branch['id'] : $branch->id;

                                    $branchName = is_array($branch)
                                        ? $branch['branch_name'] ?? ($branch['name'] ?? 'Branch')
                                        : $branch->branch_name ?? ($branch->name ?? 'Branch');

                                    $isSelected = (string) $selectedBranchId === (string) $branchId;
                                @endphp

                                <a href="{{ route('daily-stock-out.index', array_merge(request()->except('branch_id'), ['branch_id' => $branchId])) }}"
                                    class="branch-button {{ $isSelected ? 'active' : '' }}"
                                    aria-current="{{ $isSelected ? 'page' : 'false' }}">
                                    <span class="branch-status-dot"></span>
                                    {{ $branchName }}
                                    @if ($isSelected)
                                        <span class="branch-selected-mark">✓</span>
                                    @endif
                                </a>
                            @empty
                                <p class="branch-empty">
                                    No branches are assigned to your account.
                                </p>
                            @endforelse
                        </div>
                    </div>
                    @if ($selectedCatalog)
                        <div class="catalog-heading">
                            <h2>Catalog <span>{{ $selectedCatalog->name }}</span></h2>
                            {{-- <div class="meta">
                                <label for="branch_id" class="field-label">Select Branch</label>
                                <select name="branch_id" id="branch_id" class="form-select"
                                    style="background: transparent;
                                    onchange="changeBranch(this.value)"
                                    required>
                                    <option value="">All Branches</option>
                                    @foreach ($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected((string) $selectedBranchId === (string) $branch->id)>
                                            {{ $branch->name }}</option>
                                    @endforeach
                                </select>
                                @if ($todayUpdate?->updated_at)
                                    · last saved {{ \Carbon\Carbon::parse($todayUpdate->updated_at)->format('h:i A') }}
                                @endif
                            </div> --}}
                        </div>
                        <form method="POST" action="{{ route('daily-stock-out.store') }}" id="stockOutForm">
                            @csrf
                            <input type="hidden" name="branch_id" value="{{ $selectedBranchId }}">
                            <input type="hidden" name="catalog_id" value="{{ $selectedCatalog->id }}">
                            <input type="hidden" name="out_of_stock_codes" id="outOfStockCodes"
                                value="{{ implode('-', $paletteCodes) }}">
                            <label for="quickEntry" class="field-label">Quick entry — type out-of-stock colour codes</label>
                            <div class="quick-row">
                                <input type="text" id="quickEntry" class="quick-input"
                                    value="{{ implode('-', $paletteCodes) }}" placeholder="2-4-5-6-9-10">
                                <button type="button" class="btn" id="applyCodes">Apply</button>
                            </div>
                            <div class="help-text">Separate codes with - or , (e.g. 2-4-5 or FHKD90FG,JKGKG056),
                                or tap colours below.</div>
                            @if (!$todayUpdate && $yesterdayUpdate)
                                <div class="help-text">Showing the most recently saved stock-out selection. Save &amp;
                                    publish to confirm today's status.</div>
                            @endif
                            <div id="codeGrid" class="code-grid">
                                @foreach ($allCodes as $code)
                                    <label class="code-label">
                                        <input type="checkbox" class="code-checkbox" value="{{ $code }}"
                                            @checked(in_array($code, $paletteCodes, true))>
                                        <span class="code-tile">
                                            <span class="code-number">{{ $code }}</span>
                                            <span
                                                class="code-state">{{ in_array($code, $paletteCodes, true) ? 'OUT' : 'IN' }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="summary-grid">
                                <div class="summary-box summary-red">
                                    <h3>Out of stock now (<span id="outCount">{{ count($paletteCodes) }}</span>)</h3>
                                    <p id="outList">{{ $paletteCodes ? implode('-', $paletteCodes) : 'None' }}</p>
                                </div>
                                <div class="summary-box summary-blue">
                                    <h3>Changes vs yesterday</h3>
                                    <p>Newly out: <strong id="newCodes">—</strong></p>
                                    <p>Back in stock: <strong id="backCodes">—</strong></p>
                                </div>
                            </div>
                            <div class="save-footer">
                                <span class="meta">
                                    @if ($todayUpdate?->published_at)
                                        Last published
                                        <time id="lastPublishedAt"
                                            datetime="{{ $todayUpdate->published_at->toISOString() }}">—</time>
                                    @else
                                        No update published today
                                    @endif
                                </span>
                                <button type="submit" class="btn btn-primary" style="padding: 4px 10px">Save &amp;
                                    publish</button>
                            </div>
                        </form>
                    @else
                        <p style="color:#7a6a70;padding:20px 0;">No active catalogs are available.</p>
                    @endif
                </section>

                <section class="panel">
                    <div class="history-heading">Update history · Catalog {{ $selectedCatalog?->name ?? '—' }}</div>
                    <div class="history-scroll">
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Out-of-stock colours</th>
                                    <th>Updated by</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($history as $entry)
                                    <tr>
                                        <td style="white-space:nowrap;">
                                            {{ $entry->created_at ? \Carbon\Carbon::parse($entry->created_at)->timezone('Asia/Kolkata')->format('j M, h:i A') : 'N/A' }}
                                        </td>
                                        <td>{{ implode('-', $entry->out_of_stock_codes ?? []) ?: 'None' }}
                                        </td>
                                        <td>{{ $entry->creator->name ?? 'Admin' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" style="padding:24px 12px;text-align:center;color:#7a6a70;">No
                                            stock-out history available.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
     @php
    $selectedBranch = collect($branches)->first(function ($branch) use ($selectedBranchId) {
        $id = is_array($branch) ? ($branch['id'] ?? null) : ($branch->id ?? null);

        return (string) $id === (string) $selectedBranchId;
    });

    $branch_name = $selectedBranch
        ? (is_array($selectedBranch)
            ? ($selectedBranch['branch_name'] ?? $selectedBranch['name'] ?? 'Branch')
            : ($selectedBranch->branch_name ?? $selectedBranch->name ?? 'Branch'))
        : 'All Branches';
@endphp

                <section class="panel" id="stock-out-history">
                    {{-- <div class="history-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>Daily Stock-out Catalogs &amp; Colour Codes</span>
                        <span class="meta">{{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}</span>
                    </div> --}}

                    <div class="history-heading d-flex justify-content-between align-items-center flex-wrap gap-2"
                        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                        {{-- <span>Daily Stock-out Catalogs &amp; Colour Codes</span> --}}
                        <span>
                            Daily Stock-out Catalogs &amp; Colour Codes - {{ $branch_name }}
                        </span>

                        <div class="d-flex align-items-center gap-2"
                            style="display: flex; align-items: center; gap: 12px;">
                            <span class="meta">
                                {{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}
                            </span>

                            <a href="{{ route('daily-stock-out.index', [
                                'catalog_id' => $selectedCatalog?->id,
                                'branch_id' => $selectedBranchId,
                                'all_stockouts' => 1,
                            ]) }}#stock-out-history"
                                class="btn btn-primary" style="padding: 4px 12px;">
                                All
                            </a>
                        </div>
                    </div>
                    <div style="padding:14px 16px;">
                        <form method="GET" action="{{ route('daily-stock-out.index') }}#stock-out-history"
                            class="d-flex align-items-end gap-2" style="display: flex; align-items: flex-end; gap: 12px;">
                            <input type="hidden" name="catalog_id" value="{{ $selectedCatalog?->id }}">
                            <input type="hidden" name="branch_id" value="{{ $selectedBranchId }}">

                            <div>
                                <label for="stockout_date" class="field-label">Filter by date</label>
                                <input type="date" id="stockout_date" name="date" class="search-input"
                                    value="{{ $selectedDate }}" max="{{ now()->toDateString() }}" required>
                            </div>
                            <div style="display: flex; gap: 6px;">
                                <button type="submit" class="btn btn-primary" style="padding: 4px 10px">Filter</button>
                                <a href="{{ route('daily-stock-out.index', ['catalog_id' => $selectedCatalog?->id, 'branch_id' => $selectedBranchId]) }}#stock-out-history"
                                    class="btn">Today / Reset</a>
                            </div>
                        </form>
                    </div>
                    <div class="history-scroll">
                        <table class="history-table">
                            {{-- <thead>
                                <tr>
                                    <th>Catalog</th>
                                    <th>Out-of-stock colour codes</th>
                                    <th>Total</th>
                                </tr>
                            </thead> --}}
                            {{-- <tbody>
                                @forelse ($dateWiseStockOuts as $stockOut)
                                    @php $codes = is_array($stockOut->out_of_stock_codes) ? $stockOut->out_of_stock_codes : []; @endphp
                                    <tr>
                                        <td><strong>{{ $stockOut->catalog?->name ?? 'Unknown catalog' }}</strong></td>

                                        <td>
                                            @if (count($codes))
                                                <span class="badge bg-danger me-1 mb-1">
                                                    {{ implode('-', $codes) }}
                                                </span>
                                            @else
                                                <span class="meta">None</span>
                                            @endif
                                        </td>

                                        <td>{{ count($codes) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" style="text-align:center;padding:24px;">No stock-out records
                                            found for {{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}.</td>
                                    </tr>
                                @endforelse
                            </tbody> --}}

                            <thead>
                                @if (request()->boolean('all_stockouts'))
                                    <tr>
                                        {{-- <th>Branch</th> --}}
                                        <th>Catalog</th>
                                        <th>Out-of-stock colour codes</th>
                                        <th>Total</th>
                                        <th>Update date</th>
                                    </tr>
                                @else
                                    <tr>
                                        <th>Catalog</th>
                                        <th>Out-of-stock colour codes</th>
                                        <th>Total</th>
                                    </tr>
                                @endif
                            </thead>

                            <tbody>
                                @if (request()->boolean('all_stockouts'))

                                    @forelse ($allStockOuts as $stockOut)
                                        <tr>
                                            {{-- <td>
                                                <strong>{{ $stockOut['branch_name'] }}</strong>
                                            </td> --}}

                                            <td>
                                                <strong>{{ $stockOut['catalog_name'] }}</strong>
                                            </td>

                                            <td>
                                                <span class="badge bg-danger me-1 mb-1">
                                                    {{ implode('-', $stockOut['out_of_stock_codes']) }}
                                                </span>
                                            </td>

                                            <td>{{ $stockOut['out_of_stock_count'] }}</td>

                                            <td style="white-space: nowrap;">
                                                {{ $stockOut['update_date'] ? \Carbon\Carbon::parse($stockOut['update_date'])->format('d M Y') : 'N/A' }}

                                                @if ($stockOut['updated_today'])
                                                    <span class="badge bg-success ms-1">Today</span>
                                                @else
                                                    <span class="badge bg-secondary ms-1">Previous update</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" style="text-align:center;padding:24px;">
                                                No stock-out records found.
                                            </td>
                                        </tr>
                                    @endforelse
                                @else
                                    @forelse ($dateWiseStockOuts as $stockOut)
                                        @php
                                            $codes = is_array($stockOut->out_of_stock_codes)
                                                ? $stockOut->out_of_stock_codes
                                                : [];
                                        @endphp

                                        <tr>
                                            <td>
                                                <strong>{{ $stockOut->catalog?->name ?? 'Unknown catalog' }}</strong>
                                            </td>

                                            <td>
                                                @if (count($codes))
                                                    <span class="badge bg-danger me-1 mb-1">
                                                        {{ implode('-', $codes) }}
                                                    </span>
                                                @else
                                                    <span class="meta">None</span>
                                                @endif
                                            </td>

                                            <td>{{ count($codes) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" style="text-align:center;padding:24px;">
                                                No stock-out records found for
                                                {{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}.
                                            </td>
                                        </tr>
                                    @endforelse

                                @endif
                            </tbody>
                        </table>
                    </div>
                </section>

                {{-- <section class="panel" id="branch-stock-out">
                    <div class="history-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>Branch-wise Stock-out</span>
                        <span class="meta">{{ \Carbon\Carbon::parse($selectedDate)->format('d M Y') }}</span>
                    </div>
                    @foreach ($branchWiseStockOuts ?? [] as $branchId => $stockOuts)
                        @php $branchName = $stockOuts->first()->branch->name ?? 'Unknown Branch'; @endphp
                        <div class="mt-3">
                            <h5>{{ $branchName }}</h5>
                            <div class="history-scroll">
                                <table class="history-table">
                                    <thead>
                                        <tr>
                                            <th>Catalog</th>
                                            <th>Out-of-stock colour codes</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($stockOuts as $stockOut)
                                            <tr>
                                                <td><strong>{{ $stockOut->catalog->name ?? 'Unknown catalog' }}</strong>
                                                </td>
                                                <td>@php $codes = is_array($stockOut->out_of_stock_codes) ? $stockOut->out_of_stock_codes : []; @endphp @forelse($codes as $code)
                                                        <span
                                                        class="badge bg-danger me-1 mb-1">{{ $code }}</span>@empty<span
                                                            class="meta">None</span>
                                                    @endforelse
                                                </td>
                                                <td>{{ count($codes) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </section> --}}
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const lastPublishedAt = document.getElementById('lastPublishedAt');
            if (lastPublishedAt) {
                const publishedAt = new Date(lastPublishedAt.dateTime);
                if (!Number.isNaN(publishedAt.getTime())) {
                    lastPublishedAt.textContent = publishedAt.toLocaleTimeString('en-IN', {
                        hour: '2-digit',
                        minute: '2-digit',
                        hour12: true,
                    });
                }
            }

            const grid = document.getElementById('codeGrid');
            const quickEntry = document.getElementById('quickEntry');
            const hiddenCodes = document.getElementById('outOfStockCodes');
            const copyYesterdayButton = document.getElementById('copyYesterday');
            const isNumericCatalog = @json($isNumericCatalog);
            const previousCodes = @json(array_map('strval', $previousCodes ?? []));
            const validCodes = @json(array_map('strval', $allCodes ?? []));

            function normalizeCode(code) {
                const value = String(code).trim();
                return isNumericCatalog ? String(Number(value)) : value.toUpperCase();
            }

            function compareCodes(left, right) {
                return isNumericCatalog ?
                    Number(left) - Number(right) :
                    left.localeCompare(right, undefined, {
                        numeric: true,
                        sensitivity: 'base'
                    });
            }

            function selectedCodes() {
                if (!grid) return [];
                return Array.from(grid.querySelectorAll('.code-checkbox:checked'))
                    .map(i => normalizeCode(i.value))
                    .sort(compareCodes);
            }

            function updateSummary() {
                if (!grid || !hiddenCodes || !quickEntry) return;
                const codes = selectedCodes();
                const newlyOut = codes.filter(c => !previousCodes.includes(c));
                const backIn = previousCodes.filter(c => !codes.includes(c));
                hiddenCodes.value = codes.join('-');
                quickEntry.value = codes.join('-');
                const outCount = document.getElementById('outCount');
                const outList = document.getElementById('outList');
                const newCodes = document.getElementById('newCodes');
                const backCodes = document.getElementById('backCodes');
                if (outCount) outCount.textContent = codes.length;
                if (outList) outList.textContent = codes.length ? codes.join('-') : 'None';
                if (newCodes) newCodes.textContent = newlyOut.length ? newlyOut.join('-') : 'None';
                if (backCodes) backCodes.textContent = backIn.length ? backIn.join('-') : 'None';
                grid.querySelectorAll('.code-checkbox').forEach(i => {
                    const state = i.nextElementSibling ? i.nextElementSibling.querySelector('.code-state') :
                        null;
                    if (state) state.textContent = i.checked ? 'OUT' : 'IN';
                });
            }

            function applyQuickEntry() {
                if (!quickEntry || !grid) return;
                const raw = quickEntry.value.trim();
                let codes = [];
                if (raw !== '') {
                    if (validCodes.length === 0) {
                        alert('This catalog has no colour codes configured.');
                        return;
                    }
                    const parts = raw.split(/[-,]+/).map(p => p.trim());
                    const normalizedParts = parts.map(normalizeCode);
                    if (parts.some((part, index) => !part || !validCodes.includes(normalizedParts[index]))) {
                        alert('Enter colour codes configured for this catalog, separated by hyphens or commas.');
                        return;
                    }
                    codes = [...new Set(normalizedParts)].sort(compareCodes);
                }
                grid.querySelectorAll('.code-checkbox').forEach(i => {
                    i.checked = codes.includes(normalizeCode(i.value));
                });
                updateSummary();
            }
            document.getElementById('applyCodes')?.addEventListener('click', applyQuickEntry);
            quickEntry?.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    applyQuickEntry();
                }
            });
            grid?.querySelectorAll('.code-checkbox').forEach(i => i.addEventListener('change', updateSummary));
            copyYesterdayButton?.addEventListener('click', () => {
                if (!grid) return;
                grid.querySelectorAll('.code-checkbox').forEach(i => {
                    i.checked = previousCodes.includes(normalizeCode(i.value));
                });
                updateSummary();
            });
            document.getElementById('catalogSearch')?.addEventListener('input', function() {
                const s = this.value.trim().toLowerCase();
                document.querySelectorAll('.catalog-row').forEach(r => {
                    r.style.display = r.dataset.catalogName.includes(s) ? '' : 'none';
                });
            });
            updateSummary();
        });

        function changeBranch(branchId) {
            const url = new URL(window.location.href);
            if (branchId) {
                url.searchParams.set('branch_id', branchId);
            } else {
                url.searchParams.delete('branch_id');
            }
            window.location.href = url.toString();
        }
    </script>
@endsection
