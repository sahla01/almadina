@extends('layouts.admin')

@section('title', 'Catalog Allocations')
@section('subtitle', 'Allocate batch stock to salesmen individually or in bulk')

@push('head')
    @vite('resources/js/catalog-allocations.js')
@endpush

@section('content')
    <div id="catalog-allocations-app" class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ route('catalog-allocations.data') }}" data-destroy-base-url="{{ url('/catalog-allocations') }}"
        data-batch-allocations-base-url="{{ url('/catalog-allocations/batches') }}"
        data-catalogs='@json($catalogs)' data-branches='@json($branches)' v-cloak>

        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="archive-box" label="Total Batches" tone="brand">
                @{{ stats.total_batches }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="cube" label="Available Stock" tone="emerald" delay="40">
                @{{ stats.total_available }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="users" label="Allocated Stock" tone="sky" delay="80">
                @{{ stats.total_allocated }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Unallocated" tone="gold" delay="120">
                @{{ stats.total_remaining }}
            </x-ui.compact-stat>
        </div>

        {{-- Allocation paths --}}
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
            <div
                class="relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] sm:p-5">
                <div class="flex items-start gap-3">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold tracking-[0.14em] text-zinc-400 uppercase">From a batch</p>
                        <h3 class="mt-0.5 text-sm font-semibold text-zinc-900">Allocate one catalog to many salesmen</h3>
                        <p class="mt-1 text-xs leading-relaxed text-zinc-500">Pick a remaining batch below, then split
                            its stock across the team.</p>
                    </div>
                </div>
            </div>

            <a href="{{ route('catalog-allocations.assign') }}"
                class="group relative overflow-hidden rounded-2xl border border-brand-gold/25 bg-linear-to-br from-brand-dark via-brand-maroon to-brand-darker p-4 shadow-lg shadow-zinc-900/15 transition hover:-translate-y-0.5 hover:border-brand-gold/50 hover:shadow-xl sm:p-5">
                <div
                    class="pointer-events-none absolute -top-16 -right-10 size-40 rounded-full bg-brand-gold/15 blur-3xl transition group-hover:bg-brand-gold/25">
                </div>
                <div class="relative flex items-start gap-3">
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-gold/15 text-brand-gold-light ring-1 ring-brand-gold/25">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold tracking-[0.14em] text-brand-gold-light uppercase">To a salesman
                        </p>
                        <h3 class="mt-0.5 text-sm font-semibold text-white">Assign multiple catalogs in one form</h3>
                        <p class="mt-1 text-xs leading-relaxed text-zinc-300">Choose a salesman, add several catalogs
                            with quantities, and allocate them together.</p>
                    </div>
                    <span
                        class="mt-1 hidden shrink-0 items-center gap-1 text-xs font-semibold text-brand-gold-light sm:inline-flex">
                        Open form
                        <svg class="size-3.5 transition group-hover:translate-x-0.5" fill="none" viewBox="0 0 24 24"
                            stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </span>
                </div>
            </a>
        </div>

        {{-- Unified workspace --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">Batches &amp; Allocations</h2>
                    <p class="text-xs text-zinc-400">
                        <span
                            class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} batches
                    </p>
                </div>
                <a href="{{ route('catalog-allocations.assign') }}"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Assign to salesman
                </a>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search batch number or catalog…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <select v-model="catalogFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option :value="0">All catalogs</option>
                        <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                            @{{ catalogLabel(catalog) }}</option>
                    </select>

                    <button type="button" v-on:click="toggleAdvancedFilters"
                        class="relative inline-flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition"
                        :class="showAdvancedFilters || activeFilterCount > 0 ?
                            'border-brand-gold/40 bg-brand-gold/10 text-brand-dark' :
                            'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'">
                        <x-icon name="adjustments" class="size-3.5" />
                        Filters
                        <span v-if="activeFilterCount > 0"
                            class="flex size-4 items-center justify-center rounded-full bg-brand-dark text-xs font-bold text-brand-gold-light">
                            @{{ activeFilterCount }}
                        </span>
                        <svg class="size-3 transition" :class="showAdvancedFilters ? 'rotate-180' : ''" fill="none"
                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>
                </div>

                <div v-show="showAdvancedFilters"
                    class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select v-model="branchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                @{{ branchLabel(branch) }}</option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Availability</label>
                        <select v-model="availability" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="all">All batches</option>
                            <option value="has_remaining">Has remaining stock</option>
                            <option value="fully_allocated">Fully allocated</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Batch date
                            from</label>
                        <input type="date" v-model="dateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Batch date
                            to</label>
                        <input type="date" v-model="dateTo" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Available
                            stock min</label>
                        <input type="number" min="0" v-model.number="availableMin" v-on:change="onFilterChange"
                            placeholder="e.g. 50"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Available
                            stock max</label>
                        <input type="number" min="0" v-model.number="availableMax" v-on:change="onFilterChange"
                            placeholder="e.g. 500"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Allocated
                            stock min</label>
                        <input type="number" min="0" v-model.number="allocatedMin" v-on:change="onFilterChange"
                            placeholder="e.g. 10"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Allocated
                            stock max</label>
                        <input type="number" min="0" v-model.number="allocatedMax" v-on:change="onFilterChange"
                            placeholder="e.g. 200"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                            by</label>
                        <div class="flex gap-1.5">
                            <select v-model="sortBy" v-on:change="onFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="created_at">Date added</option>
                                <option value="distribution_date">Batch date</option>
                                <option value="available_stock">Available stock</option>
                                <option value="allocated_stock">Allocated stock</option>
                                <option value="remaining_stock">Remaining stock</option>
                            </select>
                            <button type="button"
                                v-on:click="sortDir = sortDir === 'asc' ? 'desc' : 'asc'; onFilterChange()"
                                class="flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-zinc-500 transition hover:bg-zinc-100"
                                :aria-label="sortDir === 'asc' ? 'Ascending' : 'Descending'">
                                <svg class="size-3.5 transition" :class="sortDir === 'asc' ? 'rotate-180' : ''"
                                    fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-end sm:col-span-2 lg:col-span-3">
                        <button type="button" v-on:click="clearAdvancedFilters" :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">@{{ loadError }}</p>
                <button type="button" v-on:click="fetchBatches"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                    Try again
                </button>
            </div>

            <div v-else-if="batches.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="archive-box" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No batches found</p>
                <p class="max-w-xs text-xs text-zinc-500">Try adjusting your search or filters to find stock ready for
                    allocation.</p>
                <button v-if="activeFilterCount > 0 || search || catalogFilter" type="button"
                    v-on:click="search = ''; catalogFilter = 0; clearAdvancedFilters()"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                    Clear all filters</button>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="px-3 py-2.5">Batch</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Catalog</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="px-3 py-2.5">Stock progress</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="batch in batches" :key="batch.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(batch.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(batch.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(batch.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">@{{ batch.batch_number }}</span>
                                    <div class="mt-1 flex items-center gap-1 text-xs text-zinc-400">
                                        <x-icon name="calendar" class="size-3" />
                                        @{{ batch.distribution_date || '—' }}
                                    </div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div class="text-xs font-semibold text-zinc-800">@{{ batch.catalog || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ batch.catalog_code }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span class="size-1.5 rounded-full bg-brand-gold"></span>
                                        <span class="text-xs font-medium text-zinc-800">@{{ batch.branch || '—' }}</span>
                                    </div>
                                    <div class="mt-0.5 pl-3 font-mono text-xs text-zinc-400">@{{ batch.branch_code }}</div>
                                </td>
                                <td class="px-3 py-2.5" style="min-width: 200px">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="text-zinc-500">Allocated <b
                                                class="tabular-nums text-zinc-800">@{{ batch.allocated_stock }}</b></span>
                                        <span class="text-zinc-500">of <b
                                                class="tabular-nums text-zinc-800">@{{ batch.available_stock }}</b></span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                                        <div class="h-full rounded-full transition-all duration-500"
                                            :class="allocationPercent(batch) >= 100 ?
                                                'bg-linear-to-r from-emerald-500 to-emerald-400' :
                                                'bg-linear-to-r from-brand-dark to-brand-gold'"
                                            :style="{ width: Math.min(allocationPercent(batch), 100) + '%' }"></div>
                                    </div>
                                    <div class="mt-1 flex items-center justify-between">
                                        <span class="text-xs font-semibold"
                                            :class="batch.remaining_stock > 0 ? 'text-zinc-600' : 'text-emerald-600'">
                                            @{{ batch.remaining_stock > 0 ? batch.remaining_stock + ' remaining' : 'Fully allocated' }}
                                        </span>
                                        <span
                                            class="text-xs font-medium tabular-nums text-zinc-400">@{{ allocationPercent(batch) }}%</span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" v-on:click="openAllocationsModal(batch)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="View allocations" title="View allocations">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                            </svg>
                                        </button>
                                        <a :href="batch.remaining_stock > 0 ? allocateUrl(batch) : null"
                                            v-on:click="batch.remaining_stock <= 0 && $event.preventDefault()"
                                            class="inline-flex items-center gap-1 rounded-lg bg-brand-dark px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker"
                                            :class="batch.remaining_stock <= 0 ? 'cursor-not-allowed opacity-40 shadow-none' :
                                                ''">
                                            <svg class="size-3 text-brand-gold-light" fill="none" viewBox="0 0 24 24"
                                                stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M12 4.5v15m7.5-7.5h-15" />
                                            </svg>
                                            Allocate
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="isRowExpanded(batch.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="4" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Catalog</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ batch.catalog || '—' }}
                                                <span class="text-zinc-400">(@{{ batch.catalog_code }})</span></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ batch.branch || '—' }}
                                                <span class="text-zinc-400">(@{{ batch.branch_code }})</span></dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div v-if="!loading && !loadError && batches.length > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-400">Page <span
                        class="font-semibold tabular-nums text-zinc-600">@{{ page }}</span> of
                    @{{ lastPage }}</p>
                <div class="flex items-center gap-1.5">
                    <button type="button" v-on:click="goToPage(page - 1)" :disabled="page <= 1"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                        aria-label="Previous page">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>

                    <button v-for="p in lastPage" :key="p" type="button" v-on:click="goToPage(p)"
                        :class="p === page ? 'bg-brand-dark text-white' : 'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-7 items-center justify-center rounded-lg text-xs font-semibold transition">
                        @{{ p }}
                    </button>

                    <button type="button" v-on:click="goToPage(page + 1)" :disabled="page >= lastPage"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                        aria-label="Next page">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- View allocations modal --}}
        <div v-if="showAllocationsModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in"></div>

            <div
                class="animate-fade-up relative flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl">
                <div class="flex shrink-0 items-center justify-between gap-4 border-b border-zinc-100 px-6 py-5">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-sm">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.6"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                        </span>
                        <div>
                            <h3 class="text-base font-semibold text-zinc-900">Batch Allocations</h3>
                            <p class="mt-0.5 text-xs text-zinc-500" v-if="viewBatch">
                                <span class="font-semibold text-zinc-700">@{{ viewBatch.batch_number }}</span>
                                · @{{ viewBatch.catalog }}
                            </p>
                        </div>
                    </div>
                    <button type="button" v-on:click="closeAllocationsModal"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
                    <div v-if="loadingAllocations" class="space-y-3">
                        <div v-for="n in 3" :key="n" class="h-16 animate-pulse rounded-xl bg-zinc-100">
                        </div>
                    </div>

                    <div v-else-if="batchAllocations.length === 0"
                        class="flex flex-col items-center gap-3 py-14 text-center">
                        <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.964 0a9 9 0 1 0-11.964 0m11.964 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </span>
                        <p class="text-sm font-medium text-zinc-700">No allocations yet</p>
                        <p class="max-w-xs text-xs leading-relaxed text-zinc-500">Allocate this batch's stock to
                            salesmen to start tracking distribution.</p>
                    </div>

                    <div v-else class="space-y-2.5">
                        <div v-for="allocation in batchAllocations" :key="allocation.id"
                            class="group flex items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white p-3.5 transition hover:border-brand-gold/30 hover:bg-zinc-50/60">
                            <div class="flex min-w-0 items-start gap-3">
                                <span
                                    class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-xs font-bold text-zinc-500 transition group-hover:bg-brand-dark group-hover:text-brand-gold-light">
                                    @{{ initialsFor(allocation.salesman || '?') }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span
                                            class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-bold tracking-wide text-zinc-500">@{{ allocation.code }}</span>
                                        <p class="truncate text-sm font-semibold text-zinc-800">@{{ allocation.salesman || '—' }}
                                        </p>
                                        <span class="shrink-0 text-xs text-zinc-400">@{{ allocation.employee_code }}</span>
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
                                        <span>Qty <b class="text-zinc-800">@{{ allocation.quantity }}</b></span>
                                        <span class="text-zinc-300">·</span>
                                        <span>Consumed @{{ allocation.consumed_quantity }}</span>
                                        <span class="text-zinc-300">·</span>
                                        <span>Returned @{{ allocation.returned_quantity }}</span>
                                        <template v-if="allocation.damaged_quantity > 0">
                                            <span class="text-zinc-300">·</span>
                                            <span>Damaged @{{ allocation.damaged_quantity }}</span>
                                        </template>
                                        <span class="text-zinc-300">·</span>
                                        <span>@{{ allocation.allocated_at }}</span>
                                    </div>
                                    <p v-if="allocation.notes" class="mt-1 truncate text-xs italic text-zinc-400">
                                        @{{ allocation.notes }}</p>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold tracking-wide uppercase ring-1"
                                    :class="allocation.status === 'active' ?
                                        'bg-emerald-50 text-emerald-700 ring-emerald-100' :
                                        'bg-zinc-100 text-zinc-500 ring-zinc-200'">
                                    @{{ allocation.status }}
                                </span>
                                <button type="button" v-on:click="confirmCancelAllocation(allocation)"
                                    :disabled="allocation.consumed_quantity > 0 ||
                                        allocation.damaged_quantity > 0 ||
                                        allocation.returned_quantity > 0"
                                    class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
                                    aria-label="Cancel allocation">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-between gap-3 border-t border-zinc-100 px-6 py-4">
                    <p class="text-xs text-zinc-500" v-if="viewBatch">
                        <span class="font-semibold text-zinc-800">@{{ viewBatch.remaining_stock }}</span>
                        of @{{ viewBatch.available_stock }} remaining
                    </p>
                    <a :href="viewBatch ? allocateUrl(viewBatch) : null" v-if="viewBatch && viewBatch.remaining_stock > 0"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                        <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        Allocate more stock
                    </a>
                </div>
            </div>
        </div>

        {{-- Toast --}}
        <div v-if="toast.show"
            class="animate-fade-up fixed right-6 bottom-6 z-50 flex items-center gap-3 rounded-xl border px-4 py-3 shadow-lg"
            :class="toast.type === 'error' ? 'border-red-100 bg-red-50 text-red-700' :
                'border-emerald-100 bg-emerald-50 text-emerald-700'">
            <svg v-if="toast.type !== 'error'" class="size-5 shrink-0" fill="none" viewBox="0 0 24 24"
                stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.286Z" />
            </svg>
            <svg v-else class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
            <span class="text-sm font-medium">@{{ toast.message }}</span>
        </div>
    </div>
@endsection
