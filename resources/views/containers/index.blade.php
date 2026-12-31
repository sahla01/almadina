@extends('layouts.admin')

@section('title', 'Containers')
@section('subtitle', 'Track incoming shipment containers and approximate arrival dates')

@section('content')
    <style>
        :where(.divide-zinc-100 > :not(:last-child)) {
            border-color: #e2e2e2;
        }

        /* Keep the table header pinned while the body scrolls. */
        .container-table thead th {
            position: sticky;
            top: 0;
            z-index: 20;
            background-color: #fafafa;
        }

        /* Brand-washed header cells stay fully opaque so rows cannot show through. */
        .container-table thead th[class*="bg-brand-dark"] {
            background-image: linear-gradient(rgb(92 22 48 / 0.06), rgb(92 22 48 / 0.06));
        }

        .container-table thead th[class*="bg-brand-dark/[0.10]"] {
            background-image: linear-gradient(rgb(92 22 48 / 0.10), rgb(92 22 48 / 0.10));
        }

        /* Keep the # column visible while the table scrolls horizontally. */
        .container-table thead th:first-child {
            position: sticky;
            left: 0;
            z-index: 30;
            background-color: #fafafa;
        }

        .container-table tbody td:first-child {
            position: sticky;
            left: 0;
            z-index: 10;
        }
    </style>
    <div class="mx-auto max-w-[1600px] space-y-4">

        {{-- Flash alerts --}}
        @if (session('success'))
            <div data-dismissible-alert
                class="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800 shadow-2xs transition">
                <svg class="size-4 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke-width="2"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div data-dismissible-alert
                class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800 shadow-2xs transition">
                <svg class="size-4 shrink-0 text-rose-600" fill="none" viewBox="0 0 24 24" stroke-width="2"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @php
            $validationAttributePatterns = [
                '/items\.\d+\.colours\.\d+\.colour_code/' => 'colour code',
                '/items\.\d+\.colours\.\d+\.meter/' => 'meter amount',
                '/items\.\d+\.colours\.\d+\.rolls/' => 'roll quantity',
                '/items\.\d+\.catalog_id/' => 'catalog selection',
                '/items\.\d+\.colours/' => 'colour details',
                '/items\.\d+/' => 'stock item',
                '/attachments\.\d+/' => 'attachment',
                '/delete_attachments\.\d+/' => 'selected attachment',
                '/container_no/' => 'container number',
                '/loading_date/' => 'loading date',
                '/ETC[_ ]date/i' => 'arrival date',
                '/branch/' => 'branch',
                '/is_active/' => 'status',
                '/status/' => 'container status',
                '/items/' => 'stock items',
            ];

            $friendlyValidationMessages = collect($errors->getMessages())
                ->flatMap(function ($messages, $attribute) use ($validationAttributePatterns, $catalogs) {
                    return collect($messages)->map(function ($message) use ($attribute, $validationAttributePatterns, $catalogs) {
                        if (
                            preg_match('/^items\.(\d+)\.catalog_id$/', $attribute, $matches)
                            && str_contains($message, 'has a duplicate value')
                        ) {
                            $catalogId = data_get(old('items', []), "{$matches[1]}.catalog_id");
                            $catalogName = $catalogs->firstWhere('id', (int) $catalogId)?->name;

                            if ($catalogName) {
                                return "The catalog \"{$catalogName}\" is selected more than once.";
                            }
                        }

                        foreach ($validationAttributePatterns as $pattern => $label) {
                            $message = preg_replace($pattern, $label, $message) ?? $message;
                        }

                        return str_replace(' field', '', $message);
                    });
                })
                ->unique()
                ->values();
        @endphp

        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="truck" label="Total Containers" tone="brand">
                {{ $stats['total'] ?? $containers->total() }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="arrow-path" label="In Transit" tone="sky" delay="40">
                {{ $stats['in_transit'] ?? 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="archive-box" label="Ordered / Loading" tone="gold" delay="80">
                {{ $stats['ordered'] ?? 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Arrived" tone="emerald" delay="120">
                {{ $stats['arrived'] ?? 0 }}
            </x-ui.compact-stat>
        </div>

        {{-- Main grid --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-10 items-start">
            {{-- LEFT: CONTAINER LIST --}}
            <div class="lg:col-span-12 xl:col-span-12 space-y-4">
                <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    {{-- Header --}}
                    <div
                        class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900" style="font-size: 18px">Incoming Containers</h2>
                            <p class="text-xs text-zinc-400">
                                Approximate arrival dates · update daily
                                @if ($containers->total() > 0)
                                    · <span
                                        class="font-semibold tabular-nums text-zinc-600">{{ $containers->firstItem() }}–{{ $containers->lastItem() }}</span>
                                    of {{ $containers->total() }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('admin.containers.export-pdf', request()->query()) }}" target="_blank"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50 hover:text-zinc-900">
                                <svg class="size-3.5 text-red-500" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                Export PDF
                            </a>
                            <a href="{{ route('admin.containers.create') }}" id="openAddContainerBtn"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker cursor-pointer">
                                <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24"
                                    stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                Add Container
                            </a>
                        </div>
                    </div>

                    {{-- Toolbar / Filters --}}
                    <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                        <form method="GET" action="{{ route('admin.containers.index') }}"
                            class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                            <div class="relative min-w-0 flex-1 sm:max-w-xs">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                    <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                                </div>
                                <input type="text" name="search" value="{{ request('search') }}"
                                    placeholder="Search container number…"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            </div>

                            <select name="branch"
                                class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none border-zinc-200"
                                style="min-width: 120px;">
                                <option value="">All branches</option>
                                @foreach ($branchOptions as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) request('branch') === (string) $branch->id)>
                                        {{ $branch->name }}
                                    </option>
                                @endforeach
                            </select>

                            <select name="status"
                                class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                style="min-width: 120px;">
                                <option value="">All statuses</option>
                                @foreach ([
            'ordered' => 'Ordered',
            'loading' => 'Loading',
            'at_sea' => 'At sea',
            'at_port' => 'At port',
            'arrived' => 'Arrived',
        ] as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>

                            <select name="is_active"
                                class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                style="min-width: 120px;">
                                <option value="">All active/inactive</option>
                                <option value="1" @selected(request('is_active') === '1')>Active</option>
                                <option value="0" @selected(request('is_active') === '0')>Inactive</option>
                            </select>

                            <div class="flex items-center gap-2">
                                <button type="submit"
                                    class="inline-flex items-center justify-center rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-2xs transition hover:bg-brand-darker cursor-pointer">
                                    Search
                                </button>
                                <a href="{{ route('admin.containers.index') }}"
                                    class="inline-flex items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100">
                                    Reset
                                </a>
                            </div>
                        </form>
                    </div>

                    {{-- Table --}}
                    <div class="max-h-[70vh] overflow-auto">
                        <table class="container-table w-full min-w-[1200px] text-left text-xs">
                            <thead>
                                <tr
                                    class="border-b border-zinc-100 bg-zinc-50/50 text-[11px] font-semibold tracking-wider text-zinc-400 uppercase">
                                    <th class="px-3 py-2.5 border-r border-zinc-200/70">#</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Container / Branch</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Loading Date</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Approx. Arrival</th>
                                    <th class="px-3 py-2.5">Shipment Status</th>
                                    <th class="px-3 py-2.5 bg-brand-dark/[0.06] font-bold text-brand-dark">Catalog</th>
                                    <th
                                        class="px-3 py-2.5 whitespace-nowrap bg-brand-dark/[0.06] font-bold text-brand-dark">
                                        Colour Code</th>
                                    <th class="px-3 py-2.5 bg-brand-dark/[0.06] font-bold text-brand-dark">Meter</th>
                                    <th class="px-3 py-2.5 bg-brand-dark/[0.06] font-bold text-brand-dark">Rolls</th>
                                    <th
                                        class="px-3 py-2.5 whitespace-nowrap bg-brand-dark/[0.10] font-bold text-brand-dark">
                                        Total Rolls</th>
                                    <th class="px-3 py-2.5" style="width: 200px; min-width: 200px; max-width: 200px;">Note
                                    </th>
                                    <th class="px-3 py-2.5">Attachments</th>
                                    <th class="px-3 py-2.5 whitespace-nowrap">Status</th>
                                    <th class="px-3 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 even-bgtable">
                                @forelse ($containers as $container)
                                    @php
                                        $containerItems = $container->items;
                                        $totalRolls = $containerItems->sum('rolls');

                                        $statusLabels = [
                                            'ordered' => 'Ordered',
                                            'loading' => 'Loading',
                                            'at_sea' => 'At Sea',
                                            'at_port' => 'At Port',
                                            'arrived' => 'Arrived',
                                        ];

                                        $status = strtolower($container->status ?? 'ordered');
                                        $statusClasses = [
                                            'ordered' => 'bg-zinc-100 text-zinc-700 ring-1 ring-zinc-200',
                                            'loading' => 'bg-amber-50 text-amber-800 ring-1 ring-amber-200',
                                            'at_sea' => 'bg-sky-50 text-sky-700 ring-1 ring-sky-200',
                                            'at_port' => 'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200',
                                            'arrived' => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200',
                                        ];

                                        $rowBgClass = $loop->even
                                            ? 'bg-brand-dark/[0.02] hover:bg-brand-dark/[0.04]'
                                            : 'hover:bg-zinc-50/60';

                                        // Alternate the catalog detail highlight colour per container row.
                                        $catalogHighlight = $loop->even
                                            ? [
                                                'cell' => 'bg-brand-gold/[0.06]',
                                                'strong' => 'bg-brand-gold/[0.10]',
                                                'chip' => 'bg-brand-gold/20 text-brand-dark',
                                            ]
                                            : [
                                                'cell' => 'bg-brand-dark/[0.035]',
                                                'strong' => 'bg-brand-dark/[0.07]',
                                                'chip' => 'bg-brand-dark/10 text-brand-dark',
                                            ];

                                        // Resolve the colour rows for an item (supports new and legacy data).
                                        $resolveColours = function ($item) {
                                            $colourDetails = $item->colour_details ?? [];

                                            if (is_string($colourDetails)) {
                                                $colourDetails = json_decode($colourDetails, true) ?? [];
                                            }

                                            if (empty($colourDetails)) {
                                                $legacyCodes = $item->colour_codes ?? [];

                                                if (is_string($legacyCodes)) {
                                                    $legacyCodes =
                                                        json_decode($legacyCodes, true) ?? explode('-', $legacyCodes);
                                                }

                                                $colourDetails = collect($legacyCodes)
                                                    ->map(
                                                        fn($code) => [
                                                            'colour_code' => $code,
                                                            'meter' => '-',
                                                            'rolls' => $item->rolls ?? 0,
                                                        ],
                                                    )
                                                    ->all();
                                            }

                                            if (empty($colourDetails)) {
                                                $colourDetails = [
                                                    [
                                                        'colour_code' => '-',
                                                        'meter' => '-',
                                                        'rolls' => $item->rolls ?? 0,
                                                    ],
                                                ];
                                            }

                                            return $colourDetails;
                                        };

                                        $colourRows = [];

                                        foreach ($containerItems as $item) {
                                            $catalogName = $item->catalog?->name ?? 'Unknown catalog';

                                            foreach ($resolveColours($item) as $colour) {
                                                $colourRows[] = [
                                                    'catalog' => $catalogName,
                                                    'colour_code' => $colour['colour_code'] ?? '-',
                                                    'meter' => $colour['meter'] ?? '-',
                                                    'rolls' => $colour['rolls'] ?? '-',
                                                ];
                                            }
                                        }

                                        $firstColourRow = $colourRows[0] ?? null;
                                        $extraColourRows = array_slice($colourRows, 1);

                                        // Group consecutive colour variations that belong to the same catalog.
                                        $catalogGroups = [];

                                        foreach ($colourRows as $colourRow) {
                                            $lastGroupIndex = count($catalogGroups) - 1;

                                            if (
                                                $lastGroupIndex < 0 ||
                                                $catalogGroups[$lastGroupIndex]['catalog'] !== $colourRow['catalog']
                                            ) {
                                                $catalogGroups[] = [
                                                    'catalog' => $colourRow['catalog'],
                                                    'rows' => [],
                                                ];

                                                $lastGroupIndex = count($catalogGroups) - 1;
                                            }

                                            $catalogGroups[$lastGroupIndex]['rows'][] = $colourRow;
                                        }

                                        $attachmentCount = $container->attachments?->count() ?? 0;
                                        $hiddenAttachmentCount = max(0, $attachmentCount - 1);

                                        $noteText = trim((string) $container->note);
                                        $hasLongNote = mb_strlen($noteText) > 30 || str_contains($noteText, "\n");
                                        $extraItemCount = count($extraColourRows);
                                    @endphp

                                    {{-- Summary row: one catalog/colour item preview --}}
                                    <tr class="group transition {{ $rowBgClass }}">
                                        <td
                                            class="px-3 py-2 align-top tabular-nums text-zinc-500 font-medium whitespace-nowrap bg-white border-r border-zinc-200/70 group-hover:bg-zinc-50">
                                            <div class="flex h-9 items-center gap-1.5">
                                                <button type="button" data-container-toggle="{{ $container->id }}"
                                                    aria-expanded="false" aria-label="Expand details"
                                                    title="Expand details"
                                                    class="flex size-6 shrink-0 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark">
                                                    <svg class="size-3.5 transition-transform duration-200" fill="none"
                                                        viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>
                                                <span>{{ $containers->firstItem() + $loop->index }}</span>
                                            </div>
                                        </td>

                                        <td class="px-3 py-2 align-top whitespace-nowrap">
                                            <div class="flex h-9 items-center">
                                                <span
                                                    class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                                    {{ $container->container_no }}
                                                </span>
                                            </div>
                                            <span
                                                class="mt-0.5 inline-flex items-center gap-1 text-2xs font-medium text-zinc-500"
                                                style="font-size: 12px">
                                                <span class="size-1.5 rounded-full bg-brand-gold"></span>
                                                {{ $container->branchDetails?->name ?? '-' }}
                                            </span>
                                        </td>

                                        <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums text-zinc-600">
                                            <div class="flex h-9 items-center">
                                                {{ $container->loading_date?->format('d M Y') ?? '—' }}
                                            </div>
                                        </td>

                                        <td class="px-3 py-2 align-top whitespace-nowrap tabular-nums text-zinc-600">
                                            <div class="flex h-9 items-center">
                                                {{ $container->ETC_date?->format('d M Y') ?? '—' }}
                                            </div>
                                        </td>

                                        <td class="px-3 py-2 align-top whitespace-nowrap">
                                            <div class="flex h-9 items-center gap-1.5">
                                                <span
                                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold capitalize {{ $statusClasses[$status] ?? 'bg-zinc-100 text-zinc-600 ring-1 ring-zinc-200' }}">
                                                    {{ $statusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status)) }}
                                                </span>
                                                {{-- @if ($container->is_active ?? true)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-2xs font-semibold text-emerald-700 ring-1 ring-emerald-200" title="Active container">
                                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                                        Active
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2 py-0.5 text-2xs font-semibold text-zinc-600 ring-1 ring-zinc-200" title="Inactive container">
                                                        <span class="size-1.5 rounded-full bg-zinc-400"></span>
                                                        Inactive
                                                    </span>
                                                @endif --}}
                                            </div>
                                        </td>

                                        <td
                                            class="p-1 align-top font-medium whitespace-nowrap {{ $catalogHighlight['cell'] }}">
                                            @if ($firstColourRow)
                                                @php $lineIndex = 0; @endphp

                                                @foreach ($catalogGroups as $groupIndex => $group)
                                                    @foreach ($group['rows'] as $rowIndex => $colourRow)
                                                        <div class="flex h-9 items-center gap-1.5 px-1 {{ $rowIndex < count($group['rows']) - 1 ? 'border-b border-zinc-200/60' : '' }} {{ $groupIndex > 0 && $rowIndex === 0 ? 'border-t border-zinc-300/60' : '' }} {{ $lineIndex > 0 ? 'hidden' : '' }}"
                                                            data-container-catalog-line="{{ $container->id }}"
                                                            data-catalog-group="{{ $container->id }}-{{ $groupIndex }}">
                                                            @if ($rowIndex === 0)
                                                                <span
                                                                    class="inline-flex items-center rounded bg-white/80 px-1.5 py-0.5 font-mono text-2xs font-bold text-brand-dark ring-1 ring-brand-dark/15">
                                                                    <span
                                                                        class="max-w-[130px] truncate">{{ $group['catalog'] }}</span>
                                                                </span>
                                                                @if (count($group['rows']) > 1)
                                                                    <span
                                                                        class="shrink-0 text-2xs font-semibold text-zinc-500">{{ count($group['rows']) }} colours</span>
                                                                @endif
                                                            @else
                                                                <span
                                                                    class="ml-2 h-4 w-px shrink-0 bg-brand-dark/20"></span>
                                                            @endif
                                                        </div>
                                                        @php $lineIndex++; @endphp
                                                    @endforeach
                                                @endforeach

                                                @if ($extraItemCount > 0)
                                                    <button type="button" data-container-section="catalog"
                                                        data-container-id="{{ $container->id }}" aria-expanded="false"
                                                        data-collapsed-label="+{{ $extraItemCount }} item{{ $extraItemCount === 1 ? '' : 's' }}"
                                                        class="mt-1 text-2xs font-medium text-zinc-400 transition hover:text-brand-dark cursor-pointer">
                                                        <span data-container-section-label>+{{ $extraItemCount }}
                                                            item{{ $extraItemCount === 1 ? '' : 's' }}</span>
                                                    </button>
                                                @endif
                                            @else
                                                <span class="italic text-zinc-400">No catalog items</span>
                                            @endif
                                        </td>

                                        <td class="px-3 py-2 align-top whitespace-nowrap {{ $catalogHighlight['cell'] }}">
                                            @if ($firstColourRow)
                                                @php $lineIndex = 0; @endphp

                                                @foreach ($catalogGroups as $groupIndex => $group)
                                                    @foreach ($group['rows'] as $rowIndex => $colourRow)
                                                        <div class="flex h-9 items-center px-1 {{ $rowIndex < count($group['rows']) - 1 ? 'border-b border-zinc-200/60' : '' }} {{ $groupIndex > 0 && $rowIndex === 0 ? 'border-t border-zinc-300/60' : '' }} {{ $lineIndex > 0 ? 'hidden' : '' }}"
                                                            data-container-colour-line="{{ $container->id }}">
                                                            <span
                                                                class="inline-flex items-center rounded px-2 py-0.5 font-mono text-sm font-bold {{ $catalogHighlight['chip'] }}">
                                                                {{ $colourRow['colour_code'] }}
                                                            </span>
                                                        </div>
                                                        @php $lineIndex++; @endphp
                                                    @endforeach
                                                @endforeach
                                            @else
                                                <span class="text-zinc-400">—</span>
                                            @endif
                                        </td>

                                        <td
                                            class="px-3 py-2 align-top tabular-nums whitespace-nowrap text-sm font-semibold text-brand-dark {{ $catalogHighlight['cell'] }}">
                                            @if ($firstColourRow)
                                                @php $lineIndex = 0; @endphp

                                                @foreach ($catalogGroups as $groupIndex => $group)
                                                    @foreach ($group['rows'] as $rowIndex => $colourRow)
                                                        <div class="flex h-9 items-center px-1 {{ $rowIndex < count($group['rows']) - 1 ? 'border-b border-zinc-200/60' : '' }} {{ $groupIndex > 0 && $rowIndex === 0 ? 'border-t border-zinc-300/60' : '' }} {{ $lineIndex > 0 ? 'hidden' : '' }}"
                                                            data-container-meter-line="{{ $container->id }}">
                                                            {{ is_numeric($colourRow['meter']) ? $colourRow['meter'] . 'm' : $colourRow['meter'] }}
                                                        </div>
                                                        @php $lineIndex++; @endphp
                                                    @endforeach
                                                @endforeach
                                            @else
                                                <span class="text-zinc-400">—</span>
                                            @endif
                                        </td>

                                        <td
                                            class="px-3 py-2 align-top tabular-nums whitespace-nowrap text-sm font-bold text-brand-dark {{ $catalogHighlight['cell'] }}">
                                            @if ($firstColourRow)
                                                @php $lineIndex = 0; @endphp

                                                @foreach ($catalogGroups as $groupIndex => $group)
                                                    @foreach ($group['rows'] as $rowIndex => $colourRow)
                                                        <div class="flex h-9 items-center px-1 {{ $rowIndex < count($group['rows']) - 1 ? 'border-b border-zinc-200/60' : '' }} {{ $groupIndex > 0 && $rowIndex === 0 ? 'border-t border-zinc-300/60' : '' }} {{ $lineIndex > 0 ? 'hidden' : '' }}"
                                                            data-container-rolls-line="{{ $container->id }}">
                                                            {{ $colourRow['rolls'] }}
                                                        </div>
                                                        @php $lineIndex++; @endphp
                                                    @endforeach
                                                @endforeach
                                            @else
                                                <span class="text-zinc-400">—</span>
                                            @endif
                                        </td>

                                        <td
                                            class="px-3 py-2 align-top whitespace-nowrap {{ $catalogHighlight['strong'] }}">
                                            <span
                                                class="inline-flex items-center rounded-md px-2 py-0.5 text-sm font-bold tabular-nums {{ $catalogHighlight['chip'] }}">
                                                {{ $totalRolls }}
                                            </span>
                                        </td>

                                        <td class="px-3 py-2 align-top"
                                            style="width: 200px; min-width: 200px; max-width: 200px;">
                                            <div class="text-xs text-zinc-500 break-words whitespace-normal {{ $hasLongNote ? 'line-clamp-1' : '' }}"
                                                style="width: 200px; min-width: 200px; max-width: 200px; box-sizing: border-box;"
                                                data-container-note="{{ $container->id }}" title="{{ $noteText }}">
                                                {{ $noteText !== '' ? $noteText : '—' }}
                                            </div>

                                            @if ($hasLongNote)
                                                <button type="button" data-container-section="note"
                                                    data-container-id="{{ $container->id }}" aria-expanded="false"
                                                    data-collapsed-label="View more"
                                                    class="mt-0.5 text-2xs font-medium text-zinc-400 transition hover:text-brand-dark cursor-pointer">
                                                    <span data-container-section-label>View more</span>
                                                </button>
                                            @endif
                                        </td>

                                        {{-- Attachments column: preview one file, expand for all --}}
                                        <td class="px-3 py-2 align-top" style="max-width: 200px;">
                                            @if ($container->attachments && $container->attachments->isNotEmpty())
                                                <div class="flex flex-col items-start gap-1" style="max-width: 200px;">
                                                    @foreach ($container->attachments as $attachment)
                                                        <div class="{{ $loop->index >= 1 ? 'hidden' : '' }}"
                                                            @if ($loop->index >= 1) data-container-attachment-line="{{ $container->id }}" @endif>
                                                            <a href="{{ asset('storage/' . $attachment->file_path) }}"
                                                                target="_blank" rel="noopener noreferrer"
                                                                title="{{ $attachment->original_name }}"
                                                                style="max-width: 190px;"
                                                                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs font-medium text-zinc-600 hover:border-brand-gold hover:bg-white hover:text-brand-dark transition shadow-2xs w-auto max-w-[200px] overflow-hidden">
                                                                @if ($attachment->file_type === 'image')
                                                                    <svg class="size-3.5 shrink-0 text-sky-600"
                                                                        fill="none" viewBox="0 0 24 24"
                                                                        stroke-width="1.8" stroke="currentColor">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round"
                                                                            d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                                                    </svg>
                                                                @else
                                                                    <svg class="size-3.5 shrink-0 text-red-500"
                                                                        fill="none" viewBox="0 0 24 24"
                                                                        stroke-width="1.8" stroke="currentColor">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round"
                                                                            d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                                    </svg>
                                                                @endif
                                                                <span class="truncate block min-w-0"
                                                                    style="max-width: 165px;">{{ $attachment->original_name }}</span>
                                                            </a>
                                                        </div>
                                                    @endforeach

                                                    @if ($hiddenAttachmentCount > 0)
                                                        <button type="button" data-container-section="attachments"
                                                            data-container-id="{{ $container->id }}"
                                                            aria-expanded="false"
                                                            data-collapsed-label="+{{ $hiddenAttachmentCount }} File{{ $hiddenAttachmentCount === 1 ? '' : 's' }}"
                                                            class="mt-0.5 text-2xs font-medium text-zinc-400 transition hover:text-brand-dark cursor-pointer">
                                                            <span
                                                                data-container-section-label>+{{ $hiddenAttachmentCount }}
                                                                File{{ $hiddenAttachmentCount === 1 ? '' : 's' }}</span>
                                                        </button>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="text-xs text-zinc-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2 align-top whitespace-nowrap">
                                            <div class="flex h-9 items-center gap-1.5">
                                               
                                                @if ($container->is_active ?? true)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-2xs font-semibold text-emerald-700 ring-1 ring-emerald-200" title="Active container">
                                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                                        Active
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2 py-0.5 text-2xs font-semibold text-zinc-600 ring-1 ring-zinc-200" title="Inactive container">
                                                        <span class="size-1.5 rounded-full bg-zinc-400"></span>
                                                        Inactive
                                                    </span>
                                                @endif
                                            </div>
                                        </td>

                                        <td class="px-3 py-2 align-top text-right whitespace-nowrap">
                                            <a href="{{ route('admin.containers.index', ['edit' => $container->id]) }}"
                                                class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-semibold text-zinc-700 shadow-2xs hover:border-brand-gold hover:bg-zinc-50 hover:text-brand-dark transition">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24"
                                                    stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                                </svg>
                                                Edit
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="13" class="px-4 py-12 text-center">
                                            <div class="flex flex-col items-center gap-2">
                                                <span
                                                    class="flex size-10 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                                                    <x-icon name="truck" class="size-5" />
                                                </span>
                                                <p class="text-xs font-semibold text-zinc-700">No containers found</p>
                                                <p class="text-xs text-zinc-400">Try adjusting your search or filters, or
                                                    add a new container.</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination --}}
                    @if ($containers->hasPages())
                        <div class="border-t border-zinc-100 px-4 py-3 sm:px-5">
                            {{ $containers->links() }}
                        </div>
                    @endif
                </div>
            </div>

            @php
                $isAddModalOpen = $isCreate || (old('_method') !== 'PUT' && $errors->any());
                $isEditModalOpen = ! $isCreate && $selectedContainer && (request()->filled('edit') || old('_method') === 'PUT');
            @endphp

            {{-- ======================================================== --}}
            {{-- ADD CONTAINER MODAL                                      --}}
            {{-- ======================================================== --}}
            <div id="addContainerModal"
                class="container-modal fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 {{ $isAddModalOpen ? '' : 'hidden' }}"
                role="dialog" aria-modal="true" aria-labelledby="addContainerModalTitle">
                {{-- Backdrop overlay --}}
                <div class="modal-backdrop fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity" data-close-modal></div>

                {{-- Modal card --}}
                <div class="modal-card relative h-[92vh] max-h-[92vh] w-full max-w-2xl flex flex-col rounded-2xl border border-zinc-200/80 bg-white shadow-2xl shadow-zinc-950/40 overflow-hidden">
                    {{-- Header --}}
                    <div class="flex items-center justify-between border-b border-zinc-100 bg-zinc-50/80 backdrop-blur px-5 py-4 shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="flex size-9 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-2xs">
                                <svg class="size-4.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                </svg>
                            </div>
                            <div>
                                <h3 id="addContainerModalTitle" class="text-base font-semibold text-zinc-900">Add Container</h3>
                                <p class="text-xs text-zinc-400">Track a new incoming shipment container</p>
                            </div>
                        </div>
                        <button type="button" data-close-modal
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600 cursor-pointer"
                            aria-label="Close add container dialog">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {{-- Form scroll body --}}
                    @php
                        $addFormItems = old('items', [
                            [
                                'catalog_id' => '',
                                'colour_details' => [['colour_code' => '', 'meter' => '', 'rolls' => 1]],
                            ],
                        ]);

                        $addFormItems = collect($addFormItems)
                            ->map(function ($item) {
                                $item = (array) $item;
                                $details = $item['colour_details'] ?? ($item['colours'] ?? []);
                                if (is_string($details)) {
                                    $details = json_decode($details, true) ?? [];
                                }
                                if (empty($details)) {
                                    $details = [['colour_code' => '', 'meter' => '', 'rolls' => 1]];
                                }
                                $item['colour_details'] = $details;
                                return $item;
                            })
                            ->values()
                            ->all();
                    @endphp

                    <form id="addContainerForm" method="POST" action="{{ route('admin.containers.store') }}" enctype="multipart/form-data"
                        class="flex flex-col min-h-0 flex-1">
                        @csrf

                        <div class="min-h-0 flex-1 overflow-y-scroll p-5 sm:p-6 space-y-4">
                            {{-- Validation Errors --}}
                            @if ($errors->any() && old('_method') !== 'PUT')
                                <div class="modal-validation-errors rounded-xl border border-rose-200 bg-rose-50 p-3.5 mb-4">
                                    <div class="flex items-start gap-2">
                                        <svg class="mt-0.5 size-5 shrink-0 text-rose-600" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                                        </svg>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-sm font-semibold text-rose-800">We couldn't save this container yet. Please check:</p>
                                            <ul class="mt-1 list-disc pl-4 space-y-1 text-xs text-rose-700">
                                                @foreach ($friendlyValidationMessages as $message)
                                                    <li>{{ $message }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                    <span>Container Number</span>
                                    <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                </label>
                                <input type="text" name="container_no" value="{{ old('container_no') }}"
                                    placeholder="e.g. MSKU-908123" required
                                    class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3.5 py-2.5 font-mono text-xs font-semibold text-zinc-800 placeholder:font-sans placeholder:font-normal placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                        Loading Date
                                    </label>
                                    <input type="date" name="loading_date" value="{{ old('loading_date') }}"
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                </div>

                                <div>
                                    <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                        <span>Shipment Status</span>
                                        <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                    </label>
                                    <select name="status" required
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                        @foreach ([
                                            'ordered' => 'Ordered',
                                            'loading' => 'Loading',
                                            'at_sea' => 'At sea',
                                            'at_port' => 'At port',
                                            'arrived' => 'Arrived',
                                        ] as $value => $label)
                                            <option value="{{ $value }}" @selected(old('status', 'ordered') === $value)>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                <div>
                                    <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                        <span>Arrival Date</span>
                                        <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                    </label>
                                    <input type="date" name="ETC_date" value="{{ old('ETC_date') }}" required
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                </div>

                                <div>
                                    <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                        <span>Branch</span>
                                        <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                    </label>
                                    <select name="branch" required
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                        <option value="">Select branch</option>
                                        @foreach ($branchOptions as $branch)
                                            <option value="{{ $branch->id }}" @selected((string) old('branch') === (string) $branch->id)>
                                                {{ $branch->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                        <span>Status</span>
                                        <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                    </label>
                                    <select name="is_active" required
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                        <option value="1" @selected(old('is_active', '1') == '1')>Active</option>
                                        <option value="0" @selected(old('is_active') === '0')>Inactive</option>
                                    </select>
                                </div>
                            </div>

                            {{-- Stock in this Container Section --}}
                            <div class="rounded-2xl border border-zinc-200 bg-zinc-50/40 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200/60 pb-3">
                                    <div class="flex items-center gap-2">
                                        <span class="flex size-6 items-center justify-center rounded-lg bg-brand-gold/15 text-brand-dark">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                            </svg>
                                        </span>
                                        <div>
                                            <span class="text-xs font-bold text-zinc-800 uppercase tracking-wide">Stock in this Container</span>
                                            <p class="text-2xs text-zinc-400">Add catalogs and colour details, or import from Excel spreadsheet</p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        {{-- Excel Upload Button --}}
                                        <button type="button"
                                            class="upload-excel-btn inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 shadow-2xs transition hover:bg-emerald-100 hover:border-emerald-400 cursor-pointer"
                                            title="Upload Excel spreadsheet (.xlsx, .xls, .csv) with catalogs, color codes, meters and rolls">
                                            <svg class="size-3.5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m3.75 9v6m3-3H9m1.5-12H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                            </svg>
                                            <span class="upload-btn-text">Upload Excel</span>
                                        </button>
                                        <input type="file" class="excel-file-input hidden" accept=".xlsx,.xls,.csv" />

                                        {{-- Download Template Button --}}
                                        <button type="button"
                                            class="download-template-btn inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 shadow-2xs transition hover:bg-zinc-50 hover:text-zinc-900 cursor-pointer"
                                            title="Download sample Excel file template">
                                            <svg class="size-3.5 text-zinc-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                            </svg>
                                            <span>Template</span>
                                        </button>
                                    </div>
                                </div>

                                {{-- Status Banner for Excel Import --}}
                                <div class="excel-status-banner hidden rounded-xl border p-3 text-xs transition"></div>

                                {{-- Container Items --}}
                                <div class="container-items space-y-3">
                                    @foreach ($addFormItems as $i => $item)
                                        <div class="catalog-line rounded-xl border border-zinc-200 bg-white p-3.5 shadow-2xs space-y-2.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <label class="text-xs font-semibold text-zinc-600 uppercase tracking-wide">Catalog</label>
                                                <button type="button"
                                                    class="remove-catalog inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-600 transition hover:bg-rose-100 cursor-pointer">
                                                    <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                    </svg>
                                                    Remove
                                                </button>
                                            </div>

                                            <select name="items[{{ $i }}][catalog_id]" required
                                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:outline-none">
                                                <option value="">Select catalog</option>
                                                @foreach ($catalogs as $catalogOption)
                                                    <option value="{{ $catalogOption->id }}" @selected((string) ($item['catalog_id'] ?? '') === (string) $catalogOption->id)>
                                                        {{ $catalogOption->name }}
                                                    </option>
                                                @endforeach
                                            </select>

                                            <div class="space-y-1.5">
                                                <div class="grid items-center gap-2 px-0.5 text-2xs font-semibold tracking-wider text-zinc-400 uppercase"
                                                    style="grid-template-columns: 1fr 100px 90px 32px;">
                                                    <span style="font-size: 12px">Colour code</span>
                                                    <span style="font-size: 12px">Meter</span>
                                                    <span style="font-size: 12px">Rolls</span>
                                                    <span style="font-size: 12px"></span>
                                                </div>

                                                <div class="colour-rows space-y-1.5">
                                                    @foreach ($item['colour_details'] as $j => $detail)
                                                        <div class="colour-line grid items-center gap-2"
                                                            style="grid-template-columns: 1fr 100px 90px 32px;">
                                                            <div>
                                                                <input type="text"
                                                                    name="items[{{ $i }}][colours][{{ $j }}][colour_code]"
                                                                    value="{{ $detail['colour_code'] ?? '' }}"
                                                                    placeholder="e.g. 4" required
                                                                    class="w-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-mono font-medium text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                            </div>
                                                            <div>
                                                                <input type="number"
                                                                    name="items[{{ $i }}][colours][{{ $j }}][meter]"
                                                                    value="{{ $detail['meter'] ?? '' }}"
                                                                    placeholder="Meter" min="0" step="0.01" required
                                                                    class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                            </div>
                                                            <div>
                                                                <input type="number"
                                                                    name="items[{{ $i }}][colours][{{ $j }}][rolls]"
                                                                    value="{{ $detail['rolls'] ?? 1 }}"
                                                                    placeholder="Rolls" min="1" required
                                                                    class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs font-semibold tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                            </div>
                                                            <div class="flex justify-center">
                                                                <button type="button"
                                                                    class="remove-colour flex size-6 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
                                                                    title="Delete colour row">
                                                                    <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                                                    </svg>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                <button type="button"
                                                    class="add-colour flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed border-zinc-300 bg-zinc-50/50 py-1.5 text-xs font-semibold text-zinc-700 transition hover:border-brand-gold hover:bg-brand-gold/5 hover:text-brand-dark cursor-pointer">
                                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                                    </svg>
                                                    Add colour code
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <button type="button"
                                    class="add-catalog-btn add-line flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-zinc-300 bg-white py-2.5 text-xs font-semibold text-brand-dark transition hover:border-brand-gold hover:bg-brand-gold/5 shadow-2xs cursor-pointer">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    Add another catalog
                                </button>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                    Note for sales team (optional)
                                </label>
                                <textarea name="note" rows="2" placeholder="e.g. Delayed at port, new date expected Monday"
                                    class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">{{ old('note') }}</textarea>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-600 uppercase">
                                    Container Attachments
                                </label>
                                <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf"
                                    class="w-full text-xs text-zinc-500 py-2 px-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-dark file:text-white hover:file:bg-brand-darker file:cursor-pointer border border-zinc-200 rounded-xl bg-zinc-50/50 focus:outline-none">
                                <p class="mt-1 text-2xs text-zinc-400">Upload multiple images or PDF documents (max 1MB each).</p>
                            </div>
                        </div>

                        {{-- Modal Footer --}}
                        <div class="flex items-center justify-end gap-2.5 border-t border-zinc-100 bg-zinc-50/50 px-5 py-3.5 shrink-0">
                            <button type="button" data-close-modal
                                class="inline-flex items-center justify-center rounded-xl border border-zinc-200 bg-white px-4 py-2 text-xs font-semibold text-zinc-700 shadow-2xs hover:bg-zinc-50 transition cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-brand-dark px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker cursor-pointer">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                </svg>
                                Save &amp; publish
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- ======================================================== --}}
            {{-- EDIT CONTAINER MODAL                                     --}}
            {{-- ======================================================== --}}
            @if ($selectedContainer && (request()->filled('edit') || old('_method') === 'PUT'))
                @php
                    $editFormItems = old('items', $items->toArray());

                    $editFormItems = collect($editFormItems)
                        ->map(function ($item) {
                            $item = (array) $item;
                            $details = $item['colour_details'] ?? ($item['colours'] ?? []);

                            if (is_string($details)) {
                                $details = json_decode($details, true) ?? [];
                            }

                            if (empty($details)) {
                                $codes = $item['colour_codes'] ?? [];
                                if (is_string($codes)) {
                                    $codes = preg_split('/[-,]+/', $codes, -1, PREG_SPLIT_NO_EMPTY);
                                }
                                $details = collect($codes)
                                    ->map(fn($code) => [
                                        'colour_code' => $code,
                                        'meter' => '',
                                        'rolls' => $item['rolls'] ?? 1,
                                    ])
                                    ->values()
                                    ->all();
                            }

                            $item['colour_details'] = $details ?: [
                                ['colour_code' => '', 'meter' => '', 'rolls' => 1],
                            ];

                            return $item;
                        })
                        ->values()
                        ->all();
                @endphp

                <div id="editContainerModal"
                    class="container-modal fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6"
                    role="dialog" aria-modal="true" aria-labelledby="editContainerModalTitle">
                    {{-- Backdrop overlay --}}
                    <div class="modal-backdrop fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity" data-close-modal></div>

                    {{-- Modal card --}}
                    <div class="modal-card relative h-[92vh] max-h-[92vh] w-full max-w-2xl flex flex-col rounded-2xl border border-zinc-200/80 bg-white shadow-2xl shadow-zinc-950/40 overflow-hidden">
                        {{-- Header --}}
                        <div class="flex items-center justify-between border-b border-zinc-100 bg-zinc-50/80 backdrop-blur px-5 py-4 shrink-0">
                            <div class="flex items-center gap-3">
                                <div class="flex size-9 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-2xs">
                                    <svg class="size-4.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 id="editContainerModalTitle" class="text-base font-semibold text-zinc-900">Edit Container</h3>
                                        <span class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                            {{ $selectedContainer->container_no }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-zinc-400">
                                        Updated {{ $selectedContainer->updated_at ? $selectedContainer->updated_at->format('M d') : '—' }}
                                    </p>
                                </div>
                            </div>
                            <button type="button" data-close-modal
                                class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600 cursor-pointer"
                                aria-label="Close edit container dialog">
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        {{-- Form scroll body --}}
                        <form id="editContainerForm" method="POST" action="{{ route('admin.containers.update', $selectedContainer->id) }}"
                            enctype="multipart/form-data" class="flex flex-col min-h-0 flex-1">
                            @csrf
                            @method('PUT')

                            <div class="min-h-0 flex-1 overflow-y-scroll p-5 sm:p-6 space-y-4">
                                {{-- Validation Errors --}}
                                @if ($errors->any() && old('_method') === 'PUT')
                                    <div class="modal-validation-errors rounded-xl border border-rose-200 bg-rose-50 p-3.5 mb-4">
                                        <div class="flex items-start gap-2">
                                            <svg class="mt-0.5 size-5 shrink-0 text-rose-600" fill="none"
                                                viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                                            </svg>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-sm font-semibold text-rose-800">We couldn't save this container yet. Please check:</p>
                                                <ul class="mt-1 list-disc pl-4 space-y-1 text-xs text-rose-700">
                                                    @foreach ($friendlyValidationMessages as $message)
                                                        <li>{{ $message }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                        Container Number
                                    </label>
                                    <input type="text" name="container_no"
                                        value="{{ old('container_no', $selectedContainer->container_no) }}" required
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3.5 py-2.5 font-mono text-xs font-semibold text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                            Loading Date
                                        </label>
                                        <input type="date" name="loading_date"
                                            value="{{ old('loading_date', $selectedContainer->loading_date?->format('Y-m-d')) }}"
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    </div>

                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                            Shipment Status
                                        </label>
                                        <select name="status" required
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                            @foreach ([
                                                'ordered' => 'Ordered',
                                                'loading' => 'Loading',
                                                'at_sea' => 'At sea',
                                                'at_port' => 'At port',
                                                'arrived' => 'Arrived',
                                            ] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('status', $selectedContainer->status) === $value)>
                                                    {{ $label }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                    <div>
                                        <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                            <span>Arrival Date</span>
                                            <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                        </label>
                                        <input type="date" name="ETC_date"
                                            value="{{ old('ETC_date', $selectedContainer->ETC_date?->format('Y-m-d')) }}"
                                            required
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    </div>

                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                            Branch
                                        </label>
                                        <select name="branch" required
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                            <option value="">Select branch</option>
                                            @foreach ($branchOptions as $branch)
                                                <option value="{{ $branch->id }}" @selected((string) old('branch', $selectedContainer->branch ?? '') === (string) $branch->id)>
                                                    {{ $branch->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label class="mb-1.5 flex items-center justify-start gap-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                            <span>Status</span>
                                            <span class="text-rose-500 font-normal text-2xs normal-case">*</span>
                                        </label>
                                        <select name="is_active" required
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                            <option value="1" @selected((string) old('is_active', ($selectedContainer->is_active ?? true) ? '1' : '0') === '1')>Active</option>
                                            <option value="0" @selected((string) old('is_active', ($selectedContainer->is_active ?? true) ? '1' : '0') === '0')>Inactive</option>
                                        </select>
                                    </div>
                                </div>

                                {{-- Stock in this Container Section --}}
                                <div class="rounded-2xl border border-zinc-200 bg-zinc-50/40 p-4 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200/60 pb-3">
                                        <div class="flex items-center gap-2">
                                            <span class="flex size-6 items-center justify-center rounded-lg bg-brand-gold/15 text-brand-dark">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                                </svg>
                                            </span>
                                            <div>
                                                <span class="text-xs font-bold text-zinc-800 uppercase tracking-wide">Stock in this Container</span>
                                                <p class="text-2xs text-zinc-400">Add catalogs and colour details, or import from Excel spreadsheet</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            {{-- Excel Upload Button --}}
                                            <button type="button"
                                                class="upload-excel-btn inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 shadow-2xs transition hover:bg-emerald-100 hover:border-emerald-400 cursor-pointer"
                                                title="Upload Excel spreadsheet (.xlsx, .xls, .csv) with catalogs, color codes, meters and rolls">
                                                <svg class="size-3.5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m3.75 9v6m3-3H9m1.5-12H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                </svg>
                                                <span class="upload-btn-text">Upload Excel</span>
                                            </button>
                                            <input type="file" class="excel-file-input hidden" accept=".xlsx,.xls,.csv" />

                                            {{-- Download Template Button --}}
                                            <button type="button"
                                                class="download-template-btn inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 shadow-2xs transition hover:bg-zinc-50 hover:text-zinc-900 cursor-pointer"
                                                title="Download sample Excel file template">
                                                <svg class="size-3.5 text-zinc-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                                </svg>
                                                <span>Template</span>
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Status Banner for Excel Import --}}
                                    <div class="excel-status-banner hidden rounded-xl border p-3 text-xs transition"></div>

                                    {{-- Container Items --}}
                                    <div class="container-items space-y-3">
                                        @foreach ($editFormItems as $i => $item)
                                            <div class="catalog-line rounded-xl border border-zinc-200 bg-white p-3.5 shadow-2xs space-y-2.5">
                                                <div class="flex items-center justify-between gap-2">
                                                    <label class="text-xs font-semibold text-zinc-600 uppercase tracking-wide">Catalog</label>
                                                    <button type="button"
                                                        class="remove-catalog inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-600 transition hover:bg-rose-100 cursor-pointer">
                                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                        </svg>
                                                        Remove
                                                    </button>
                                                </div>

                                                <select name="items[{{ $i }}][catalog_id]" required
                                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:outline-none">
                                                    <option value="">Select catalog</option>
                                                    @foreach ($catalogs as $catalogOption)
                                                        <option value="{{ $catalogOption->id }}" @selected((string) ($item['catalog_id'] ?? '') === (string) $catalogOption->id)>
                                                            {{ $catalogOption->name }}
                                                        </option>
                                                    @endforeach
                                                </select>

                                                <div class="space-y-1.5">
                                                    <div class="grid items-center gap-2 px-0.5 text-2xs font-semibold tracking-wider text-zinc-400 uppercase"
                                                        style="grid-template-columns: 1fr 100px 90px 32px;">
                                                        <span style="font-size: 12px">Colour code</span>
                                                        <span style="font-size: 12px">Meter</span>
                                                        <span style="font-size: 12px">Rolls</span>
                                                        <span style="font-size: 12px"></span>
                                                    </div>

                                                    <div class="colour-rows space-y-1.5">
                                                        @foreach ($item['colour_details'] ?? [] as $j => $detail)
                                                            <div class="colour-line grid items-center gap-2"
                                                                style="grid-template-columns: 1fr 100px 90px 32px;">
                                                                <div>
                                                                    <input type="text"
                                                                        name="items[{{ $i }}][colours][{{ $j }}][colour_code]"
                                                                        value="{{ $detail['colour_code'] ?? '' }}"
                                                                        placeholder="e.g. 4" required
                                                                        class="w-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-mono font-medium text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                                </div>
                                                                <div>
                                                                    <input type="number"
                                                                        name="items[{{ $i }}][colours][{{ $j }}][meter]"
                                                                        value="{{ $detail['meter'] ?? '' }}"
                                                                        placeholder="Meter" min="0" step="0.01" required
                                                                        class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                                </div>
                                                                <div>
                                                                    <input type="number"
                                                                        name="items[{{ $i }}][colours][{{ $j }}][rolls]"
                                                                        value="{{ $detail['rolls'] ?? 1 }}"
                                                                        placeholder="Rolls" min="1" required
                                                                        class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs font-semibold tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none">
                                                                </div>
                                                                <div class="flex justify-center">
                                                                    <button type="button"
                                                                        class="remove-colour flex size-6 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
                                                                        title="Delete colour row">
                                                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                                                        </svg>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>

                                                    <button type="button"
                                                        class="add-colour flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed border-zinc-300 bg-zinc-50/50 py-1.5 text-xs font-semibold text-zinc-700 transition hover:border-brand-gold hover:bg-brand-gold/5 hover:text-brand-dark cursor-pointer">
                                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                                        </svg>
                                                        Add colour code
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    <button type="button"
                                        class="add-catalog-btn add-line flex w-full items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-zinc-300 bg-white py-2.5 text-xs font-semibold text-brand-dark transition hover:border-brand-gold hover:bg-brand-gold/5 shadow-2xs cursor-pointer">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                        </svg>
                                        + Add catalog
                                    </button>
                                </div>

                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                        Note for sales team (optional)
                                    </label>
                                    <textarea name="note" rows="2" placeholder="e.g. Delayed at port, new date expected Monday"
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">{{ old('note', $selectedContainer->note) }}</textarea>
                                </div>

                                {{-- Attachments section --}}
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                        Container Attachments
                                    </label>
                                    <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf"
                                        class="w-full text-xs text-zinc-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-dark file:text-white hover:file:bg-brand-darker file:cursor-pointer border border-zinc-200 rounded-xl bg-zinc-50/50 focus:outline-none">
                                    <p class="mt-1 text-xs text-zinc-400">Select images or PDF documents (max 1MB each).</p>

                                    @if ($selectedContainer->attachments->isNotEmpty())
                                        <div class="mt-3 space-y-1.5">
                                            <p class="text-xs font-semibold text-zinc-500 uppercase">Uploaded Files</p>
                                            <div class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 bg-white overflow-hidden">
                                                @foreach ($selectedContainer->attachments as $attachment)
                                                    <div class="flex items-center justify-between p-2.5 gap-2 text-xs">
                                                        <div class="flex items-center gap-2.5 min-w-0">
                                                            @if ($attachment->file_type === 'image')
                                                                <img src="{{ asset('storage/' . $attachment->file_path) }}"
                                                                    alt="{{ $attachment->original_name }}"
                                                                    class="size-9 rounded-lg object-cover ring-1 ring-zinc-200 shrink-0">
                                                            @else
                                                                <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600 ring-1 ring-red-100">
                                                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                                    </svg>
                                                                </div>
                                                            @endif
                                                            <div class="min-w-0">
                                                                <p class="font-medium text-zinc-800 truncate">{{ $attachment->original_name }}</p>
                                                                <p class="text-zinc-400 text-xs uppercase">{{ $attachment->file_type }}</p>
                                                            </div>
                                                        </div>
                                                        <div class="flex items-center gap-2 shrink-0">
                                                            <a href="{{ asset('storage/' . $attachment->file_path) }}" target="_blank"
                                                                class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 transition">
                                                                View
                                                            </a>
                                                            <a href="{{ asset('storage/' . $attachment->file_path) }}" download="{{ $attachment->original_name }}"
                                                                class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 transition">
                                                                Download
                                                            </a>
                                                            <label class="inline-flex items-center gap-1 text-xs text-rose-600 cursor-pointer">
                                                                <input type="checkbox" name="delete_attachments[]" value="{{ $attachment->id }}"
                                                                    class="rounded border-zinc-300 text-rose-600 focus:ring-rose-500">
                                                                <span>Remove</span>
                                                            </label>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Modal Footer --}}
                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 border-t border-zinc-100 bg-zinc-50/50 px-5 py-3.5 shrink-0">
                                <div>
                                    @if ($selectedContainer->status !== 'arrived')
                                        <button type="submit" form="markArrivedForm"
                                            class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-600 hover:text-white cursor-pointer">
                                            ✓ Mark arrived
                                        </button>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-1.5 text-xs font-semibold text-emerald-700">
                                            ✓ Arrived
                                            @if ($selectedContainer->arrived_at)
                                                {{-- · {{ $selectedContainer->arrived_at->format('d M Y, g:i A') }} --}}
                                                 · {{ $selectedContainer->arrived_at->copy()->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}
                                                @endif
                                        </span>
                                    @endif
                                </div>

                                <div class="flex items-center justify-end gap-2.5">
                                    <button type="button" data-close-modal
                                        class="inline-flex items-center justify-center rounded-xl border border-zinc-200 bg-white px-4 py-2 text-xs font-semibold text-zinc-700 shadow-2xs hover:bg-zinc-50 transition cursor-pointer">
                                        Cancel
                                    </button>
                                    <button type="submit"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-brand-dark px-5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker cursor-pointer">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                        Save &amp; publish
                                    </button>
                                </div>
                            </div>
                        </form>

                        @if ($selectedContainer->status !== 'arrived')
                            <form id="markArrivedForm" method="POST" action="{{ route('admin.containers.arrive', $selectedContainer->id) }}"
                                class="hidden" onsubmit="return confirm('Mark this container as arrived? ')">
                                @csrf
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Templates for dynamic catalog and colour additions --}}
    <template id="catalogLineTemplate">
        <div class="catalog-line rounded-xl border border-zinc-200 bg-white p-3.5 shadow-2xs space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <label class="text-xs font-semibold text-zinc-600 uppercase tracking-wide">Catalog</label>
                <button type="button"
                    class="remove-catalog inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-600 transition hover:bg-rose-100 cursor-pointer">
                    <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                    </svg>
                    Remove
                </button>
            </div>

            <select name="items[CATINDEX][catalog_id]" required
                class="w-full rounded-lg border border-zinc-200 bg-zinc-50/50 px-3 py-2 text-xs text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:outline-none">
                <option value="">Select catalog</option>
                @foreach ($catalogs as $catalogOption)
                    <option value="{{ $catalogOption->id }}">
                        {{ $catalogOption->name }}
                    </option>
                @endforeach
            </select>

            <div class="space-y-1.5">
                <div class="grid items-center gap-2 px-0.5 text-2xs font-semibold tracking-wider text-zinc-400 uppercase"
                    style="grid-template-columns: 1fr 100px 90px 32px;">
                    <span style="font-size: 12px">Colour code</span>
                    <span style="font-size: 12px">Meter</span>
                    <span style="font-size: 12px">Rolls</span>
                    <span style="font-size: 12px"></span>
                </div>

                <div class="colour-rows space-y-1.5">
                    <div class="colour-line grid items-center gap-2" style="grid-template-columns: 1fr 100px 90px 32px;">
                        <div>
                            <input type="text" name="items[CATINDEX][colours][0][colour_code]"
                                class="w-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-mono font-medium text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                                placeholder="e.g. 4" required>
                        </div>
                        <div>
                            <input type="number" name="items[CATINDEX][colours][0][meter]"
                                class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                                placeholder="Meter" min="0" step="0.01" required>
                        </div>
                        <div>
                            <input type="number" name="items[CATINDEX][colours][0][rolls]"
                                class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs font-semibold tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                                placeholder="Rolls" min="1" value="1" required>
                        </div>
                        <div class="flex justify-center">
                            <button type="button"
                                class="remove-colour flex size-6 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
                                title="Delete colour row">
                                <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <button type="button"
                    class="add-colour flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed border-zinc-300 bg-zinc-50/50 py-1.5 text-xs font-semibold text-zinc-700 transition hover:border-brand-gold hover:bg-brand-gold/5 hover:text-brand-dark cursor-pointer">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add colour code
                </button>
            </div>
        </div>
    </template>

    <template id="colourLineTemplate">
        <div class="colour-line grid items-center gap-2" style="grid-template-columns: 1fr 100px 90px 32px;">
            <div>
                <input type="text" name="items[CATINDEX][colours][COLORINDEX][colour_code]"
                    class="w-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-mono font-medium text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                    placeholder="e.g. 4" required>
            </div>
            <div>
                <input type="number" name="items[CATINDEX][colours][COLORINDEX][meter]"
                    class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                    placeholder="Meter" min="0" step="0.01" required>
            </div>
            <div>
                <input type="number" name="items[CATINDEX][colours][COLORINDEX][rolls]"
                    class="w-full rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-xs font-semibold tabular-nums text-zinc-800 transition focus:border-brand-gold focus:ring-1 focus:ring-brand-gold/30 focus:outline-none"
                    placeholder="Rolls" min="1" value="1" required>
            </div>
            <div class="flex justify-center">
                <button type="button"
                    class="remove-colour flex size-6 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
                    title="Delete colour row">
                    <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </template>

    {{-- SheetJS Library & Globals --}}
    <script src="{{ asset('vendor/xlsx/xlsx.full.min.js') }}"></script>
    <script>
        window.__availableCatalogs = @json($catalogs);
        window.__parseExcelUrl = "{{ route('admin.containers.parse-excel') }}";
        window.__csrfToken = "{{ csrf_token() }}";
    </script>

    {{-- Modal & Excel Handler Scripts --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const addContainerModal = document.getElementById('addContainerModal');
            const editContainerModal = document.getElementById('editContainerModal');
            const openAddBtn = document.getElementById('openAddContainerBtn');
            const catalogTemplate = document.getElementById('catalogLineTemplate');
            const colourTemplate = document.getElementById('colourLineTemplate');

            // -----------------------------------------------------------------
            // MODAL CONTROLS (Open, Close, Escape, Backdrop Click, URL Clean)
            // -----------------------------------------------------------------
            function resetAddContainerForm() {
                if (!addContainerModal) return;
                const form = addContainerModal.querySelector('form');
                if (form) {
                    form.reset();

                    const containerNoInput = form.querySelector('input[name="container_no"]');
                    if (containerNoInput) containerNoInput.value = '';

                    const loadingDateInput = form.querySelector('input[name="loading_date"]');
                    if (loadingDateInput) loadingDateInput.value = '';

                    const etcDateInput = form.querySelector('input[name="ETC_date"]');
                    if (etcDateInput) etcDateInput.value = '';

                    const noteInput = form.querySelector('textarea[name="note"]');
                    if (noteInput) noteInput.value = '';

                    const statusSelect = form.querySelector('select[name="status"]');
                    if (statusSelect) statusSelect.value = 'ordered';

                    const branchSelect = form.querySelector('select[name="branch"]');
                    if (branchSelect) branchSelect.value = '';

                    const activeSelect = form.querySelector('select[name="is_active"]');
                    if (activeSelect) activeSelect.value = '1';

                    const fileInput = form.querySelector('input[name="attachments[]"]');
                    if (fileInput) fileInput.value = '';

                    const excelInput = form.querySelector('.excel-file-input');
                    if (excelInput) excelInput.value = '';
                }

                const itemsContainer = addContainerModal.querySelector('.container-items');
                if (itemsContainer && catalogTemplate) {
                    itemsContainer.innerHTML = catalogTemplate.innerHTML.replaceAll('CATINDEX', '0');
                }

                const banner = addContainerModal.querySelector('.excel-status-banner');
                if (banner) {
                    banner.className = 'excel-status-banner hidden rounded-xl border p-3 text-xs transition';
                    banner.innerHTML = '';
                }

                const errorBanners = addContainerModal.querySelectorAll('.modal-validation-errors');
                errorBanners.forEach(function(b) { b.remove(); });

                const scrollContainer = addContainerModal.querySelector('.overflow-y-scroll');
                if (scrollContainer) {
                    scrollContainer.scrollTop = 0;
                }
            }

            function openModal(modal) {
                if (!modal) return;
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
                if (firstInput) {
                    setTimeout(() => firstInput.focus(), 80);
                }
            }

            function closeModal(modal) {
                if (!modal) return;
                modal.classList.add('hidden');
                const anyOpen = document.querySelectorAll('.container-modal:not(.hidden)').length > 0;
                if (!anyOpen) {
                    document.body.classList.remove('overflow-hidden');
                }

                if (modal === addContainerModal) {
                    resetAddContainerForm();
                }

                // Clean ?create or ?edit from URL query string smoothly
                if (window.history && window.history.replaceState) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('create');
                    url.searchParams.delete('edit');
                    window.history.replaceState(null, '', url.pathname + (url.search ? url.search : ''));
                }
            }

            if (openAddBtn && addContainerModal) {
                openAddBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    resetAddContainerForm();
                    openModal(addContainerModal);
                });
            }

            document.querySelectorAll('[data-close-modal]').forEach(function(el) {
                el.addEventListener('click', function(e) {
                    e.preventDefault();
                    const modal = el.closest('.container-modal');
                    closeModal(modal);
                });
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    const openModalEl = document.querySelector('.container-modal:not(.hidden)');
                    if (openModalEl) {
                        closeModal(openModalEl);
                    }
                }
            });

            // Ensure body scroll lock if any modal is open on initial page render
            if (document.querySelector('.container-modal:not(.hidden)')) {
                document.body.classList.add('overflow-hidden');
            }

            // -----------------------------------------------------------------
            // DYNAMIC CATALOG & COLOUR ROWS
            // -----------------------------------------------------------------
            function getNextCatalogIndex(itemsContainer) {
                const names = Array.from(itemsContainer.querySelectorAll('[name]'));
                const indexes = names.map(el => {
                    const match = el.name.match(/^items\[(\d+)\]/);
                    return match ? Number(match[1]) : -1;
                });
                return Math.max(-1, ...indexes) + 1;
            }

            function getNextColourIndex(catalogLine) {
                const names = Array.from(catalogLine.querySelectorAll('[name]'));
                const indexes = names.map(el => {
                    const match = el.name.match(/\[colours\]\[(\d+)\]/);
                    return match ? Number(match[1]) : -1;
                });
                return Math.max(-1, ...indexes) + 1;
            }

            document.querySelectorAll('.add-catalog-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const modal = btn.closest('.container-modal');
                    const itemsContainer = modal ? modal.querySelector('.container-items') : null;
                    if (!itemsContainer || !catalogTemplate) return;

                    const catIndex = getNextCatalogIndex(itemsContainer);
                    const html = catalogTemplate.innerHTML.replaceAll('CATINDEX', catIndex);
                    itemsContainer.insertAdjacentHTML('beforeend', html);
                });
            });

            document.addEventListener('click', function(event) {
                const addColourBtn = event.target.closest('.add-colour');
                const removeColourBtn = event.target.closest('.remove-colour');
                const removeCatalogBtn = event.target.closest('.remove-catalog');

                if (addColourBtn) {
                    const catalogLine = addColourBtn.closest('.catalog-line');
                    if (!catalogLine || !colourTemplate) return;

                    const selectEl = catalogLine.querySelector('select[name$="[catalog_id]"]');
                    if (!selectEl) return;

                    const match = selectEl.name.match(/^items\[(\d+)\]/);
                    if (!match) return;

                    const catIndex = match[1];
                    const colIndex = getNextColourIndex(catalogLine);

                    const html = colourTemplate.innerHTML
                        .replaceAll('CATINDEX', catIndex)
                        .replaceAll('COLORINDEX', colIndex);

                    const colourRows = catalogLine.querySelector('.colour-rows');
                    if (colourRows) {
                        colourRows.insertAdjacentHTML('beforeend', html);
                    }
                }

                if (removeColourBtn) {
                    const catalogLine = removeColourBtn.closest('.catalog-line');
                    if (!catalogLine) return;
                    const rows = catalogLine.querySelectorAll('.colour-line');
                    if (rows.length <= 1) {
                        alert('Each catalog must have at least one colour code row.');
                        return;
                    }
                    removeColourBtn.closest('.colour-line').remove();
                }

                if (removeCatalogBtn) {
                    const itemsContainer = removeCatalogBtn.closest('.container-items');
                    if (!itemsContainer) return;
                    const catalogLines = itemsContainer.querySelectorAll('.catalog-line');
                    if (catalogLines.length <= 1) {
                        alert('At least one catalog entry is required.');
                        return;
                    }
                    removeCatalogBtn.closest('.catalog-line').remove();
                }
            });

            // -----------------------------------------------------------------
            // EXCEL FILE IMPORT & PARSER
            // -----------------------------------------------------------------
            const availableCatalogs = window.__availableCatalogs || [];

            function normalizeStr(str) {
                return String(str || '').toLowerCase().replace(/[^a-z0-9]/g, '');
            }

            function matchCatalog(rawCatalog) {
                const raw = String(rawCatalog || '').trim();
                if (!raw) return null;

                const rawLower = raw.toLowerCase();
                const rawNorm = normalizeStr(raw);

                // 1. Exact name match
                let found = availableCatalogs.find(c => c.name.trim().toLowerCase() === rawLower);
                if (found) return found;

                // 2. Normalized name match
                found = availableCatalogs.find(c => normalizeStr(c.name) === rawNorm);
                if (found) return found;

                // 3. Exact ID match (if numeric)
                if (/^\d+$/.test(raw)) {
                    found = availableCatalogs.find(c => String(c.id) === raw);
                    if (found) return found;
                }

                // 4. Substring inclusion match
                found = availableCatalogs.find(c => {
                    const cNorm = normalizeStr(c.name);
                    return cNorm && rawNorm && (cNorm.includes(rawNorm) || rawNorm.includes(cNorm));
                });

                return found || null;
            }

            function parseSpreadsheetRows(rows) {
                if (!rows || rows.length === 0) return null;

                // Detect headers
                let catCol = -1;
                let colCol = -1;
                let meterCol = -1;
                let rollsCol = -1;
                let headerRowIdx = -1;

                for (let r = 0; r < Math.min(5, rows.length); r++) {
                    const row = rows[r];
                    if (!Array.isArray(row)) continue;

                    row.forEach((cell, idx) => {
                        const txt = String(cell || '').trim().toLowerCase();
                        if (catCol === -1 && /^(catalog|catalogue|item|design)/i.test(txt)) catCol = idx;
                        if (colCol === -1 && /^(colou?r.*code|colou?r|shade|code)/i.test(txt)) colCol = idx;
                        if (meterCol === -1 && /^(meter|meters|mtr|length)/i.test(txt)) meterCol = idx;
                        if (rollsCol === -1 && /^(roll|rolls|qty|quantity|pcs|pieces|count)/i.test(txt)) rollsCol = idx;
                    });

                    if (catCol !== -1 || colCol !== -1) {
                        headerRowIdx = r;
                        break;
                    }
                }

                if (catCol === -1) catCol = 0;
                if (colCol === -1) colCol = 1;
                if (meterCol === -1) meterCol = 2;
                if (rollsCol === -1) rollsCol = 3;

                const startIdx = headerRowIdx !== -1 ? headerRowIdx + 1 : 0;
                const grouped = {};
                let totalColours = 0;
                let totalRolls = 0;

                for (let i = startIdx; i < rows.length; i++) {
                    const row = rows[i];
                    if (!row || !Array.isArray(row)) continue;

                    const rawCat = String(row[catCol] !== undefined ? row[catCol] : '').trim();
                    const rawColor = String(row[colCol] !== undefined ? row[colCol] : '').trim();
                    const rawMeter = row[meterCol];
                    const rawRolls = row[rollsCol];

                    // Skip empty rows
                    if (!rawCat && !rawColor) continue;
                    if (!rawColor) continue;

                    let meter = parseFloat(rawMeter);
                    if (isNaN(meter) || meter < 0) meter = 0;

                    let rolls = parseInt(rawRolls, 10);
                    if (isNaN(rolls) || rolls < 1) rolls = 1;

                    const matched = matchCatalog(rawCat);
                    const groupKey = matched ? ('id_' + matched.id) : ('raw_' + normalizeStr(rawCat || 'unknown'));

                    if (!grouped[groupKey]) {
                        grouped[groupKey] = {
                            catalog_id: matched ? matched.id : '',
                            catalog_name: matched ? matched.name : rawCat,
                            raw_name: rawCat,
                            matched: Boolean(matched),
                            colours: []
                        };
                    }

                    grouped[groupKey].colours.push({
                        colour_code: rawColor,
                        meter: meter,
                        rolls: rolls
                    });

                    totalColours++;
                    totalRolls += rolls;
                }

                const items = Object.values(grouped);
                if (items.length === 0) return null;

                return {
                    items: items,
                    summary: {
                        catalogs_count: items.length,
                        colours_count: totalColours,
                        rolls_count: totalRolls
                    }
                };
            }

            function loadDataIntoContainerItems(parsedData, modal, filename) {
                const itemsContainer = modal.querySelector('.container-items');
                const banner = modal.querySelector('.excel-status-banner');
                if (!itemsContainer || !parsedData || !parsedData.items) return;

                // Check if current items have user data
                const currentLines = itemsContainer.querySelectorAll('.catalog-line');
                let hasExistingData = false;

                if (currentLines.length > 0) {
                    currentLines.forEach(line => {
                        const sel = line.querySelector('select[name$="[catalog_id]"]');
                        const code = line.querySelector('input[name*="[colour_code]"]');
                        if ((sel && sel.value) || (code && code.value.trim() !== '')) {
                            hasExistingData = true;
                        }
                    });
                }

                let replace = true;
                if (hasExistingData) {
                    replace = confirm(
                        'Found ' + parsedData.items.length + ' catalog(s) and ' +
                        parsedData.summary.colours_count + ' colour row(s) in "' + filename + '".\n\n' +
                        'Click OK to REPLACE the current stock entries.\n' +
                        'Click Cancel to APPEND to existing entries.'
                    );
                }

                if (replace) {
                    itemsContainer.innerHTML = '';
                }

                let catIndex = getNextCatalogIndex(itemsContainer);
                let unmatchedList = [];

                parsedData.items.forEach(catGroup => {
                    const catHtml = catalogTemplate.innerHTML.replaceAll('CATINDEX', catIndex);
                    itemsContainer.insertAdjacentHTML('beforeend', catHtml);

                    const newlyAdded = itemsContainer.lastElementChild;
                    const selectEl = newlyAdded.querySelector('select[name$="[catalog_id]"]');

                    if (catGroup.matched && catGroup.catalog_id && selectEl) {
                        selectEl.value = String(catGroup.catalog_id);
                    } else if (selectEl) {
                        selectEl.value = '';
                        unmatchedList.push(catGroup.raw_name || 'Unnamed');
                        // Add an alert badge below the select
                        const warningEl = document.createElement('div');
                        warningEl.className = 'text-2xs font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1 mt-1 flex items-center gap-1.5';
                        warningEl.innerHTML = '<svg class="size-3.5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>' +
                            '<span>Excel: "<strong>' + (catGroup.raw_name || 'Unknown') + '</strong>" could not be matched automatically. Please select from the dropdown.</span>';
                        selectEl.parentNode.insertBefore(warningEl, selectEl.nextSibling);
                    }

                    const colourRowsContainer = newlyAdded.querySelector('.colour-rows');
                    if (colourRowsContainer) {
                        colourRowsContainer.innerHTML = '';
                        catGroup.colours.forEach((c, colIdx) => {
                            const cHtml = colourTemplate.innerHTML
                                .replaceAll('CATINDEX', catIndex)
                                .replaceAll('COLORINDEX', colIdx);
                            colourRowsContainer.insertAdjacentHTML('beforeend', cHtml);

                            const rowEl = colourRowsContainer.lastElementChild;
                            const codeInput = rowEl.querySelector('input[name*="[colour_code]"]');
                            const meterInput = rowEl.querySelector('input[name*="[meter]"]');
                            const rollsInput = rowEl.querySelector('input[name*="[rolls]"]');

                            if (codeInput) codeInput.value = c.colour_code;
                            if (meterInput) meterInput.value = c.meter;
                            if (rollsInput) rollsInput.value = c.rolls;
                        });
                    }

                    catIndex++;
                });

                if (banner) {
                    banner.classList.remove('hidden', 'bg-rose-50', 'border-rose-200', 'text-rose-800', 'bg-emerald-50', 'border-emerald-200', 'text-emerald-800');
                    banner.classList.add('bg-emerald-50', 'border-emerald-200', 'text-emerald-800');

                    let msg = '<strong>✓ Excel Loaded Successfully:</strong> ' +
                        parsedData.items.length + ' catalog(s) with ' +
                        parsedData.summary.colours_count + ' colour row(s) (total ' +
                        parsedData.summary.rolls_count + ' rolls) loaded from "<em>' + filename + '</em>". ' +
                        'All values are editable below before saving.';

                    if (unmatchedList.length > 0) {
                        msg += '<div class="mt-1 font-semibold text-amber-800">⚠️ Note: ' +
                            unmatchedList.length + ' catalog(s) (' + unmatchedList.join(', ') +
                            ') require manual selection from the catalog dropdown.</div>';
                    }

                    banner.innerHTML = msg;
                }
            }

            async function handleExcelFile(file, modal) {
                if (!file || !modal) return;
                const banner = modal.querySelector('.excel-status-banner');
                const btn = modal.querySelector('.upload-excel-btn');
                const btnText = btn ? btn.querySelector('.upload-btn-text') : null;
                const originalText = btnText ? btnText.textContent : 'Upload Excel';

                if (btnText) btnText.textContent = 'Reading...';
                if (btn) btn.disabled = true;

                try {
                    let parsedResult = null;

                    // Try Client-Side SheetJS first
                    if (window.XLSX && typeof window.XLSX.read === 'function') {
                        try {
                            const buffer = await file.arrayBuffer();
                            const workbook = window.XLSX.read(buffer, { type: 'array' });
                            const sheetName = workbook.SheetNames[0];
                            const worksheet = workbook.Sheets[sheetName];
                            const rawRows = window.XLSX.utils.sheet_to_json(worksheet, { header: 1, defval: '' });
                            parsedResult = parseSpreadsheetRows(rawRows);
                        } catch (clientErr) {
                            console.warn('Client-side XLSX parse failed, falling back to server...', clientErr);
                        }
                    }

                    // Fallback to Server-Side API endpoint if client parsing didn't produce items
                    if (!parsedResult || !parsedResult.items || parsedResult.items.length === 0) {
                        const formData = new FormData();
                        formData.append('file', file);

                        const response = await fetch(window.__parseExcelUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': window.__csrfToken,
                                'Accept': 'application/json'
                            },
                            body: formData
                        });

                        const json = await response.json();
                        if (response.ok && json.success) {
                            parsedResult = json;
                        } else {
                            throw new Error(json.message || 'Server could not parse the spreadsheet file.');
                        }
                    }

                    if (parsedResult && parsedResult.items && parsedResult.items.length > 0) {
                        loadDataIntoContainerItems(parsedResult, modal, file.name);
                    } else {
                        throw new Error('No valid catalog colour rows found in file.');
                    }
                } catch (err) {
                    console.error('Excel import error:', err);
                    if (banner) {
                        banner.classList.remove('hidden', 'bg-emerald-50', 'border-emerald-200', 'text-emerald-800');
                        banner.classList.add('bg-rose-50', 'border-rose-200', 'text-rose-800');
                        banner.innerHTML = '<strong>❌ Upload Failed:</strong> ' + (err.message || 'Failed to process spreadsheet.');
                    }
                } finally {
                    if (btnText) btnText.textContent = originalText;
                    if (btn) btn.disabled = false;
                }
            }

            // Wire up Upload buttons in all container modals
            document.querySelectorAll('.upload-excel-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const modal = btn.closest('.container-modal');
                    if (!modal) return;
                    const fileInput = modal.querySelector('.excel-file-input');
                    if (fileInput) {
                        fileInput.value = '';
                        fileInput.click();
                    }
                });
            });

            document.querySelectorAll('.excel-file-input').forEach(input => {
                input.addEventListener('change', function() {
                    const modal = input.closest('.container-modal');
                    if (input.files && input.files[0] && modal) {
                        handleExcelFile(input.files[0], modal);
                    }
                });
            });

            // -----------------------------------------------------------------
            // DOWNLOAD EXCEL TEMPLATE
            // -----------------------------------------------------------------
            document.querySelectorAll('.download-template-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const sampleRows = [
                        ['Catalog', 'Colour Code', 'Meter', 'Rolls'],
                        ['CAT - 244', '01', 50.00, 2],
                        ['CAT - 244', '02', 45.50, 1],
                        ['CAT - 243', '05', 60.00, 3],
                        ['CAT - 246', '12', 30.00, 5],
                    ];

                    if (window.XLSX && typeof window.XLSX.utils !== 'undefined') {
                        const ws = window.XLSX.utils.aoa_to_sheet(sampleRows);
                        ws['!cols'] = [{ wch: 18 }, { wch: 14 }, { wch: 12 }, { wch: 10 }];
                        const wb = window.XLSX.utils.book_new();
                        window.XLSX.utils.book_append_sheet(wb, ws, 'Container Stock');
                        window.XLSX.writeFile(wb, 'container_catalog_stock_template.xlsx');
                    } else {
                        // CSV fallback
                        const csvContent = sampleRows.map(r => r.join(',')).join('\n');
                        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                        const link = document.createElement('a');
                        link.href = URL.createObjectURL(blob);
                        link.setAttribute('download', 'container_catalog_stock_template.csv');
                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);
                    }
                });
            });

            // -----------------------------------------------------------------
            // AJAX FORM SUBMISSIONS (Stay on form when validation fails)
            // -----------------------------------------------------------------
            const validationAttributePatterns = [
                [/items\.\d+\.colours\.\d+\.colour_code/g, 'colour code'],
                [/items\.\d+\.colours\.\d+\.meter/g, 'meter amount'],
                [/items\.\d+\.colours\.\d+\.rolls/g, 'roll quantity'],
                [/items\.\d+\.catalog_id/g, 'catalog selection'],
                [/items\.\d+\.colours/g, 'colour details'],
                [/items\.\d+/g, 'stock item'],
                [/attachments\.\d+/g, 'attachment'],
                [/delete_attachments\.\d+/g, 'selected attachment'],
                [/container_no/g, 'container number'],
                [/loading_date/g, 'loading date'],
                [/ETC[_ ]date/gi, 'arrival date'],
                [/branch/g, 'branch'],
                [/is_active/g, 'status'],
                [/status/g, 'container status'],
                [/items/g, 'stock items'],
            ];

            function escapeHtml(str) {
                const div = document.createElement('div');
                div.textContent = str;
                return div.innerHTML;
            }

            function formatValidationErrors(errors, form) {
                const friendlyList = [];
                const seen = new Set();

                Object.keys(errors).forEach(function(key) {
                    const messages = errors[key] || [];
                    messages.forEach(function(msg) {
                        let message = msg;

                        const dupMatch = key.match(/^items\.(\d+)\.catalog_id$/);
                        if (dupMatch && message.includes('has a duplicate value')) {
                            const catSelect = form.querySelector('select[name="items[' + dupMatch[1] + '][catalog_id]"]');
                            let catalogName = '';
                            if (catSelect && catSelect.value) {
                                const found = (window.__availableCatalogs || []).find(function(c) {
                                    return String(c.id) === String(catSelect.value);
                                });
                                if (found) {
                                    catalogName = found.name;
                                } else if (catSelect.selectedOptions && catSelect.selectedOptions[0]) {
                                    catalogName = catSelect.selectedOptions[0].textContent.trim();
                                }
                            }
                            if (catalogName && catalogName !== 'Select catalog') {
                                message = 'The catalog "' + catalogName + '" is selected more than once.';
                            }
                        }

                        validationAttributePatterns.forEach(function(pair) {
                            message = message.replace(pair[0], pair[1]);
                        });
                        message = message.replace(/ field/g, '');

                        if (!seen.has(message)) {
                            seen.add(message);
                            friendlyList.push(message);
                        }
                    });
                });

                return friendlyList;
            }

            function showModalErrors(modal, errorMessages) {
                if (!modal || !errorMessages.length) return;

                let errorBox = modal.querySelector('.modal-validation-errors');
                const scrollContainer = modal.querySelector('.overflow-y-scroll');

                if (!errorBox) {
                    errorBox = document.createElement('div');
                    errorBox.className = 'modal-validation-errors rounded-xl border border-rose-200 bg-rose-50 p-3.5 mb-4';
                    if (scrollContainer) {
                        scrollContainer.insertAdjacentElement('afterbegin', errorBox);
                    }
                }

                const title = modal.id === 'editContainerModal'
                    ? "We couldn't save the container. Please check the following:"
                    : "We couldn't save this container yet. Please check:";

                const itemsHtml = errorMessages.map(function(msg) {
                    return '<li>' + escapeHtml(msg) + '</li>';
                }).join('');

                errorBox.innerHTML = `
                    <div class="flex items-start gap-2">
                        <svg class="mt-0.5 size-5 shrink-0 text-rose-600" fill="none"
                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-rose-800">${title}</p>
                            <ul class="mt-1 list-disc pl-4 space-y-1 text-xs text-rose-700">
                                ${itemsHtml}
                            </ul>
                        </div>
                    </div>
                `;
                errorBox.classList.remove('hidden');

                if (scrollContainer) {
                    scrollContainer.scrollTop = 0;
                }
            }

            function setupAjaxForm(form, modal) {
                if (!form || !modal) return;

                form.addEventListener('submit', async function(e) {
                    e.preventDefault();

                    // Native browser constraint validation first
                    if (!form.checkValidity()) {
                        form.reportValidity();
                        return;
                    }

                    const submitBtn = form.querySelector('button[type="submit"]');
                    const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = `
                            <svg class="size-4 animate-spin inline-block mr-1.5 text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            <span>Saving…</span>
                        `;
                    }

                    // Clear previous errors
                    const previousErrors = modal.querySelectorAll('.modal-validation-errors');
                    previousErrors.forEach(function(b) { b.remove(); });

                    try {
                        const formData = new FormData(form);
                        const response = await fetch(form.action, {
                            method: 'POST',
                            body: formData,
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                            }
                        });

                        if (response.status === 422) {
                            // Validation failed - remain on form
                            const data = await response.json();
                            const friendly = formatValidationErrors(data.errors || {}, form);
                            showModalErrors(modal, friendly.length ? friendly : [data.message || 'Please check the entered details.']);

                            if (submitBtn) {
                                submitBtn.disabled = false;
                                submitBtn.innerHTML = originalBtnHtml;
                            }
                            return;
                        }

                        if (!response.ok) {
                            let msg = 'Failed to save container. Please check the details and try again.';
                            try {
                                const data = await response.json();
                                if (data.message) msg = data.message;
                            } catch (_) {}
                            showModalErrors(modal, [msg]);

                            if (submitBtn) {
                                submitBtn.disabled = false;
                                submitBtn.innerHTML = originalBtnHtml;
                            }
                            return;
                        }

                        // Success!
                        let redirectUrl = window.location.pathname;
                        try {
                            const data = await response.json();
                            if (data.redirect) {
                                redirectUrl = data.redirect;
                            }
                        } catch (_) {
                            if (response.url) {
                                redirectUrl = response.url;
                            }
                        }

                        window.location.href = redirectUrl;
                    } catch (err) {
                        console.error(err);
                        showModalErrors(modal, ['A network error occurred. Please try again.']);
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalBtnHtml;
                        }
                    }
                });
            }

            const addContainerForm = document.getElementById('addContainerForm');
            if (addContainerForm && addContainerModal) {
                setupAjaxForm(addContainerForm, addContainerModal);
            }

            const editContainerForm = document.getElementById('editContainerForm');
            if (editContainerForm && editContainerModal) {
                setupAjaxForm(editContainerForm, editContainerModal);
            }

            // Dismiss flash alerts
            const alerts = document.querySelectorAll('[data-dismissible-alert]');
            alerts.forEach(function(alert) {
                setTimeout(function() {
                    alert.style.transition = 'opacity 0.5s ease';
                    alert.style.opacity = '0';
                    setTimeout(function() {
                        alert.remove();
                    }, 500);
                }, 5000);
            });
        });
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const masterToggles = document.querySelectorAll('[data-container-toggle]');
            const sectionButtons = document.querySelectorAll('[data-container-section]');

            if (!masterToggles.length && !sectionButtons.length) {
                return;
            }

            const lineGroups = {
                catalog: ['catalog', 'colour', 'meter', 'rolls'],
                attachments: ['attachment'],
            };

            const sectionNames = ['catalog', 'note', 'attachments'];

            function sectionButton(containerId, section) {
                return document.querySelector(
                    '[data-container-section="' + section + '"][data-container-id="' + containerId + '"]'
                );
            }

            function isSectionExpanded(containerId, section) {
                const button = sectionButton(containerId, section);

                return button ? button.getAttribute('aria-expanded') === 'true' : false;
            }

            function syncMasterToggle(containerId) {
                const expanded = sectionNames.some(function(section) {
                    return isSectionExpanded(containerId, section);
                });

                document.querySelectorAll('[data-container-toggle="' + containerId + '"]').forEach(function(
                toggle) {
                    toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                    toggle.setAttribute('aria-label', expanded ? 'Collapse details' : 'Expand details');
                    toggle.setAttribute('title', expanded ? 'Collapse details' : 'Expand details');

                    const icon = toggle.querySelector('svg');

                    if (icon) {
                        icon.classList.toggle('rotate-180', expanded);
                    }
                });
            }

            function setSectionState(containerId, section, expanded) {
                (lineGroups[section] || []).forEach(function(group) {
                    const hideAllWhenCollapsed = group === 'attachment';

                    document.querySelectorAll('[data-container-' + group + '-line="' + containerId + '"]')
                        .forEach(function(line, index) {
                            const isPreviewLine = !hideAllWhenCollapsed && index === 0;

                            line.classList.toggle('hidden', !expanded && !isPreviewLine);
                        });
                });

                if (section === 'note') {
                    document.querySelectorAll('[data-container-note="' + containerId + '"]').forEach(function(
                    note) {
                        note.classList.toggle('line-clamp-1', !expanded);
                    });
                }

                document.querySelectorAll(
                    '[data-container-section="' + section + '"][data-container-id="' + containerId + '"]'
                ).forEach(function(button) {
                    button.setAttribute('aria-expanded', expanded ? 'true' : 'false');

                    const label = button.querySelector('[data-container-section-label]');

                    if (label) {
                        label.textContent = expanded ? 'Show less' : button.dataset.collapsedLabel;
                    }
                });

                syncMasterToggle(containerId);
            }

            function toggleAllSections(containerId) {
                const nextState = !sectionNames.some(function(section) {
                    return isSectionExpanded(containerId, section);
                });

                sectionNames.forEach(function(section) {
                    setSectionState(containerId, section, nextState);
                });
            }

            sectionButtons.forEach(function(button) {
                button.addEventListener('click', function() {
                    toggleAllSections(button.dataset.containerId);
                });
            });

            masterToggles.forEach(function(toggle) {
                toggle.addEventListener('click', function() {
                    toggleAllSections(toggle.dataset.containerToggle);
                });
            });
        });
    </script>
@endsection
