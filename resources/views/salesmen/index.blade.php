@extends('layouts.admin')

@section('title', 'Salesmen')
@section('subtitle', 'Manage salesmen and their targets')

@push('head')
    @vite('resources/js/salesmen.js')
@endpush

@section('content')
    <div id="salesmen-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('salesmen.data') }}"
        data-store-url="{{ route('salesmen.store') }}" data-base-url="{{ url('/salesmen') }}"
        data-countries='@json($countries)' data-branches='@json($branches)'
        data-areas='@json($areas)' data-routes='@json($routes)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-3">
            <x-ui.compact-stat icon="identification" label="Total" tone="brand">
                @{{ stats.total }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Active" tone="emerald" :delay="40">
                @{{ stats.active }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="exclamation-circle" label="Inactive" tone="rose" :delay="80">
                @{{ stats.inactive }}
            </x-ui.compact-stat>
        </div>

        {{-- Unified workspace: header + toolbar + table --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            {{-- Header strip --}}
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">All Salesmen</h2>
                    <p class="text-xs text-zinc-400">Showing @{{ from }}–@{{ to }} of
                        @{{ total }}</p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:-translate-y-px hover:bg-brand-darker hover:shadow-md">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Salesman
                </button>
            </div>

            {{-- Toolbar --}}
            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search by code or name…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <select v-model="statusFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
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

                {{-- Advanced filter panel --}}
                <div v-show="showAdvancedFilters"
                    class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Country</label>
                        <select v-model="countryFilter" v-on:change="onCountryFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All countries</option>
                            <option v-for="country in countries" :key="country.id" :value="country.id">
                                @{{ country.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select v-model="branchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in filterBranches" :key="branch.id" :value="branch.id">
                                @{{ branch.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Area</label>
                        <select v-model="areaFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All areas</option>
                            <option v-for="area in filterAreas" :key="area.id" :value="area.id">
                                @{{ area.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Hired
                            from</label>
                        <input type="date" v-model="hireDateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Hired
                            to</label>
                        <input type="date" v-model="hireDateTo" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                            by</label>
                        <div class="flex gap-1.5">
                            <select v-model="sortKey" v-on:change="onFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="id">Date added</option>
                                <option value="name">Name</option>
                                <option value="employee_code">Employee code</option>
                                <option value="hire_date">Hire date</option>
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

                    <div class="flex items-end sm:col-span-2 lg:col-span-1">
                        <button type="button" v-on:click="clearAdvancedFilters" :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            {{-- Loading --}}
            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 5" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            {{-- Empty --}}
            <div v-else-if="salesmen.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="identification" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No salesmen found</p>
                <p class="max-w-xs text-xs text-zinc-500">Try adjusting your search or filters, or add a new salesman.</p>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="hidden cursor-pointer px-3 py-2.5 select-none lg:table-cell"
                                v-on:click="sortBy('id')">Code</th>
                            <th class="px-3 py-2.5">Name</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Phone</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Country</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Area</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="salesman in salesmen" :key="salesman.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(salesman.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(salesman.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(salesman.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="hidden px-3 py-2.5 lg:table-cell">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ salesman.employee_code }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <img v-if="salesman.user && salesman.user.avatar_url"
                                            :src="salesman.user.avatar_url"
                                            class="size-8 shrink-0 rounded-lg object-cover ring-1 ring-zinc-200"
                                            alt="">
                                        <span v-else
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon text-xs font-bold text-brand-gold-light">
                                            @{{ initialsFor(salesman.user ? salesman.user.name : '') }}
                                        </span>
                                        <div class="min-w-0">
                                            <a :href="`/salesmen/${salesman.id}`"
                                                class="block truncate text-xs font-semibold text-zinc-800 transition-colors hover:text-brand-gold sm:text-sm">@{{ salesman.user ? salesman.user.name : '—' }}</a>
                                            <p v-if="salesman.user && salesman.user.email"
                                                class="truncate text-xs text-zinc-400">
                                                @{{ salesman.user.email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ salesman.user && salesman.user.phone ? salesman.user.phone : '—' }}
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ salesman.country ? salesman.country.name : '—' }}
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ salesman.branch ? salesman.branch.name : '—' }}
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">
                                    <span>
                                        @{{ salesman.areas && salesman.areas.length ? salesman.areas.slice(0, 2).map(area => area.name).join(', ') : '—' }}
                                    </span>

                                    <span v-if="salesman.areas && salesman.areas.length > 2"
                                        class="ml-1 cursor-pointer text-blue-600"
                                        :title="salesman.areas.map(area => area.name).join(', ')">
                                        ...
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <button type="button" v-on:click="toggleActive(salesman)"
                                        :class="salesman.is_active ? 'bg-emerald-500' : 'bg-zinc-200'"
                                        class="relative inline-flex h-5 w-9 items-center rounded-full transition">
                                        <span :class="salesman.is_active ? 'translate-x-[18px]' : 'translate-x-0.5'"
                                            class="inline-block size-4 transform rounded-full bg-white shadow transition"></span>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" v-on:click="openEditModal(salesman)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="Edit">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                            </svg>
                                        </button>
                                        <button type="button" v-on:click="confirmDelete(salesman)"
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
                            <tr v-if="isRowExpanded(salesman.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="4" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Code
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ salesman.employee_code }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Phone
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ salesman.user && salesman.user.phone ? salesman.user.phone : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Country</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ salesman.country ? salesman.country.name : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ salesman.branch ? salesman.branch.name : '—' }}
                                            </dd>
                                        </div>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <x-pagination-controls page-expr="page" last-page-expr="lastPage" go-to-page="goToPage"
                visible-when="!loading && !loadError && salesmen.length > 0" />
        </div>

        {{-- Add/Edit modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeModal"></div>

            <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-zinc-900">
                            @{{ modalMode === 'create' ? 'Add Salesman' : 'Edit Salesman' }}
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
                        <div v-if="formErrors.employee_code"
                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                            @{{ formErrors.employee_code[0] }}
                        </div>
                        {{-- Profile picture --}}
                        <div class="flex flex-col items-center gap-2 pb-2">
                            <div class="group relative">
                                <div class="relative flex size-24 items-center justify-center overflow-hidden rounded-full bg-zinc-100 shadow-sm ring-4 ring-zinc-50 transition"
                                    :class="avatarDragOver ? 'ring-brand-gold/30' : ''"
                                    v-on:dragover.prevent="avatarDragOver = true"
                                    v-on:dragleave.prevent="avatarDragOver = false" v-on:drop.prevent="onAvatarDrop">
                                    <img v-if="avatarPreview" :src="avatarPreview" class="size-full object-cover">
                                    <span v-else class="text-xl font-semibold text-zinc-400">@{{ avatarInitials }}</span>
                                    <div v-if="avatarProcessing"
                                        class="absolute inset-0 flex items-center justify-center bg-white/70">
                                        <svg class="size-5 animate-spin text-brand-gold" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10"
                                                stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                        </svg>
                                    </div>
                                </div>
                                <button type="button" v-on:click="$refs.salesmanAvatarInput.click()"
                                    class="absolute -right-0.5 -bottom-0.5 flex size-8 items-center justify-center rounded-full bg-brand-dark text-brand-gold-light ring-2 ring-white transition hover:bg-brand-darker"
                                    aria-label="Upload photo">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574v10.303a2.25 2.25 0 002.25 2.25h15a2.25 2.25 0 002.25-2.25V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                                    </svg>
                                </button>
                                <button v-if="avatarPreview" type="button" v-on:click="removeAvatar"
                                    class="absolute -top-0.5 -right-0.5 flex size-6 items-center justify-center rounded-full bg-red-500 text-white ring-2 ring-white transition hover:bg-red-600"
                                    aria-label="Remove photo">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <input id="salesman-avatar-input" ref="salesmanAvatarInput" type="file"
                                    accept="image/png,image/jpeg,image/webp" class="hidden" v-on:change="onAvatarSelect">
                            </div>
                            <p class="text-xs text-zinc-400">PNG, JPG or WEBP up to 8MB</p>
                            <p v-if="formErrors.avatar" class="text-xs text-red-600">@{{ formErrors.avatar[0] }}</p>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Salesman
                                Name</label>
                            <input type="text" v-model="form.name" placeholder="Salesman Name"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <p v-if="formErrors.name" class="mt-1 text-xs text-red-600">@{{ formErrors.name[0] }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Email</label>
                                <input type="email" v-model="form.email" placeholder="Email"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.email" class="mt-1 text-xs text-red-600">@{{ formErrors.email[0] }}</p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Phone</label>
                                <input type="text" v-model="form.phone" minlength="9" maxlength="15" pattern="[0-9]{9,15}" inputmode="numeric"
                                    @input="form.phone = form.phone.replace(/[^0-9+]/g, '')" placeholder="Phone"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.phone" class="mt-1 text-xs text-red-600">@{{ formErrors.phone[0] }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Country</label>
                                <select v-model="form.country_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select country</option>
                                    <option v-for="country in countries" :key="country.id" :value="country.id">
                                        @{{ country.name }}</option>
                                </select>
                                <p v-if="formErrors.country_id" class="mt-1 text-xs text-red-600">@{{ formErrors.country_id[0] }}
                                </p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch</label>
                                <select v-model="form.branch_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select branch</option>
                                    <option v-for="branch in branchesForCountry" :key="branch.id"
                                        :value="branch.id">
                                        @{{ branch.name }}
                                    </option>
                                </select>
                                <p v-if="formErrors.branch_id" class="mt-1 text-xs text-red-600">@{{ formErrors.branch_id[0] }}
                                </p>
                            </div>
                        </div>

                        <!-- Areas (Multi-select) -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                    Areas <span class="text-zinc-400 font-normal lowercase">(optional)</span>
                                </label>
                                <div class="flex items-center gap-2 text-xs" v-if="areasForBranch.length > 0">
                                    <button type="button" v-on:click="selectAllAreas"
                                        class="font-medium text-brand-gold-dark hover:underline">Select all</button>
                                    <span class="text-zinc-300">•</span>
                                    <button type="button" v-on:click="clearAreas"
                                        class="font-medium text-zinc-400 hover:text-zinc-600">Clear</button>
                                </div>
                            </div>

                            <div v-if="!form.branch_id"
                                class="rounded-lg border border-dashed border-zinc-200 bg-zinc-50/60 p-3 text-center text-xs text-zinc-400">
                                Please select a branch first to view its available areas.
                            </div>
                            <div v-else-if="areasForBranch.length === 0"
                                class="rounded-lg border border-dashed border-zinc-200 bg-zinc-50/60 p-3 text-center text-xs text-zinc-400">
                                No active areas configured for this branch.
                            </div>
                            <div v-else
                                class="max-h-40 overflow-y-auto rounded-lg border border-zinc-200 bg-zinc-50/50 p-2.5 space-y-1.5">
                                <label v-for="area in areasForBranch" :key="area.id"
                                    class="flex items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-white transition cursor-pointer select-none">
                                    <input type="checkbox" :value="area.id"
                                        :checked="isAreaSelected(area.id)"
                                        v-on:change="toggleArea(area.id)"
                                        class="size-4 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30">
                                    <span class="text-xs font-medium text-zinc-700">@{{ area.name }}</span>
                                </label>
                            </div>
                            <p v-if="formErrors.area_ids" class="text-xs text-red-600">@{{ formErrors.area_ids[0] }}</p>
                        </div>

                        {{-- Portal login credentials --}}
                        <div class="flex items-center gap-3 pt-1">
                            <span class="h-px flex-1 bg-zinc-100"></span>
                            <span class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Portal
                                Login</span>
                            <span class="h-px flex-1 bg-zinc-100"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-4">

                            <!-- Password -->
    <div>
        <label class="block mb-2 text-sm font-semibold text-gray-500">
            Password<span class="text-red-500">*</span>
        </label>

        <div class="relative">
            <input
                :type="passwordVisibility.password ? 'text' : 'password'"
                v-model="form.password"
                placeholder="Enter password"
                :required="modalMode === 'create'"
                :minlength="modalMode === 'create' ? 8 : null"
                autocomplete="new-password"
                class="w-full rounded-lg border border-gray-200 bg-white px-3 py-3 pr-11 text-base text-gray-700 placeholder-gray-400 outline-none focus:border-gray-300 focus:ring-0"
            >

            <button
                type="button"
                @click="passwordVisibility.password = !passwordVisibility.password"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600"
                :aria-label="passwordVisibility.password ? 'Hide password' : 'Show password'"
            >
                <svg
                    v-if="!passwordVisibility.password"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="1.5"
                    stroke="currentColor"
                    class="w-5 h-5"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M2.036 12.322a1.012 1.012 0 010-.644C3.423 7.51 7.36 5 12 5c4.64 0 8.577 2.51 9.964 6.678.07.209.07.433 0 .644C20.577 16.49 16.64 19 12 19c-4.64 0-8.577-2.51-9.964-6.678z"
                    />
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                    />
                </svg>

                <svg
                    v-else
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="1.5"
                    stroke="currentColor"
                    class="w-5 h-5"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.885 7.339 20 12 20c.895 0 1.76-.116 2.572-.334M6.228 6.228A10.45 10.45 0 0112 4c4.661 0 8.774 3.115 10.066 8a10.477 10.477 0 01-2.046 3.777M6.228 6.228L3 3m3.228 3.228l12.544 12.544"
                    />
                </svg>
            </button>
        </div>
        <p class="mt-1 text-xs text-zinc-400">Use at least 8 characters.</p>
        <p v-if="formErrors.password" class="mt-1 text-xs text-red-600">@{{ formErrors.password[0] }}</p>
    </div>


    <!-- Confirm Password -->
    <div>
        <label class="block mb-2 text-sm font-semibold text-gray-500">
            Confirm password<span class="text-red-500">*</span>
        </label>

        <div class="relative">
            <input
                :type="passwordVisibility.password_confirmation ? 'text' : 'password'"
                v-model="form.password_confirmation"
                placeholder="Confirm password"
                :required="modalMode === 'create'"
                autocomplete="new-password"
                class="w-full rounded-lg border border-gray-200 bg-white px-3 py-3 pr-11 text-base text-gray-700 placeholder-gray-400 outline-none focus:border-gray-300 focus:ring-0"
            >

            <button
                type="button"
                @click="passwordVisibility.password_confirmation = !passwordVisibility.password_confirmation"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600"
                :aria-label="passwordVisibility.password_confirmation ? 'Hide confirm password' : 'Show confirm password'"
            >
                <svg
                    v-if="!passwordVisibility.password_confirmation"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="1.5"
                    stroke="currentColor"
                    class="w-5 h-5"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M2.036 12.322a1.012 1.012 0 010-.644C3.423 7.51 7.36 5 12 5c4.64 0 8.577 2.51 9.964 6.678.07.209.07.433 0 .644C20.577 16.49 16.64 19 12 19c-4.64 0-8.577-2.51-9.964-6.678z"
                    />
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                    />
                </svg>

                <svg
                    v-else
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="1.5"
                    stroke="currentColor"
                    class="w-5 h-5"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.885 7.339 20 12 20c.895 0 1.76-.116 2.572-.334M6.228 6.228A10.45 10.45 0 0112 4c4.661 0 8.774 3.115 10.066 8a10.477 10.477 0 01-2.046 3.777M6.228 6.228L3 3m3.228 3.228l12.544 12.544"
                    />
                </svg>
            </button>
        </div>
        <p v-if="formErrors.password_confirmation" class="mt-1 text-xs text-red-600">
            @{{ formErrors.password_confirmation[0] }}
        </p>
    </div>

</div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Hire
                                Date</label>
                            <input type="date" v-model="form.hire_date" :max="new Date().toISOString().slice(0, 10)"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <p v-if="formErrors.hire_date" class="mt-1 text-xs text-red-600">@{{ formErrors.hire_date[0] }}</p>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Customers
                                    Target</label>
                                <input type="number" v-model="form.target_customers"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.target_customers" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.target_customers[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Catalogs
                                    Target</label>
                                <input type="number" v-model="form.target_catalogs"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.target_catalogs" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.target_catalogs[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Visits
                                    Target</label>
                                <input type="number" v-model="form.target_visits"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.target_visits" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.target_visits[0] }}</p>
                            </div>
                        </div>

                        <label
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 mt-2">
                            <input type="checkbox" v-model="form.is_active"
                                class="size-4 rounded border-zinc-300 text-brand-gold focus:ring-brand-gold/30">
                            <span class="text-sm text-zinc-700">Salesman is active</span>
                        </label>

                        {{-- Weekly route assignment --}}
                        <div
                            class="overflow-hidden rounded-xl border border-zinc-200/90 bg-gradient-to-b from-zinc-50/80 to-white shadow-sm">
                            <div
                                class="flex flex-wrap items-start justify-between gap-2 border-b border-zinc-100 px-3.5 py-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-bold tracking-[0.14em] text-zinc-400 uppercase">Weekly route assignment</p>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span
                                            class="flex size-5 items-center justify-center rounded-md bg-sky-500/15 text-sky-600">
                                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                                            </svg>
                                        </span>
                                        <h4 class="text-sm font-semibold text-zinc-900">Pick a route for each day</h4>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" v-on:click="copyMondayToWeekdays"
                                        class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-semibold text-zinc-600 shadow-sm transition hover:border-sky-200 hover:bg-sky-50 hover:text-sky-700">
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75" />
                                        </svg>
                                        Copy Mon → Fri
                                    </button>
                                    <button type="button" v-on:click="clearWeeklyRoutes"
                                        class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-semibold text-zinc-500 shadow-sm transition hover:border-red-200 hover:bg-red-50 hover:text-red-600">
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M6 18 18 6M6 6l12 12" />
                                        </svg>
                                        Clear all
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-2 p-3">
                                <div v-for="day in weekDays" :key="day.key"
                                    class="flex items-center gap-2.5 rounded-xl border border-zinc-100 bg-white px-2.5 py-1.5 shadow-sm shadow-zinc-900/[0.02] transition hover:border-zinc-200">
                                    <div class="flex w-11 shrink-0 items-center gap-1.5">
                                        <span class="size-2 rounded-full ring-2 ring-white" :class="day.dot"></span>
                                        <span class="text-xs font-bold tabular-nums"
                                            :class="day.text">@{{ day.label }}</span>
                                    </div>
                                    <select v-model="form.weekly_routes[day.key]"
                                        class="min-w-0 flex-1 rounded-lg border border-zinc-200/90 bg-zinc-50/80 px-2.5 py-1.5 text-xs font-medium text-zinc-800 focus:border-sky-400 focus:bg-white focus:ring-2 focus:ring-sky-400/20 focus:outline-none">
                                        <option :value="null">No route assigned</option>
                                        <option v-for="route in routesForBranch" :key="route.id"
                                            :value="route.id">
                                            @{{ route.name }} (@{{ route.code }})
                                        </option>
                                    </select>
                                    <button type="button" v-on:click="form.weekly_routes[day.key] = null"
                                        class="flex size-7 shrink-0 items-center justify-center rounded-lg text-zinc-300 transition hover:bg-zinc-100 hover:text-zinc-500"
                                        title="Clear day">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M6 18 18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <p
                                class="flex items-start gap-1.5 border-t border-zinc-100 px-3.5 py-2.5 text-xs leading-relaxed text-zinc-400">
                                <svg class="mt-0.5 size-3.5 shrink-0" fill="none" viewBox="0 0 24 24"
                                    stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                                </svg>
                                <span>Assign the route this salesman should cover on each day. Leave a day blank if there’s
                                    no visit planned.</span>
                            </p>
                            <p v-if="formErrors.weekly_routes" class="px-3.5 pb-2.5 text-xs text-red-600">
                                @{{ formErrors.weekly_routes[0] }}</p>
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
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Add Salesman' : 'Save Changes') }}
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
