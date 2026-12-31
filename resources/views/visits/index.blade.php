@extends('layouts.admin')

@section('title', 'Visits & Dispatches')
@section('subtitle', 'Track customer visits and catalogs handed out in the field')

@push('head')
    @vite('resources/js/visits.js')
@endpush

@section('content')
    <div id="visits-dispatches-app" class="mx-auto max-w-[1600px] space-y-4" data-overview-url="{{ route('visits.overview') }}"
        data-visits-url="{{ route('visits.data') }}" data-dispatches-url="{{ route('visits.dispatches.data') }}"
        data-customers='@json($customers)' data-catalogs='@json($catalogs)'
        data-salesmen='@json($salesmen)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="map-pin" label="Visits" tone="brand">
                <span v-if="overviewLoading" class="inline-block h-6 w-12 animate-pulse rounded bg-zinc-100"></span>
                <span v-else>@{{ overview.total_visits }}</span>
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="truck" label="Dispatches" tone="amber" :delay="40">
                <span v-if="overviewLoading" class="inline-block h-6 w-12 animate-pulse rounded bg-zinc-100"></span>
                <span v-else>@{{ overview.total_dispatches }}</span>
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="book-open" label="Catalogs" tone="emerald" :delay="80">
                <span v-if="overviewLoading" class="inline-block h-6 w-12 animate-pulse rounded bg-zinc-100"></span>
                <span v-else>@{{ overview.dispatched_quantity }}</span>
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="identification" label="Customers" tone="violet" :delay="120">
                <span v-if="overviewLoading" class="inline-block h-6 w-12 animate-pulse rounded bg-zinc-100"></span>
                <span v-else>@{{ overview.customers_reached }}</span>
            </x-ui.compact-stat>
        </div>

        {{-- Unified workspace: tabs + filters + table --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            {{-- Tabs + breakdown --}}
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="inline-flex w-fit rounded-xl border border-zinc-200 bg-white p-0.5 shadow-sm">
                    <button type="button" v-on:click="switchTab('visits')"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="activeTab === 'visits' ? 'bg-brand-dark text-brand-gold-light shadow-sm' :
                            'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-800'">
                        <x-icon name="map-pin" class="size-3.5" />
                        Visits only
                        <span
                            class="flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-xs font-bold tabular-nums"
                            :class="activeTab === 'visits' ? 'bg-brand-gold-light/20 text-brand-gold-light' :
                                'bg-zinc-100 text-zinc-500'">
                            @{{ visits.total }}
                        </span>
                    </button>
                    <button type="button" v-on:click="switchTab('dispatches')"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="activeTab === 'dispatches' ? 'bg-brand-dark text-brand-gold-light shadow-sm' :
                            'text-zinc-500 hover:bg-zinc-50 hover:text-zinc-800'">
                        <x-icon name="truck" class="size-3.5" />
                        Visit & Dispatches
                        <span
                            class="flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-xs font-bold tabular-nums"
                            :class="activeTab === 'dispatches' ? 'bg-brand-gold-light/20 text-brand-gold-light' :
                                'bg-zinc-100 text-zinc-500'">
                            @{{ dispatches.total }}
                        </span>
                    </button>
                </div>

                <div v-if="activeTab === 'visits'" class="flex flex-wrap items-center gap-1.5">
                    {{-- <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-sky-100">
                        <span class="size-1.5 rounded-full bg-sky-500"></span>
                        Dist. @{{ visits.stats.distribution }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-gold/10 px-2 py-0.5 text-xs font-semibold text-brand-dark ring-1 ring-brand-gold/20">
                        <span class="size-1.5 rounded-full bg-brand-gold"></span>
                        New @{{ visits.stats.new_customer }}
                    </span> --}}
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-violet-50 px-2 py-0.5 text-xs font-semibold text-violet-700 ring-1 ring-violet-100">
                        <span class="size-1.5 rounded-full bg-violet-500"></span>
                        Visit @{{ visits.stats.follow_up }}
                    </span>
                </div>
                <div v-else class="flex flex-wrap items-center gap-1.5">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                        @{{ dispatches.stats.catalogs }} catalogs
                    </span>
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-100">
                        <span class="size-1.5 rounded-full bg-amber-500"></span>
                        @{{ dispatches.stats.salesmen }} salesmen
                    </span>
                </div>
            </div>

            {{-- VISITS TAB --}}
            <div v-show="activeTab === 'visits'">
                {{-- Toolbar --}}
                <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                        <div class="relative min-w-0 flex-1 sm:max-w-xs">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                            </div>
                            <input type="text" v-model="visits.search" v-on:input="onVisitsSearchInput"
                                placeholder="Search code, customer, salesman…"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>

                        {{-- <select v-model="visits.typeFilter" v-on:change="onVisitsFilterChange"
                            class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="all">All types</option>
                            <option value="distribution">Distribution</option>
                            <option value="new_customer">New Customer</option>
                            <option value="follow_up">Visit</option>
                        </select> --}}

                        <button type="button" v-on:click="visits.showAdvancedFilters = !visits.showAdvancedFilters"
                            class="relative inline-flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition"
                            :class="visits.showAdvancedFilters || visitsActiveFilterCount > 0 ?
                                'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                                'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                            <x-icon name="adjustments" class="size-3.5" />
                            Filters
                            <span v-if="visitsActiveFilterCount > 0"
                                class="flex size-4 items-center justify-center rounded-full bg-brand-dark text-xs font-bold text-brand-gold-light">
                                @{{ visitsActiveFilterCount }}
                            </span>
                            <svg class="size-3 transition" :class="visits.showAdvancedFilters ? 'rotate-180' : ''"
                                fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>

                        <p class="hidden text-xs text-zinc-400 sm:ml-auto sm:block">
                            <span
                                class="font-semibold tabular-nums text-zinc-600">@{{ visits.from }}–@{{ visits.to }}</span>
                            of @{{ visits.total }}
                        </p>
                    </div>

                    <div v-show="visits.showAdvancedFilters"
                        class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label
                                class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</label>
                            <select v-model="visits.salesmanFilter" v-on:change="onVisitsFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option :value="null">All salesmen</option>
                                <option v-for="salesman in salesmen" :key="salesman.id" :value="salesman.id">
                                    @{{ salesmanLabel(salesman) }}</option>
                            </select>
                        </div>
                        {{-- <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                customer Name
                            </label>

                            <select v-model="visits.customerFilter" v-on:change="onVisitsFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <option :value="null">All customer</option>

                                <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                    @{{ customerLabel(customer) }}
                                </option>

                            </select>
                        </div> --}}
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                Shop Name
                            </label>

                            <select v-model="visits.customerFilter" v-on:change="onVisitsFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option :value="null">All shops</option>

                                <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                    @{{ customer.shop_name || '—' }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                                from</label>
                            <input type="date" v-model="visits.dateFrom" v-on:change="onVisitsFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                                to</label>
                            <input type="date" v-model="visits.dateTo" v-on:change="onVisitsFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                                by</label>
                            <div class="flex gap-1.5">
                                <select v-model="visits.sortBy" v-on:change="onVisitsFilterChange"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option value="visit_date">Visit Date</option>
                                    <option value="created_at">Created</option>
                                </select>
                                <button type="button"
                                    v-on:click="visits.sortDir = visits.sortDir === 'asc' ? 'desc' : 'asc'; onVisitsFilterChange()"
                                    class="flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-zinc-500 transition hover:bg-zinc-100"
                                    :aria-label="visits.sortDir === 'asc' ? 'Ascending' : 'Descending'">
                                    <svg class="size-3.5 transition"
                                        :class="visits.sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="flex items-end sm:col-span-2">
                            <button type="button" v-on:click="clearVisitsAdvancedFilters"
                                :disabled="visitsActiveFilterCount === 0"
                                class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                                Clear advanced filters
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Loading / error / empty --}}
                <div v-if="visits.loading" class="space-y-2 p-4">
                    <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>

                <div v-else-if="visits.loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                        <x-icon name="exclamation-circle" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">@{{ visits.loadError }}</p>
                    <button type="button" v-on:click="fetchVisits"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                        again</button>
                </div>

                <div v-else-if="visits.items.length === 0"
                    class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                        <x-icon name="map-pin" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">No visits found</p>
                    <p class="max-w-xs text-xs text-zinc-500">Salesman visits and their catalog dispatches will show up
                        here.</p>
                    <button v-if="visitsActiveFilterCount > 0 || visits.search || visits.typeFilter !== 'all'"
                        type="button" v-on:click="clearAllVisitsFilters"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                        Clear all filters
                    </button>
                </div>

                {{-- Visits table --}}
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                {{-- <th class="w-9 px-2 py-2.5 sm:px-3"></th> --}}
                                <th class="px-3 py-2.5">Code</th>
                                <th class="px-3 py-2.5">Shop Name</th>
                                <th class="hidden px-3 py-2.5 md:table-cell">Salesman</th>
                                <th class="hidden px-3 py-2.5 lg:table-cell">Date</th>
                                <th class="px-3 py-2.5">Images</th>
                                {{-- <th class="px-3 py-2.5">Type</th> --}}
                                {{-- <th class="px-3 py-2.5">Dispatch</th> --}}
                                <th class="hidden px-3 py-2.5 xl:table-cell">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <template v-for="visit in visits.items" :key="visit.id">
                                <tr class="cursor-pointer transition hover:bg-brand-gold/[0.04]"
                                    v-on:click="toggleVisitRow(visit.id)">
                                    {{-- <td class="py-2.5 pl-2 sm:pl-3">
                                        <button type="button"
                                            class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            :aria-label="isVisitRowExpanded(visit.id) ? 'Collapse details' : 'Expand details'">
                                            <svg class="size-3.5 transition-transform duration-200"
                                                :class="isVisitRowExpanded(visit.id) ? 'rotate-180' : ''" fill="none"
                                                viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                            </svg>
                                        </button>
                                    </td> --}}
                                    <td class="px-3 py-2.5">
                                        <span
                                            class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                            @{{ visit.code }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="hidden size-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon text-xs font-bold text-brand-gold-light sm:flex">
                                                @{{ initialsFor(visit.shop_name) }}
                                            </span>
                                            <div class="min-w-0">
                                                <p class="truncate text-xs font-semibold text-zinc-800 sm:text-sm">
                                                    @{{ visit.shop_name || '—' }}</p>
                                                <p v-if="visit.customer_code" class="font-mono text-xs text-zinc-400">
                                                    @{{ visit.customer_code }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="hidden px-3 py-2.5 md:table-cell">
                                        <p class="text-xs font-medium text-zinc-700">@{{ visit.salesman || '—' }}</p>
                                        <p v-if="visit.salesman_code" class="font-mono text-xs text-zinc-400">
                                            @{{ visit.salesman_code }}</p>
                                    </td>
                                    <td
                                        class="hidden whitespace-nowrap px-3 py-2.5 text-xs font-medium text-zinc-600 lg:table-cell">
                                        <div>@{{ formatDate(visit.visit_date_iso) }}</div>
                                        <div class="text-[11px] font-normal text-zinc-400">@{{ formatTime(visit.visit_date_iso) }}</div>
                                    </td>
                                    {{-- <td class="px-3 py-2.5">
                                        <span
                                            class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold"
                                            :class="typeBadgeClass(visit.visit_type)">
                                            @{{ typeLabel(visit.visit_type) }}
                                        </span>
                                    </td> --}}
                                    {{-- <td class="px-3 py-2.5">
                                        <span v-if="visit.dispatches_count > 0"
                                            class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                                            <x-icon name="truck" class="size-3" />
                                            @{{ visit.dispatches_count }} · @{{ visit.dispatched_quantity }} pcs
                                        </span>
                                        <span v-else class="inline-flex items-center rounded-full bg-zinc-50 px-2 py-0.5 text-xs font-medium text-zinc-400 ring-1 ring-zinc-100">
                                            None
                                        </span>
                                    </td> --}}
                                    <td class="px-3 py-2.5">
                                        <div v-if="visit.images && visit.images.length" class="flex items-center gap-1.5">

                                            <button v-for="image in visit.images.slice(0, 3)" :key="image.id"
                                                type="button"
                                                v-on:click.stop="openImage(visit.images, visit.images.indexOf(image))"
                                                class="group relative size-10 shrink-0 overflow-hidden rounded-lg border border-zinc-200 bg-zinc-100 transition hover:border-brand-gold hover:shadow-sm"
                                                title="View image">
                                                <img :src="image.url" alt="Visit image"
                                                    class="size-full object-cover transition duration-200 group-hover:scale-105">
                                            </button>

                                            <button v-if="visit.images.length > 3" type="button"
                                                v-on:click.stop="openImage(visit.images, 3)"
                                                class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 text-xs font-bold text-zinc-600 transition hover:border-brand-gold hover:bg-brand-gold/10"
                                                title="View more images">
                                                +@{{ visit.images.length - 3 }}
                                            </button>

                                        </div>

                                        <span v-else class="text-xs text-zinc-400">
                                            —
                                        </span>
                                    </td>
                                    <td
                                        class="hidden max-w-[12rem] truncate px-3 py-2.5 text-xs text-zinc-500 xl:table-cell">
                                        @{{ visit.notes || '—' }}</td>
                                </tr>

                                {{-- <tr v-if="isVisitRowExpanded(visit.id)" class="bg-zinc-50/80">
                                    <td colspan="8" class="px-4 py-3 sm:px-5">
                                        <dl class="mb-3 grid grid-cols-2 gap-x-4 gap-y-2 lg:hidden">
                                            <div class="md:hidden">
                                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                    Salesman</dt>
                                                <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                    @{{ visit.salesman || '—' }} <span v-if="visit.salesman_code"
                                                        class="text-zinc-400">(@{{ visit.salesman_code }})</span></dd>
                                            </div>
                                            <div>
                                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                    Visit date</dt>
                                                <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                    @{{ visit.visit_date }}</dd>
                                            </div>
                                            <div class="col-span-2" v-if="visit.notes">
                                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                    Notes</dt>
                                                <dd class="mt-0.5 text-xs text-zinc-700">@{{ visit.notes }}</dd>
                                            </div>
                                        </dl>

                                        <p v-if="visit.notes" class="mb-2 hidden text-xs text-zinc-600 lg:block">
                                            <span
                                                class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Notes
                                                — </span>@{{ visit.notes }}
                                        </p>

                                        <p class="mb-2 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                            Catalogs dispatched</p>
                                        <div v-if="visit.dispatches.length === 0"
                                            class="rounded-xl border border-dashed border-zinc-200 bg-white px-3 py-2.5 text-xs text-zinc-500">
                                            No catalogs were dispatched during this visit.
                                        </div>
                                          <div v-else class="overflow-hidden rounded-xl border border-zinc-200 bg-white">
                                            <table class="w-full text-left text-xs">
                                                <thead>
                                                    <tr
                                                        class="border-b border-zinc-100 bg-zinc-50/50 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                        <th class="px-3 py-2">Catalog</th>
                                                        <th class="px-3 py-2">Batch</th>
                                                        <th class="px-3 py-2">Qty</th>
                                                        <th class="px-3 py-2">Notes</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-zinc-100">
                                                    <tr v-for="dispatch in visit.dispatches" :key="dispatch.id"
                                                        class="hover:bg-zinc-50/60">
                                                        <td class="px-3 py-2">
                                                            <span
                                                                class="font-semibold text-zinc-800">@{{ dispatch.catalog || '—' }}</span>
                                                            <span
                                                                class="ml-1 font-mono text-xs text-zinc-400">@{{ dispatch.catalog_code }}</span>
                                                        </td>
                                                        <td class="px-3 py-2">
                                                            <span
                                                                class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">@{{ dispatch.batch_number || '—' }}</span>
                                                        </td>
                                                        <td class="px-3 py-2">
                                                            <span
                                                                class="font-bold text-emerald-600">+@{{ dispatch.quantity }}</span>
                                                        </td>
                                                        <td class="px-3 py-2 text-zinc-500">@{{ dispatch.notes || '—' }}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr> --}}
                            </template>
                        </tbody>
                    </table>
                </div>

                <x-pagination-controls page-expr="visits.page" last-page-expr="visits.lastPage"
                    go-to-page="goToVisitsPage"
                    visible-when="!visits.loading && !visits.loadError && visits.items.length > 0" />
            </div>

            {{-- DISPATCHES TAB --}}
            <div v-show="activeTab === 'dispatches'">
                {{-- Toolbar --}}
                <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                        <div class="relative min-w-0 flex-1 sm:max-w-xs">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                            </div>
                            <input type="text" v-model="dispatches.search" v-on:input="onDispatchesSearchInput"
                                placeholder="Search visit, catalog, customer…"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>

                        <select v-model="dispatches.catalogFilter" v-on:change="onDispatchesFilterChange"
                            class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="0">All catalogs</option>
                            <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                                @{{ catalogLabel(catalog) }}</option>
                        </select>

                        <button type="button"
                            v-on:click="dispatches.showAdvancedFilters = !dispatches.showAdvancedFilters"
                            class="relative inline-flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition"
                            :class="dispatches.showAdvancedFilters || dispatchesActiveFilterCount > 0 ?
                                'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                                'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                            <x-icon name="adjustments" class="size-3.5" />
                            Filters
                            <span v-if="dispatchesActiveFilterCount > 0"
                                class="flex size-4 items-center justify-center rounded-full bg-brand-dark text-xs font-bold text-brand-gold-light">
                                @{{ dispatchesActiveFilterCount }}
                            </span>
                            <svg class="size-3 transition" :class="dispatches.showAdvancedFilters ? 'rotate-180' : ''"
                                fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>

                        <p class="hidden text-xs text-zinc-400 sm:ml-auto sm:block">
                            <span
                                class="font-semibold tabular-nums text-zinc-600">@{{ dispatches.from }}–@{{ dispatches.to }}</span>
                            of @{{ dispatches.total }}
                        </p>
                    </div>

                    <div v-show="dispatches.showAdvancedFilters"
                        class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label
                                class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</label>
                            <select v-model="dispatches.salesmanFilter" v-on:change="onDispatchesFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option :value="null">All salesmen</option>
                                <option v-for="salesman in salesmen" :key="salesman.id" :value="salesman.id">
                                    @{{ salesmanLabel(salesman) }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                                from</label>
                            <input type="date" v-model="dispatches.dateFrom" v-on:change="onDispatchesFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                                to</label>
                            <input type="date" v-model="dispatches.dateTo" v-on:change="onDispatchesFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                                by</label>
                            <div class="flex gap-1.5">
                                <select v-model="dispatches.sortBy" v-on:change="onDispatchesFilterChange"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option value="dispatched_at">Date</option>
                                    <option value="quantity">Quantity</option>
                                </select>
                                <button type="button"
                                    v-on:click="dispatches.sortDir = dispatches.sortDir === 'asc' ? 'desc' : 'asc'; onDispatchesFilterChange()"
                                    class="flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-zinc-500 transition hover:bg-zinc-100"
                                    :aria-label="dispatches.sortDir === 'asc' ? 'Ascending' : 'Descending'">
                                    <svg class="size-3.5 transition"
                                        :class="dispatches.sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Quantity
                                min</label>
                            <input type="number" min="0" v-model.number="dispatches.quantityMin"
                                v-on:change="onDispatchesFilterChange" placeholder="e.g. 1"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Quantity
                                max</label>
                            <input type="number" min="0" v-model.number="dispatches.quantityMax"
                                v-on:change="onDispatchesFilterChange" placeholder="e.g. 20"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <div class="flex items-end sm:col-span-2">
                            <button type="button" v-on:click="clearDispatchesAdvancedFilters"
                                :disabled="dispatchesActiveFilterCount === 0"
                                class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                                Clear advanced filters
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Loading / error / empty --}}
                <div v-if="dispatches.loading" class="space-y-2 p-4">
                    <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>

                <div v-else-if="dispatches.loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                        <x-icon name="exclamation-circle" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">@{{ dispatches.loadError }}</p>
                    <button type="button" v-on:click="fetchDispatches"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                        again</button>
                </div>

                <div v-else-if="dispatches.items.length === 0"
                    class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                        <x-icon name="truck" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">No dispatches found</p>
                    <p class="max-w-xs text-xs text-zinc-500">Catalogs handed out during visits will show up here.</p>
                    <button v-if="dispatchesActiveFilterCount > 0 || dispatches.search || dispatches.catalogFilter"
                        type="button" v-on:click="clearAllDispatchesFilters"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                        Clear all filters
                    </button>
                </div>

                {{-- Dispatches table --}}
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                <th class="px-4 py-2.5 sm:px-5">Code</th>
                                {{-- <th class="px-3 py-2.5">Visit</th> --}}
                                <th class="px-3 py-2.5">Catalog</th>
                                <th class="px-3 py-2.5">Qty</th>

                                <th class="px-3 py-2.5">Images</th>
                                <th class="hidden px-3 py-2.5 lg:table-cell">Batch</th>
                                <th class="hidden px-3 py-2.5 xl:table-cell">Customer</th>
                                <th class="hidden px-3 py-2.5 xl:table-cell">Salesman</th>
                                <th class="hidden px-3 py-2.5 2xl:table-cell">Notes</th>
                                <th class="px-4 py-2.5 sm:px-5">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="dispatch in dispatches.items" :key="dispatch.id"
                                class="transition hover:bg-brand-gold/[0.04]">
                                <td class="px-4 py-2.5 sm:px-5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-2 py-1 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ dispatch.dispatch_code }}
                                    </span>
                                </td>

                                {{-- <td class="px-3 py-2.5">
                                    <button type="button" v-on:click="jumpToVisit(dispatch.visit_code)"
                                        class="inline-flex items-center gap-0.5 rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light transition hover:opacity-80"
                                        title="View this visit">
                                        @{{ dispatch.visit_code || '—' }}
                                        <x-icon name="chevron-right" class="size-2.5" />
                                    </button>
                                </td> --}}

                                <td class="px-3 py-2.5">
                                    <p class="text-xs font-semibold text-zinc-800">@{{ dispatch.catalog || '—' }}</p>
                                    <p class="font-mono text-xs text-zinc-400">@{{ dispatch.catalog_code }}</p>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-emerald-50 px-1.5 py-0.5 text-xs font-bold text-emerald-700 ring-1 ring-emerald-100">+@{{ dispatch.quantity }}</span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div v-if="dispatch.images && dispatch.images.length"
                                        class="flex items-center gap-1.5">

                                        <button v-for="image in dispatch.images.slice(0, 3)" :key="image.id"
                                            type="button"
                                            v-on:click.stop="openImage(dispatch.images, dispatch.images.indexOf(image))"
                                            class="group relative size-10 shrink-0 overflow-hidden rounded-lg border border-zinc-200 bg-zinc-100 transition hover:border-brand-gold hover:shadow-sm"
                                            title="View image">
                                            <img :src="image.url" alt="Dispatch image"
                                                class="size-full object-cover transition duration-200 group-hover:scale-105">
                                        </button>

                                        <button v-if="dispatch.images.length > 3" type="button"
                                            v-on:click.stop="openImage(dispatch.images, 3)"
                                            class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 text-xs font-bold text-zinc-600 transition hover:border-brand-gold hover:bg-brand-gold/10"
                                            title="View more images">
                                            +@{{ dispatch.images.length - 3 }}
                                        </button>

                                    </div>

                                    <span v-else class="text-xs text-zinc-400">
                                        —
                                    </span>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <span
                                        class="inline-flex items-center rounded-md bg-zinc-100 px-1.5 py-0.5 font-mono text-xs font-bold text-zinc-600">@{{ dispatch.batch_number || '—' }}</span>
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <p class="text-xs font-medium text-zinc-800">@{{ dispatch.customer || '—' }}</p>
                                    <p class="font-mono text-xs text-zinc-400">@{{ dispatch.customer_code }}</p>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">@{{ dispatch.salesman || '—' }}
                                </td>
                                <td class="hidden max-w-[12rem] truncate px-3 py-2.5 text-xs text-zinc-500 2xl:table-cell"
                                    :title="dispatch.notes">@{{ dispatch.notes || '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-xs font-medium text-zinc-600 sm:px-5">
                                    <div>@{{ formatDate(dispatch.dispatched_at_iso) }}</div>
                                    <div class="text-[11px] font-normal text-zinc-400">@{{ formatTime(dispatch.dispatched_at_iso) }}</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <x-pagination-controls page-expr="dispatches.page" last-page-expr="dispatches.lastPage"
                    go-to-page="goToDispatchesPage"
                    visible-when="!dispatches.loading && !dispatches.loadError && dispatches.items.length > 0" />
            </div>
        </div>
        {{-- Image Preview Modal --}}
        <div v-if="selectedImages.length" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/80 p-4"
            v-on:click.self="closeImage">
            <div class="relative w-full max-w-5xl">

                <button type="button" v-on:click="closeImage"
                    class="absolute right-2 top-2 z-20 flex size-9 items-center justify-center rounded-full bg-white text-zinc-700 shadow-lg">
                    ✕
                </button>

                <div class="flex min-h-[60vh] items-center justify-center rounded-2xl bg-black p-4">
                    <img :src="selectedImages[selectedImageIndex].url"
                        class="max-h-[75vh] max-w-full rounded-lg object-contain" alt="Image preview">
                </div>

                <button v-if="selectedImages.length > 1" type="button" v-on:click="previousImage"
                    class="absolute left-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-zinc-800 shadow-lg">
                    ‹
                </button>

                <button v-if="selectedImages.length > 1" type="button" v-on:click="nextImage"
                    class="absolute right-3 top-1/2 flex size-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-zinc-800 shadow-lg">
                    ›
                </button>

                <div class="mt-3 flex max-w-full gap-2 overflow-x-auto pb-1">
                    <button v-for="(image, index) in selectedImages" :key="image.id" type="button"
                        v-on:click="selectedImageIndex = index"
                        class="size-14 shrink-0 overflow-hidden rounded-lg border-2"
                        :class="selectedImageIndex === index ?
                            'border-brand-gold' :
                            'border-white/20'">
                        <img :src="image.url" class="size-full object-cover" alt="Thumbnail">
                    </button>
                </div>

                <p class="mt-2 text-center text-xs font-medium text-white/70">
                    @{{ selectedImageIndex + 1 }} / @{{ selectedImages.length }}
                </p>

            </div>
        </div>
    </div>
@endsection
