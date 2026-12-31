@extends('layouts.admin')

@section('title', 'Catalogs')
@section('subtitle', 'Manage your product catalog listings')

@push('head')
    @vite('resources/js/catalogs.js')
@endpush

@section('content')
    <div id="catalogs-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('catalogs.data') }}"
        data-store-url="{{ route('catalogs.store') }}" data-base-url="{{ url('/catalogs') }}"
        data-next-code-url="{{ route('catalogs.next-code') }}" data-categories='@json($categories)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="cube" label="Total" tone="brand">
                @{{ stats.total }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Active" tone="emerald" delay="40">
                @{{ stats.active }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="exclamation-circle" label="Inactive" tone="rose" delay="80">
                @{{ stats.inactive }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="tag" label="Categories" tone="gold" delay="120">
                @{{ stats.categories }}
            </x-ui.compact-stat>
        </div>

        {{-- Unified workspace: header + toolbar + table --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">Catalog List</h2>
                    <p class="text-xs text-zinc-400">
                        <span
                            class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} catalogs
                    </p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Catalog
                </button>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search by name or code…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <select v-model="statusFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
                        {{-- <option value="discontinued">Discontinued only</option> --}}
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
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Category</label>
                        <select v-model="categoryFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All categories</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">
                                @{{ category.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Created
                            from</label>
                        <input type="date" v-model="dateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Created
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
                                <option value="name">Name</option>
                                <option value="code">Code</option>
                                <option value="version">Version</option>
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

                    <div class="flex items-end sm:col-span-2 lg:col-span-4">
                        <button type="button" v-on:click="clearAdvancedFilters" :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            {{-- Loading skeleton --}}
            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            {{-- Error state --}}
            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">@{{ loadError }}</p>
                <button type="button" v-on:click="fetchCatalogs"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            {{-- Empty state --}}
            <div v-else-if="catalogs.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="cube" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No catalogs found</p>
                <p class="max-w-xs text-xs text-zinc-500">Try adjusting your search or filters, or add a new catalog.</p>
                <button v-if="activeFilterCount > 0 || search || statusFilter !== 'all'" type="button"
                    v-on:click="search = ''; statusFilter = 'all'; clearAdvancedFilters()"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                    Clear all filters</button>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="px-3 py-2.5">
                                <button type="button" v-on:click="toggleSort('code')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Code
                                    <svg v-if="sortBy === 'code'" class="size-3 transition"
                                        :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="px-3 py-2.5">
                                <button type="button" v-on:click="toggleSort('name')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Name
                                    <svg v-if="sortBy === 'name'" class="size-3 transition"
                                        :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Category</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">
                                <button type="button" v-on:click="toggleSort('version')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Version
                                    <svg v-if="sortBy === 'version'" class="size-3 transition"
                                        :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">
                                <button type="button" v-on:click="toggleSort('created_at')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Added
                                    <svg v-if="sortBy === 'created_at'" class="size-3 transition"
                                        :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="catalog in catalogs" :key="catalog.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(catalog.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(catalog.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(catalog.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">@{{ catalog.code }}</span>
                                </td>
                                <td class="px-3 py-2.5 font-medium text-zinc-800">
                                    <div class="flex items-center gap-2">
                                        <a v-if="catalog.image_url && catalog.is_pdf" :href="catalog.image_url"
                                            target="_blank" rel="noopener noreferrer"
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-red-50 text-red-600 ring-1 ring-red-100 transition hover:bg-red-100"
                                            title="Open PDF">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                            </svg>
                                        </a>
                                        <img v-else-if="catalog.image_url" :src="catalog.image_url"
                                            class="size-8 shrink-0 rounded-lg object-cover ring-1 ring-zinc-200"
                                            alt="">
                                        <span v-else
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M2.25 15.75l5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3 12V6.75A2.25 2.25 0 0 1 5.25 4.5h13.5A2.25 2.25 0 0 1 21 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 17.25V12ZM12.75 8.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                                            </svg>
                                        </span>
                                        <a :href="`/catalogs/${catalog.id}`"
                                            class="text-xs font-semibold text-zinc-800 transition hover:text-brand-dark sm:text-sm">@{{ catalog.name }}</a>
                                    </div>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <span v-if="catalog.category"
                                        class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600">@{{ catalog.category }}</span>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ catalog.version || '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <button type="button" v-on:click="toggleStatus(catalog)"
                                        :class="statusBadgeClass(catalog.status)"
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold capitalize transition">
                                        @{{ catalog.status }}
                                    </button>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-500 lg:table-cell">@{{ formatDate(catalog.created_at) }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <a :href="`/catalogs/${catalog.id}`"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="View details">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                            </svg>
                                        </a>
                                        <button type="button" v-on:click="openEditModal(catalog)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="Edit">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                            </svg>
                                        </button>
                                        <button type="button" v-on:click="confirmDeleteCatalog(catalog)"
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
                            <tr v-if="isRowExpanded(catalog.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="5" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Category</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ catalog.category || '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Version</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ catalog.version || '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Added
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ formatDate(catalog.created_at) }}
                                            </dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div v-if="!loading && !loadError && catalogs.length > 0"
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

        {{-- Add/Edit modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in"></div>

            <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-zinc-900">
                            @{{ modalMode === 'create' ? 'Add Catalog' : 'Edit Catalog' }}
                        </h3>
                        <button type="button" v-on:click="closeModal"
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="max-h-[65vh] space-y-4 overflow-y-auto px-6 py-5">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog
                                File</label>
                            <div class="group relative flex flex-col items-center justify-center rounded-xl border-2 border-dashed transition"
                                :class="imageDragOver ? 'border-brand-gold bg-brand-gold/5' :
                                    'border-zinc-200 bg-zinc-50 hover:border-zinc-300'"
                                v-on:dragover.prevent="imageDragOver = true"
                                v-on:dragleave.prevent="imageDragOver = false" v-on:drop.prevent="onImageDrop">
                                <div v-if="imagePreview" class="flex w-full flex-col items-center gap-3 p-4">
                                    <div class="relative">
                                        <div v-if="imageIsPdf"
                                            class="flex size-32 flex-col items-center justify-center gap-2 rounded-xl bg-red-50 ring-1 ring-red-100">
                                            <svg class="size-10 text-red-500" fill="none" viewBox="0 0 24 24"
                                                stroke-width="1.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                            </svg>
                                            <span class="text-xs font-semibold text-red-600">PDF</span>
                                            <a v-if="imagePreview" :href="imagePreview" target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-xs font-medium text-red-500 underline decoration-red-200 underline-offset-2 hover:text-red-700">Preview</a>
                                        </div>
                                        <img v-else :src="imagePreview"
                                            class="size-32 rounded-xl object-cover ring-1 ring-zinc-200">
                                        <div v-if="imageProcessing"
                                            class="absolute inset-0 flex items-center justify-center rounded-xl bg-white/70">
                                            <svg class="size-5 animate-spin text-brand-gold" fill="none"
                                                viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                                    stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor"
                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" v-on:click="$refs.catalogImageInput.click()"
                                            class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-100">Replace</button>
                                        <button type="button" v-on:click="removeImage"
                                            class="rounded-lg border border-red-100 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-100">Remove</button>
                                    </div>
                                </div>
                                <label v-else for="catalog-image-input"
                                    class="flex w-full cursor-pointer flex-col items-center gap-2 px-6 py-8 text-center">
                                    <span
                                        class="flex size-11 items-center justify-center rounded-full bg-white text-zinc-400 ring-1 ring-zinc-200 transition group-hover:text-brand-gold">
                                        <svg v-if="!imageProcessing" class="size-5" fill="none" viewBox="0 0 24 24"
                                            stroke-width="1.8" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" />
                                        </svg>
                                        <svg v-else class="size-5 animate-spin text-brand-gold" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10"
                                                stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                    </span>
                                    <span class="text-xs font-medium text-zinc-600">
                                        <span class="font-semibold text-brand-gold">Click to upload</span> or drag and
                                        drop
                                    </span>
                                    <span class="text-xs text-zinc-400">PNG, JPG, WEBP or PDF up to 8MB — images
                                        auto-resized to 1000×1000</span>
                                </label>
                                <input id="catalog-image-input" ref="catalogImageInput" type="file"
                                    accept="image/png,image/jpeg,image/webp,application/pdf,.pdf" class="hidden"
                                    v-on:change="onImageSelect">
                            </div>
                            <p v-if="formErrors.image" class="mt-1 text-xs text-red-600">@{{ formErrors.image[0] }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Code
                                    <span v-if="modalMode === 'create'"
                                        class="font-normal normal-case text-zinc-400">(auto-generated)</span></label>
                                <input type="text" v-model="form.code" placeholder="Generated after saving"
                                    :readonly="modalMode === 'create'"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.code" class="mt-1 text-xs text-red-600">@{{ formErrors.code[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalog
                                    Name</label>
                                <input type="text" v-model="form.name" placeholder="Catalog Name"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.name" class="mt-1 text-xs text-red-600">@{{ formErrors.name[0] }}</p>
                            </div>


                            {{-- <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Version</label>
                                <input type="text" v-model="form.version" placeholder="Version"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.version" class="mt-1 text-xs text-red-600">@{{ formErrors.version[0] }}</p>
                            </div> --}}
                        </div>

                        {{-- <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Total Colour Count
                            </label>

                            <input type="number" v-model.number="form.total_colour_count" min="0" step="1"
                                placeholder="Enter total colour codes"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                            <p v-if="formErrors.total_colour_count" class="mt-1 text-xs text-red-600">
                                @{{ formErrors.total_colour_count[0] }}
                            </p>
                        </div> --}}

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Category</label>
                                <select v-model="form.catalog_category_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select category</option>
                                    <option v-for="category in categories" :key="category.id" :value="category.id">
                                        @{{ category.name }}</option>
                                </select>
                                <p v-if="formErrors.catalog_category_id" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.catalog_category_id[0] }}</p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Colour
                                    Code Type</label>
                                <select v-model="form.colour_code_type"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option value="numeric">Numeric</option>
                                    <option value="alphanumeric">Alphanumeric</option>
                                </select>
                                <p v-if="formErrors.colour_code_type" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.colour_code_type[0] }}
                                </p>
                            </div>

                            <div v-if="form.colour_code_type === 'numeric'">
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Total
                                    Colour Count</label>
                                <input type="number" v-model.number="form.total_colour_count" min="1"
                                    step="1" placeholder="e.g. 25" required
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.total_colour_count" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.total_colour_count[0] }}
                                </p>
                            </div>
                            <div v-else>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Colour
                                    Codes</label>
                                <textarea v-model="form.colour_codes" rows="3"
                                    placeholder="Enter one code per line, or separate codes with commas"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                                <p class="mt-1 text-xs text-zinc-500">
                                    {{-- Codes can contain letters and numbers. --}}
                                    Enter in AB 000007 format with spaces allowed and no special characters.
                                </p>
                                <p v-if="formErrors.colour_codes" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.colour_codes[0] }}
                                </p>
                                {{-- <p v-if="formErrors['colour_codes.0']" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors['colour_codes.0'][0] }}
                                </p> --}}
                                <div v-for="(messages, key) in formErrors" :key="key">
                                    <div v-if="key.startsWith('colour_codes.')" class="mt-1 text-xs text-red-600">
                                        @{{ messages[0] }}
                                    </div>
                                </div>
                            </div>


                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="mb-3">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="catalog_priority"
                                        v-model="form.priority">

                                    <label class="form-check-label" for="catalog_priority">
                                        Is Priority?
                                    </label>
                                </div>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Status</label>
                                <select v-model="form.status"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                    {{-- <option value="discontinued">Discontinued</option> --}}
                                </select>
                                <p v-if="formErrors.status" class="mt-1 text-xs text-red-600">@{{ formErrors.status[0] }}</p>
                            </div>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Description</label>
                            <textarea v-model="form.description" rows="3" placeholder="Optional description"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                            <p v-if="formErrors.description" class="mt-1 text-xs text-red-600">@{{ formErrors.description[0] }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-zinc-100 px-6 py-4">
                        <button type="button" v-on:click="closeModal"
                            class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                        <button type="submit" :disabled="saving"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Add Catalog' : 'Save Changes') }}
                        </button>
                    </div>
                </form>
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
