@extends('layouts.admin')

@section('title', 'Stock Movements')
@section('subtitle', 'Track every catalog stock in, out, transfer and adjustment in one place')

@push('head')
    @vite('resources/js/stock-movements.js')
@endpush

@section('content')
    <div id="stock-movements-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('stock-movements.data') }}"
        data-catalogs='@json($catalogs)' data-branches='@json($branches)' data-salesmen='@json($salesmen)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="arrow-path" label="Total Movements" tone="brand">
                @{{ stats.total_movements }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="cube" label="Stock In" tone="emerald" delay="40">
                @{{ stats.total_in }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="truck" label="Stock Out" tone="amber" delay="80">
                @{{ stats.total_out }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="arrows-right-left" label="Transferred" tone="violet" delay="120">
                @{{ stats.total_transferred }}
            </x-ui.compact-stat>
        </div>

        {{-- Unified workspace --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">Movement History</h2>
                    <p class="text-xs text-zinc-400">
                        <span class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} movements
                    </p>
                </div>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search by catalog, batch or notes…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <select v-model="catalogFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option :value="0">All catalogs</option>
                        <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                            @{{ catalogLabel(catalog) }}</option>
                    </select>

                    <select v-model="movementTypeFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All movement types</option>
                        <option v-for="type in movementTypes" :key="type.value" :value="type.value">
                            @{{ type.label }}</option>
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
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select v-model="branchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                @{{ branchLabel(branch) }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</label>
                        <select v-model="salesmanFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All salesmen</option>
                            <option v-for="salesman in salesmen" :key="salesman.id" :value="salesman.id">
                                @{{ salesmanLabel(salesman) }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date from</label>
                        <input type="date" v-model="dateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date to</label>
                        <input type="date" v-model="dateTo" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Quantity min</label>
                        <input type="number" min="0" v-model.number="quantityMin" v-on:change="onFilterChange"
                            placeholder="e.g. 10"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Quantity max</label>
                        <input type="number" min="0" v-model.number="quantityMax" v-on:change="onFilterChange"
                            placeholder="e.g. 500"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort by</label>
                        <div class="flex gap-1.5">
                            <select v-model="sortBy" v-on:change="onFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="created_at">Date</option>
                                <option value="quantity">Quantity</option>
                            </select>
                            <button type="button"
                                v-on:click="sortDir = sortDir === 'asc' ? 'desc' : 'asc'; onFilterChange()"
                                class="flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-zinc-500 transition hover:bg-zinc-100"
                                :aria-label="sortDir === 'asc' ? 'Ascending' : 'Descending'">
                                <svg class="size-3.5 transition" :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                    viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-end sm:col-span-2 lg:col-span-4">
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
                <button type="button" v-on:click="fetchMovements"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            <div v-else-if="movements.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="arrow-path" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No stock movements found</p>
                <p class="max-w-xs text-xs text-zinc-500">Stock in, stock out, transfers and adjustments will show up here.</p>
                <button v-if="activeFilterCount > 0 || search || catalogFilter || movementTypeFilter" type="button"
                    v-on:click="search = ''; catalogFilter = 0; movementTypeFilter = ''; clearAdvancedFilters()"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                    Clear all filters</button>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 xl:hidden"></th>
                            <th class="px-3 py-2.5">Date</th>
                            <th class="px-3 py-2.5">Catalog</th>
                            <th class="px-3 py-2.5">Type</th>
                            <th class="px-3 py-2.5">Quantity</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Batch</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Branch</th>
                            {{-- <th class="hidden px-3 py-2.5 xl:table-cell">Salesman</th> --}}
                            <th class="hidden px-3 py-2.5 xl:table-cell">Reference</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Performed By</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Godown Stock</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Available Stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="movement in movements" :key="movement.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 xl:hidden">
                                    <button type="button" v-on:click="toggleRow(movement.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(movement.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(movement.id) ? 'rotate-180' : ''"
                                            fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-xs font-medium text-zinc-600">@{{ movement.created_at }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="text-xs font-semibold text-zinc-800">@{{ movement.catalog || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ movement.catalog_code }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="typeBadgeClass(movement.movement_type)">
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path v-if="movement.direction === 'in'" stroke-linecap="round" stroke-linejoin="round" d="M12 19.5V4.5m0 0L5.25 11.25M12 4.5l6.75 6.75" />
                                            <path v-else stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0-6.75-6.75M12 19.5l6.75-6.75" />
                                        </svg>
                                        @{{ typeLabel(movement.movement_type) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-xs font-semibold tabular-nums" :class="movement.direction === 'in' ? 'text-emerald-600' : 'text-amber-600'">
                                    @{{ movement.direction === 'in' ? '+' : '−' }}@{{ movement.quantity }}
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">@{{ movement.batch_number || '—' }}</span>
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <div class="text-xs font-medium text-zinc-800">@{{ movement.branch || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ movement.branch_code }}</div>
                                </td>
                                {{-- <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">@{{ movement.salesman || '—' }}</td> --}}
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <span v-if="movement.reference_label"
                                        class="inline-flex items-center rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs font-medium text-zinc-600">
                                        @{{ movement.reference_label }}
                                    </span>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">@{{ movement.performed_by || '—' }}</td>
                                <td class="hidden px-3 py-2.5 text-xs font-semibold tabular-nums text-zinc-800 xl:table-cell">@{{ movement.godown_stock ?? '—' }}</td>
                                <td class="hidden px-3 py-2.5 text-xs font-semibold tabular-nums text-zinc-800 xl:table-cell">@{{ movement.available_stock ?? '—' }}</td>
                            </tr>
                            <tr v-if="isRowExpanded(movement.id)" class="bg-zinc-50/80 xl:hidden">
                                <td colspan="5" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Batch</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ movement.batch_number || '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ movement.branch || '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ movement.salesman || '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Reference</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ movement.reference_label ? movement.reference_label + ' #' + movement.reference_id : '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Performed By</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ movement.performed_by || '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Godown Stock</dt>
                                            <dd class="mt-0.5 text-xs font-semibold text-zinc-800">@{{ movement.godown_stock ?? '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Available Stock</dt>
                                            <dd class="mt-0.5 text-xs font-semibold text-zinc-800">@{{ movement.available_stock ?? '—' }}</dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div v-if="!loading && !loadError && movements.length > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-400">Page <span class="font-semibold tabular-nums text-zinc-600">@{{ page }}</span> of @{{ lastPage }}</p>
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
    </div>
@endsection
