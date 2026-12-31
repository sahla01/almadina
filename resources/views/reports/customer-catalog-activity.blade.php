@extends('layouts.admin')

@section('title', $reportKind === 'damage' ? 'Catalog Damage / Loss' : 'Catalog Returns')
@section('subtitle', $reportKind === 'damage' ? 'Track damaged and lost catalogs reported by customers and salesmen' : 'Track customer returns to salesmen and salesman returns to godown')

@push('head')
    @vite('resources/js/reports/customer-catalog-activity.js')
@endpush

@section('content')
    <div
        id="customer-catalog-activity-app"
        class="mx-auto max-w-[1600px] space-y-5"
        data-endpoint="{{ $reportKind === 'damage' ? route('report-customer-catalog-activity-data') : route('report-customer-catalog-returns-data') }}"
        data-handover-url="{{ url('/reports/customer-catalog-activity/damages') }}"
        data-kind="{{ $reportKind }}"
        data-branches='@json($branches ?? [])'
        data-catalogs='@json($catalogs ?? [])'
        v-cloak
    >
        <h2 class="sr-only">{{ $reportKind === 'damage' ? 'Catalog damage and loss report' : 'Catalog returns report' }}</h2>
        <div v-if="tabs.length > 1" class="flex flex-wrap gap-2">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                v-on:click="selectTab(tab.key)"
                class="rounded-lg border px-4 py-2 text-sm font-semibold transition"
                :class="activeTab === tab.key ? 'border-brand-dark bg-brand-dark text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50'"
            >
                @{{ tab.label }}
            </button>
        </div>

        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="clipboard-list" label="Records" tone="brand">
                @{{ totals.total_records || 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="cube" label="Total Quantity" tone="emerald" delay="40">
                @{{ totals.total_quantity || 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat v-if="activeTab === 'damage'" icon="exclamation-circle" label="Damaged" tone="amber" delay="80">
                @{{ totals.damaged_quantity || 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat v-if="activeTab === 'damage'" icon="minus-circle" label="Lost" tone="rose" delay="120">
                @{{ totals.lost_quantity || 0 }}
            </x-ui.compact-stat>
            <x-ui.compact-stat v-else icon="calendar" label="Current Page" tone="sky" delay="80">
                @{{ pagination.current_page || 0 }} / @{{ pagination.last_page || 0 }}
            </x-ui.compact-stat>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-7">
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Branch</label>
                    <select v-model="filters.branch_id" v-on:change="onFilterChange"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All branches</option>
                        <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                            @{{ branch.name }} (@{{ branch.code }})
                        </option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Catalog</label>
                    <select v-model="filters.catalog_id" v-on:change="onFilterChange"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All catalogs</option>
                        <option v-for="catalog in catalogs" :key="catalog.id" :value="catalog.id">
                            @{{ catalog.name }} <template v-if="catalog.code">(@{{ catalog.code }})</template>
                        </option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Search</label>
                    <input
                        v-model="filters.search"
                        v-on:input="onSearchInput"
                        type="search"
                        placeholder="Record, customer, salesman, catalog…"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                    >
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Date from</label>
                    <input v-model="filters.date_from" v-on:change="onFilterChange" type="date"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Date to</label>
                    <input v-model="filters.date_to" v-on:change="onFilterChange" type="date" :min="filters.date_from"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                </div>
                <div v-if="activeTab === 'damage'">
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Damage type</label>
                    <select v-model="filters.type" v-on:change="onFilterChange"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">Damaged and lost</option>
                        <option value="damaged">Damaged</option>
                        <option value="lost">Lost</option>
                    </select>
                </div>
                <div v-if="activeTab === 'damage'">
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-zinc-500">Handover status</label>
                    <select v-model="filters.status" v-on:change="onFilterChange"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All statuses</option>
                        <option value="reported">Reported</option>
                        <option value="handed_over">Handed over</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="button" v-on:click="resetFilters"
                        class="rounded-lg border border-zinc-200 px-3 py-2 text-sm font-semibold text-zinc-600 transition hover:bg-zinc-50">
                        Reset filters
                    </button>
                </div>
            </div>
        </div>

        <div v-if="loadError" class="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <span>@{{ loadError }}</span>
            <button type="button" v-on:click="fetchData" class="font-semibold underline">Try again</button>
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-zinc-900">
                        @{{ activeTab === 'damage' ? 'Damage & Loss Records' : (activeTab === 'return' ? 'Customer Return Records' : 'Godown Return Records') }}
                    </h3>
                    <p class="text-xs text-zinc-500">
                        @{{ activeTab === 'damage' ? 'Damaged and lost catalog records matching your filters' : (activeTab === 'return' ? 'Catalogs returned from customers to salesmen' : 'Catalogs returned from salesmen to godown') }}
                    </p>
                </div>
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
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1050px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">Date / Reference</th>
                            <th class="px-4 py-3">@{{ activeTab === 'godown-return' ? 'Destination' : 'Customer' }}</th>
                            <th class="px-4 py-3">Salesman</th>
                            <th class="px-4 py-3">Catalog</th>
                            <th v-if="activeTab === 'damage'" class="px-4 py-3">Issue</th>
                            <th v-else class="px-4 py-3">Return flow</th>
                            <th class="px-4 py-3 text-right">Quantity</th>
                            <th v-if="activeTab === 'damage'" class="px-4 py-3">Photo</th>
                            <th v-if="activeTab === 'damage'" class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-if="loading">
                            <td :colspan="activeTab === 'damage' ? 9 : 7" class="px-4 py-12 text-center text-zinc-500">Loading report…</td>
                        </tr>
                        <tr v-else-if="records.length === 0">
                            <td :colspan="activeTab === 'damage' ? 9 : 7" class="px-4 py-12 text-center text-zinc-500">No matching records found.</td>
                        </tr>
                        <tr v-for="record in records" :key="record.id" class="hover:bg-zinc-50/70">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-zinc-800">@{{ record.code }}</div>
                                <div class="mt-0.5 text-xs text-zinc-400">@{{ formatDate(activeTab === 'damage' ? record.reported_at : record.returned_at) }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-800">@{{ activeTab === 'godown-return' ? 'Godown' : customerName(record.customer) }}</div>
                            </td>
                            <td class="px-4 py-3 text-zinc-600">@{{ record.salesman?.user?.name || '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-800">@{{ record.catalog?.name || '—' }}</div>
                                <div class="text-xs text-zinc-400">@{{ record.catalog?.code || '' }}</div>
                            </td>
                            <td v-if="activeTab === 'damage'" class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize"
                                    :class="record.type === 'lost' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700'">
                                    @{{ record.type }}
                                </span>
                            </td>
                            <td v-else class="px-4 py-3 text-xs text-zinc-600">
                                @{{ activeTab === 'return' ? 'Customer -> Salesman' : 'Salesman -> Godown' }}
                            </td>
                            <td class="px-4 py-3 text-right font-bold tabular-nums text-zinc-800">@{{ record.quantity }}</td>
                            <td v-if="activeTab === 'damage'" class="px-4 py-3">
                                <button v-if="record.image_url" type="button" v-on:click="showImage(record.image_url)"
                                    class="block size-12 overflow-hidden rounded-lg border border-zinc-200 bg-zinc-100">
                                    <img :src="record.image_url" alt="Damage evidence" class="size-full object-cover">
                                </button>
                                <span v-else class="text-xs text-zinc-400">No photo</span>
                            </td>
                            <td v-if="activeTab === 'damage'" class="px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
                                    :class="record.status === 'handed_over' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'">
                                    @{{ record.status === 'handed_over' ? 'Handed over' : 'Reported' }}
                                </span>
                            </td>
                            <td class="max-w-64 truncate px-4 py-3 text-xs text-zinc-500" :title="record.notes || ''">@{{ record.notes || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between border-t border-zinc-100 px-4 py-3">
                <span class="text-xs text-zinc-500">Showing @{{ pagination.from || 0 }}–@{{ pagination.to || 0 }} of @{{ pagination.total || 0 }}</span>
                <div class="flex gap-2">
                    <button type="button" v-on:click="goToPage(pagination.current_page - 1)" :disabled="!pagination.current_page || pagination.current_page <= 1"
                        class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-semibold text-zinc-600 disabled:opacity-40">Previous</button>
                    <button type="button" v-on:click="goToPage(pagination.current_page + 1)" :disabled="!pagination.current_page || pagination.current_page >= pagination.last_page"
                        class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-semibold text-zinc-600 disabled:opacity-40">Next</button>
                </div>
            </div>
        </div>

        <div v-if="previewImage" v-on:click.self="previewImage = ''"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true">
            <button type="button" v-on:click="previewImage = ''" aria-label="Close image"
                class="absolute top-4 right-4 rounded-full bg-white px-3 py-2 text-sm font-semibold text-zinc-700">Close</button>
            <img :src="previewImage" alt="Catalog damage evidence" class="max-h-[90vh] max-w-[95vw] rounded-xl bg-white object-contain shadow-2xl">
        </div>
    </div>
@endsection
