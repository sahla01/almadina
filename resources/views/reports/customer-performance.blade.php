@extends('layouts.admin')

@section('title', 'Customer Performance Report')
@section('subtitle', 'Track engagement and activity trends across your customer base')

@push('head')
    @vite('resources/js/reports/customer-performance.js')
@endpush

@section('content')
    <div id="customer-performance-report-app" class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-customer-performance-data') }}"
        data-details-endpoint="{{ route('report-customer-performance-details') }}"
        data-branches='@json($branches)' data-customers='@json($customers)'
        data-catalogs='@json($catalogs)' data-salesmen='@json($salesmen)' data-customer-groups='@json($customerGroups)' v-cloak>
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
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Customer Group</label>
                        <select v-model="filters.customerGroupId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All groups</option>
                            <option v-for="group in customerGroups" :key="group.id" :value="group.id">@{{ group.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                            Shop Name
                        </label>

                        <select v-model="filters.customerId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                            <option :value="null">All shops</option>

                            <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                @{{ customer.shop_name || customer.name }}@{{ customer.code ? ` (${customer.code})` : '' }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog</label>
                        <select v-model="filters.catalogId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All catalogs</option>
                            <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                                @{{ catalog.name }} (@{{ catalog.code }})</option>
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

        {{-- Dormant alert banner --}}
        {{-- <div v-if="hasLoadedOnce && kpis.dormant_customers.value > 0"
            class="animate-fade-up flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <x-icon name="bell" class="size-5 shrink-0" />
            <span class="flex-1">
                <span class="font-semibold" v-text="kpis.dormant_customers.value"></span>
                customer@{{ kpis.dormant_customers.value === 1 ? '' : 's' }} not visited in over 45 days — see "Customers Needing Attention" below.
            </span>
        </div> --}}

        {{-- KPI cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
            @foreach ([
                ['key' => 'total_customers', 'label' => 'Total Customers', 'icon' => 'identification', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
                 ['key' => 'active_customers', 'label' => 'Active Customers', 'icon' => 'user-circle', 'bg' => 'bg-sky-500/10 text-sky-600'],
                 ['key' => 'total_visits', 'label' => 'Total Visits', 'icon' => 'map-pin', 'bg' => 'bg-amber-500/10 text-amber-600'],
            //  ['key' => 'avg_visits_per_customer', 'label' => 'Avg Visits / Customer', 'icon' => 'trending', 'bg' => 'bg-violet-500/10 text-violet-600'],
              ['key' => 'dispatched_quantity', 'label' => 'Dispatched Quantity', 'icon' => 'truck', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
              ['key' => 'customer_returned_quantity', 'label' => 'Customer Returns', 'icon' => 'arrow-path', 'bg' => 'bg-violet-500/10 text-violet-600'],
              ['key' => 'damaged_quantity', 'label' => 'Damaged', 'icon' => 'exclamation-circle', 'bg' => 'bg-amber-500/10 text-amber-600'],
              ['key' => 'lost_quantity', 'label' => 'Lost', 'icon' => 'exclamation-circle', 'bg' => 'bg-rose-500/10 text-rose-600'],
              ['key' => 'dormant_customers', 'label' => 'Dormant Customers', 'icon' => 'bell', 'bg' => 'bg-rose-500/10 text-rose-600', 'invert' => true]] as $i => $tile)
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
                        <span v-else>
                            <span v-text="displayValue(kpis.{{ $tile['key'] }}.value)"></span>
                        </span>
                    </p>
                    <p class="mt-1 text-sm font-medium text-zinc-600">{{ $tile['label'] }}</p>
                    {{-- <p class="mt-0.5 text-xs text-zinc-500">vs previous period</p> --}}
                </div>
            @endforeach
        </div>

        {{-- Trend + Group breakdown --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Customer Visit Trend"
                subtitle="Visits and unique customers reached over the selected date range">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="h-56 w-full animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>
                    <canvas ref="trendCanvas" v-show="hasLoadedOnce"></canvas>
                </div>
            </x-ui.card>

            <x-ui.card title="Customer Group Comparison" subtitle="Share of visits by customer group">
                <div class="relative h-72">
                    <div v-if="loading && !hasLoadedOnce" class="absolute inset-0 flex items-center justify-center">
                        <div class="size-48 animate-pulse rounded-full bg-zinc-100"></div>
                    </div>
                    <div v-else-if="hasLoadedOnce && groups.length === 0"
                        class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <x-icon name="tag" class="size-8 text-zinc-300" />
                        <p class="text-sm text-zinc-500">No group activity in this range</p>
                    </div>
                    <canvas ref="groupCanvas" v-show="hasLoadedOnce && groups.length > 0"></canvas>
                </div>
            </x-ui.card>
        </div>

        {{-- Branch performance + Most visited --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card class="xl:col-span-2" title="Visit Frequency by Region" subtitle="Customers and visits by branch">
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

            <x-ui.card title="Most Visited Customers" subtitle="Ranked by visits in range">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="mostVisited.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="identification" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No visits recorded yet</p>
                </div>
                <div v-else class="space-y-4">
                    <div v-for="(customer, index) in mostVisited" :key="customer.customer_id"
                        class="flex items-center gap-3">
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-500">
                            @{{ index + 1 }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm font-medium text-zinc-800">@{{ customer.shop_name || customer.name }}</p>
                                <p class="shrink-0 text-xs text-zinc-500">@{{ customer.visits }} visits</p>
                            </div>
                            <p class="truncate text-xs text-zinc-500">@{{ customer.branch || 'Unassigned' }}</p>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-dark transition-all duration-700 ease-out"
                                    :style="{ width: barWidth(customer.visits, mostVisited[0].visits) + '%' }"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        </div>

        {{-- Needs attention + Branch table --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-ui.card title="Not visited recently">
                <x-slot:subtitleContent>
    <span v-if="filteredNeedsAttention.length > 0"
        class="inline-flex rounded-full bg-[#fef3c7] px-3 py-1 text-xs font-bold text-[#92400e]">
        @{{ filteredNeedsAttention.length }} over 15 days
    </span>
</x-slot:subtitleContent>
                <x-slot:action>
    <button type="button"
        v-if="needsAttention.length > 0"
        v-on:click="openAttentionModal"
        class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 hover:text-brand-dark">

        <x-icon name="arrows-pointing-out" class="size-3.5" />
        View All
    </button>
</x-slot:action>

                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 5" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="needsAttention.length === 0"
                    class="flex h-56 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="shield-check" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">All customers are up to date</p>
                </div>
                <div v-else class="space-y-3">
                    {{-- Search within card --}}
                    <div class="relative w-full">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="attentionSearch" v-on:input="attentionPage = 1; modalAttentionPage = 1;"
                            placeholder="Search Customers / Salesman"
                            class="w-full rounded-xl border border-zinc-200 bg-white py-2 pr-3 pl-9 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div v-if="filteredNeedsAttention.length === 0" class="py-6 text-center text-xs text-zinc-400">
                        No customers match "@{{ attentionSearch }}".
                    </div>

                    <div v-else v-for="customer in paginatedNeedsAttention" :key="customer.customer_id"
                        class="flex items-center justify-between rounded-2xl border border-zinc-100 bg-zinc-50/70 p-3.5 transition hover:bg-zinc-100/70 hover:border-zinc-200">
                        <div class="min-w-0 pr-3">
                            <a :href="'/customers/' + customer.customer_id"
                                class="block truncate text-xs sm:text-sm font-bold text-zinc-900 uppercase tracking-tight hover:text-brand-dark hover:underline">
                                @{{ customer.shop_name || customer.name }}
                            </a>
                            <p class="mt-0.5 truncate text-[11px] text-zinc-500">
                                @{{ customer.subtitle || ('Assigned to ' + (customer.salesman || 'Unassigned')) }}
                            </p>
                        </div>
                        <span class="shrink-0 rounded-full bg-[#fef3c7] px-3 py-1 text-xs font-bold text-[#92400e] shadow-xs">
                            @{{ customer.formatted_days || (customer.days_since ? customer.days_since + ' days' : '0 days') }}
                        </span>
                    </div>

                    {{-- Card pagination controls --}}
                    <div v-if="attentionTotalPages > 1"
                        class="flex items-center justify-between border-t border-zinc-100 pt-2.5 text-xs">
                        <button type="button" v-on:click="goToAttentionPage(attentionPage - 1)"
                            :disabled="attentionPage <= 1"
                            class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Previous
                        </button>
                        <span class="text-xs text-zinc-400">
                            Page @{{ attentionPage }} of @{{ attentionTotalPages }}
                        </span>
                        <button type="button" v-on:click="goToAttentionPage(attentionPage + 1)"
                            :disabled="attentionPage >= attentionTotalPages"
                            class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Next
                        </button>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padded="false" class="overflow-hidden xl:col-span-2" title="Branch Summary"
                subtitle="Customers, visits and dispatches by branch">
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
                                <th class="px-6 py-3">Customers</th>
                                <th class="px-6 py-3">Visits</th>
                                {{-- <th class="px-6 py-3">Active Customers</th> --}}
                                <th class="px-6 py-3">Dispatched Qty</th>
                                {{-- <th class="px-6 py-3">Avg Visits</th> --}}
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="branch in branches" :key="branch.branch_id" class="transition hover:bg-zinc-50">
                                <td class="px-6 py-3.5 font-medium text-zinc-800">@{{ branch.branch }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.customers }}</td>
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.visits }}</td>
                                {{-- <td class="px-6 py-3.5 text-zinc-600">@{{ branch.active_customers }}</td> --}}
                                <td class="px-6 py-3.5 text-zinc-600">@{{ branch.dispatched_quantity }}</td>
                                {{-- <td class="px-6 py-3.5 text-zinc-600">@{{ branch.avg_visits_per_customer }}</td> --}}
                            </tr>
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>

        {{-- Customer directory --}}
        <x-ui.card :padded="false" class="overflow-hidden" title="Customer Directory"
            subtitle="Every customer matching your filters, with activity for the selected range">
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
                    <x-icon name="identification" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No customers found</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Shop Name</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Branch</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Group</th>
                            <th class="hidden px-6 py-3 lg:table-cell">Salesman</th>
                            <th class="px-6 py-3">Visits</th>
                            <th class="px-6 py-3">Last Visit</th>
                            <th class="px-6 py-3">Dispatched Qty</th>
                            <th class="px-6 py-3">Returned</th>
                            <th class="px-6 py-3">Damaged</th>
                            <th class="px-6 py-3">Lost</th>
                            <th class="px-6 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="customer in details.items" :key="customer.id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ customer.shop_name || customer.name }}</div>
                                <div class="text-xs text-zinc-400">@{{ customer.code }}</div>
                            </td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ customer.branch || '—' }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ customer.group || '—' }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ customer.salesman || '—' }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ customer.visits_count }}</td>
                            <td class="px-6 py-3.5 whitespace-nowrap text-zinc-600">@{{ customer.last_visit_date || 'Never' }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ customer.dispatched_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ customer.customer_returned_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ customer.damaged_quantity }}</td>
                            <td class="px-6 py-3.5 text-zinc-600">@{{ customer.lost_quantity }}</td>
                            <td class="px-6 py-3.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="customer.status === 'active' ? 'bg-emerald-50 text-emerald-700' :
                                        'bg-zinc-100 text-zinc-500'">
                                    @{{ customer.status === 'active' ? 'Active' : 'Inactive' }}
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

        {{-- Modal: Not Visited Recently (View All) --}}
        <div v-if="showAttentionModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
            v-cloak>
            {{-- Backdrop --}}
            <div class="fixed inset-0 bg-zinc-900/60 backdrop-blur-sm transition-opacity"
                v-on:click="closeAttentionModal"></div>

            {{-- Dialog Box --}}
            <div class="relative z-10 w-full max-w-4xl overflow-hidden rounded-3xl bg-white shadow-2xl transition-all">
                {{-- Header --}}
                <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-4">
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h3 class="text-base font-bold text-zinc-900">
                                Not visited recently
                            </h3>
                            <span class="rounded-full bg-[#fef3c7] px-3 py-0.5 text-xs font-bold text-[#92400e]">
                                @{{ filteredNeedsAttention.length }} over 15 days
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-zinc-400">
                            Customers sorted by days without visits
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" v-on:click="exportAttentionCsv"
                            :disabled="filteredNeedsAttention.length === 0"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-50 disabled:opacity-40">
                            <x-icon name="archive-box" class="size-3.5" />
                            Export CSV
                        </button>
                        <button type="button" v-on:click="closeAttentionModal"
                            class="rounded-lg p-1.5 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                            <x-icon name="x-mark" class="size-5" />
                        </button>
                    </div>
                </div>

                {{-- Search --}}
                <div class="border-b border-zinc-100 bg-zinc-50/50 px-6 py-3">
                    <div class="relative w-full">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                            <x-icon name="magnifying-glass" class="size-4 text-zinc-400" />
                        </div>
                        <input type="text" v-model="attentionSearch" v-on:input="attentionPage = 1; modalAttentionPage = 1;"
                            placeholder="Search Customers / Salesman"
                            class="w-full rounded-xl border border-zinc-200 bg-white py-2 pr-3 pl-9 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                </div>

                {{-- Cards list --}}
                <div class="max-h-[60vh] overflow-y-auto">
                    <div v-if="filteredNeedsAttention.length === 0" class="flex flex-col items-center justify-center py-16 text-center">
                        <x-icon name="shield-check" class="size-10 text-zinc-300" />
                        <p class="mt-2 text-sm font-medium text-zinc-700">No customers found</p>
                        <p class="text-xs text-zinc-400">All customers matching the search are up to date.</p>
                    </div>
                    <div v-else class="grid grid-cols-1 gap-3 p-5 md:grid-cols-2">
                        <div v-for="c in modalPaginatedNeedsAttention" :key="c.customer_id"
                            class="flex items-center justify-between rounded-2xl border border-zinc-100 bg-zinc-50/70 p-3.5 transition hover:border-zinc-200 hover:bg-zinc-100/70">
                            <div class="min-w-0 pr-3">
                                <a :href="'/customers/' + c.customer_id" target="_blank"
                                    class="block truncate text-xs sm:text-sm font-bold text-zinc-900 uppercase tracking-tight hover:text-brand-dark hover:underline">
                                    @{{ c.shop_name || c.name }}
                                </a>
                                <p class="mt-0.5 truncate text-[11px] text-zinc-500">
                                    @{{ c.subtitle || ('Assigned to ' + (c.salesman || 'Unassigned')) }}
                                </p>
                            </div>
                            <span class="shrink-0 rounded-full bg-[#fef3c7] px-3 py-1 text-xs font-bold text-[#92400e] shadow-xs">
                                @{{ c.formatted_days || (c.days_since ? c.days_since + ' days' : '0 days') }}
                            </span>
                        </div>
                    </div>
                </div>

                {{-- Modal Footer with Pagination --}}
                <div class="flex items-center justify-between border-t border-zinc-100 bg-zinc-50/50 px-6 py-3 text-xs">
                    <span class="text-zinc-500">
                        Showing @{{ modalFrom }} to @{{ modalTo }} of @{{ filteredNeedsAttention.length }} customers
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" v-on:click="goToModalAttentionPage(modalAttentionPage - 1)"
                            :disabled="modalAttentionPage <= 1"
                            class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Previous
                        </button>
                        <span class="px-2 text-xs text-zinc-400">
                            Page @{{ modalAttentionPage }} of @{{ modalAttentionTotalPages }}
                        </span>
                        <button type="button" v-on:click="goToModalAttentionPage(modalAttentionPage + 1)"
                            :disabled="modalAttentionPage >= modalAttentionTotalPages"
                            class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Next
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
