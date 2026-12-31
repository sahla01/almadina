@extends('layouts.admin')

@section('title', 'Stock Transfer Report')
@section('subtitle', 'Track catalog stock moved between branches')

@push('head')
    @vite('resources/js/reports/stock-transfer.js')
@endpush

@section('content')
    <div
        id="stock-transfer-report-app"
        class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-stock-transfer-data') }}"
        data-details-endpoint="{{ route('report-stock-transfer-details') }}"
        data-branches='@json($branches)'
        data-catalogs='@json($catalogs)'
        v-cloak
    >
        <div class="animate-fade-up rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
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
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">From branch</label>
                        <select v-model="filters.fromBranchId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All source branches</option>
                            <option v-for="branch in branchOptions" :key="'from-' + branch.id" :value="branch.id">@{{ branch.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">To branch</label>
                        <select v-model="filters.toBranchId" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All destination branches</option>
                            <option v-for="branch in branchOptions" :key="'to-' + branch.id" :value="branch.id">@{{ branch.name }}</option>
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
                        <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Transfer status</label>
                        <select v-model="filters.status" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="in_transit">In Transit</option>
                            <option value="received">Received</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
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

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['key' => 'total_transfers', 'label' => 'Transfers', 'icon' => 'arrows-right-left', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
                ['key' => 'total_quantity', 'label' => 'Quantity Moved', 'icon' => 'cube', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
                ['key' => 'catalogs_moved', 'label' => 'Catalogs Moved', 'icon' => 'book-open', 'bg' => 'bg-sky-500/10 text-sky-600'],
                ['key' => 'branches_involved', 'label' => 'Branches Involved', 'icon' => 'building-office', 'bg' => 'bg-amber-500/10 text-amber-600'],
            ] as $i => $tile)
                <div class="animate-fade-up group relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-sm shadow-zinc-900/[0.03]" style="animation-delay: {{ $i * 60 }}ms">
                    <div class="flex items-start justify-between">
                        <span class="flex size-10 items-center justify-center rounded-xl {{ $tile['bg'] }}">
                            <x-icon :name="$tile['icon']" class="size-5" />
                        </span>
                    </div>
                    <p class="mt-4 text-xs font-semibold tracking-wide text-zinc-400 uppercase">{{ $tile['label'] }}</p>
                    <p class="mt-1 text-2xl font-bold tabular-nums text-zinc-900" v-text="displayValue(kpis.{{ $tile['key'] }}.value)"></p>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <x-ui.card title="Transfer Corridors" subtitle="Quantity moved from one branch to another">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 4" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="corridors.length === 0" class="flex h-48 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="arrows-right-left" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No branch transfers in this range</p>
                </div>
                <div v-else class="space-y-3">
                    <div v-for="corridor in corridors" :key="corridor.from_branch_id + '-' + corridor.to_branch_id" class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-zinc-800">@{{ corridor.from_branch }} → @{{ corridor.to_branch }}</p>
                            <p class="text-xs text-zinc-400">@{{ corridor.transfers }} transfer@{{ corridor.transfers === 1 ? '' : 's' }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-semibold tabular-nums text-zinc-800">@{{ displayValue(corridor.quantity) }}</span>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Catalogs Transferred" subtitle="Which catalogs moved most">
                <div v-if="loading && !hasLoadedOnce" class="space-y-3">
                    <div v-for="n in 4" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>
                <div v-else-if="movedCatalogs.length === 0" class="flex h-48 flex-col items-center justify-center gap-2 text-center">
                    <x-icon name="book-open" class="size-8 text-zinc-300" />
                    <p class="text-sm text-zinc-500">No catalog lines in this range</p>
                </div>
                <div v-else class="space-y-3">
                    <div v-for="catalog in movedCatalogs" :key="catalog.catalog_id" class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-zinc-800">@{{ catalog.catalog }}</p>
                            <p class="font-mono text-xs text-zinc-400">@{{ catalog.catalog_code }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-semibold tabular-nums text-zinc-800">@{{ displayValue(catalog.quantity) }}</span>
                    </div>
                </div>
            </x-ui.card>
        </div>

        <x-ui.card :padded="false" class="overflow-hidden" title="Transfer Lines" subtitle="Every catalog line moved between branches">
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
            </div>

            <div v-else-if="details.items.length === 0" class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <x-icon name="arrows-right-left" class="size-6" />
                </span>
                <p class="text-sm font-medium text-zinc-700">No transfer lines found</p>
                <p class="text-xs text-zinc-500">Try widening the date range or clearing filters.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 text-xs font-semibold tracking-wide text-zinc-400 uppercase">
                            <th class="px-6 py-3">Date</th>
                            <th class="px-6 py-3">Transfer</th>
                            <th class="hidden px-6 py-3 lg:table-cell">From</th>
                            <th class="hidden px-6 py-3 lg:table-cell">To</th>
                            <th class="px-6 py-3">Catalog</th>
                            <th class="px-6 py-3">Qty</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="item in details.items" :key="item.id" class="transition hover:bg-zinc-50">
                            <td class="px-6 py-3.5 text-zinc-600">@{{ item.transfer_date }}</td>
                            <td class="px-6 py-3.5 font-mono text-xs font-semibold text-zinc-800">@{{ item.transfer_number }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ item.from_branch }}</td>
                            <td class="hidden px-6 py-3.5 text-zinc-600 lg:table-cell">@{{ item.to_branch }}</td>
                            <td class="px-6 py-3.5">
                                <div class="font-medium text-zinc-800">@{{ item.catalog }}</div>
                                <div class="text-xs text-zinc-400">@{{ item.catalog_code }}</div>
                            </td>
                            <td class="px-6 py-3.5 font-semibold tabular-nums text-zinc-800">@{{ item.quantity }}</td>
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
