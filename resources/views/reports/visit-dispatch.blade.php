@extends('layouts.admin')

@section('title', 'Visit and Dispatch Report')
@section('subtitle', 'Analyze visit frequency and catalog dispatch trends across salesmen and branches')

@push('head')
    @vite('resources/js/reports/visit-dispatch.js')
@endpush

@section('content')
    <div id="visit-dispatch-report-app" class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-visit-dispatch-data') }}"
        data-details-endpoint="{{ route('report-visit-dispatch-details') }}"
        data-dispatch-details-endpoint="{{ route('report-visit-dispatch-dispatch-details') }}"
        data-branches='@json($branches)' data-salesmen='@json($salesmen)'
        data-customers='@json($customers)' data-catalogs='@json($catalogs)' v-cloak>
        {{-- Filter bar --}}
        <div class="animate-fade-up rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-7">
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Shop
                            Name</label>
                        <select v-model="filters.customerId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All shops</option>
                            <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                @{{ customer.shop_name || customer.name }}@{{ customer.code ? ` (${customer.code})` : '' }}</option>
                        </select>
                    </div>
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
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Salesman</label>
                        <select v-model="filters.salesmanId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All salesmen</option>
                            <option v-for="salesman in salesmen" :key="salesman.id" :value="salesman.id">
                                @{{ salesmanLabel(salesman) }}</option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog</label>
                        <select v-model="filters.catalogId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All catalogs</option>
                            <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                                @{{ catalog.name }}@{{ catalog.code ? ` (${catalog.code})` : '' }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Visit
                            type</label>
                        <select v-model="filters.visitType" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="all">All types</option>
                            <option value="distribution">Distribution</option>
                            <option value="follow_up">Visit</option>
                        </select>
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    {{-- <button type="button" v-on:click="applyPreset(7)"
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
                    </button> --}}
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

        {{-- KPI cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ([
            ['key' => 'total_visits', 'label' => 'Total Visits', 'icon' => 'map-pin', 'bg' => 'bg-sky-500/10 text-sky-600'],
            ['key' => 'total_dispatches', 'label' => 'Total Dispatches', 'icon' => 'truck', 'bg' => 'bg-amber-500/10 text-amber-600'],
            ['key' => 'dispatched_quantity', 'label' => 'Dispatched Quantity', 'icon' => 'book-open', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
            ['key' => 'customer_returned_quantity', 'label' => 'Customer Returns', 'icon' => 'arrow-path', 'bg' => 'bg-violet-500/10 text-violet-600'],
            ['key' => 'godown_returned_quantity', 'label' => 'Godown Returns', 'icon' => 'arrow-path', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
            ['key' => 'damaged_quantity', 'label' => 'Damaged', 'icon' => 'exclamation-circle', 'bg' => 'bg-amber-500/10 text-amber-600'],
            ['key' => 'lost_quantity', 'label' => 'Lost', 'icon' => 'exclamation-circle', 'bg' => 'bg-rose-500/10 text-rose-600'],
            // ['key' => 'conversion_rate', 'label' => 'Conversion Rate', 'icon' => 'arrows-right-left', 'bg' => 'bg-violet-500/10 text-violet-600', 'suffix' => '%'],
            ['key' => 'active_salesmen', 'label' => 'Active Salesmen', 'icon' => 'users', 'bg' => 'bg-rose-500/10 text-rose-600'],
            ['key' => 'customers_reached', 'label' => 'Customers Reached', 'icon' => 'identification', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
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
                            <svg class="size-3" :class="kpis.{{ $tile['key'] }}.up ? '' : 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 10.5 12 3m0 0 7.5 7.5M12 3v18" />
                            </svg>
                            <span v-text="Math.abs(kpis.{{ $tile['key'] }}.delta_pct)"></span>%
                        </span> --}}
                    </div>
                    <p class="mt-4 text-2xl font-semibold tracking-tight text-zinc-900">
                        <span v-if="loading && !hasLoadedOnce"
                            class="inline-block h-7 w-16 animate-pulse rounded bg-zinc-100"></span>
                        <span v-else>
                            <span v-text="displayValue(kpis.{{ $tile['key'] }}.value)"></span>{{ $tile['suffix'] ?? '' }}
                        </span>
                    </p>
                    <p class="mt-1 text-sm font-medium text-zinc-600">{{ $tile['label'] }}</p>
                    {{-- <p class="mt-0.5 text-xs text-zinc-500">vs previous period</p> --}}
                </div>
            @endforeach
        </div>

        {{-- Trend + Visit type --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Visits vs. Dispatches Trend"
                subtitle="Field activity over the selected date range">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <canvas ref="trendCanvas" v-show="hasLoadedOnce"></canvas>
                </div>
            </x-ui.card>

            <x-ui.card title="Visit & Distribution Breakdown"
                subtitle="Visit and distribution summary for the selected period">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="size-48 animate-pulse rounded-full bg-zinc-100"></div>
                    </div>
                    <canvas ref="visitTypeCanvas" v-show="hasLoadedOnce"></canvas>
                </div>
            </x-ui.card>
        </div>

        {{-- Branch performance + Top salesmen --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Branch Performance" subtitle="Visits vs. dispatches by branch">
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

            <x-ui.card title="Top Salesmen" subtitle="Ranked by visits in range">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="topSalesmen.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="users" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No salesman activity yet</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="(salesman, index) in topSalesmen" :key="salesman.salesman_id"
                        class="flex items-center gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                            @{{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ salesman.name }}</p>
                                <p class="shrink-0 text-xs text-zinc-500">@{{ salesman.visits }} visits</p>
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ salesman.dispatched_quantity }} catalogs dispatched</p>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-dark transition-all duration-700 ease-out"
                                    :style="{ width: barWidth(salesman.visits, topSalesmen[0].visits) + '%' }"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        </div>

        {{-- Top customers + Branch table --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card title="Top Customers" subtitle="Ranked by catalogs dispatched">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="topCustomers.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="identification" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No dispatches yet</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="(customer, index) in topCustomers" :key="customer.customer_id"
                        class="flex items-center gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                            @{{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ customer.name }}</p>
                                <p class="shrink-0 text-xs text-zinc-500">@{{ customer.dispatched_quantity }} pcs</p>
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ customer.dispatches }}
                                dispatch@{{ customer.dispatches === 1 ? '' : 'es' }}</p>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-gold transition-all duration-700 ease-out"
                                    :style="{
                                        width: barWidth(customer.dispatched_quantity, topCustomers[0]
                                            .dispatched_quantity) + '%'
                                    }">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2" title="Branch Summary"
                subtitle="Visits, dispatches and conversion by branch">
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
                            <tr
                                class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                <th class="px-6 py-3">Branch</th>
                                <th class="px-6 py-3">Visits</th>
                                <th class="px-6 py-3">Dispatches</th>
                                <th class="px-6 py-3">Dispatched Qty</th>
                                {{-- <th class="px-6 py-3">Conversion</th> --}}
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="branch in branches" :key="branch.branch_id" class="transition hover:bg-zinc-50">
                                <td class="px-6 py-3.5 font-medium text-zinc-800">@{{ branch.branch }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.visits }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.dispatches }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.dispatched_quantity }}</td>
                                {{-- <td class="px-6 py-3.5">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-16 overflow-hidden rounded-full bg-zinc-100">
                                            <div class="h-full rounded-full bg-emerald-500" :style="{ width: Math.min(100, branch.conversion_rate) + '%' }"></div>
                                        </div>
                                        <span class="text-xs font-medium text-zinc-600">@{{ branch.conversion_rate }}%</span>
                                    </div>
                                </td> --}}
                            </tr>
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>

        {{-- Detailed visit log --}}
        <x-ui.card :padded="false" class="overflow-hidden" title="Detailed Visit Only Log"
            subtitle="Every visit in range, with its dispatches">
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
                    <x-icon name="map-pin" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No visits found</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Code</th>
                            <th class="px-6 py-3">Date</th>
                            <th class="px-6 py-3">Shop Name</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Salesman</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Branch</th>
                            {{-- <th class="px-6 py-3">Type</th> --}}
                            {{-- <th class="px-6 py-3">Dispatches</th> --}}
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="visit in details.items" :key="visit.id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5">
                                <span
                                    class="flex w-fit shrink-0 items-center rounded-lg bg-brand-dark px-2 py-1 text-xs font-bold tracking-wide text-brand-gold-light">@{{ visit.code }}</span>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap text-zinc-600">
                                <div>@{{ formatDate(visit.visit_date_iso) }}</div>
                                <div class="text-xs text-zinc-400">@{{ formatTime(visit.visit_date_iso) }}</div>
                            </td>

                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ visit.shop_name || '—' }}</div>
                                <div class="text-xs text-zinc-400">@{{ visit.customer_code }}</div>
                            </td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ visit.salesman || '—' }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ visit.branch || '—' }}</td>
                            {{-- <td class="px-6 py-3.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold" :class="typeBadgeClass(visit.visit_type)">
                                    @{{ typeLabel(visit.visit_type) }}
                                </span>
                            </td> --}}
                            {{-- <td class="px-6 py-3.5">
                                <span v-if="visit.dispatches_count > 0" class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                    <x-icon name="truck" class="size-3" />
                                    @{{ visit.dispatches_count }} · @{{ visit.dispatched_quantity }} pcs
                                </span>
                                <span v-else class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-medium text-zinc-400">
                                    No dispatch
                                </span>
                            </td> --}}
                        </tr>
                    </tbody>
                </table>
            </div>

            <x-pagination-controls page-expr="details.page" last-page-expr="details.lastPage"
                go-to-page="goToDetailsPage"
                visible-when="!details.loading && !details.loadError && details.items.length > 0" />
        </x-ui.card>

        {{-- Detailed dispatch log --}}
        <x-ui.card :padded="false" class="overflow-hidden" title="Detailed Visit & Dispatch Log"
            subtitle="Every catalog dispatch in range">
            <x-slot:action>
                <div class="flex items-center gap-2">
                    <button type="button" v-on:click="exportDispatchReport('excel')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark"
                        title="Export Excel">
                        <x-icon name="document-arrow-down" class="size-3.5" />
                        Excel
                    </button>

                    <button type="button" v-on:click="exportDispatchReport('pdf')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold tracking-wide text-zinc-600 uppercase shadow-sm transition hover:bg-zinc-50 hover:text-brand-dark"
                        title="Export PDF">
                        <x-icon name="document-arrow-down" class="size-3.5" />
                        PDF
                    </button>
                </div>
            </x-slot:action>

            <div v-if="dispatchDetails.loading" class="space-y-3 p-6">
                <div v-for="n in 6" :key="n" class="h-12 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>
            <div v-else-if="dispatchDetails.loadError" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-red-50 text-red-500"><x-icon
                        name="exclamation-circle" class="size-6" /></span>
                <p class="text-sm font-medium text-zinc-700">@{{ dispatchDetails.loadError }}</p>
                <button type="button" v-on:click="fetchDispatchDetails"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>
            <div v-else-if="dispatchDetails.items.length === 0"
                class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400"><x-icon
                        name="truck" class="size-6" /></span>
                <p class="text-sm font-medium text-zinc-700">No dispatches found</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Code</th>
                            <th class="px-6 py-3">Date</th>
                            <th class="px-6 py-3">Catalog</th>
                            <th class="px-6 py-3">Shop Name</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Salesman</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Branch</th>
                            <th class="px-6 py-3">Quantity</th>
                            <th class="px-6 py-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="dispatch in dispatchDetails.items" :key="dispatch.id"
                            class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5">
                                <span
                                    class="inline-flex items-center rounded-md bg-brand-dark px-2 py-1 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                    @{{ dispatch.code || ('D' + String(dispatch.id).padStart(5, '0')) }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap text-zinc-600">
                                <div>@{{ formatDate(dispatch.dispatched_at_iso) }}</div>
                                <div class="text-xs text-zinc-400">@{{ formatTime(dispatch.dispatched_at_iso) }}</div>
                            </td>
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ dispatch.catalog || '—' }}</div>
                                <div class="text-xs text-zinc-400">@{{ dispatch.catalog_code || dispatch.batch_number || '' }}</div>
                            </td>
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ dispatch.shop_name || '—' }}</div>
                                <div class="text-xs text-zinc-400">@{{ dispatch.customer_code || '' }}</div>
                            </td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ dispatch.salesman || '—' }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ dispatch.branch || '—' }}</td>
                            <td class="px-6 py-3.5"><span
                                    class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">@{{ dispatch.quantity }}
                                    pcs</span></td>
                            <td class="max-w-56 px-6 py-3.5 text-zinc-500">@{{ dispatch.notes || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <x-pagination-controls page-expr="dispatchDetails.page" last-page-expr="dispatchDetails.lastPage"
                go-to-page="goToDispatchDetailsPage"
                visible-when="!dispatchDetails.loading && !dispatchDetails.loadError && dispatchDetails.items.length > 0" />
        </x-ui.card>
    </div>
@endsection
