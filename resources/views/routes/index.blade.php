@extends('layouts.admin')

@section('title', 'Routes')
@section('subtitle', 'Territory coverage, customer assignment & route status at a glance')

@push('head')
    @vite('resources/js/routes.js')
@endpush

@section('content')
    @php
        $routeUrls = [
            'data' => route('routes.data'),
            'store' => route('routes.store'),
        ];
    @endphp

    <div
        id="routes-app"
        class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ $routeUrls['data'] }}"
        data-store-url="{{ $routeUrls['store'] }}"
        data-base-url="{{ url('routes') }}"
        data-branches='@json($branches)'
        @if (session('success')) data-flash-success="{{ session('success') }}" @endif
        v-cloak
    >
        {{-- Compact stat strip (clickable filters) --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <button type="button" v-on:click="filterByStatus('')" class="text-left">
                <x-ui.compact-stat icon="map-pin" label="Total routes" tone="brand" meta="All territories">
                    @{{ stats.total }}
                </x-ui.compact-stat>
            </button>
            <button type="button" v-on:click="filterByStatus('active')" class="text-left">
                <x-ui.compact-stat icon="shield-check" label="Active" tone="emerald" delay="40" meta="Ready for field work">
                    @{{ stats.active }}
                </x-ui.compact-stat>
            </button>
            <button type="button" v-on:click="filterByCoverage('assigned')" class="text-left">
                <x-ui.compact-stat icon="users" label="Customers on routes" tone="sky" delay="80" meta="Assigned to a route">
                    @{{ stats.customers }}
                </x-ui.compact-stat>
            </button>
            <button type="button" v-on:click="filterByCoverage('empty')" class="text-left">
                <x-ui.compact-stat icon="flag" label="Empty routes" tone="amber" delay="120" meta="No customers yet">
                    @{{ stats.empty }}
                </x-ui.compact-stat>
            </button>
        </div>

        {{-- Unified workspace --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            {{-- Header strip --}}
            <div class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm font-semibold text-zinc-900">All Routes</h2>
                        <span v-if="stats.branches" class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-zinc-500 ring-1 ring-zinc-200">
                            <x-icon name="building-office" class="size-3" />
                            @{{ stats.branches }} branches
                        </span>
                        <span v-if="filters.status === 'active'" class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            Active only
                        </span>
                        <span v-else-if="filters.status === 'inactive'" class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-100">
                            <span class="size-1.5 rounded-full bg-rose-500"></span>
                            Inactive only
                        </span>
                        <span v-if="filters.coverage === 'empty'" class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-100">
                            Empty only
                        </span>
                        <span v-else-if="filters.coverage === 'assigned'" class="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-sky-100">
                            With customers
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        Showing <span class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} routes
                    </p>
                </div>
                <button
                    type="button"
                    v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:-translate-y-px hover:bg-brand-darker hover:shadow-md"
                >
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Route
                </button>
            </div>

            {{-- Toolbar --}}
            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input
                            type="text"
                            v-model="filters.search"
                            v-on:input="onSearchInput"
                            placeholder="Search name, description, branch…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                        >
                    </div>

                    <select
                        v-model="filters.status"
                        v-on:change="applyFilters"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
                    </select>

                    <button
                        type="button"
                        v-on:click="toggleAdvancedFilters"
                        class="relative inline-flex items-center justify-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition"
                        :class="showAdvancedFilters || activeFilterCount > 0
                            ? 'border-brand-gold/40 bg-brand-gold/10 text-brand-dark'
                            : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100'"
                    >
                        <x-icon name="adjustments" class="size-3.5" />
                        Filters
                        <span v-if="activeFilterCount > 0" class="flex size-4 items-center justify-center rounded-full bg-brand-dark text-xs font-bold text-brand-gold-light">
                            @{{ activeFilterCount }}
                        </span>
                        <svg class="size-3 transition" :class="showAdvancedFilters ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        v-on:click="clearFilters"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100 sm:ml-auto"
                    >
                        Clear all
                    </button>
                </div>

                {{-- Advanced filters --}}
                <div v-show="showAdvancedFilters" class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select
                            v-model="filters.branch_id"
                            v-on:change="applyFilters"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                        >
                            <option :value="null">All branches</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">@{{ b.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Coverage</label>
                        <select
                            v-model="filters.coverage"
                            v-on:change="applyFilters"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                        >
                            <option value="">All routes</option>
                            <option value="assigned">With customers</option>
                            <option value="empty">Empty (no customers)</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort by</label>
                        <div class="flex gap-1.5">
                            <select
                                v-model="filters.sort_by"
                                v-on:change="applyFilters"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            >
                                <option value="created_at">Date added</option>
                                <option value="name">Name</option>
                                <option value="customers_count">Customers</option>
                                <option value="is_active">Status</option>
                            </select>
                            <button
                                type="button"
                                v-on:click="toggleSortDir"
                                class="flex shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-zinc-500 transition hover:bg-zinc-100"
                                :aria-label="filters.sort_dir === 'asc' ? 'Ascending' : 'Descending'"
                            >
                                <svg class="size-3.5 transition" :class="filters.sort_dir === 'asc' ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-end sm:col-span-2 lg:col-span-4">
                        <button
                            type="button"
                            v-on:click="clearAdvancedFilters"
                            :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            {{-- Loading skeleton --}}
            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 6" :key="n" class="h-14 animate-pulse rounded-xl bg-zinc-100"></div>
            </div>

            {{-- Error state --}}
            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">@{{ loadError }}</p>
                <button type="button" v-on:click="fetchRoutes" class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try again</button>
            </div>

            {{-- Empty state --}}
            <div v-else-if="routes.length === 0" class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-dark to-brand-maroon text-brand-gold-light shadow-sm">
                    <x-icon name="map-pin" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-800">No routes found</p>
                <p class="max-w-sm text-xs text-zinc-500">
                    @{{ hasActiveFilters ? 'Try adjusting your search or filters to find matching routes.' : 'Create your first delivery or sales route, then assign customers from the customer profile.' }}
                </p>
                <div class="mt-1 flex flex-wrap items-center justify-center gap-2">
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        v-on:click="clearFilters"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark"
                    >
                        Clear all filters
                    </button>
                    <button
                        v-if="!hasActiveFilters"
                        type="button"
                        v-on:click="openCreateModal"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker"
                    >
                        <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        Add Route
                    </button>
                </div>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">
                                <button type="button" v-on:click="sortBy('created_at')" class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Code
                                </button>
                            </th>
                            <th class="px-3 py-2.5">
                                <button type="button" v-on:click="sortBy('name')" class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Route
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 md:table-cell">Branch</th>
                            <th class="hidden px-3 py-2.5 sm:table-cell">
                                <button type="button" v-on:click="sortBy('customers_count')" class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Customers
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Description</th>
                            <th class="px-3 py-2.5">
                                <button type="button" v-on:click="sortBy('is_active')" class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Status
                                </button>
                            </th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="r in routes" :key="r.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button
                                        type="button"
                                        v-on:click="toggleRow(r.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(r.id) ? 'Collapse details' : 'Expand details'"
                                    >
                                        <svg
                                            class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(r.id) ? 'rotate-180' : ''"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="2"
                                            stroke="currentColor"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <span class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ r.code || routeCode(r.id) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <a :href="`${baseUrl}/${r.id}`" class="group flex items-center gap-2.5">
                                        <div class="relative shrink-0">
                                            <img
                                                v-if="r.image_url"
                                                :src="r.image_url"
                                                alt=""
                                                class="size-9 rounded-xl object-cover ring-1 ring-zinc-200 shadow-sm transition group-hover:ring-brand-gold/40"
                                            >
                                            <span
                                                v-else
                                                class="flex size-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-dark to-brand-maroon text-xs font-bold tracking-wide text-brand-gold-light shadow-sm ring-1 ring-zinc-900/10 transition group-hover:shadow-md"
                                            >
                                                @{{ initialsFor(r.name) }}
                                            </span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-white"
                                                :class="r.is_active ? 'bg-emerald-400' : 'bg-zinc-300'"
                                            ></span>
                                        </div>
                                        <div class="min-w-0">
                                            <span class="block truncate text-xs font-semibold text-zinc-800 transition group-hover:text-brand-dark sm:text-sm">
                                                @{{ r.name }}
                                            </span>
                                            <p class="truncate text-xs text-zinc-400 lg:hidden">
                                                @{{ r.code || routeCode(r.id) }}
                                                <span v-if="r.branch?.name"> · @{{ r.branch.name }}</span>
                                            </p>
                                            <p v-if="r.description" class="mt-0.5 line-clamp-1 max-w-[16rem] text-xs text-zinc-400 xl:hidden">
                                                @{{ r.description }}
                                            </p>
                                        </div>
                                    </a>
                                </td>
                                <td class="hidden px-3 py-2.5 md:table-cell">
                                    <span
                                        v-if="r.branch?.name"
                                        class="inline-flex max-w-[10rem] items-center gap-1 truncate rounded-full bg-zinc-50 px-2 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-zinc-200"
                                    >
                                        <x-icon name="building-office" class="size-3 shrink-0 text-zinc-400" />
                                        <span class="truncate">@{{ r.branch.name }}</span>
                                    </span>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td class="hidden px-3 py-2.5 sm:table-cell">
                                    <a
                                        :href="`${baseUrl}/${r.id}`"
                                        class="inline-flex items-center gap-1.5 rounded-lg px-1.5 py-1 transition hover:bg-sky-50"
                                        :class="(r.customers_count || 0) > 0 ? 'text-sky-700' : 'text-zinc-400'"
                                    >
                                        <span
                                            class="flex size-6 items-center justify-center rounded-md text-xs font-bold tabular-nums"
                                            :class="(r.customers_count || 0) > 0 ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-100' : 'bg-zinc-50 text-zinc-400 ring-1 ring-zinc-100'"
                                        >
                                            @{{ r.customers_count || 0 }}
                                        </span>
                                        <span class="hidden text-xs font-medium lg:inline">
                                            @{{ (r.customers_count || 0) === 1 ? 'customer' : 'customers' }}
                                        </span>
                                    </a>
                                </td>
                                <td class="hidden max-w-[14rem] truncate px-3 py-2.5 text-xs text-zinc-500 xl:table-cell">
                                    @{{ r.description || '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            v-on:click="toggleActive(r)"
                                            :class="r.is_active ? 'bg-emerald-500' : 'bg-zinc-200'"
                                            class="relative inline-flex h-5 w-9 items-center rounded-full transition"
                                            :aria-label="r.is_active ? 'Deactivate route' : 'Activate route'"
                                        >
                                            <span
                                                :class="r.is_active ? 'translate-x-[18px]' : 'translate-x-0.5'"
                                                class="inline-block size-4 transform rounded-full bg-white shadow transition"
                                            ></span>
                                        </button>
                                        <span
                                            class="hidden text-xs font-semibold tracking-wide uppercase sm:inline"
                                            :class="r.is_active ? 'text-emerald-600' : 'text-zinc-400'"
                                        >
                                            @{{ r.is_active ? 'Active' : 'Off' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <a
                                            :href="`${baseUrl}/${r.id}`"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-sky-50 hover:text-sky-700"
                                            aria-label="View route directions"
                                            title="View directions"
                                        >
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                        </a>
                                        <button
                                            type="button"
                                            v-on:click="openEditModal(r)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="Edit"
                                        >
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            v-on:click="confirmDeleteRoute(r)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-50 hover:text-red-600"
                                            aria-label="Delete"
                                        >
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="isRowExpanded(r.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="6" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2.5">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Code</dt>
                                            <dd class="mt-0.5">
                                                <span class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                                    @{{ r.code || routeCode(r.id) }}
                                                </span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ r.branch?.name || '—' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Customers</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ r.customers_count || 0 }}</dd>
                                        </div>
                                        <div class="col-span-2">
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Description</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ r.description || '—' }}</dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div v-if="!loading && !loadError && routes.length > 0 && lastPage > 1" class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-500">Page @{{ page }} of @{{ lastPage }}</p>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        v-on:click="goToPage(page - 1)"
                        :disabled="page <= 1"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                        aria-label="Previous page"
                    >
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>

                    <button
                        v-for="p in visiblePages"
                        :key="p"
                        type="button"
                        v-on:click="goToPage(p)"
                        :class="p === page ? 'bg-brand-dark text-white' : 'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition"
                    >
                        @{{ p }}
                    </button>

                    <button
                        type="button"
                        v-on:click="goToPage(page + 1)"
                        :disabled="page >= lastPage"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                        aria-label="Next page"
                    >
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Add/Edit modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeModal"></div>

            <div class="relative w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div class="relative overflow-hidden border-b border-zinc-100 bg-brand-dark px-6 py-5 text-white">
                        <div class="pointer-events-none absolute inset-0 opacity-30"
                             style="background: radial-gradient(ellipse 70% 90% at 0% 100%, rgba(201,162,39,0.35) 0%, transparent 55%);"></div>
                        <div class="relative flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold tracking-wider text-brand-gold-light/80 uppercase">
                                    @{{ modalMode === 'create' ? 'New territory' : 'Update route' }}
                                </p>
                                <h3 class="mt-0.5 text-base font-semibold">
                                    @{{ modalMode === 'create' ? 'Add Route' : 'Edit Route' }}
                                </h3>
                            </div>
                            <button type="button" v-on:click="closeModal" class="flex size-8 items-center justify-center rounded-lg text-white/60 transition hover:bg-white/10 hover:text-white">
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="max-h-[65vh] space-y-4 overflow-y-auto px-6 py-5">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch <span class="text-red-500">*</span></label>
                            <select
                                v-model="form.branch_id"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            >
                                <option :value="null" disabled>Select branch</option>
                                <option v-for="b in branches" :key="b.id" :value="b.id">@{{ b.name }}</option>
                            </select>
                            <p v-if="formErrors.branch_id" class="mt-1 text-xs text-red-600">@{{ formErrors.branch_id[0] }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Route name <span class="text-red-500">*</span></label>
                            <input
                                type="text"
                                v-model="form.name"
                                placeholder="e.g. North Zone Route"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            >
                            <p v-if="formErrors.name" class="mt-1 text-xs text-red-600">@{{ formErrors.name[0] }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Description (optional)</label>
                            <textarea
                                v-model="form.description"
                                rows="3"
                                placeholder="Optional notes for this territory or visit sequence"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            ></textarea>
                            <p v-if="formErrors.description" class="mt-1 text-xs text-red-600">@{{ formErrors.description[0] }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Reference image (optional)</label>
                            <div
                                class="group relative flex flex-col items-center justify-center rounded-xl border-2 border-dashed transition"
                                :class="imageDragOver ? 'border-brand-gold bg-brand-gold/5' : 'border-zinc-200 bg-zinc-50 hover:border-zinc-300'"
                                v-on:dragover.prevent="imageDragOver = true"
                                v-on:dragleave.prevent="imageDragOver = false"
                                v-on:drop.prevent="onImageDrop"
                            >
                                <div v-if="imagePreview" class="flex w-full flex-col items-center gap-3 p-4">
                                    <div class="relative">
                                        <img :src="imagePreview" class="size-32 rounded-xl object-cover ring-1 ring-zinc-200" alt="">
                                        <div v-if="imageProcessing" class="absolute inset-0 flex items-center justify-center rounded-xl bg-white/70">
                                            <svg class="size-5 animate-spin text-brand-gold" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" v-on:click="$refs.routeImageInput.click()" class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-100">Replace</button>
                                        <button type="button" v-on:click="removeImage" class="rounded-lg border border-red-100 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-100">Remove</button>
                                    </div>
                                </div>
                                <label v-else for="route-image-input" class="flex w-full cursor-pointer flex-col items-center gap-2 px-6 py-8 text-center">
                                    <span class="flex size-11 items-center justify-center rounded-full bg-white text-zinc-400 ring-1 ring-zinc-200 transition group-hover:text-brand-gold">
                                        <svg v-if="!imageProcessing" class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" />
                                        </svg>
                                        <svg v-else class="size-5 animate-spin text-brand-gold" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                    </span>
                                    <span class="text-xs font-medium text-zinc-600">
                                        <span class="font-semibold text-brand-gold">Click to upload</span> or drag and drop
                                    </span>
                                    <span class="text-xs text-zinc-400">PNG, JPG or WEBP up to 5MB — auto-resized to 1000×1000</span>
                                </label>
                                <input
                                    id="route-image-input"
                                    ref="routeImageInput"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="hidden"
                                    v-on:change="onImageSelect"
                                >
                            </div>
                            <p v-if="formErrors.image" class="mt-1 text-xs text-red-600">@{{ formErrors.image[0] }}</p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Status</label>
                            <select
                                v-model="form.is_active"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            >
                                <option :value="true">Active</option>
                                <option :value="false">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-zinc-100 px-6 py-4">
                        <button type="button" v-on:click="closeModal" class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                        <button
                            type="submit"
                            :disabled="saving"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60"
                        >
                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Create Route' : 'Save Changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Delete confirmation modal --}}
        <div v-if="showDeleteModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="showDeleteModal = false"></div>

            <div class="relative w-full max-w-sm rounded-2xl bg-white p-6 shadow-xl">
                <span class="flex size-12 items-center justify-center rounded-full bg-red-50 text-red-500">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                    </svg>
                </span>
                <h3 class="mt-4 text-base font-semibold text-zinc-900">Delete route?</h3>
                <p class="mt-1.5 text-sm text-zinc-500">
                    Are you sure you want to delete “@{{ deleteTarget?.name }}”? Customers will be unassigned from this route. This can’t be undone.
                </p>
                <div class="mt-5 flex items-center justify-end gap-3">
                    <button type="button" v-on:click="showDeleteModal = false" class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                    <button
                        type="button"
                        v-on:click="deleteConfirmed"
                        :disabled="deleting"
                        class="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-60"
                    >
                        @{{ deleting ? 'Deleting…' : 'Delete' }}
                    </button>
                </div>
            </div>
        </div>

        {{-- Toast --}}
        <div
            v-if="toast.show"
            class="animate-fade-up fixed right-6 bottom-6 z-50 flex items-center gap-3 rounded-xl border px-4 py-3 shadow-lg"
            :class="toast.type === 'error' ? 'border-red-100 bg-red-50 text-red-700' : 'border-emerald-100 bg-emerald-50 text-emerald-700'"
        >
            <svg v-if="toast.type !== 'error'" class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.286Z" />
            </svg>
            <svg v-else class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
            <span class="text-sm font-medium">@{{ toast.message }}</span>
        </div>
    </div>
@endsection
