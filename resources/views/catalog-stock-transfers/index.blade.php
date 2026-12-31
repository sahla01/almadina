@extends('layouts.admin')

@section('title', 'Stock Transfers')
@section('subtitle', 'Move unallocated catalog stock from one branch to another')

@push('head')
    @vite('resources/js/catalog-stock-transfers.js')
@endpush

@section('content')
    <div id="catalog-stock-transfers-app" class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ route('catalog-stock-transfers.data') }}"
        data-store-url="{{ route('catalog-stock-transfers.store') }}"
        data-base-url="{{ url('/catalog-stock-transfers') }}"
        data-receive-base-url="{{ url('/catalog-stock-transfers') }}"
        data-reject-base-url="{{ url('/catalog-stock-transfers') }}"
        data-available-url="{{ route('catalog-stock-transfers.available') }}"
        data-show-base-url="{{ url('/catalog-stock-transfers') }}"
        data-catalogs='@json($catalogs)' data-branches='@json($branches)' data-all-branches='@json($allBranches)' v-cloak>

        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="arrows-right-left" label="Total Transfers" tone="brand">
                @{{ stats.total_transfers }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="cube" label="Qty Transferred" tone="emerald" delay="40">
                @{{ stats.total_quantity }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="book-open" label="Catalogs Moved" tone="sky" delay="80">
                @{{ stats.catalogs_moved }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="chart-bar" label="This Month" tone="gold" delay="120">
                @{{ stats.this_month }}
            </x-ui.compact-stat>
        </div>

        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">Branch Transfers</h2>
                    <p class="text-xs text-zinc-400">
                        <span class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} transfers
                    </p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    New Transfer
                </button>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search transfer number, branch or catalog…"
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
                    class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">From
                            branch</label>
                        <select v-model="fromBranchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All source branches</option>
                            <option v-for="branch in branches" :key="'from-' + branch.id" :value="branch.id">
                                @{{ branchLabel(branch) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">To
                            branch</label>
                        <select v-model="toBranchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All destination branches</option>
                            <option v-for="branch in (allBranches && allBranches.length ? allBranches : branches)" :key="'to-' + branch.id" :value="branch.id">
                                @{{ branchLabel(branch) }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Status</label>
                        <select v-model="statusFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="">All statuses</option>
                            <option value="in_transit">In Transit</option>
                            <option value="received">Received</option>
                            <option value="rejected">Rejected</option>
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
                    <div class="flex items-end sm:col-span-2 lg:col-span-5">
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
                <button type="button" v-on:click="fetchTransfers"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            <div v-else-if="transfers.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="arrows-right-left" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No transfers found</p>
                <p class="max-w-xs text-xs text-zinc-500">Create a transfer to move remaining catalog stock between
                    branches, invoice-style.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="px-3 py-2.5">Transfer</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">From</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">To</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Catalogs</th>
                            <th class="px-3 py-2.5">Qty</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="transfer in transfers" :key="transfer.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(transfer.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(transfer.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(transfer.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ transfer.transfer_number }}
                                    </span>
                                    <div class="mt-0.5 text-xs text-zinc-400">@{{ transfer.transfer_date }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div class="text-xs font-semibold text-zinc-800">@{{ transfer.from_branch || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ transfer.from_branch_code }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div class="text-xs font-semibold text-zinc-800">@{{ transfer.to_branch || '—' }}</div>
                                    <div class="font-mono text-xs text-zinc-400">@{{ transfer.to_branch_code }}</div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <div v-if="(transfer.items || []).length" class="flex min-w-[16rem] flex-col gap-1.5">
                                        <div v-for="item in transfer.items" :key="item.id"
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
                                        @{{ transfer.total_quantity }}
                                    </span>
                                    <span class="mt-1 block text-xs font-semibold uppercase tracking-wide"
                                        :class="statusClass(transfer.status)">
                                        @{{ statusLabel(transfer.status) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1 sm:gap-2">
                                        <button v-if="transfer.can_receive" type="button" v-on:click="receiveTransfer(transfer)"
                                            :disabled="receivingTransferId === transfer.id || rejectingTransferId === transfer.id || deletingTransferId === transfer.id"
                                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-emerald-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-800 disabled:cursor-wait disabled:opacity-60">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                 <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                             </svg>
                                            @{{ receivingTransferId === transfer.id ? 'Receiving…' : 'Confirm received' }}
                                        </button>
                                        <button v-if="transfer.can_reject" type="button" v-on:click="rejectTransfer(transfer)"
                                            :disabled="rejectingTransferId === transfer.id || receivingTransferId === transfer.id || deletingTransferId === transfer.id"
                                            class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-rose-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-800 disabled:cursor-wait disabled:opacity-60">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                 <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                             </svg>
                                            @{{ rejectingTransferId === transfer.id ? 'Rejecting…' : 'Reject' }}
                                        </button>
                                        <button v-if="transfer.can_edit" type="button" v-on:click="openEditModal(transfer)"
                                            :disabled="deletingTransferId === transfer.id"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-amber-600"
                                            aria-label="Edit transfer" title="Edit transfer">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                            </svg>
                                        </button>
                                        <button v-if="transfer.can_delete" type="button" v-on:click="deleteTransfer(transfer)"
                                            :disabled="deletingTransferId === transfer.id"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
                                            aria-label="Delete transfer" title="Delete transfer">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                            </svg>
                                        </button>
                                        <button type="button" v-on:click="openViewModal(transfer)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="View transfer" title="View details">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="isRowExpanded(transfer.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="4" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">From
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ transfer.from_branch }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">To
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ transfer.to_branch }}
                                            </dd>
                                        </div>
                                        <div class="col-span-2">
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Catalogs</dt>
                                            <dd class="mt-1.5 flex flex-col gap-1.5">
                                                <div v-for="item in (transfer.items || [])" :key="'m-' + item.id"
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
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Created by</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                @{{ transfer.created_by || '—' }}</dd>
                                        </div>
                                        <div v-if="transfer.can_edit || transfer.can_delete" class="col-span-2 flex items-center gap-2 pt-2 border-t border-zinc-200/60">
                                            <button v-if="transfer.can_edit" type="button" v-on:click="openEditModal(transfer)"
                                                :disabled="deletingTransferId === transfer.id"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 shadow-sm transition hover:bg-zinc-50 hover:text-amber-600">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                </svg>
                                                Edit
                                            </button>
                                            <button v-if="transfer.can_delete" type="button" v-on:click="deleteTransfer(transfer)"
                                                :disabled="deletingTransferId === transfer.id"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50/50 px-2.5 py-1.5 text-xs font-semibold text-red-600 shadow-sm transition hover:bg-red-100 disabled:opacity-50">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                </svg>
                                                Delete
                                            </button>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div v-if="!loading && !loadError && transfers.length > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-400">Page <span
                        class="font-semibold tabular-nums text-zinc-600">@{{ page }}</span> of
                    @{{ lastPage }}</p>
                <div class="flex items-center gap-1.5">
                    <button type="button" v-on:click="goToPage(page - 1)" :disabled="page <= 1"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                        aria-label="Previous page">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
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
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in"></div>
            <div class="relative w-full max-w-3xl rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitTransferForm">
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <div>
                            <h3 class="text-base font-semibold text-zinc-900">
                                @{{ modalMode === 'edit' ? ('Edit Stock Transfer: ' + editingTransfer?.transfer_number) : 'New Stock Transfer' }}
                            </h3>
                            <p class="text-xs text-zinc-400">
                                @{{ modalMode === 'edit' ? 'Update destination, transfer date, catalogs, or notes before receipt.' : 'Pick multiple catalogs like an invoice and move remaining stock.' }}
                            </p>
                        </div>
                        <button type="button" v-on:click="closeCreateModal"
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="max-h-[70vh] space-y-4 overflow-y-auto px-6 py-5">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">From
                                    branch</label>
                                <select v-model="form.from_branch_id" v-on:change="onFromBranchChange" :disabled="modalMode === 'edit'"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:bg-zinc-100 disabled:text-zinc-500 disabled:cursor-not-allowed">
                                    <option :value="null" disabled>Select source</option>
                                    <option v-for="branch in branches" :key="'src-' + branch.id" :value="branch.id">
                                        @{{ branchLabel(branch) }}</option>
                                </select>
                                <p v-if="formErrors.from_branch_id" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.from_branch_id[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">To
                                    branch</label>
                                <select v-model="form.to_branch_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select destination</option>
                                    <option v-for="branch in destinationBranches" :key="'dst-' + branch.id"
                                        :value="branch.id">@{{ branchLabel(branch) }}</option>
                                </select>
                                <p v-if="formErrors.to_branch_id" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.to_branch_id[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Transfer
                                    date</label>
                                <input type="date" v-model="form.transfer_date"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.transfer_date" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.transfer_date[0] }}</p>
                            </div>
                        </div>

                        <div class="rounded-xl border border-zinc-200">
                            <div class="flex items-center justify-between border-b border-zinc-100 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog lines
                                </p>
                                <p class="text-xs text-zinc-400">@{{ form.items.length }} line@{{ form.items.length === 1 ? '' : 's' }} ·
                                    @{{ formTotalQuantity }} qty</p>
                            </div>

                            <div v-if="!form.from_branch_id" class="px-3 py-6 text-center text-xs text-zinc-400">
                                Select a source branch to load remaining catalog stock.
                            </div>

                            <div v-else-if="loadingAvailable" class="space-y-2 p-3">
                                <div v-for="n in 2" :key="n" class="h-12 animate-pulse rounded-lg bg-zinc-100"></div>
                            </div>

                            <div v-else-if="availableCatalogs.length === 0" class="px-3 py-6 text-center text-xs text-zinc-400">
                                No unallocated catalog stock is available at the source branch.
                            </div>

                            <div v-else class="space-y-3 p-3">
                                <div v-for="(row, rowIndex) in form.items" :key="row.id"
                                    class="rounded-xl border border-zinc-200 bg-zinc-50 p-3">
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_120px_auto] sm:items-end">
                                        <div>
                                            <label
                                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog</label>
                                            <select v-model="row.catalog_id"
                                                class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                                <option :value="null" disabled>Select catalog</option>
                                                <option v-for="catalog in availableCatalogs" :key="catalog.catalog_id"
                                                    :value="catalog.catalog_id"
                                                    :disabled="isCatalogSelectedElsewhere(catalog.catalog_id, rowIndex)">
                                                    @{{ catalog.catalog }} (@{{ catalog.catalog_code }}) — @{{ catalog.remaining }} remaining
                                                </option>
                                            </select>
                                            <p v-if="formErrors['items.' + rowIndex + '.catalog_id']"
                                                class="mt-1 text-xs text-red-600">
                                                @{{ formErrors['items.' + rowIndex + '.catalog_id'][0] }}</p>
                                        </div>
                                        <div>
                                            <label
                                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Quantity</label>
                                            <input type="number" min="1" :max="remainingFor(row.catalog_id)"
                                                v-model.number="row.quantity"
                                                class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                            <p class="mt-1 text-xs text-zinc-400">Max
                                                @{{ remainingFor(row.catalog_id) || 0 }}</p>
                                            <p v-if="formErrors['items.' + rowIndex + '.quantity']"
                                                class="mt-1 text-xs text-red-600">
                                                @{{ formErrors['items.' + rowIndex + '.quantity'][0] }}</p>
                                        </div>
                                        <div class="flex items-center gap-2 sm:justify-end">
                                            <button type="button" v-on:click="addItemRow"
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
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Notes</label>
                            <textarea v-model="form.notes" rows="2" placeholder="Optional transfer notes"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                            <p v-if="formErrors.notes" class="mt-1 text-xs text-red-600">@{{ formErrors.notes[0] }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-zinc-100 px-6 py-4">
                        <button type="button" v-on:click="closeCreateModal"
                            class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                        <button type="submit" :disabled="saving || !canSubmit"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? (modalMode === 'edit' ? 'Updating…' : 'Transferring…') : (modalMode === 'edit' ? 'Update Transfer' : 'Transfer Stock') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div v-if="showViewModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeViewModal"></div>
            <div class="relative w-full max-w-2xl rounded-2xl bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                    <div>
                        <h3 class="text-base font-semibold text-zinc-900">Transfer @{{ viewTransfer?.transfer_number }}</h3>
                        <p class="text-xs text-zinc-400">@{{ viewTransfer?.transfer_date }} · @{{ viewTransfer?.created_by || '—' }}
                        </p>
                    </div>
                    <button type="button" v-on:click="closeViewModal"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="max-h-[65vh] space-y-4 overflow-y-auto px-6 py-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2.5">
                        <div>
                            <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Status</p>
                            <p class="mt-1 text-sm font-bold"
                                :class="statusClass(viewTransfer?.status)">
                                @{{ statusLabel(viewTransfer?.status) }}
                            </p>
                            <p v-if="viewTransfer?.received_at" class="mt-0.5 text-xs text-zinc-500">
                                Received by @{{ viewTransfer.received_by || '—' }} · @{{ viewTransfer.received_at }}
                            </p>
                        </div>
                        <div v-if="viewTransfer?.can_receive || viewTransfer?.can_reject || viewTransfer?.can_edit || viewTransfer?.can_delete" class="flex flex-wrap items-center gap-2">
                            <button v-if="viewTransfer?.can_receive" type="button" v-on:click="receiveTransfer(viewTransfer)"
                                :disabled="receivingTransferId === viewTransfer?.id || rejectingTransferId === viewTransfer?.id || deletingTransferId === viewTransfer?.id"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-emerald-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-800 disabled:cursor-wait disabled:opacity-60">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                </svg>
                                @{{ receivingTransferId === viewTransfer?.id ? 'Receiving…' : 'Confirm received' }}
                            </button>
                            <button v-if="viewTransfer?.can_reject" type="button" v-on:click="rejectTransfer(viewTransfer)"
                                :disabled="rejectingTransferId === viewTransfer?.id || receivingTransferId === viewTransfer?.id || deletingTransferId === viewTransfer?.id"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg bg-rose-700 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-800 disabled:cursor-wait disabled:opacity-60">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                                @{{ rejectingTransferId === viewTransfer?.id ? 'Rejecting…' : 'Reject' }}
                            </button>
                            <button v-if="viewTransfer?.can_edit" type="button" v-on:click="openEditModal(viewTransfer); closeViewModal();"
                                :disabled="deletingTransferId === viewTransfer?.id"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-700 shadow-sm transition hover:bg-zinc-50 hover:text-amber-600">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                </svg>
                                Edit
                            </button>
                            <button v-if="viewTransfer?.can_delete" type="button" v-on:click="deleteTransfer(viewTransfer)"
                                :disabled="deletingTransferId === viewTransfer?.id"
                                class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-red-200 bg-red-50/50 px-2.5 py-1.5 text-xs font-semibold text-red-600 shadow-sm transition hover:bg-red-100 disabled:opacity-50">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                                Delete
                            </button>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2.5">
                            <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">From</p>
                            <p class="mt-1 text-sm font-semibold text-zinc-800">@{{ viewTransfer?.from_branch }}</p>
                        </div>
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2.5">
                            <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">To</p>
                            <p class="mt-1 text-sm font-semibold text-zinc-800">@{{ viewTransfer?.to_branch }}</p>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Catalogs</p>
                        <div v-for="item in (viewTransfer?.items || [])" :key="item.id"
                            class="flex items-center gap-3 rounded-xl border border-brand-rose/80 bg-brand-soft/80 px-3 py-2.5">
                            <span
                                class="flex h-9 min-w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-dark to-brand-maroon text-sm font-bold tabular-nums text-brand-gold-light shadow-sm shadow-brand-dark/20">
                                @{{ item.quantity }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-semibold text-brand-ink">@{{ item.catalog }}</div>
                                <div class="font-mono text-xs text-brand-muted">@{{ item.catalog_code }}</div>
                            </div>
                            <span
                                class="shrink-0 rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-[10px] font-bold tracking-wide text-brand-gold-light">
                                @{{ item.destination_batch_number || '—' }}
                            </span>
                        </div>
                    </div>
                    <p v-if="viewTransfer?.notes" class="text-xs text-zinc-500">@{{ viewTransfer.notes }}</p>
                </div>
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
