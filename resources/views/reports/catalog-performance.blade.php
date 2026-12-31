@extends('layouts.admin')

@section('title', 'Catalogue Performance Report')
@section('subtitle', 'See which catalogs move fastest and where stock is under- or over-allocated')

@push('head')
    @vite('resources/js/reports/catalog-performance.js')
@endpush

@section('content')
    <div id="catalog-performance-report-app" class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-catalog-performance-data') }}"
        data-details-endpoint="{{ route('report-catalog-performance-details') }}" data-branches='@json($branches)'
        data-catalogs='@json($catalogs)' data-catalog-categories='@json($catalogCategories)' v-cloak>
        {{-- Filter bar --}}
        <div class="animate-fade-up rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Date
                            from</label>
                        <input type="date" v-model="filters.dateFrom" v-on:change="onFilterChange" :max="filters.dateTo"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Date
                            to</label>
                        <input type="date" v-model="filters.dateTo" v-on:change="onFilterChange" :min="filters.dateFrom"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch</label>
                        <select v-model="filters.branchId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in branchOptions" :key="branch.id" :value="branch.id">
                                @{{ branch.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Category</label>
                        <select v-model="filters.catalogCategoryId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All categories</option>
                            <option v-for="category in catalogCategories" :key="category.id" :value="category.id">
                                @{{ category.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                            Catalog
                        </label>

                        <select v-model="filters.catalogId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All catalogs</option>

                            <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                                @{{ catalog.code }} - @{{ catalog.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Status</label>
                        <select v-model="filters.status" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="all">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <button type="button" v-on:click="applyPreset(7)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 7 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                            'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        7D
                    </button>
                    <button type="button" v-on:click="applyPreset(30)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 30 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                            'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        30D
                    </button>
                    <button type="button" v-on:click="applyPreset(90)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 90 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                            'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        90D
                    </button>
                    <button type="button" v-on:click="applyThisMonth"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 'month' ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                            'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        This month
                    </button>
                    <button type="button" v-on:click="resetFilters"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:bg-zinc-50 hover:text-brand-dark">
                        <x-icon name="arrow-path" class="size-3.5" />
                        Reset
                    </button>
                </div>
            </div>
        </div>

        {{-- Error banner --}}
        <div v-if="loadError"
            class="animate-fade-up flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <x-icon name="exclamation-circle" class="size-5 shrink-0" />
            <span class="flex-1">@{{ loadError }}</span>
            <button type="button" v-on:click="fetchData"
                class="shrink-0 text-xs font-semibold tracking-wide uppercase hover:text-red-900">Try again</button>
        </div>

        {{-- Low stock alert banner --}}
        <div v-if="hasLoadedOnce && kpis.low_stock_batches.value > 0"
            class="animate-fade-up flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <x-icon name="bell" class="size-5 shrink-0" />
            <span class="flex-1">
                <span class="font-semibold" v-text="kpis.low_stock_batches.value"></span>
                catalog batch@{{ kpis.low_stock_batches.value === 1 ? '' : 'es' }} running low on stock — see "Stock Alerts" below.
            </span>
        </div>

        {{-- KPI cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ([
                ['key' => 'total_catalogs', 'label' => 'Total Catalogs', 'icon' => 'book-open', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
                ['key' => 'dispatched_quantity', 'label' => 'Dispatched Quantity', 'icon' => 'truck', 'bg' => 'bg-sky-500/10 text-sky-600'],
                ['key' => 'customer_returned_quantity', 'label' => 'Customer Returns', 'icon' => 'arrow-path', 'bg' => 'bg-violet-500/10 text-violet-600'],
                ['key' => 'godown_returned_quantity', 'label' => 'Godown Returns', 'icon' => 'arrow-path', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
                ['key' => 'damaged_quantity', 'label' => 'Damaged', 'icon' => 'exclamation-circle', 'bg' => 'bg-amber-500/10 text-amber-600'],
                ['key' => 'lost_quantity', 'label' => 'Lost', 'icon' => 'exclamation-circle', 'bg' => 'bg-rose-500/10 text-rose-600'],
                ['key' => 'allocated_quantity', 'label' => 'Allocated Quantity', 'icon' => 'archive-box', 'bg' => 'bg-violet-500/10 text-violet-600'],
                ['key' => 'consumption_pct', 'label' => 'Consumption Rate', 'icon' => 'chart-bar', 'bg' => 'bg-amber-500/10 text-amber-600', 'pct' => true],
                ['key' => 'current_stock', 'label' => 'Current Stock', 'icon' => 'cube', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
                //  ['key' => 'available_stock', 'label' => 'Available Stock', 'icon' => 'cube', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
                // ['key' => 'low_stock_batches', 'label' => 'Low Stock Batches', 'icon' => 'bell', 'bg' => 'bg-rose-500/10 text-rose-600']
                ] as $i => $tile)
                <div class="animate-fade-up group relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-sm shadow-zinc-900/[0.03] transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-zinc-900/[0.06]"
                    style="animation-delay: {{ $i * 60 }}ms">
                    <div class="flex items-start justify-between">
                        <span
                            class="flex size-10 items-center justify-center rounded-xl {{ $tile['bg'] }} transition duration-300 group-hover:scale-105">
                            <x-icon :name="$tile['icon']" class="size-5" />
                        </span>
                        {{-- <span v-if="kpis.{{ $tile['key'] }}.delta_pct !== null"
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="kpis.{{ $tile['key'] }}.up ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'">
                            <svg class="size-3" :class="kpis.{{ $tile['key'] }}.up ? '' : 'rotate-180'" fill="none"
                                viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M4.5 10.5 12 3m0 0 7.5 7.5M12 3v18" />
                            </svg>
                            <span v-text="Math.abs(kpis.{{ $tile['key'] }}.delta_pct)"></span>%
                        </span> --}}
                    </div>
                    <p class="mt-4 text-2xl font-semibold tracking-tight text-zinc-900">
                        <span v-if="loading && !hasLoadedOnce"
                            class="inline-block h-7 w-16 animate-pulse rounded bg-zinc-100"></span>
                        <span v-else-if="{{ $tile['pct'] ?? false ? 'true' : 'false' }}">
                            <span v-text="displayPct(kpis.{{ $tile['key'] }}.value)"></span>
                        </span>
                        <span v-else>
                            <span v-text="displayValue(kpis.{{ $tile['key'] }}.value)"></span>
                        </span>
                    </p>
                    <p class="mt-1 text-sm font-medium text-zinc-600">{{ $tile['label'] }}</p>
                    {{-- <p class="mt-0.5 text-xs text-zinc-500">vs previous period</p> --}}
                </div>
            @endforeach
        </div>

        {{-- Trend + Category breakdown --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Distribution Trend"
                subtitle="Catalogs allocated to salesmen vs. dispatched to customers over the selected range">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <canvas ref="trendCanvas" v-show="hasLoadedOnce"></canvas>
                </div>
            </x-ui.card>

            <x-ui.card title="Dispatches by Category" subtitle="Share of dispatched quantity by catalog category">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="size-48 animate-pulse rounded-full bg-zinc-100"></div>
                    </div>
                    <div v-else-if="hasLoadedOnce && categories.length === 0"
                        class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <x-icon name="tag" class="size-8 text-zinc-300" />
                        <p class="text-sm text-zinc-500">No category activity in this range</p>
                    </div>
                    <canvas ref="categoryCanvas" v-show="hasLoadedOnce && categories.length > 0"></canvas>
                </div>
            </x-ui.card>
        </div>

        {{-- Branch stock turnover + Most dispatched catalogs --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Stock Turnover by Branch"
                subtitle="Allocated stock vs. dispatched quantity by branch">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <div v-else-if="branches.length === 0"
                        class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <x-icon name="building-office" class="size-8 text-zinc-300" />
                        <p class="text-sm text-zinc-500">No branch activity in this range</p>
                    </div>
                    <canvas ref="branchCanvas" v-show="hasLoadedOnce && branches.length > 0"></canvas>
                </div>
            </x-ui.card>

            <x-ui.card title="Most Dispatched Catalogs" subtitle="Ranked by quantity dispatched in range">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="topDispatched.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="book-open" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No allocated catalogs in this range</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="(catalog, index) in topDispatched" :key="catalog.catalog_id"
                        class="flex items-center gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                            @{{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ catalog.name }}</p>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="achievementClass(catalog.consumption_pct)">
                                    @{{ catalog.consumption_pct }}%
                                </span>
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ catalog.category || 'Uncategorized' }} · @{{ catalog.dispatched }} /
                                @{{ catalog.allocated }} dispatched</p>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-dark transition-all duration-700 ease-out"
                                    :style="{ width: barWidth(catalog.dispatched, topDispatched[0].dispatched) + '%' }">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        </div>

        {{-- Needs attention + Stock alerts --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card title="Low Performing Catalogs" subtitle="Lowest allocation-to-dispatch consumption">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="needsAttention.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="shield-check" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No allocated catalogs in this range</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="catalog in needsAttention" :key="catalog.catalog_id" class="flex items-center gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full"
                            :class="catalog.consumption_pct < 30 ? 'bg-rose-50 text-rose-600' : 'bg-zinc-100 text-zinc-500'">
                            <x-icon name="clipboard-list" class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ catalog.name }}</p>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="achievementClass(catalog.consumption_pct)">
                                    @{{ catalog.consumption_pct }}%
                                </span>
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ catalog.category || 'Uncategorized' }} · @{{ catalog.dispatched }} /
                                @{{ catalog.allocated }} dispatched</p>
                        </div>
                    </div>
                </div>
            </x-ui.card>

            {{-- <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2" title="Stock Alerts"
                subtitle="Batches running low on available stock">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3 p-6">
                    <div v-for="n in 4" :key="n" class="h-10 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>

                <div v-else-if="stockAlerts.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                    <span class="flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-500">
                        <x-icon name="shield-check" class="size-6" />
                    </span>
                    <p class="text-sm font-medium text-zinc-700">No low stock batches</p>
                    <p class="text-xs text-zinc-500">All batches are within healthy stock levels.</p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                <th class="px-6 py-3">Catalog</th>
                                <th class="px-6 py-3">Branch</th>
                                <th class="px-6 py-3">Available</th>
                                <th class="px-6 py-3">Allocated</th>
                                <th class="px-6 py-3">Level</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="alert in stockAlerts" :key="alert.batch_id" class="transition hover:bg-zinc-50">
                                <td class="px-6 py-3.5">
                                    <div class="font-medium text-zinc-800">@{{ alert.catalog }}</div>
                                    <div class="text-xs text-zinc-400">@{{ alert.catalog_code }}</div>
                                </td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ alert.branch || '—' }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ alert.available_stock }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ alert.allocated_stock }}</td>
                                <td class="px-6 py-3.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold"
                                        :class="stockLevelClass(alert.level)">
                                        @{{ alert.level }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </x-ui.card> --}}
        </div>

        {{-- Branch summary --}}
        <x-ui.card :padded="false" class="overflow-hidden" title="Branch Summary"
            subtitle="Stock, allocations and dispatches by branch">
            <x-slot:action>
                <button type="button" v-on:click="exportCsv" :disabled="branches.length === 0"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase transition hover:bg-zinc-50 hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                    <x-icon name="archive-box" class="size-3.5" />
                    Export CSV
                </button>
            </x-slot:action>

            <div v-if="loading && !hasLoadedOnce" class="space-y-3 p-6">
                <div v-for="n in 4" :key="n" class="h-10 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="branches.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <x-icon name="building-office" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No branch activity in this range</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Branch</th>
                            <th class="px-6 py-3">Batches</th>
                            <th class="px-6 py-3">Current Stock</th>
                            <th class="px-6 py-3">Allocated Stock</th>
                            <th class="px-6 py-3">Dispatched</th>
                            <th class="px-6 py-3">Turnover</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="branch in branches" :key="branch.branch_id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5 font-medium text-zinc-800">@{{ branch.branch }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ branch.batches }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ branch.available_stock }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ branch.allocated_stock }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ branch.dispatched_quantity }}</td>
                            <td class="px-6 py-3.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="achievementClass(branch.turnover_pct)">
                                    @{{ branch.turnover_pct }}%
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        {{-- Catalog directory --}}
        <x-ui.card :padded="false" class="overflow-hidden" title="Catalog Directory"
            subtitle="Every catalog matching your filters, with activity for the selected range">
            <x-slot:action>
                <div class="flex items-center gap-2">
                    <button type="button" v-on:click="exportReport('excel')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark"
                        title="Export Excel">
                        <x-icon name="document-arrow-down" class="size-3.5" />
                        Excel
                    </button>

                    <button type="button" v-on:click="exportReport('pdf')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark"
                        title="Export PDF">
                        <x-icon name="document-arrow-down" class="size-3.5" />
                        PDF
                    </button>
                </div>
            </x-slot:action>
            <div v-if="details.loading" class="space-y-3 p-6">
                <div v-for="n in 6" :key="n" class="h-12 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="details.loadError" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">@{{ details.loadError }}</p>
                <button type="button" v-on:click="fetchDetails"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            <div v-else-if="details.items.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <x-icon name="book-open" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No catalogs found</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Catalog</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Category</th>
                            <th class="px-6 py-3">Current Stock</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Allocated / Dispatched</th>
                            <th class="px-6 py-3">Customer Returns</th>
                            <th class="px-6 py-3">Godown Returns</th>
                            <th class="px-6 py-3">Damaged</th>
                            <th class="px-6 py-3">Lost</th>
                            <th class="px-6 py-3">Consumption</th>
                            <th class="px-6 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="catalog in details.items" :key="catalog.id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ catalog.name }}</div>
                                <div class="text-xs text-zinc-400">@{{ catalog.code }}</div>
                            </td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ catalog.category || '—' }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ catalog.available_stock }}</td>
                            <td class="hidden px-6 py-3.5 whitespace-nowrap text-zinc-600 lg:table-cell">
                                @{{ catalog.allocated_stock ?? catalog.allocated_quantity }} / @{{ catalog.dispatched_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ catalog.customer_returned_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ catalog.godown_returned_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ catalog.damaged_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ catalog.lost_quantity }}</td>
                            <td class="px-6 py-3.5">
                                <span v-if="catalog.consumption_pct === null" class="text-zinc-400">—</span>
                                <span v-else
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="achievementClass(catalog.consumption_pct)">
                                    @{{ catalog.consumption_pct }}%
                                </span>
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="catalog.status === 'active' ? 'bg-emerald-50 text-emerald-700' :
                                        'bg-zinc-100 text-zinc-500'">
                                    @{{ catalog.status === 'active' ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-pagination-controls page-expr="details.page" last-page-expr="details.lastPage"
                go-to-page="goToDetailsPage"
                visible-when="!details.loading && !details.loadError && details.items.length > 0" />
        </x-ui.card>
    </div>
@endsection
