@extends('layouts.admin')

@section('title', 'Allocate Stock')
@section('subtitle', 'Distribute batch stock to salesmen and manage existing allocations')

@push('head')
    @vite('resources/js/catalog-allocation-allocate.js')
@endpush

@section('content')
    <div id="catalog-allocation-allocate-app" class="mx-auto max-w-6xl space-y-6" data-batch='@json($batch)'
        data-salesmen='@json($salesmen)' data-store-url="{{ route('catalog-allocations.store') }}"
        data-show-url-base="{{ url('/catalog-allocations/batches') }}"
        data-allocations-url="{{ route('catalog-allocations.batch-allocations', $batch['id']) }}"
        data-destroy-base-url="{{ url('/catalog-allocations') }}" data-index-url="{{ route('catalog-allocations.index') }}"
        v-cloak>

        {{-- Back toolbar --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('catalog-allocations.index') }}"
                class="inline-flex items-center gap-2 text-sm font-semibold text-zinc-500 transition hover:text-brand-gold">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                </svg>
                Back to Catalog Allocations
            </a>
        </div>

        {{-- Hero banner --}}
        <div
            class="animate-fade-up relative overflow-hidden rounded-2xl bg-linear-to-br from-brand-dark via-brand-maroon to-brand-darker p-6 shadow-lg shadow-zinc-900/20 sm:p-7">
            <div class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-brand-gold/15 blur-3xl">
            </div>
            <div class="pointer-events-none absolute -bottom-24 -left-12 size-64 rounded-full bg-brand-gold/8 blur-3xl">
            </div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-4">
                    <div class="relative flex size-20 shrink-0 items-center justify-center">
                        <svg class="size-20 -rotate-90" viewBox="0 0 80 80">
                            <circle cx="40" cy="40" r="34" fill="none" stroke="currentColor"
                                stroke-width="6" class="text-white/10"></circle>
                            <circle cx="40" cy="40" r="34" fill="none" stroke="currentColor"
                                stroke-width="6" stroke-linecap="round" class="text-brand-gold transition-all duration-500"
                                :stroke-dasharray="2 * Math.PI * 34"
                                :stroke-dashoffset="2 * Math.PI * 34 * (1 - Math.min(Math.max(usagePercent, 0), 100) / 100)">
                            </circle>
                        </svg>
                        <span class="absolute text-sm font-bold text-white tabular-nums">@{{ Math.round(usagePercent) }}%</span>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center rounded-lg bg-white/10 px-2 py-1 text-xs font-bold tracking-wide text-brand-gold-light">
                                @{{ batch.batch_number }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-brand-gold/25 bg-brand-gold/10 px-2.5 py-1 text-xs font-semibold tracking-[0.14em] text-brand-gold-light uppercase">
                                <span class="size-1.5 rounded-full bg-brand-gold animate-pulse"></span>
                                Allocating
                            </span>
                        </div>
                        <h2 class="mt-2 text-xl font-semibold tracking-tight text-white sm:text-2xl">@{{ batch.catalog }}
                        </h2>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-light text-zinc-400">
                            <span>@{{ batch.branch || 'No branch' }}</span>
                            <span class="text-zinc-600">·</span>
                            <span>@{{ batch.distribution_date || 'No date' }}</span>
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2.5 sm:gap-3">
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">Available</p>
                        <p class="mt-0.5 text-lg font-semibold text-white tabular-nums">@{{ batch.available_stock }}</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">Allocated</p>
                        <p class="mt-0.5 text-lg font-semibold text-white tabular-nums">@{{ batch.allocated_stock }}</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 backdrop-blur-sm">
                        <p class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">Remaining</p>
                        <p class="mt-0.5 text-lg font-semibold text-brand-gold-light tabular-nums">@{{ batch.remaining_stock }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-5 lg:items-start">
            {{-- Allocate form --}}
            <div class="lg:sticky lg:top-6 lg:col-span-2">
                <form v-on:submit.prevent="submit"
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="border-b border-zinc-100 px-5 py-4">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">New allocation</h3>
                                <p class="text-xs text-zinc-500">Assign remaining stock to one or many salesmen</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4 px-5 py-4">
                        {{-- Mode toggle --}}
                        <div class="flex rounded-xl bg-zinc-100 p-1">
                            <button type="button" v-on:click="setMode('individual')"
                                class="flex flex-1 items-center justify-center gap-1.5 rounded-lg py-1.5 text-xs font-semibold transition"
                                :class="mode === 'individual' ?
                                    'bg-white text-zinc-900 shadow-sm ring-1 ring-zinc-200/80' :
                                    'text-zinc-500 hover:text-zinc-700'">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                                Individual
                            </button>
                            <button type="button" v-on:click="setMode('multiple')"
                                class="flex flex-1 items-center justify-center gap-1.5 rounded-lg py-1.5 text-xs font-semibold transition"
                                :class="mode === 'multiple' ?
                                    'bg-white text-zinc-900 shadow-sm ring-1 ring-zinc-200/80' :
                                    'text-zinc-500 hover:text-zinc-700'">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                                </svg>
                                Multiple
                            </button>
                        </div>

                        <p v-if="errors.allocations"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-600">
                            @{{ errors.allocations[0] }}
                        </p>

                        {{-- Rows --}}
                        <div class="space-y-2.5">
                            <div v-for="(row, index) in rows" :key="row.uid"
                                class="group/row rounded-xl border border-zinc-200 bg-white p-2.5 transition focus-within:border-brand-gold/50 focus-within:shadow-sm focus-within:ring-2 focus-within:ring-brand-gold/10">
                                <div class="flex items-center justify-between gap-2" v-if="mode === 'multiple'">
                                    <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                                        Salesman @{{ index + 1 }}
                                    </p>
                                    <button v-if="rows.length > 1" type="button" v-on:click="removeRow(index)"
                                        class="flex size-5 items-center justify-center rounded text-zinc-300 transition hover:bg-red-50 hover:text-red-500"
                                        aria-label="Remove row">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m14.74 9-.346 9m-4.788 0L9.26 9M19.228 5.79c.34.052.68.107 1.02.166m-1.02-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.02-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                        </svg>
                                    </button>
                                </div>

                                <div class="flex gap-2" :class="mode === 'multiple' ? 'mt-1.5' : ''">
                                    <div class="min-w-0 flex-1">
                                        <label class="sr-only">Salesman</label>
                                        <div class="relative">
                                            <span
                                                class="pointer-events-none absolute top-1/2 left-2 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-xs font-bold"
                                                :class="row.salesman_id ?
                                                    'bg-brand-dark text-brand-gold-light' :
                                                    'bg-zinc-100 text-zinc-400'">
                                                @{{ row.salesman_id ? initialsFor(salesmanNameById(row.salesman_id)) : '?' }}
                                            </span>
                                            <select v-model="row.salesman_id"
                                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50/50 py-2 pr-2.5 pl-9 text-sm text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/15 focus:outline-none">
                                                <option :value="null" disabled>Select salesman</option>
                                                <option v-for="salesman in availableSalesmenFor(row)"
                                                    :key="salesman.id" :value="salesman.id">
                                                    @{{ salesmanLabel(salesman) }}</option>
                                            </select>
                                        </div>
                                        <p v-if="rowError(index, 'salesman_id')" class="mt-1 text-xs text-red-600">
                                            @{{ rowError(index, 'salesman_id') }}
                                        </p>
                                    </div>

                                    <div class="w-[6.5rem] shrink-0">
                                        <label class="sr-only">Quantity</label>
                                        <div
                                            class="flex items-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50/50 transition focus-within:border-brand-gold focus-within:bg-white focus-within:ring-2 focus-within:ring-brand-gold/15">
                                            <button type="button" v-on:click="stepQuantity(row, -1)"
                                                class="flex size-8 shrink-0 items-center justify-center text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700"
                                                aria-label="Decrease quantity">−</button>
                                            <input type="number" min="1" v-model.number="row.quantity"
                                                placeholder="0"
                                                class="w-full min-w-0 border-0 bg-transparent px-0 py-2 text-center text-sm font-semibold tabular-nums text-zinc-900 focus:ring-0 focus:outline-none">
                                            <button type="button" v-on:click="stepQuantity(row, 1)"
                                                class="flex size-8 shrink-0 items-center justify-center text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700"
                                                aria-label="Increase quantity">+</button>
                                        </div>
                                        <p v-if="rowError(index, 'quantity')" class="mt-1 text-xs text-red-600">
                                            @{{ rowError(index, 'quantity') }}
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-1.5">
                                    <label class="sr-only">Notes</label>
                                    <input type="text" v-model="row.notes" placeholder="Add a note (optional)"
                                        class="w-full rounded-lg border border-dashed border-zinc-200 bg-transparent px-2.5 py-1.5 text-xs text-zinc-600 placeholder:text-zinc-400 transition focus:border-solid focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/15 focus:outline-none">
                                </div>
                            </div>

                            <button v-if="mode === 'multiple'" type="button" v-on:click="addRow"
                                :disabled="rows.length >= salesmen.length"
                                class="flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-zinc-300 py-2 text-xs font-medium text-zinc-500 transition hover:border-brand-gold/40 hover:bg-brand-gold/5 hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                Add salesman
                            </button>
                        </div>
                    </div>

                    <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3.5">
                        <div class="mb-3 flex items-center justify-between gap-3 text-sm">
                            <span class="text-zinc-500">Total to allocate</span>
                            <span class="font-semibold tabular-nums text-zinc-900">
                                <span
                                    :class="remainingAfter < 0 ? 'text-red-600' : 'text-brand-dark'">@{{ totalQty }}</span>
                                <span class="font-normal text-zinc-400">/ @{{ batch.remaining_stock }}</span>
                            </span>
                        </div>
                        <button type="submit" :disabled="saving || totalQty <= 0 || remainingAfter < 0"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:cursor-not-allowed disabled:opacity-40">
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? 'Allocating…' : 'Allocate stock' }}
                        </button>
                    </div>
                </form>
            </div>

            {{-- Manage allocations --}}
            <div class="lg:col-span-3">
                <div
                    class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 shadow-sm">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">Current allocations</h3>
                                <p class="text-xs text-zinc-500">@{{ allocations.length }} salesmen hold stock from this
                                    batch</p>
                            </div>
                        </div>
                        <button type="button" v-on:click="loadAllocations"
                            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200 text-zinc-400 transition hover:bg-zinc-50 hover:text-brand-dark"
                            aria-label="Refresh">
                            <svg class="size-4" :class="loadingAllocations ? 'animate-spin' : ''" fill="none"
                                viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                        </button>
                    </div>

                    <div v-if="loadingAllocations" class="space-y-3 p-5">
                        <div v-for="n in 3" :key="n"
                            class="h-16 animate-pulse rounded-xl bg-linear-to-r from-zinc-100 via-zinc-50 to-zinc-100">
                        </div>
                    </div>

                    <div v-else-if="allocations.length === 0"
                        class="flex flex-col items-center gap-3 px-6 py-14 text-center">
                        <span
                            class="flex size-14 items-center justify-center rounded-2xl bg-zinc-50 text-zinc-400 ring-1 ring-zinc-100">
                            <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.964 0a9 9 0 1 0-11.964 0m11.964 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </span>
                        <p class="text-sm font-semibold text-zinc-800">No allocations yet</p>
                        <p class="max-w-xs text-xs leading-relaxed text-zinc-500">Use the form to assign this batch's
                            stock to your sales team.</p>
                    </div>

                    <div v-else class="max-h-[640px] space-y-3 overflow-y-auto p-5">
                        <div v-for="allocation in allocations" :key="allocation.id"
                            class="group flex items-center justify-between gap-3 rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-sm transition hover:border-brand-gold/30 hover:shadow-md">
                            <div class="flex min-w-0 items-start gap-3">
                                <span
                                    class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-xs font-bold text-zinc-500 transition group-hover:bg-brand-dark group-hover:text-brand-gold-light">
                                    @{{ initialsFor(allocation.salesman || '?') }}
                                </span>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span
                                            class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-bold tracking-wide text-zinc-500">@{{ allocation.code }}</span>
                                        <p class="truncate text-sm font-semibold text-zinc-800">@{{ allocation.salesman || '—' }}</p>
                                        <span class="shrink-0 text-xs text-zinc-400">@{{ allocation.employee_code }}</span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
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
                                    <p v-if="allocation.notes" class="mt-1.5 truncate text-xs italic text-zinc-400">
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
                                <button
                                    v-if="Number(allocation.consumed_quantity || 0) <= 0
                                        && Number(allocation.damaged_quantity || 0) <= 0
                                        && Number(allocation.returned_quantity || 0) <= 0"
                                    type="button" v-on:click="confirmCancelAllocation(allocation)"
                                    class="flex size-9 items-center justify-center rounded-xl border border-zinc-200 text-zinc-400 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600"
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
        </div>

        {{-- Toast --}}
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
