@extends('layouts.admin')

@section('title', 'Assign Catalogs')
@section('subtitle', 'Allocate multiple catalogs to one salesman in a single form')

@push('head')
    @vite('resources/js/catalog-allocation-assign.js')
@endpush

@section('content')
    <div id="catalog-allocation-assign-app" class="mx-auto max-w-6xl space-y-6"
        data-salesmen='@json($salesmen)'
        data-preselected-salesman-id="{{ $preselectedSalesmanId }}"
        data-store-url="{{ route('catalog-allocations.store-for-salesman') }}"
        data-available-url="{{ route('catalog-allocations.available-batches') }}"
        data-salesman-allocations-base-url="{{ url('/catalog-allocations/salesmen') }}"
        data-destroy-base-url="{{ url('/catalog-allocations') }}"
        data-index-url="{{ route('catalog-allocations.index') }}" v-cloak>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('catalog-allocations.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-zinc-500 transition hover:text-brand-gold">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                </svg>
                Back to Catalog Allocations
            </a>
        </div>

        <div
            class="animate-fade-up relative overflow-hidden rounded-2xl bg-linear-to-br from-brand-dark via-brand-maroon to-brand-darker p-6 shadow-lg shadow-zinc-900/20 sm:p-7">
            <div class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-brand-gold/15 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 -left-12 size-64 rounded-full bg-brand-gold/8 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-4">
                    <span
                        class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-lg font-bold text-brand-gold-light ring-1 ring-white/10">
                        <span v-if="selectedSalesman">@{{ initialsFor(selectedSalesman.name) }}</span>
                        <svg v-else class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                    </span>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-brand-gold/25 bg-brand-gold/10 px-2.5 py-1 text-xs font-semibold tracking-[0.14em] text-brand-gold-light uppercase">
                                <span class="size-1.5 rounded-full bg-brand-gold animate-pulse"></span>
                                Multi-catalog
                            </span>
                            <span v-if="selectedSalesman"
                                class="inline-flex items-center rounded-lg bg-white/10 px-2 py-1 text-xs font-bold tracking-wide text-white/80">
                                @{{ selectedSalesman.employee_code }}
                            </span>
                        </div>
                        <h2 class="mt-2 text-xl font-semibold tracking-tight text-white sm:text-2xl">
                            @{{ selectedSalesman ? selectedSalesman.name : 'Assign catalogs to a salesman' }}
                        </h2>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-light text-zinc-400">
                            <span v-if="selectedSalesman">@{{ selectedSalesman.branch || 'No branch' }}</span>
                            <span v-else>Pick a salesman, then add several catalogs in one go</span>
                            <template v-if="selectedSalesman">
                                <span class="text-zinc-600">·</span>
                                <span>@{{ availableBatches.length }} catalogs ready</span>
                            </template>
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2.5 sm:gap-3">
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">Catalogs</p>
                        <p class="mt-0.5 text-lg font-semibold text-white tabular-nums">@{{ rows.length }}</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">Units</p>
                        <p class="mt-0.5 text-lg font-semibold text-white tabular-nums">@{{ totalQty }}</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">On hand</p>
                        <p class="mt-0.5 text-lg font-semibold text-brand-gold-light tabular-nums">@{{ currentHoldings }}</p>
                    </div>
                </div>
            </div>
        </div>

        <form v-on:submit.prevent="submit" class="grid grid-cols-1 gap-6 lg:grid-cols-5 lg:items-start">
            <div class="space-y-6 lg:sticky lg:top-6 lg:col-span-2">
                <div
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="border-b border-zinc-100 px-5 py-4">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">1. Choose salesman</h3>
                                <p class="text-xs text-zinc-500">Catalogs will be limited to their branch</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 px-5 py-4">
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="size-4 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                </svg>
                            </div>
                            <input type="text" v-model="salesmanSearch" placeholder="Search name or employee code…"
                                class="w-full rounded-xl border border-zinc-200 bg-zinc-50 py-2.5 pr-3 pl-10 text-sm text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/15 focus:outline-none">
                        </div>

                        <p v-if="errors.salesman_id" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-600">
                            @{{ errors.salesman_id[0] }}
                        </p>

                        <div class="max-h-72 space-y-2 overflow-y-auto pr-0.5">
                            <button v-for="salesman in filteredSalesmen" :key="salesman.id" type="button"
                                v-on:click="selectSalesman(salesman)"
                                class="flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition"
                                :class="salesmanId === salesman.id ?
                                    'border-brand-gold/50 bg-brand-gold/8 ring-2 ring-brand-gold/15' :
                                    'border-zinc-200 bg-white hover:border-brand-gold/30 hover:bg-zinc-50'">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-lg text-xs font-bold"
                                    :class="salesmanId === salesman.id ?
                                        'bg-brand-dark text-brand-gold-light' :
                                        'bg-zinc-100 text-zinc-500'">
                                    @{{ initialsFor(salesman.name) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-zinc-800">@{{ salesman.name }}</span>
                                    <span class="mt-0.5 block truncate text-xs text-zinc-400">
                                        @{{ salesman.employee_code }}
                                        <span v-if="salesman.branch"> · @{{ salesman.branch }}</span>
                                    </span>
                                </span>
                                <svg v-if="salesmanId === salesman.id" class="size-4 shrink-0 text-brand-gold" fill="none"
                                    viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                </svg>
                            </button>

                            <div v-if="filteredSalesmen.length === 0"
                                class="rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center text-xs text-zinc-400">
                                No matching salesmen
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="border-b border-zinc-100 px-5 py-4">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 shadow-sm">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">2. Selected catalogs</h3>
                                <p class="text-xs text-zinc-500">Set quantities, then allocate together</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 px-5 py-4">
                        <p v-if="errors.allocations"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-600">
                            @{{ errors.allocations[0] }}
                        </p>

                        <div v-if="rows.length === 0"
                            class="rounded-xl border border-dashed border-zinc-200 px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-zinc-700">No catalogs added yet</p>
                            <p class="mt-1 text-xs text-zinc-500">Use the catalog list on the right to add stock.</p>
                        </div>

                        <div v-else class="space-y-2.5">
                            <div v-for="(row, index) in rows" :key="row.uid"
                                class="rounded-xl border border-zinc-200 bg-white p-3 transition focus-within:border-brand-gold/50 focus-within:shadow-sm focus-within:ring-2 focus-within:ring-brand-gold/10">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-zinc-800">@{{ row.catalog }}</p>
                                        <p class="mt-0.5 text-xs text-zinc-400">
                                            <span class="font-mono">@{{ row.catalog_code }}</span>
                                            · @{{ row.batch_number }}
                                            · @{{ row.remaining_stock }} available
                                        </p>
                                    </div>
                                    <button type="button" v-on:click="removeRow(index)"
                                        class="flex size-7 items-center justify-center rounded-lg text-zinc-300 transition hover:bg-red-50 hover:text-red-500"
                                        aria-label="Remove catalog">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m14.74 9-.346 9m-4.788 0L9.26 9M19.228 5.79c.34.052.68.107 1.02.166m-1.02-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.02-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                        </svg>
                                    </button>
                                </div>

                                <div class="mt-2.5 flex items-center gap-2">
                                    <div
                                        class="flex w-[8.5rem] items-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50/50 transition focus-within:border-brand-gold focus-within:bg-white focus-within:ring-2 focus-within:ring-brand-gold/15">
                                        <button type="button" v-on:click="stepQuantity(row, -1)"
                                            class="flex size-8 shrink-0 items-center justify-center text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700"
                                            aria-label="Decrease quantity">−</button>
                                        <input type="number" min="1" :max="row.remaining_stock"
                                            v-model.number="row.quantity"
                                            class="w-full min-w-0 border-0 bg-transparent px-0 py-2 text-center text-sm font-semibold tabular-nums text-zinc-900 focus:ring-0 focus:outline-none">
                                        <button type="button" v-on:click="stepQuantity(row, 1)"
                                            class="flex size-8 shrink-0 items-center justify-center text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700"
                                            aria-label="Increase quantity">+</button>
                                    </div>
                                    <input type="text" v-model="row.notes" placeholder="Note (optional)"
                                        class="min-w-0 flex-1 rounded-lg border border-dashed border-zinc-200 bg-transparent px-2.5 py-2 text-xs text-zinc-600 placeholder:text-zinc-400 transition focus:border-solid focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/15 focus:outline-none">
                                </div>
                                <p v-if="rowError(index, 'quantity') || rowError(index, 'catalog_batch_id')"
                                    class="mt-1.5 text-xs text-red-600">
                                    @{{ rowError(index, 'quantity') || rowError(index, 'catalog_batch_id') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3.5">
                        <div class="mb-3 flex items-center justify-between gap-3 text-sm">
                            <span class="text-zinc-500">Total to allocate</span>
                            <span class="font-semibold tabular-nums text-zinc-900">
                                @{{ totalQty }}
                                <span class="font-normal text-zinc-400">across @{{ rows.length }} catalog<span
                                        v-if="rows.length !== 1">s</span></span>
                            </span>
                        </div>
                        <button type="submit" :disabled="saving || !salesmanId || rows.length === 0 || hasInvalidQty"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:cursor-not-allowed disabled:opacity-40">
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? 'Allocating…' : 'Allocate selected catalogs' }}
                        </button>
                    </div>
                </div>
            </div>

            <div class="space-y-6 lg:col-span-3">
                <div
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900">Available catalogs</h3>
                            <p class="text-xs text-zinc-500">Remaining branch stock ready to assign</p>
                        </div>
                        <div class="relative w-full max-w-[14rem]">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                </svg>
                            </div>
                            <input type="text" v-model="catalogSearch" :disabled="!salesmanId"
                                placeholder="Search catalog…"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:opacity-50">
                        </div>
                    </div>

                    <div v-if="!salesmanId" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                        <span
                            class="flex size-14 items-center justify-center rounded-2xl bg-zinc-50 text-zinc-400 ring-1 ring-zinc-100">
                            <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                            </svg>
                        </span>
                        <p class="text-sm font-semibold text-zinc-800">Select a salesman first</p>
                        <p class="max-w-xs text-xs leading-relaxed text-zinc-500">Their branch stock will appear here so
                            you can add several catalogs at once.</p>
                    </div>

                    <div v-else-if="loadingBatches" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                        <div v-for="n in 4" :key="n" class="h-28 animate-pulse rounded-xl bg-zinc-100"></div>
                    </div>

                    <div v-else-if="filteredBatches.length === 0"
                        class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                        <span
                            class="flex size-14 items-center justify-center rounded-2xl bg-zinc-50 text-zinc-400 ring-1 ring-zinc-100">
                            <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                            </svg>
                        </span>
                        <p class="text-sm font-semibold text-zinc-800">No remaining catalogs</p>
                        <p class="max-w-xs text-xs leading-relaxed text-zinc-500">There is no unallocated stock in this
                            salesman's branch, or it is already on the list.</p>
                    </div>

                    <div v-else class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                        <button v-for="batch in filteredBatches" :key="batch.id" type="button"
                            v-on:click="addBatch(batch)"
                            class="group rounded-2xl border border-zinc-200 bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-brand-gold/40 hover:shadow-md">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-zinc-800">@{{ batch.catalog }}</p>
                                    <p class="mt-0.5 font-mono text-xs text-zinc-400">@{{ batch.catalog_code }}</p>
                                </div>
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light opacity-0 shadow-sm transition group-hover:opacity-100">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <span
                                    class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                    @{{ batch.batch_number }}
                                </span>
                                <span class="text-xs text-zinc-400">@{{ batch.distribution_date || 'No date' }}</span>
                            </div>
                            <div class="mt-3 flex items-end justify-between">
                                <div>
                                    <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Remaining</p>
                                    <p class="text-lg font-semibold tabular-nums text-zinc-900">@{{ batch.remaining_stock }}</p>
                                </div>
                                <span class="text-xs font-semibold text-brand-dark">Add</span>
                            </div>
                        </button>
                    </div>
                </div>

                <div
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900">Current allocations</h3>
                            <p class="text-xs text-zinc-500">Stock this salesman already holds</p>
                        </div>
                        <button type="button" v-on:click="loadAllocations" :disabled="!salesmanId"
                            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200 text-zinc-400 transition hover:bg-zinc-50 hover:text-brand-dark disabled:opacity-40"
                            aria-label="Refresh">
                            <svg class="size-4" :class="loadingAllocations ? 'animate-spin' : ''" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                        </button>
                    </div>

                    <div v-if="!salesmanId" class="px-6 py-10 text-center text-xs text-zinc-400">
                        Current holdings appear after you pick a salesman.
                    </div>

                    <div v-else-if="loadingAllocations" class="space-y-3 p-5">
                        <div v-for="n in 3" :key="n" class="h-16 animate-pulse rounded-xl bg-zinc-100"></div>
                    </div>

                    <div v-else-if="allocations.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                        <p class="text-sm font-semibold text-zinc-800">Nothing allocated yet</p>
                        <p class="max-w-xs text-xs text-zinc-500">This salesman has no catalog stock on hand.</p>
                    </div>

                    <div v-else class="max-h-[420px] space-y-2.5 overflow-y-auto p-5">
                        <div v-for="allocation in allocations" :key="allocation.id"
                            class="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white p-3.5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-bold tracking-wide text-zinc-500">@{{ allocation.code }}</span>
                                    <p class="truncate text-sm font-semibold text-zinc-800">@{{ allocation.catalog }}</p>
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
                                    <span>@{{ allocation.batch_number }}</span>
                                    <span>Qty <b class="text-zinc-800">@{{ allocation.quantity }}</b></span>
                                    <span>Consumed @{{ allocation.consumed_quantity }}</span>
                                    <span v-if="allocation.returned_quantity > 0">Returned @{{ allocation.returned_quantity }}</span>
                                    <span v-if="allocation.damaged_quantity > 0">Damaged @{{ allocation.damaged_quantity }}</span>
                                    <span>@{{ allocation.allocated_at }}</span>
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
                                    :disabled="allocation.consumed_quantity > 0"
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
            </div>
        </form>

        <div v-if="toast.show"
            class="animate-fade-up fixed right-6 bottom-6 z-50 flex items-center gap-3 rounded-2xl border px-4 py-3.5 shadow-xl backdrop-blur-sm"
            :class="toast.type === 'error' ? 'border-red-100 bg-red-50/95 text-red-700 shadow-red-900/10' :
                'border-emerald-100 bg-emerald-50/95 text-emerald-700 shadow-emerald-900/10'">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-xl"
                :class="toast.type === 'error' ? 'bg-red-100' : 'bg-emerald-100'">
                <svg v-if="toast.type !== 'error'" class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.286Z" />
                </svg>
                <svg v-else class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
            </span>
            <span class="text-sm font-medium">@{{ toast.message }}</span>
        </div>
    </div>
@endsection
