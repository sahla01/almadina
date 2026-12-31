@extends('layouts.admin')

@section('title', 'Catalog Stock')
@section('subtitle', 'Receive stock as a header with catalog line items')

@push('head')
    @vite('resources/js/catalog-stocks.js')
@endpush

@section('content')
    <div id="catalog-stocks-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('catalog-stocks.data') }}"
        data-store-url="{{ route('catalog-stocks.store') }}" data-base-url="{{ url('/catalog-stocks') }}"
        data-catalogs='@json($catalogs)' data-branches='@json($branches)' v-cloak>

        <div class="grid grid-cols-2 gap-3 xl:grid-cols-3">
            <x-ui.compact-stat icon="archive-box" label="Total Stocks" tone="brand">
                @{{ stats.total_stocks }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="cube" label="Available Stock" tone="emerald" delay="40">
                @{{ stats.total_available }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="book-open" label="Catalogs Tracked" tone="gold" delay="80">
                @{{ stats.catalogs_tracked }}
            </x-ui.compact-stat>
        </div>

        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">Stock Receipts</h2>
                    <p class="text-xs text-zinc-400">
                        <span
                            class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} stocks
                    </p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    New Stock
                </button>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search stock number or catalog…"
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
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                            from</label>
                        <input type="date" v-model="dateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date
                            to</label>
                        <input type="date" v-model="dateTo" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                            by</label>
                        <div class="flex gap-1.5">
                            <select v-model="sortBy" v-on:change="onFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="created_at">Date added</option>
                                <option value="distribution_date">Stock date</option>
                                <option value="stock_number">Stock number</option>
                                <option value="total_available">Available stock</option>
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
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Available
                            min</label>
                        <input type="number" min="0" v-model.number="stockMin" v-on:change="onFilterChange"
                            placeholder="e.g. 50"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Available
                            max</label>
                        <input type="number" min="0" v-model.number="stockMax" v-on:change="onFilterChange"
                            placeholder="e.g. 500"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div class="flex items-end sm:col-span-2">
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
                <button type="button" v-on:click="fetchStocks"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            <div v-else-if="stocks.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="archive-box" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No stock receipts found</p>
                <p class="max-w-xs text-xs text-zinc-500">Create a stock receipt with one or more catalog lines.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="px-3 py-2.5">Stock</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Catalogs</th>
                            <th class="px-3 py-2.5">Qty</th>
                            <th class="px-3 py-2.5">Note</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="stock in stocks" :key="stock.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(stock.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(stock.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(stock.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ stock.stock_number }}
                                    </span>
                                    <div class="mt-0.5 text-xs text-zinc-400">@{{ stock.distribution_date || '—' }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div class="text-xs font-semibold text-zinc-800">@{{ stock.branch || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ stock.branch_code }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div v-if="(stock.items || []).length" class="flex min-w-[16rem] flex-col gap-1.5">
                                        <div v-for="item in stock.items" :key="item.id"
                                            class="flex items-center gap-2 rounded-xl border border-brand-rose/80 bg-brand-soft/90 px-2 py-1.5 shadow-sm shadow-brand-dark/[0.03]">
                                            <span
                                                class="flex h-7 min-w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon px-1.5 text-xs font-bold tabular-nums text-brand-gold-light shadow-sm shadow-brand-dark/20">
                                                @{{ item.quantity }}
                                            </span>
                                            <div class="min-w-0">
                                                <div class="truncate text-xs font-semibold leading-tight text-brand-ink">
                                                    @{{ item.catalog || '—' }}</div>
                                                <div class="font-mono text-[10px] tracking-wide text-brand-muted">
                                                    @{{ item.catalog_code }}</div>
                                            </div>
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-full bg-brand-gold/15 px-2 py-0.5 text-xs font-bold tabular-nums text-brand-dark">
                                        @{{ stock.total_available }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div v-if="stock.notes" class="max-w-[20rem] truncate text-xs text-zinc-600"
                                        :title="stock.notes">
                                        @{{ stock.notes }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" v-on:click="openEditModal(stock)"
                                            :disabled="stock.edit_locked"
                                            :title="stock.edit_locked ?
                                                'This stock cannot be edited because it has already been allocated or transferred.' :
                                                'Edit'"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="Edit">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                            </svg>
                                        </button>
                                        <button type="button" v-on:click="confirmDeleteStock(stock)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-50 hover:text-red-600"
                                            aria-label="Delete">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>

                            </tr>
                            <tr v-if="isRowExpanded(stock.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="4" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Branch</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ stock.branch || '—' }}
                                            </dd>
                                        </div>
                                        <div class="col-span-2">
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Catalogs</dt>
                                            <dd class="mt-1.5 flex flex-col gap-1.5">
                                                <div v-for="item in (stock.items || [])" :key="'m-' + item.id"
                                                    class="flex items-center gap-2 rounded-xl border border-brand-rose/80 bg-white px-2 py-1.5">
                                                    <span
                                                        class="flex h-7 min-w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon px-1.5 text-xs font-bold tabular-nums text-brand-gold-light">
                                                        @{{ item.quantity }}
                                                    </span>
                                                    <div class="min-w-0">
                                                        <div class="truncate text-xs font-semibold text-brand-ink">
                                                            @{{ item.catalog || '—' }}</div>
                                                        <div class="font-mono text-[10px] text-brand-muted">
                                                            @{{ item.catalog_code }}</div>
                                                    </div>
                                                </div>
                                            </dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div v-if="!loading && !loadError && stocks.length > 0"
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

        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in"></div>
            <div class="relative w-full max-w-3xl rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div v-if="modalMode === 'edit' && editLocked"
                        class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700">
                        This stock cannot be edited because some catalog stock has already been allocated.
                    </div>
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-zinc-900">
                                @{{ modalMode === 'create' ? 'New Stock Receipt' : 'Edit Stock ' + form.stock_number }}
                            </h3>
                            <p class="text-xs text-zinc-400">Header holds branch and date. Line items hold each catalog
                                quantity.</p>
                        </div>
                        <button type="button" v-on:click="closeModal"
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="max-h-[70vh] space-y-4 overflow-y-auto px-6 py-5">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Stock
                                    date</label>
                                <input type="date" v-model="form.distribution_date" :max="today"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.distribution_date" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.distribution_date[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch</label>
                                <select v-model="form.branch_id" :disabled="modalMode === 'edit' && editLocked"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:cursor-not-allowed disabled:opacity-70">
                                    <option :value="null" disabled>Select branch</option>
                                    <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                        @{{ branchLabel(branch) }}</option>
                                </select>
                                <p v-if="formErrors.branch_id" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.branch_id[0] }}</p>
                            </div>
                        </div>

                        <div class="rounded-xl border border-zinc-200">
                            <div class="flex items-center justify-between border-b border-zinc-100 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog lines</p>
                                <p class="text-xs text-zinc-400">@{{ form.items.length }} line@{{ form.items.length === 1 ? '' : 's' }} ·
                                    @{{ formTotalQuantity }} qty</p>
                            </div>
                            <div class="space-y-3 p-3">
                                <div v-for="(row, rowIndex) in form.items" :key="row.uid"
                                    class="rounded-xl border border-zinc-200 bg-zinc-50 p-3">
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_120px_auto] sm:items-end">
                                        <div>
                                            <label
                                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog</label>
                                            <div class="relative">
                                                <input type="text" :value="catalogSearchText(row)"
                                                    :disabled="Number(row.allocated_stock) > 0"
                                                    @focus="openCatalogDropdown(row.uid)"
                                                    @input="onCatalogSearch(row.uid, $event.target.value)"
                                                    placeholder="Search or select catalog..." autocomplete="off"
                                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 pr-8 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-zinc-200 disabled:text-zinc-500">

                                                <button v-if="row.catalog_id && Number(row.allocated_stock) <= 0"
                                                    type="button" @click="clearCatalogSelection(row)"
                                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-red-500">
                                                    &times;
                                                </button>

                                                <div v-if="activeCatalogDropdown === row.uid"
                                                    class="absolute z-30 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg">
                                                    <button v-for="catalog in filteredCatalogOptions(row, rowIndex)"
                                                        :key="catalog.id" type="button"
                                                        @click="selectCatalog(row, catalog)"
                                                        class="block w-full border-b border-zinc-100 px-3 py-2.5 text-left text-sm hover:bg-brand-gold/10">
                                                        <div class="font-medium text-zinc-800">
                                                            @{{ catalog.name }}
                                                        </div>
                                                        <div class="text-xs text-zinc-400">
                                                            @{{ catalog.code }}
                                                        </div>
                                                    </button>

                                                    <p v-if="filteredCatalogOptions(row, rowIndex).length === 0"
                                                        class="px-3 py-3 text-center text-xs text-zinc-400">
                                                        No catalogs found
                                                    </p>
                                                </div>
                                            </div>
                                            <p v-if="formErrors['items.' + rowIndex + '.catalog_id']"
                                                class="mt-1 text-xs text-red-600">
                                                @{{ formErrors['items.' + rowIndex + '.catalog_id'][0] }}</p>
                                        </div>
                                        <div>
                                            <label
                                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Quantity</label>
                                            <input type="number" min="1" v-model.number="row.quantity"
                                                :disabled="Number(row.allocated_stock) > 0"
                                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-zinc-200 disabled:text-zinc-500 disabled:border-zinc-300 disabled:opacity-100">
                                            <p v-if="row.allocated_stock" class="mt-1 text-xs text-zinc-400">Allocated
                                                @{{ row.allocated_stock }}</p>
                                            <p v-if="formErrors['items.' + rowIndex + '.quantity']"
                                                class="mt-1 text-xs text-red-600">
                                                @{{ formErrors['items.' + rowIndex + '.quantity'][0] }}</p>
                                        </div>
                                        <div class="flex items-center gap-2 sm:justify-end">
                                            <button type="button" v-on:click="addItemRow" :disabled="editLocked"
                                                class="flex size-9 items-center justify-center rounded-lg bg-brand-dark text-lg font-semibold text-white transition hover:bg-brand-darker">
                                                +
                                            </button>
                                            <button v-if="form.items.length > 1" type="button"
                                                v-on:click="removeItemRow(rowIndex)"
                                                class="flex size-9 items-center justify-center rounded-lg border border-red-200 bg-red-50 text-lg font-semibold text-red-600 transition hover:bg-red-100">
                                                −
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <p v-if="formErrors.items" class="text-xs text-red-600">
                                    @{{ Array.isArray(formErrors.items) ? formErrors.items[0] : formErrors.items }}</p>
                            </div>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Notes</label>
                            <textarea v-model="form.notes" rows="2" placeholder="Optional stock notes"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                            <p v-if="formErrors.notes" class="mt-1 text-xs text-red-600">@{{ formErrors.notes[0] }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-zinc-100 px-6 py-4">
                        <button type="button" v-on:click="closeModal"
                            class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                        <button type="submit" :disabled="saving || (modalMode === 'edit' && editLocked)"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Create Stock' : 'Save Changes') }}
                        </button>
                    </div>
                </form>

            </div>
        </div>

        <div v-if="toast.show"
            class="animate-fade-up fixed right-6 bottom-6 z-50 flex items-center gap-3 rounded-xl border px-4 py-3 shadow-lg"
            :class="toast.type === 'error' ? 'border-red-100 bg-red-50 text-red-700' :
                'border-emerald-100 bg-emerald-50 text-emerald-700'">
            <span class="text-sm font-medium">@{{ toast.message }}</span>
        </div>
    </div>
@endsection
