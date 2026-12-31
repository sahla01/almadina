@extends('layouts.admin')

@section('title', 'Catalog Stock Report')
@section('subtitle', 'Live inventory position, health, aging, and movement across branches')

@push('head')
    @vite('resources/js/reports/catalog-stock.js')
@endpush

@section('content')
    <div
        id="catalog-stock-report-app"
        class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-catalog-stock-data') }}"
        data-details-endpoint="{{ route('report-catalog-stock-details') }}"
        data-branches='@json($branches)'
        data-catalogs='@json($catalogs)'
        data-catalog-categories='@json($catalogCategories)'
        v-cloak
    >
        <div class="animate-fade-up rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Date from</label>
                        <input type="date" v-model="filters.dateFrom" v-on:change="onFilterChange" :max="filters.dateTo"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Date to</label>
                        <input type="date" v-model="filters.dateTo" v-on:change="onFilterChange" :min="filters.dateFrom"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch</label>
                        <select v-model="filters.branchId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in branchOptions" :key="branch.id" :value="branch.id">@{{ branch.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog</label>
                        <select v-model="filters.catalogId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All catalogs</option>
                            <option v-for="catalog in catalogOptions" :key="catalog.id" :value="catalog.id">@{{ catalog.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Category</label>
                        <select v-model="filters.catalogCategoryId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All categories</option>
                            <option v-for="category in catalogCategories" :key="category.id" :value="category.id">@{{ category.name }}</option>
                        </select>
                    </div>
                    {{-- <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Health</label>
                        <select v-model="filters.health" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="all">All health levels</option>
                            <option value="healthy">Healthy</option>
                            <option value="low">Low</option>
                            <option value="critical">Critical</option>
                            <option value="out">Out of stock</option>
                            <option value="fully_allocated">Fully allocated</option>
                        </select>
                    </div> --}}
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <button type="button" v-on:click="applyPreset(7)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 7 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        7D
                    </button>
                    <button type="button" v-on:click="applyPreset(30)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 30 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        30D
                    </button>
                    <button type="button" v-on:click="applyPreset(90)"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 90 ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        90D
                    </button>
                    <button type="button" v-on:click="applyThisMonth"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold tracking-wide uppercase transition"
                        :class="activePreset === 'month' ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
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

        <div v-if="loadError" class="animate-fade-up flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <x-icon name="exclamation-circle" class="size-5 shrink-0" />
            <span class="flex-1">@{{ loadError }}</span>
            <button type="button" v-on:click="fetchData" class="shrink-0 text-xs font-semibold tracking-wide uppercase hover:text-red-900">Try again</button>
        </div>

        {{-- <div v-if="hasLoadedOnce && (kpis.out_of_stock.value > 0 || kpis.low_stock_lines.value > 0)" class="animate-fade-up flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <x-icon name="bell" class="size-5 shrink-0" />
            <span class="flex-1">
                <span class="font-semibold" v-text="kpis.out_of_stock.value"></span> out of stock
                and
                <span class="font-semibold" v-text="kpis.low_stock_lines.value"></span> low or critical line@{{ kpis.low_stock_lines.value === 1 ? '' : 's' }}
                — see Stock Alerts below.
            </span>
        </div> --}}

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-2 xl:grid-cols-4">
           @foreach ([
                ['key' => 'current_stock', 'label' => 'Current Stock', 'icon' => 'archive-box', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
                ['key' => 'godown_stock', 'label' => 'Godown Stock', 'icon' => 'archive-box', 'bg' => 'bg-amber-500/10 text-amber-600'],
                ['key' => 'salesman_remaining', 'label' => 'Salesman Remaining', 'icon' => 'users', 'bg' => 'bg-sky-500/10 text-sky-600'],
                ['key' => 'catalogs_tracked', 'label' => 'Catalogs Tracked', 'icon' => 'book-open', 'bg' => 'bg-sky-500/10 text-sky-600'],
                ['key' => 'returned', 'label' => 'Returned', 'icon' => 'arrow-path', 'bg' => 'bg-violet-500/10 text-violet-600'],
                ['key' => 'damaged', 'label' => 'Damage / Loss', 'icon' => 'exclamation-circle', 'bg' => 'bg-rose-500/10 text-rose-600'],
                ['key' => 'dispatched', 'label' => 'Dispatched / Out', 'icon' => 'truck', 'bg' => 'bg-blue-500/10 text-blue-600'],
                ['key' => 'transferred', 'label' => 'Transferred', 'icon' => 'arrows-right-left', 'bg' => 'bg-purple-500/10 text-purple-600'],
            ] as $i => $tile)
                <div class="animate-fade-up group relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-sm shadow-zinc-900/[0.03] transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-zinc-900/[0.06]" style="animation-delay: {{ $i * 40 }}ms">
                    <div class="flex items-start justify-between">
                        <span class="flex size-10 items-center justify-center rounded-xl {{ $tile['bg'] }}">
                            <x-icon :name="$tile['icon']" class="size-5" />
                        </span>
                    </div>
                    <p class="mt-4 text-xs font-semibold tracking-wide text-zinc-400 uppercase">{{ $tile['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-zinc-900">
                        <span v-if="loading && !hasLoadedOnce" class="inline-block h-7 w-16 animate-pulse rounded bg-zinc-100"></span>
                        <span v-else-if="{{ ($tile['pct'] ?? false) ? 'true' : 'false' }}" v-text="displayPct(kpis.{{ $tile['key'] }}.value)"></span>
                        <span v-else v-text="displayValue(kpis.{{ $tile['key'] }}.value)"></span>
                    </p>
                    @if ($tile['key'] === 'returned')
                        <p class="mt-1 text-xs font-medium text-zinc-500">
                            <span v-text="displayValue(kpis.customer_returned?.value)"></span> cust &middot; <span v-text="displayValue(kpis.salesman_returned?.value)"></span> godown
                        </p>
                    @endif
                    @if (in_array($tile['key'], ['returned', 'damaged', 'dispatched', 'transferred']))
                        <p class="mt-1 text-xs font-medium text-zinc-400">
                            In selected period
                        </p>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Stock Movement Trend" subtitle="Incoming vs outgoing quantity during the selected period">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <canvas ref="trendCanvas" v-show="hasLoadedOnce"></canvas>
                </div>
            </x-ui.card>

            <x-ui.card title="On Hand by Category" subtitle="Share of current stock by catalog category">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="size-48 animate-pulse rounded-full bg-zinc-100"></div>
                    </div>
                    <div v-else-if="hasLoadedOnce && categories.length === 0" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <x-icon name="tag" class="size-8 text-zinc-300" />
                        <p class="text-sm text-zinc-500">No category stock for these filters</p>
                    </div>
                    <canvas ref="categoryCanvas" v-show="hasLoadedOnce && categories.length > 0"></canvas>
                </div>
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Stock by Branch" subtitle="Available vs allocated quantity currently held">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <div v-else-if="branches.length === 0" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <x-icon name="building-office" class="size-8 text-zinc-300" />
                        <p class="text-sm text-zinc-500">No branch stock for these filters</p>
                    </div>
                    <canvas ref="branchCanvas" v-show="hasLoadedOnce && branches.length > 0"></canvas>
                </div>
            </x-ui.card>

            {{-- <x-ui.card title="Stock Aging" subtitle="On-hand quantity by receipt age">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="bucket in aging" :key="bucket.bucket">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-medium text-zinc-800">@{{ bucket.label }}</p>
                            <span class="text-sm font-semibold tabular-nums text-zinc-800">@{{ displayValue(bucket.quantity) }}</span>
                        </div>
                        <p class="text-xs text-zinc-400">@{{ bucket.lines }} line@{{ bucket.lines === 1 ? '' : 's' }}</p>
                        <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                            <div class="h-full rounded-full transition-all duration-700 ease-out"
                                :class="bucket.bucket === '90+' ? 'bg-rose-500' : (bucket.bucket === '61-90' ? 'bg-amber-500' : 'bg-brand-dark')"
                                :style="{ width: barWidth(bucket.quantity, agingMax) + '%' }"></div>
                        </div>
                    </div>
                </div>
            </x-ui.card> --}}
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card title="Largest Catalog Positions" subtitle="Ranked by current on-hand quantity">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="topCatalogs.length === 0" class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="book-open" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No catalog stock for these filters</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="(catalog, index) in topCatalogs" :key="catalog.catalog_id" class="flex items-center gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                            @{{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ catalog.name }}</p>
                                {{-- <span class="shrink-0 text-sm font-semibold tabular-nums text-zinc-800">@{{ displayValue(catalog.on_hand) }}</span> --}}
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ catalog.category || 'Uncategorized' }} · @{{ catalog.available_stock }} available / @{{ catalog.allocated_stock }} allocated</p>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-dark transition-all duration-700 ease-out"
                                    :style="{ width: barWidth(catalog.on_hand, topCatalogs[0].on_hand) + '%' }"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </x-ui.card>

            {{-- <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2" title="Stock Alerts" subtitle="Lines that are out, low, fully allocated, or aging">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3 p-6">
                    <div v-for="n in 4" :key="n" class="h-10 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>

                <div v-else-if="stockAlerts.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                    <span class="flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-500">
                        <x-icon name="shield-check" class="size-6" />
                    </span>
                    <p class="text-sm font-medium text-zinc-700">No stock alerts</p>
                    <p class="text-xs text-zinc-500">All matching lines are within healthy levels.</p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                <th class="px-6 py-3">Catalog</th>
                                <th class="px-6 py-3">Branch</th>
                                <th class="px-6 py-3">Available</th>
                                <th class="hidden px-6 py-3 lg:table-cell">Allocated</th>
                                <th class="px-6 py-3">Age</th>
                                <th class="px-6 py-3">Level</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="alert in stockAlerts" :key="alert.batch_id" class="transition hover:bg-zinc-50">
                                <td class="px-6 py-3.5">
                                    <div class="font-medium text-zinc-800">@{{ alert.catalog }}</div>
                                    <div class="text-xs text-zinc-400">@{{ alert.catalog_code }} · @{{ alert.batch_number }}</div>
                                </td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ alert.branch || '—' }}</td>
                                <td class="px-6 py-3.5 tabular-nums text-zinc-600">@{{ alert.available_stock }}</td>
                                <td class="hidden px-6 py-3.5 tabular-nums text-zinc-600 lg:table-cell">@{{ alert.allocated_stock }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ alert.age_days === null ? '—' : alert.age_days + 'd' }}</td>
                                <td class="px-6 py-3.5">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold" :class="healthClass(alert.health)">
                                        @{{ alert.level }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </x-ui.card> --}}
        </div>

        <x-ui.card :padded="false" class="overflow-hidden" title="Branch Summary" subtitle="Current stock position and health by branch">
            <x-slot:action>
    <button
        type="button"
        v-on:click="exportCsv"
        :disabled="branches.length === 0"
        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase transition hover:bg-zinc-50 hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40"
    >
        <x-icon name="document-arrow-down" class="size-3.5" />
        CSV
    </button>
</x-slot:action>
            <div v-if="loading && !hasLoadedOnce" class="space-y-3 p-6">
                <div v-for="n in 4" :key="n" class="h-10 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="branches.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <x-icon name="building-office" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No branch stock for these filters</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Branch</th>
                            <th class="px-6 py-3">Current Stock</th>
                            <th class="px-6 py-3">Godown Stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="branch in branches" :key="branch.branch_id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5 font-medium text-zinc-800">@{{ branch.branch }}</td>
                            <td class="px-6 py-3.5 tabular-nums text-zinc-600">@{{ displayValue(branch.current_stock ?? branch.available_stock) }}</td>
                            <td class="px-6 py-3.5 font-semibold tabular-nums text-zinc-800">
                                @{{ displayValue(branch.godown_stock) }}
                            </td>
                            {{-- <td class="px-6 py-3.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold" :class="utilizationClass(branch.utilization_pct)">
                                    @{{ branch.utilization_pct }}%
                                </span>
                            </td> --}}
                            {{-- <td class="px-6 py-3.5 text-zinc-600">@{{ branch.out_of_stock + branch.low_stock }}</td> --}}
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        <x-ui.card :padded="false" class="overflow-hidden" title="Stock Lines" subtitle="Every catalog batch matching your filters, ranked by remaining stock">
            <x-slot:action>
                <div class="flex items-center gap-2">
                    <button type="button" v-on:click="exportReport('excel')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark">
                        <x-icon name="document-arrow-down" class="size-3.5" />
                        Excel
                    </button>
                    <button type="button" v-on:click="exportReport('pdf')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark">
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
                <button type="button" v-on:click="fetchDetails" class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try again</button>
            </div>

            <div v-else-if="details.items.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <x-icon name="cube" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No stock lines found</p>
                <p class="text-xs text-zinc-500">Try widening filters or choosing another health level.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Catalog</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Branch</th>
                            <th class="hidden px-6 py-3 xl:table-cell">Batch</th>
                            <th class="px-6 py-3">Current Stock</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Allocated</th>
                            {{-- <th class="px-6 py-3">On Hand</th> --}}
                            {{-- <th class="hidden px-6 py-3 xl:table-cell">Age</th>
                            <th class="px-6 py-3">Health</th> --}}
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="item in details.items" :key="item.id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ item.catalog }}</div>
                                <div class="text-xs text-zinc-400">@{{ item.catalog_code }} · @{{ item.category || 'Uncategorized' }}</div>
                            </td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ item.branch || '—' }}</td>
                            <td class="hidden px-6 py-3.5 font-mono text-xs text-zinc-600 xl:table-cell">@{{ item.batch_number || '—' }}</td>
                            <td class="px-6 py-3.5 tabular-nums text-zinc-600">@{{ item.current_stock ?? item.available_stock }}</td>
                            <td class="hidden px-6 py-3.5 tabular-nums text-zinc-600 lg:table-cell">@{{ item.allocated_stock }}</td>
                            {{-- <td class="px-6 py-3.5 font-semibold tabular-nums text-zinc-800">@{{ item.on_hand }}</td> --}}
                            {{-- <td class="hidden px-6 py-3.5 text-zinc-600 xl:table-cell">@{{ item.age_days === null ? '—' : item.age_days + 'd' }}</td>
                            <td class="px-6 py-3.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold" :class="healthClass(item.health)">
                                    @{{ item.health_label }}
                                </span>
                            </td> --}}
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-pagination-controls
                page-expr="details.page"
                last-page-expr="details.lastPage"
                go-to-page="goToDetailsPage"
                visible-when="!details.loading && !details.loadError && details.items.length > 0"
            />
        </x-ui.card>
    </div>
@endsection
