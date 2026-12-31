@extends('layouts.admin')

@section('title', 'Dashboard')
@section('subtitle', 'Welcome back, ' . (auth()->user()->name ?? 'Admin') . '. Here\'s what\'s happening today.')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    @vite('resources/js/dashboard.js')
@endpush

@section('content')
    @php
        $enabledWidgets = $enabledWidgets ?? [
            'stats',
            'visits_trend',
            'regions',
            'recent_visits',
            'recent_dispatches',
            'top_salesmen',
            'stock_alerts',
            'activity',
            'customer_map',
            'active_salesmen',
        ];
        $show = fn(string $key): bool => in_array($key, $enabledWidgets, true);

        $stats = $stats ?? [];
        $visitsTrend = $visitsTrend ?? [];
        $regions = $regions ?? [];
        $recentVisits = $recentVisits ?? [];
        $recentDispatches = $recentDispatches ?? [];
        $topSalesmen = $topSalesmen ?? [];
        $stockAlerts = $stockAlerts ?? [];
        $activity = $activity ?? [];
        $customerLocations = $customerLocations ?? ['total' => 0, 'plotted' => 0, 'groups' => [], 'points' => []];
        $visitsToday = $visitsToday ?? 0;
        $salesmen = $salesmen ?? [];

        $levelVariants = [
            'Critical' => 'danger',
            'Low' => 'warning',
        ];

        $visitTypeMeta = [
            'distribution' => ['label' => 'Distribution', 'variant' => 'gold'],
            'new_customer' => ['label' => 'New Customer', 'variant' => 'success'],
            'follow_up' => ['label' => 'Visit', 'variant' => 'neutral'],
        ];

        $avatarPalette = [
            'bg-sky-500/10 text-sky-600',
            'bg-violet-500/10 text-violet-600',
            'bg-emerald-500/10 text-emerald-600',
            'bg-amber-500/10 text-amber-600',
            'bg-rose-500/10 text-rose-600',
        ];

        $initials = function (?string $name): string {
            $name = trim((string) $name);
            if ($name === '') {
                return '?';
            }
            $parts = preg_split('/\s+/', $name);
            $first = mb_substr($parts[0], 0, 1);
            $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';

            return mb_strtoupper($first . $last);
        };

        $trendLabels = collect($visitsTrend)->pluck('day');
        $trendValues = collect($visitsTrend)->pluck('value');
        $weekTotal = $trendValues->sum();
        $weekAvg = $trendValues->isNotEmpty() ? round($weekTotal / $trendValues->count(), 1) : 0;
        $bestDay = collect($visitsTrend)->sortByDesc('value')->first();

        // Validated categorical palette (blue, orange, aqua, violet) — passes CVD/normal-vision
        // all-pairs checks for up to 4 identity slots on a scatter-style map. A 5th+ group
        // folds to neutral gray rather than reusing a hue.
        $groupPalette = ['#2a78d6', '#eb6834', '#1baf7a', '#4a3aa7'];
        $groupFallbackColor = '#71717a';
        $groupColors = collect($customerLocations['groups'] ?? [])
            ->values()
            ->mapWithKeys(fn($group, $index) => [$group['id'] => $groupPalette[$index] ?? $groupFallbackColor]);
    @endphp

    <div id="dashboard-app" class="mx-auto max-w-[1600px] space-y-6">
        {{-- Welcome banner (dark hero matching modern admin template) --}}
        <div
            class="relative animate-fade-up overflow-hidden rounded-2xl bg-linear-to-br from-brand-sidebar via-brand-dark to-brand-maroon p-5 shadow-xl shadow-brand-dark/20 sm:p-6 2xl:p-7">
            <div class="pointer-events-none absolute inset-0 opacity-40"
                style="background-image:
                    linear-gradient(rgba(255,255,255,0.04) 1px, transparent 1px),
                    linear-gradient(90deg, rgba(255,255,255,0.04) 1px, transparent 1px);
                    background-size: 28px 28px;">
            </div>
            <div class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-brand-gold/15 blur-3xl">
            </div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 size-64 rounded-full bg-brand-maroon/40 blur-3xl">
            </div>

            <div class="relative flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between lg:gap-8">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-2.5 py-1 text-xs font-semibold tracking-wide text-brand-gold-light ring-1 ring-white/10 uppercase">
                            {{ now()->format('l, d F Y') }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/15 px-2.5 py-1 text-xs font-medium text-emerald-300 ring-1 ring-emerald-400/20">
                            <span class="relative flex size-1.5">
                                <span
                                    class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex size-1.5 rounded-full bg-emerald-400"></span>
                            </span>
                            Live dashboard
                        </span>
                    </div>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                        Good morning, {{ auth()->user()->name ?? 'Admin' }}
                    </h2>
                    <p class="mt-2 max-w-xl text-sm font-light text-white/70 sm:text-base">
                        Welcome back. Here's a live snapshot of field visits, catalog activity, and sales performance —
                        <span class="font-medium text-brand-gold-light">{{ $visitsToday }} visits</span> logged so far
                        today.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-ui.button :href="Route::has('report-visit-dispatch') ? route('report-visit-dispatch') : '#'" variant="secondary"
                            class="!border-white/15 !bg-white/10 !text-white hover:!bg-white/15">
                            <x-icon name="chart-bar" class="size-4" />
                            View Reports
                        </x-ui.button>
                        <x-ui.button :href="Route::has('salesmen.index') ? route('salesmen.index') : '#'" class="!bg-brand-gold !text-brand-dark hover:!bg-brand-gold-light">
                            <x-icon name="users" class="size-4" />
                            Add Salesman
                        </x-ui.button>
                    </div>
                </div>

                {{-- Hero metric chips --}}
                <div class="grid w-full shrink-0  gap-2 sm:max-w-md sm:grid-cols-aUTO lg:w-auto"
                    style="width: 340PX; height:130px;">
                    @php
                        $heroChips = array_slice($stats, 0, 1);
                    @endphp
                    @foreach ($heroChips as $chip)
                        <div class="rounded-xl border border-white/10 bg-white/5 px-3.5 py-3 backdrop-blur-sm">
                            <p class="text-[0.7rem] font-semibold tracking-wide text-white/45 uppercase">
                                {{ $chip['label'] }}</p>
                            <p class="mt-1 text-xl font-semibold tracking-tight text-white tabular-nums">
                                {{ $chip['value'] }}</p>
                            @if (!empty($chip['meta']))
                                <p class="mt-0.5 truncate text-xs text-white/45">{{ $chip['meta'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- KPI cards --}}
        {{-- @if ($show('stats') && count($stats) > 0)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ($stats as $i => $stat)
                <x-ui.stat-card
                    :icon="$stat['icon']"
                    :value="$stat['value']"
                    :count-target="$stat['raw']"
                    :label="$stat['label']"
                    :meta="$stat['meta']"
                    :trend="$stat['trend']"
                    :up="$stat['up']"
                    :delay="$i * 60"
                />
            @endforeach
        </div>
        @endif --}}

        {{-- Active Salesmen --}}
       @if ($show('active_salesmen'))

            <div class="grid grid-cols-1 gap-4" id="activeSalesmenSection" data-active-salesmen='@json($activeSalesmen)'>

                <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2">
                    {{-- Header --}}
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <div>
                            <h2 class="text-sm font-semibold text-[#2d1b24]">
                                Active Salesmen
                            </h2>

                            <p class="text-xs text-[#7d7078]">
                                Today's visits, dispatches and new customers
                            </p>
                        </div>

                        {{-- Filters --}}
                        <div class="flex items-center gap-2">
                            {{-- Branch Filter --}}
                            <div class="relative inline-block">
                                <select id="salesmanBranch"
                                    class="h-9 rounded-lg border border-[#eadfe3] bg-white px-3 text-xs font-semibold text-[#2d1b24] transition focus:border-[#6f1838] focus:ring-2 focus:ring-[#d4aa22]/20 focus:outline-none">
                                    <option value="">All branches</option>
                                    @foreach ($branches ?? [] as $branch)
                                        <option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Date Filter --}}
                            <div class="relative">
                                <input type="text" id="salesmanDateRange" placeholder="Select date range"
                                    class="h-9 w-[230px] rounded-lg border border-[#eadfe3] bg-white px-3 text-xs font-semibold text-[#2d1b24] transition focus:border-[#6f1838] focus:ring-2 focus:ring-[#d4aa22]/20 focus:outline-none">
                            </div>

                            {{-- Period Filter --}}
                            <div class="relative inline-block" id="periodDropdown">
                                <select id="salesmanPeriod"
                                    class="h-9 rounded-lg border border-[#eadfe3] bg-white px-3 text-xs font-semibold text-[#2d1b24] transition focus:border-[#6f1838] focus:ring-2 focus:ring-[#d4aa22]/20 focus:outline-none">
                                    <option value="day">Day</option>
                                    <option value="week">Week</option>
                                    <option value="month">Month</option>
                                </select>
                            </div>


                            <button type="button" id="salesmanResetFilter"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:bg-zinc-50 hover:text-brand-dark"><svg
                                    class="size-4 size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99">
                                    </path>
                                </svg> </button>
                        </div>

                    </div>

                    {{-- Empty state --}}
                    <div id="activeSalesmenEmpty" class="{{ empty($activeSalesmen) ? '' : 'hidden' }} flex flex-col items-center gap-3 px-6 py-16 text-center">
                        <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                            <x-icon name="map-pin" class="size-6" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700">
                            No active salesmen
                        </p>
                        <p class="text-xs text-zinc-500">
                            Active salesmen will appear here.
                        </p>
                    </div>

                    <div id="activeSalesmenTableWrapper" class="{{ empty($activeSalesmen) ? 'hidden' : '' }} overflow-x-auto">
                        <div class="overflow-hidden m-4 border border-[#eadfe3] bg-white">
                            <table class="w-full text-left text-sm">
                                <thead>
                                    <tr class="border-b border-[#eadfe3] bg-[#faf6f8] text-xs font-semibold uppercase tracking-wide">
                                        <th class="px-6 py-4 text-[#6f1838]">Salesman</th>
                                        <th class="px-6 py-4 text-[#6f1838]">Visits</th>
                                        <th class="px-6 py-4 text-[#6f1838]">Dispatches</th>
                                        <th class="px-6 py-4 text-[#6f1838]">New Customers</th>
                                    </tr>
                                </thead>

                                <tbody id="activeSalesmenTableBody" class="divide-y divide-[#f0e5e9]">
                                    @foreach (array_slice($activeSalesmen ?? [], 0, 10) as $salesman)
                                        <tr class="transition-colors duration-200 hover:bg-[#fff9e6]"
                                            data-salesman-id="{{ $salesman['id'] }}">
                                            <td class="px-6 py-4 font-medium text-[#2d1b24]">
                                                <a href="{{ route('report-visit-dispatch', [
                                                    'salesman_id' => $salesman['id'],
                                                    'date_from' => now()->toDateString(),
                                                    'date_to' => now()->toDateString(),
                                                ]) }}"
                                                    class="transition hover:text-[#6f1838] hover:underline">
                                                    {{ $salesman['name'] }}
                                                </a>
                                            </td>

                                            <td class="px-6 py-4 text-[#6f6470]">
                                                <a data-visits
                                                    href="{{ route('report-visit-dispatch', [
                                                        'salesman_id' => $salesman['id'],
                                                        'visit_type' => 'follow_up',
                                                        'date_from' => now()->toDateString(),
                                                        'date_to' => now()->toDateString(),
                                                    ]) }}"
                                                    class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                                                    {{ $salesman['visits'] }}
                                                </a>
                                            </td>

                                            <td class="px-6 py-4 text-[#6f6470]">
                                                <a data-dispatches
                                                    href="{{ route('report-visit-dispatch', [
                                                        'salesman_id' => $salesman['id'],
                                                        'visit_type' => 'distribution',
                                                        'date_from' => now()->toDateString(),
                                                        'date_to' => now()->toDateString(),
                                                    ]) }}"
                                                    class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                                                    {{ $salesman['dispatches'] }}
                                                </a>
                                            </td>

                                            <td class="px-6 py-4 text-[#6f6470]">
                                                <a data-new-customers
                                                    href="{{ route('report-customer-performance', [
                                                        'salesman_id' => $salesman['id'],
                                                    ]) }}"
                                                    class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                                                    {{ $salesman['new_customers'] }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>

                            {{-- Pagination --}}
                            <div id="activeSalesmenPagination"
                                class="{{ count($activeSalesmen ?? []) > 10 ? '' : 'hidden' }} flex flex-col items-center justify-between gap-3 border-t border-[#eadfe3] bg-[#faf6f8]/60 px-6 py-3.5 sm:flex-row">
                                <p id="activeSalesmenPaginationInfo" class="text-xs font-medium text-[#7d7078]">
                                    Showing {{ count($activeSalesmen ?? []) > 0 ? '1–' . min(10, count($activeSalesmen ?? [])) : '0' }} of {{ count($activeSalesmen ?? []) }}
                                </p>
                                <div id="activeSalesmenPaginationControls" class="flex items-center gap-1.5">
                                </div>
                            </div>
                        </div>
                    </div>

                </x-ui.card>
            </div>

        @endif

        {{-- Trend + Regions --}}
        @if ($show('visits_trend') || $show('regions'))
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
                @if ($show('visits_trend'))
                    <x-ui.card class="xl:col-span-2">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-brand-ink">Weekly Visits Trend</h2>
                                <p class="text-sm text-brand-muted">Visits completed across all branches</p>
                            </div>
                            <div>
                                <span
                                    class="rounded-lg bg-brand-soft px-3 py-1.5 text-xs font-medium text-brand-muted">Last
                                    7
                                    days</span>
                                <select id="salesmen"
                                    class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                    <option value="">All Salesmen</option>

                                    @foreach ($salesmen as $salesman)
                                        <option value="{{ $salesman['id'] }}">
                                            {{ $salesman['name'] }}
                                        </option>
                                    @endforeach

                                </select>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-3 gap-3 sm:gap-4">
                            <div class="rounded-xl bg-brand-soft px-3 py-2.5">
                                <p class="text-lg font-semibold tracking-tight text-brand-ink" id="trend-week-total">
                                    {{ number_format($weekTotal) }}</p>
                                <p class="text-xs font-medium tracking-wide text-brand-muted uppercase">Total visits</p>
                            </div>
                            <div class="rounded-xl bg-brand-soft px-3 py-2.5">
                                <p class="text-lg font-semibold tracking-tight text-brand-ink" id="trend-week-avg">{{ $weekAvg }}</p>
                                <p class="text-xs font-medium tracking-wide text-brand-muted uppercase">Daily average</p>
                            </div>
                            <div class="rounded-xl bg-brand-soft px-3 py-2.5">
                                <p class="text-lg font-semibold tracking-tight text-brand-ink" id="trend-best-day">
                                    {{ $bestDay['day'] ?? '—' }}
                                </p>
                                <p class="text-xs font-medium tracking-wide text-brand-muted uppercase" id="trend-best-day-sub">Best day
                                    ({{ $bestDay['value'] ?? 0 }})</p>
                            </div>
                        </div>

                        <div class="relative mt-6 h-56">
                            <canvas id="visits-trend-chart" data-labels="{{ $trendLabels->toJson() }}"
                                data-values="{{ $trendValues->toJson() }}"></canvas>
                        </div>
                    </x-ui.card>
                @endif

                @if ($show('regions'))
                    <x-ui.card>
                        <h2 class="text-base font-semibold text-brand-ink">Regional Performance</h2>
                        <p class="text-sm text-brand-muted">Visits vs monthly target, this month</p>

                        @if (empty($regions))
                            <div class="mt-10 flex flex-col items-center gap-2 text-center">
                                <x-icon name="globe" class="size-8 text-zinc-300" />
                                <p class="text-sm text-zinc-500">No active salesmen with targets yet</p>
                            </div>
                        @else
                            <div class="mt-6 space-y-5">
                                @foreach ($regions as $region)
                                    <div>
                                        <div class="flex items-center justify-between text-sm">
                                            <span class="font-medium text-zinc-700">{{ $region['name'] }}</span>
                                            <span class="text-xs text-zinc-500">{{ $region['visits'] }} /
                                                {{ $region['target'] }}</span>
                                        </div>
                                        <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-zinc-100">
                                            <div class="h-full rounded-full bg-brand-gold transition-all duration-700 ease-out"
                                                style="width: {{ $region['percent'] }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </x-ui.card>
                @endif
            </div>
        @endif

        {{-- Customer locations map --}}
        @if ($show('customer_map'))
            <x-ui.card :padded="false" class="overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-5">
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-brand-dark/10 text-brand-dark">
                            <x-icon name="map-pin" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900">Customer Locations</h2>
                            <p class="text-xs text-zinc-500">{{ $customerLocations['plotted'] }} of
                                {{ $customerLocations['total'] }} active customers plotted on the map</p>
                        </div>
                    </div>
                    <a href="{{ Route::has('customers.index') ? route('customers.index') : '#' }}"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Manage
                        customers</a>
                </div>

                @if ($customerLocations['plotted'] === 0)
                    <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                        <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                            <x-icon name="map-pin" class="size-6" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700">No active customer locations yet</p>
                        <p class="text-xs text-zinc-500">Locations will appear here once active customers have GPS
                            coordinates set.</p>
                    </div>
                @else
                    <div class="flex flex-wrap items-center gap-4 border-b border-zinc-100 px-6 py-3">
                        @foreach ($customerLocations['groups'] as $group)
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500">
                                <span class="size-2 rounded-full"
                                    style="background-color: {{ $groupColors[$group['id']] }}"></span>
                                {{ $group['name'] }}
                            </span>
                        @endforeach
                    </div>
                    <div id="dashboard-customer-map-wrapper" class="relative bg-white">
                        <div class="absolute top-3 right-3 z-[1000] flex items-center gap-2">
                            <button type="button" data-map-search-toggle aria-label="Search the map"
                                class="flex size-9 items-center justify-center rounded-lg bg-white text-zinc-600 shadow-md ring-1 ring-zinc-200 transition hover:bg-zinc-50 hover:text-brand-dark">
                                <x-icon name="magnifying-glass" class="size-4" />
                            </button>
                            <button type="button" data-map-fullscreen-toggle aria-label="Toggle fullscreen map"
                                class="flex size-9 items-center justify-center rounded-lg bg-white text-zinc-600 shadow-md ring-1 ring-zinc-200 transition hover:bg-zinc-50 hover:text-brand-dark">
                                <x-icon name="arrows-expand" data-fullscreen-icon="expand" class="size-4" />
                                <x-icon name="arrows-collapse" data-fullscreen-icon="collapse" class="hidden size-4" />
                            </button>
                        </div>

                        {{-- Search panel --}}
                        <div data-map-search-panel
                            class="absolute top-14 right-3 z-[1000] hidden w-80 max-w-[calc(100%-1.5rem)] rounded-xl border border-zinc-200 bg-white p-3 shadow-lg">
                            <div class="flex items-center gap-2">
                                <div class="flex flex-1 rounded-lg bg-zinc-100 p-1 text-xs font-semibold text-zinc-500">
                                    <button type="button" data-map-search-mode="customers"
                                        class="flex-1 rounded-md px-2 py-1.5 text-center transition">Customers</button>
                                    <button type="button" data-map-search-mode="shops"
                                        class="flex-1 rounded-md px-2 py-1.5 text-center transition">Shop Name</button>
                                    <button type="button" data-map-search-mode="city"
                                        class="flex-1 rounded-md px-2 py-1.5 text-center transition">City</button>
                                </div>
                                <button type="button" data-map-search-close aria-label="Close search"
                                    class="flex size-7 shrink-0 items-center justify-center rounded-md text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div class="relative mt-2.5">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                    <x-icon name="magnifying-glass" class="size-4 text-zinc-400" />
                                </div>
                                <input type="search" data-map-search-input placeholder="Search shop, code, or address…"
                                    autocomplete="off"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-2 pr-3 pl-9 text-sm text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            </div>

                            <div data-map-search-results class="mt-2 max-h-56 space-y-0.5 overflow-y-auto"></div>
                            <p data-map-search-empty class="hidden mt-2 px-1 text-xs text-zinc-400">No matches found.</p>
                            <p data-map-search-hint class="mt-2 px-1 text-xs text-zinc-400">Start typing to search
                                {{ $customerLocations['plotted'] }} plotted customers.</p>
                        </div>

                        <div id="dashboard-customer-map" class="relative z-0 h-[min(380px,50vh)] w-full min-h-[240px]"
                            data-points="{{ collect($customerLocations['points'])->toJson() }}"
                            data-group-colors="{{ $groupColors->toJson() }}"
                            data-fallback-color="{{ $groupFallbackColor }}"></div>
                    </div>
                @endif
            </x-ui.card>
        @endif

        {{-- Recent Dispatches --}}
        @if ($show('recent_dispatches'))
            <div class="mb-4">
                <x-ui.card :padded="false" class="overflow-hidden">

                    {{-- Header --}}
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900">
                                Recent Visit & Dispatches
                            </h2>

                            <p class="text-xs text-zinc-500">
                                Latest catalog dispatches across branches
                            </p>
                        </div>

                        <a href="{{ Route::has('visits.index') ? route('visits.index', ['tab' => 'dispatches']) : '#' }}"
                            class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                            View all
                        </a>
                    </div>

                    {{-- Empty state --}}
                    @if (empty($recentDispatches))

                        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">

                            <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                                <x-icon name="truck" class="size-6" />
                            </span>

                            <p class="text-sm font-medium text-zinc-700">
                                No dispatches recorded yet
                            </p>

                            <p class="text-xs text-zinc-500">
                                Dispatches will appear here as soon as catalogs are dispatched.
                            </p>

                        </div>

                        {{-- Dispatch table --}}
                    @else
                        <div class="overflow-x-auto">

                            <table class="w-full text-left text-sm">

                                <thead>
                                    <tr
                                        class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">

                                        <th class="w-10 px-2 py-3 lg:hidden">
                                        </th>

                                        <th class="px-6 py-3">
                                            Code
                                        </th>

                                        <th class="px-6 py-3">
                                            Catalog
                                        </th>

                                        <th class="px-6 py-3">
                                            Customer
                                        </th>

                                        <th class="hidden px-6 py-3 lg:table-cell">
                                            Salesman
                                        </th>

                                        <th class="hidden px-6 py-3 lg:table-cell">
                                            Branch
                                        </th>

                                        <th class="px-6 py-3">
                                            Quantity
                                        </th>

                                        <th class="hidden px-6 py-3 lg:table-cell">
                                            Date
                                        </th>

                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-zinc-100">

                                    @foreach ($recentDispatches as $dispatch)
                                        <tr class="transition hover:bg-zinc-50">

                                            {{-- Mobile expand button --}}
                                            <td class="py-3.5 pl-4 lg:hidden">

                                                <button type="button" data-row-toggle
                                                    class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                                    aria-label="Expand dispatch details">
                                                    <svg class="size-4 transition-transform duration-200" fill="none"
                                                        viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>

                                            </td>

                                            {{-- Code --}}
                                            <td class="px-6 py-3.5 font-mono text-xs text-brand-muted">
                                                {{ $dispatch['code'] }}
                                            </td>

                                            {{-- Catalog --}}
                                            <td class="px-6 py-3.5 font-medium text-zinc-800">
                                                {{ $dispatch['catalog'] }}
                                            </td>

                                            {{-- Customer --}}
                                            <td class="px-6 py-3.5 font-medium text-zinc-800">
                                                {{ $dispatch['customer'] }}
                                            </td>

                                            {{-- Salesman --}}
                                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">
                                                {{ $dispatch['salesman'] }}
                                            </td>

                                            {{-- Branch --}}
                                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">
                                                {{ $dispatch['branch'] }}
                                            </td>

                                            {{-- Quantity --}}
                                            <td class="px-6 py-3.5 font-semibold text-zinc-800">
                                                {{ number_format($dispatch['quantity']) }}
                                            </td>

                                            {{-- Time --}}
                                            <td class="hidden px-6 py-3.5 text-xs text-zinc-500 lg:table-cell">
                                                <span data-local-datetime="{{ $dispatch['time_iso'] ?? '' }}">{{ $dispatch['time'] }}</span>
                                            </td>

                                        </tr>

                                        {{-- Mobile dispatch details --}}
                                        <tr data-row-detail class="hidden bg-zinc-50/60 lg:hidden">

                                            <td colspan="5" class="px-6 py-4">

                                                <dl class="grid grid-cols-2 gap-x-4 gap-y-3">

                                                    <div>
                                                        <dt
                                                            class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                            Salesman
                                                        </dt>

                                                        <dd class="mt-1 text-zinc-700">
                                                            {{ $dispatch['salesman'] }}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt
                                                            class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                            Branch
                                                        </dt>

                                                        <dd class="mt-1 text-zinc-700">
                                                            {{ $dispatch['branch'] }}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt
                                                            class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                            Quantity
                                                        </dt>

                                                        <dd class="mt-1 font-medium text-zinc-700">
                                                            {{ number_format($dispatch['quantity']) }}
                                                        </dd>
                                                    </div>

                                                    <div>
                                                        <dt
                                                            class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                            Time
                                                        </dt>

                                                        <dd class="mt-1 text-zinc-700">
                                                            <span data-local-datetime="{{ $dispatch['time_iso'] ?? '' }}">{{ $dispatch['time'] }}</span>
                                                        </dd>
                                                    </div>

                                                </dl>

                                            </td>

                                        </tr>
                                    @endforeach

                                </tbody>

                            </table>

                        </div>

                    @endif

                </x-ui.card>
            </div>
        @endif


        {{-- Recent Visits + Top Salesmen --}}
        @if ($show('recent_visits') || $show('top_salesmen'))

            <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">

                {{-- Recent Visits --}}
                @if ($show('recent_visits'))

                    <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2">

                        {{-- Header --}}
                        <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">

                            <div>

                                <h2 class="text-sm font-semibold text-zinc-900">
                                    Recent Visits Only
                                </h2>

                                <p class="text-xs text-zinc-500">
                                    Latest field activity across branches
                                </p>

                            </div>

                            <a href="{{ Route::has('visits.index') ? route('visits.index') : '#' }}"
                                class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                                View all
                            </a>

                        </div>

                        {{-- Empty state --}}
                        @if (empty($recentVisits))

                            <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">

                                <span
                                    class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                                    <x-icon name="map-pin" class="size-6" />
                                </span>

                                <p class="text-sm font-medium text-zinc-700">
                                    No visits logged yet
                                </p>

                                <p class="text-xs text-zinc-500">
                                    Visits will appear here as soon as salesmen log field activity.
                                </p>

                            </div>

                            {{-- Visits table --}}
                        @else
                            <div class="overflow-x-auto">

                                <table class="w-full text-left text-sm">

                                    <thead>

                                        <tr
                                            class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">

                                            <th class="w-10 px-2 py-3 lg:hidden">
                                            </th>

                                            <th class="px-6 py-3">
                                                Code
                                            </th>

                                            <th class="px-6 py-3">
                                                Customer
                                            </th>

                                            <th class="hidden px-6 py-3 lg:table-cell">
                                                Salesman
                                            </th>

                                            <th class="hidden px-6 py-3 lg:table-cell">
                                                Branch
                                            </th>

                                            <th class="px-6 py-3">
                                                Type
                                            </th>

                                            <th class="hidden px-6 py-3 lg:table-cell">
                                                Time
                                            </th>

                                        </tr>

                                    </thead>

                                    <tbody class="divide-y divide-zinc-100">

                                        @foreach ($recentVisits as $visit)
                                            @php
                                                $typeMeta = $visitTypeMeta[$visit['visit_type']] ?? [
                                                    'label' => ucfirst(str_replace('_', ' ', $visit['visit_type'])),
                                                    'variant' => 'neutral',
                                                ];
                                            @endphp

                                            <tr class="transition hover:bg-zinc-50">

                                                {{-- Mobile expand button --}}
                                                <td class="py-3.5 pl-4 lg:hidden">

                                                    <button type="button" data-row-toggle
                                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                                        aria-label="Expand visit details">

                                                        <svg class="size-4 transition-transform duration-200"
                                                            fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                            stroke="currentColor">

                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />

                                                        </svg>

                                                    </button>

                                                </td>

                                                {{-- Code --}}
                                                <td class="px-6 py-3.5 font-mono text-xs text-brand-muted">
                                                    {{ $visit['code'] }}
                                                </td>

                                                {{-- Customer --}}
                                                <td class="px-6 py-3.5 font-medium text-zinc-800">
                                                    {{ $visit['customer'] }}
                                                </td>

                                                {{-- Salesman --}}
                                                <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">
                                                    {{ $visit['salesman'] }}
                                                </td>

                                                {{-- Branch --}}
                                                <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">
                                                    {{ $visit['branch'] }}
                                                </td>

                                                {{-- Type --}}
                                                <td class="px-6 py-3.5">

                                                    <x-ui.badge :variant="$typeMeta['variant']">
                                                        {{ $typeMeta['label'] }}
                                                    </x-ui.badge>

                                                </td>

                                                {{-- Time --}}
                                                <td class="hidden px-6 py-3.5 text-xs text-zinc-500 lg:table-cell">
                                                    <span data-local-datetime="{{ $visit['time_iso'] ?? '' }}">{{ $visit['time'] }}</span>
                                                </td>

                                            </tr>

                                            {{-- Mobile visit details --}}
                                            <tr data-row-detail class="hidden bg-zinc-50/60 lg:hidden">

                                                <td colspan="4" class="px-6 py-4">

                                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3">

                                                        <div>

                                                            <dt
                                                                class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                                Salesman
                                                            </dt>

                                                            <dd class="mt-1 text-zinc-700">
                                                                {{ $visit['salesman'] }}
                                                            </dd>

                                                        </div>

                                                        <div>

                                                            <dt
                                                                class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                                Branch
                                                            </dt>

                                                            <dd class="mt-1 text-zinc-700">
                                                                {{ $visit['branch'] }}
                                                            </dd>

                                                        </div>

                                                        <div>

                                                            <dt
                                                                class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                                                Time
                                                            </dt>

                                                            <dd class="mt-1 text-zinc-700">
                                                                <span data-local-datetime="{{ $visit['time_iso'] ?? '' }}">{{ $visit['time'] }}</span>
                                                            </dd>

                                                        </div>

                                                    </dl>

                                                </td>

                                            </tr>
                                        @endforeach

                                    </tbody>

                                </table>

                            </div>

                        @endif

                    </x-ui.card>

                @endif


                {{-- Top Salesmen --}}
                @if ($show('top_salesmen'))

                    <x-ui.card>

                        <h2 class="text-sm font-semibold text-zinc-900">
                            Top Salesmen
                        </h2>

                        <p class="text-xs text-zinc-500">
                            Ranked by visits completed this month
                        </p>

                        @if (empty($topSalesmen))

                            <div class="mt-10 flex flex-col items-center gap-2 text-center">

                                <x-icon name="users" class="size-8 text-zinc-300" />

                                <p class="text-sm text-zinc-500">
                                    No salesmen with targets set
                                </p>

                            </div>
                        @else
                            <div class="mt-5 space-y-4">

                                @foreach ($topSalesmen as $index => $salesman)
                                    @php
                                        $progress =
                                            $salesman['target'] > 0
                                                ? min(100, round(($salesman['visits'] / $salesman['target']) * 100))
                                                : 0;
                                    @endphp

                                    <div class="flex items-center gap-3">

                                        <span
                                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                                            {{ $index + 1 }}
                                        </span>

                                        <div class="min-w-0 flex-1">

                                            <div class="flex items-center justify-between gap-2">

                                                <p class="truncate text-sm font-medium text-zinc-800">
                                                    {{ $salesman['name'] }}
                                                </p>

                                                <p class="shrink-0 text-xs text-zinc-500">
                                                    {{ $salesman['visits'] }}/{{ $salesman['target'] }}
                                                </p>

                                            </div>

                                            <p class="truncate text-xs text-zinc-500">
                                                {{ $salesman['branch'] }}
                                            </p>

                                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">

                                                <div class="h-full rounded-full bg-brand-dark transition-all duration-700 ease-out"
                                                    style="width: {{ $progress }}%"></div>

                                            </div>

                                        </div>

                                    </div>
                                @endforeach

                            </div>

                        @endif

                    </x-ui.card>

                @endif

            </div>

        @endif

        {{-- Stock alerts + Activity feed --}}
        @if ($show('stock_alerts') || $show('activity'))
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
                {{-- @if ($show('stock_alerts'))
            <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2">
                <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Stock Alerts</h2>
                        <p class="text-xs text-zinc-500">Catalog batches below 20% remaining stock</p>
                    </div>
                    <a href="{{ Route::has('catalog-stocks.index') ? route('catalog-stocks.index') : '#' }}" class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Manage stock</a>
                </div>

                @if (empty($stockAlerts))
                    <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                        <span class="flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-500">
                            <x-icon name="shield-check" class="size-6" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700">All catalog stock levels look healthy</p>
                        <p class="text-xs text-zinc-500">No batches are currently below their low-stock threshold.</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                    <th class="w-10 px-2 py-3 lg:hidden"></th>
                                    <th class="px-6 py-3">Catalog</th>
                                    <th class="hidden px-6 py-3 lg:table-cell">Branch</th>
                                    <th class="px-6 py-3">Available</th>
                                    <th class="hidden px-6 py-3 lg:table-cell">Threshold</th>
                                    <th class="px-6 py-3">Level</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach ($stockAlerts as $alert)
                                    <tr class="transition hover:bg-zinc-50">
                                        <td class="py-3.5 pl-4 lg:hidden">
                                            <button type="button" data-row-toggle
                                                class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                                aria-label="Expand details">
                                                <svg class="size-4 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                </svg>
                                            </button>
                                        </td>
                                        <td class="px-6 py-3.5 font-medium text-zinc-800">{{ $alert['catalog'] }}</td>
                                        <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">{{ $alert['branch'] }}</td>
                                        <td class="px-6 py-3.5 text-zinc-600">{{ $alert['available'] }}</td>
                                        <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">{{ $alert['threshold'] }}</td>
                                        <td class="px-6 py-3.5">
                                            <x-ui.badge :variant="$levelVariants[$alert['level']] ?? 'neutral'">{{ $alert['level'] }}</x-ui.badge>
                                        </td>
                                    </tr>
                                    <tr data-row-detail class="hidden bg-zinc-50/60 lg:hidden">
                                        <td colspan="4" class="px-6 py-4">
                                            <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
                                                <div>
                                                    <dt class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Branch</dt>
                                                    <dd class="mt-1 text-zinc-700">{{ $alert['branch'] }}</dd>
                                                </div>
                                                <div>
                                                    <dt class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Threshold</dt>
                                                    <dd class="mt-1 text-zinc-700">{{ $alert['threshold'] }}</dd>
                                                </div>
                                            </dl>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
            @endif --}}

                @if ($show('activity'))
                    <x-ui.card>
                        <div class="flex items-center justify-between">
                            <div>
                                <h2 class="text-sm font-semibold text-zinc-900">Recent Activity</h2>
                                <p class="text-xs text-zinc-500">Latest actions across the system</p>
                            </div>
                            <a href="{{ Route::has('activity-logs.index') ? route('activity-logs.index') : '#' }}"
                                class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">View
                                all</a>
                        </div>

                        @if (empty($activity))
                            <div class="mt-10 flex flex-col items-center gap-2 text-center">
                                <x-icon name="bell" class="size-8 text-zinc-300" />
                                <p class="text-sm text-zinc-500">No recent activity yet</p>
                            </div>
                        @else
                            <ul class="mt-5 space-y-4">
                                @foreach ($activity as $index => $entry)
                                    <li class="flex gap-3">
                                        <span
                                            class="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $avatarPalette[$index % count($avatarPalette)] }}">
                                            {{ $initials($entry['user']) }}
                                        </span>
                                        <div class="min-w-0 pt-0.5">
                                            <p class="text-sm text-zinc-600">
                                                <span class="font-medium text-zinc-800">{{ $entry['user'] }}</span>
                                                {{ $entry['action'] }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-zinc-500">{{ $entry['time'] }}</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>
                @endif
            </div>
        @endif
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-local-datetime]').forEach(function (el) {
                var iso = el.getAttribute('data-local-datetime');
                if (!iso) return;
                var date = new Date(iso);
                if (Number.isNaN(date.getTime())) return;
                var day = String(date.getDate()).padStart(2, '0');
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var month = months[date.getMonth()];
                var year = date.getFullYear();
                var timeStr = date.toLocaleTimeString('en-US', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
                el.textContent = day + ' ' + month + ' ' + year + ', ' + timeStr;
            });
        });
    </script>
@endsection
