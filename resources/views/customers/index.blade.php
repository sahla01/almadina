@extends('layouts.admin')

@section('title', 'Customers')
@section('subtitle', 'Manage customers and their details')

@push('head')
    @vite('resources/js/customers.js')
@endpush

@section('content')
    <div id="customers-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('customers.data') }}"
        data-store-url="{{ route('customers.store') }}" data-base-url="{{ url('/customers') }}"
        data-countries='@json($countries)' data-branches='@json($branches)'
        data-areas='@json($areas)' data-salesmen='@json($salesmen)'
        data-customer-groups='@json($customerGroups)' data-routes='@json($routes)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-3">
            <x-ui.compact-stat icon="users" label="Total" tone="brand">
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
                    <h2 class="text-sm font-semibold text-zinc-900">All Customers</h2>
                    <p class="text-xs text-zinc-400">Showing @{{ from }}–@{{ to }} of
                        @{{ total }}</p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:-translate-y-px hover:bg-brand-darker hover:shadow-md">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add Customer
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
                            placeholder="Search by name, code, phone…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <select v-model="statusFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
                    </select>
                    <select v-model="customerTypeFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All customer types</option>
                        <option value="shop">Shop</option>
                        <option value="individual">Individual</option>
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
                            <option v-for="c in countries" :key="c.id" :value="c.id">
                                @{{ c.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select v-model="branchFilter" v-on:change="onBranchFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="b in filterBranches" :key="b.id" :value="b.id">
                                @{{ b.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label
                            class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</label>
                        <select v-model="salesmanFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All salesmen</option>
                            <option v-for="s in salesmen" :key="s.id" :value="s.id">
                                @{{ s.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Customer
                            Group</label>
                        <select v-model="groupFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All groups</option>
                            <option v-for="g in customerGroups" :key="g.id" :value="g.id">
                                @{{ g.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Area</label>
                        <select v-model="areaFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All Areas</option>
                            <option v-for="area in areas" :key="area.id" :value="area.id">
                                @{{ area.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">City</label>
                        <input type="text" v-model="cityFilter" v-on:input="onSearchInput"
                            placeholder="Filter by city…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <div class="sm:col-span-1 lg:col-span-2">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Sort
                            by</label>
                        <div class="flex gap-1.5">
                            <select v-model="sortKey" v-on:change="onFilterChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="id">Date added</option>
                                <option value="code">Code</option>
                                <option value="name">Name</option>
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

                    <div class="flex items-end">
                        <button type="button" v-on:click="clearAdvancedFilters" :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            {{-- Loading --}}
            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            {{-- Error --}}
            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">@{{ loadError }}</p>
                <button type="button" v-on:click="fetchCustomers"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try
                    again</button>
            </div>

            {{-- Empty --}}
            <div v-else-if="customers.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="users" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No customers found</p>
                <p class="max-w-xs text-xs text-zinc-500">Try adjusting your search or filters, or add a new customer.</p>
                <button v-if="activeFilterCount > 0 || search || statusFilter !== 'all'" type="button"
                    v-on:click="clearAllFilters"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Clear all
                    filters</button>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 xl:hidden"></th>
                            <th class="hidden cursor-pointer select-none px-3 py-2.5 xl:table-cell"
                                v-on:click="sortBy('code')">Code</th>
                            <th class="px-3 py-2.5">Shop Name</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Contact</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Branch</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Group</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Area</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Customer Type</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Salesman</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="customer in customers" :key="customer.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 xl:hidden">
                                    <button type="button" v-on:click="toggleRow(customer.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(customer.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(customer.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <span
                                        class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ customer.code }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <img v-if="customer.image_url" :src="customer.image_url"
                                            :alt="`${customer.name} photo`"
                                            class="size-8 shrink-0 rounded-lg object-cover">
                                        <span v-else
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon text-xs font-bold text-brand-gold-light">
                                            @{{ initialsFor(customer.shop_name) }}
                                        </span>
                                        <div class="min-w-0">
                                            <a :href="`/customers/${customer.id}`"
                                                class="block truncate text-xs font-semibold text-zinc-800 transition-colors hover:text-brand-gold sm:text-sm">@{{ customer.shop_name }}</a>
                                            <p class="truncate text-xs text-zinc-400">@{{ customer.name || '—' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">
                                    <p class="font-medium text-zinc-700">@{{ customer.phone || '—' }}</p>
                                    <p v-if="customer.email" class="text-xs text-zinc-400">@{{ customer.email }}</p>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">
                                    <p class="font-medium text-zinc-700">@{{ customer.branch ? customer.branch.name : '—' }}</p>
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <span v-if="customer.customer_group"
                                        class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600">
                                        @{{ customer.customer_group.name }}
                                    </span>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td class="hidden px-3 py-2.5 xl:table-cell">
                                    <span v-if="customer.area"
                                        class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600">
                                        @{{ customer.area.name }}
                                    </span>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>
                                <td>
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                                        :class="customer.customer_type === 'individual' ?
                                            'bg-blue-50 text-blue-700' :
                                            'bg-green-50 text-green-700'">
                                        @{{ customer.customer_type === 'individual' ? 'Individual' : 'Shop' }}
                                    </span>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">@{{ customer.salesman?.user?.name || '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="customer.status === 'active' ?
                                            'bg-emerald-50 text-emerald-700' :
                                            'bg-zinc-100 text-zinc-500'">
                                        <span class="size-1.5 rounded-full"
                                            :class="customer.status === 'active' ? 'bg-emerald-500' : 'bg-zinc-400'"></span>
                                        @{{ customer.status === 'active' ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" v-on:click="openEditModal(customer)"
                                            class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                            aria-label="Edit">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                            </svg>
                                        </button>
                                        <button type="button" v-on:click="handleDelete(customer)"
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
                            <tr v-if="isRowExpanded(customer.id)" class="bg-zinc-50/80 xl:hidden">
                                <td colspan="4" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Code
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ customer.code }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Contact</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                @{{ customer.phone || '—' }}<span v-if="customer.email"> ·
                                                    @{{ customer.email }}</span></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Location</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                @{{ customer.city || '—' }}<span v-if="customer.country"> ·
                                                    @{{ customer.country.name }}</span></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Group
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ customer.customer_group ? customer.customer_group.name : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Route
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ customer.route ? customer.route.name : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Salesman</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ customer.salesman?.user?.name || '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                VAT Number</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ customer.vat_number || '—' }}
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
                visible-when="!loading && !loadError && customers.length > 0" />
        </div>

        {{-- Add/Edit modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeModal"></div>

            <div class="relative w-full max-w-2xl rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-zinc-900">
                            @{{ modalMode === 'create' ? 'Add Customer' : 'Edit Customer' }}
                        </h3>
                        <button type="button" v-on:click="closeModal"
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="max-h-[70vh] space-y-4 overflow-y-auto px-6 py-5">

                        {{-- Code badge (edit only) --}}
                        <div v-if="modalMode === 'edit'"
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5">
                            <span class="text-xs font-semibold tracking-wide text-zinc-500 uppercase">Code</span>
                            <span
                                class="flex items-center rounded-lg bg-brand-dark px-2 py-1 text-xs font-bold tracking-wide text-brand-gold-light">@{{ form.code }}</span>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Customer Photo
                            </label>

                            <div class="flex items-center gap-4">
                                <div
                                    class="relative flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-zinc-200 bg-zinc-100">

                                    {{-- Newly selected image --}}
                                    <img v-if="imagePreviewUrl" :src="imagePreviewUrl" alt="Customer photo"
                                        class="size-full object-cover">

                                    {{-- Existing image (edit mode) --}}
                                    <img v-else-if="form.image_url" :src="form.image_url" alt="Customer photo"
                                        class="size-full object-cover">

                                    {{-- Initials fallback --}}
                                    <span v-else class="text-lg font-semibold text-zinc-400">
                                        @{{ initialsFor(form.shop_name) }}
                                    </span>

                                    <button type="button" v-on:click="$refs.customerImageInput.click()"
                                        class="absolute right-0 bottom-0 flex size-7 items-center justify-center rounded-full bg-brand-dark text-brand-gold-light ring-2 ring-white transition hover:bg-brand-darker"
                                        aria-label="Upload photo">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574v10.303a2.25 2.25 0 002.25 2.25h15a2.25 2.25 0 002.25-2.25V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" />
                                        </svg>
                                    </button>

                                    <button v-if="selectedImage" type="button" v-on:click="removeCustomerImage"
                                        class="absolute -top-1 -right-1 flex size-5 items-center justify-center rounded-full bg-red-500 text-white ring-2 ring-white hover:bg-red-600"
                                        aria-label="Remove photo">
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2.5"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M6 18 18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>

                                <div>
                                    <p class="text-sm font-medium text-zinc-700">Customer Photo</p>
                                    <p class="mt-0.5 text-xs text-zinc-400">PNG, JPG or WEBP up to 8MB</p>
                                    <p v-if="selectedImage" class="mt-1 max-w-[220px] truncate text-xs text-zinc-500">
                                        @{{ selectedImage.name }}
                                    </p>
                                </div>
                            </div>

                            <input id="customer-image-input" ref="customerImageInput" type="file"
                                accept="image/jpeg,image/png,image/gif,image/webp" class="hidden"
                                v-on:change="handleImageChange">

                            <p v-if="formErrors.image" class="mt-1 text-xs text-red-600">
                                @{{ formErrors.image[0] }}
                            </p>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Customer
                                Type <span class="text-red-500">*</span></label>
                            <select v-model="form.customer_type" name="customer_type" required
                                v-on:change="delete formErrors.customer_type"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="shop">Shop</option>
                                <option value="individual">Individual</option>
                            </select>
                            <p v-if="formErrors.customer_type" class="mt-1 text-xs text-red-600">@{{ formErrors.customer_type[0] }}
                            </p>
                        </div>

                        {{-- Name & Shop --}}
                        <div class="grid grid-cols-2 gap-4">

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Shop
                                    Name<span class="text-red-500"> *</span></label>
                                <input type="text" v-model="form.shop_name" placeholder="e.g. Al Fahad General Store"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.shop_name" class="mt-1 text-xs text-red-600">@{{ formErrors.shop_name[0] }}
                                </p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Customer
                                    Name <span class="text-red-500"></span></label>
                                <input type="text" v-model="form.name" placeholder="e.g. Al Fahad Trading"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.name" class="mt-1 text-xs text-red-600">@{{ formErrors.name[0] }}</p>
                            </div>
                        </div>



                        {{-- Contact person & Phone --}}
                        <div class="grid grid-cols-2 gap-4">
                            {{-- <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Contact
                                    Person</label>
                                <input type="text" v-model="form.contact_person" placeholder="e.g. Ahmed Hassan"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.contact_person" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.contact_person[0] }}</p>
                            </div> --}}
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Phone
                                    <span class="text-danger">*</span>
                                </label>
                                <input type="text" v-model="form.phone" placeholder="e.g. +971 50 123 4567"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.phone" class="mt-1 text-xs text-red-600">@{{ formErrors.phone[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Email</label>
                                <input type="email" v-model="form.email" placeholder="e.g. info@alfahad.com"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.email" class="mt-1 text-xs text-red-600">@{{ formErrors.email[0] }}</p>
                            </div>
                        </div>

                        {{-- VAT Number --}}
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                    VAT Number
                                </label>

                                <input type="text" v-model="form.vat_number" minlength="8" maxlength="15"
                                    pattern="[A-Za-z0-9 ]+"
                                    title="VAT Number must be 8 to 15 characters and contain only letters, numbers, and spaces."
                                    placeholder="Enter VAT number"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 placeholder:text-zinc-400 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <p v-if="formErrors.vat_number" class="mt-1 text-xs text-red-500">
                                    @{{ formErrors.vat_number[0] }}
                                </p>
                            </div>
                        </div>

                        {{-- Divider --}}
                        <div class="flex items-center gap-3 pt-1">
                            <span class="h-px flex-1 bg-zinc-100"></span>
                            <span class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Location</span>
                            <span class="h-px flex-1 bg-zinc-100"></span>
                        </div>

                        {{-- Address --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Address
                                <span class="text-danger">*</span>
                            </label>
                            <textarea v-model="form.address" rows="2" placeholder="Street address"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                            <p v-if="formErrors.address" class="mt-1 text-xs text-red-600">@{{ formErrors.address[0] }}</p>
                        </div>

                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">City</label>
                                <input type="text" v-model="form.city" placeholder="City"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.city" class="mt-1 text-xs text-red-600">@{{ formErrors.city[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">State</label>
                                <input type="text" v-model="form.state" placeholder="State"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.state" class="mt-1 text-xs text-red-600">@{{ formErrors.state[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Postal
                                    Code</label>
                                <input type="number" v-model="form.postal_code" placeholder="00000"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.postal_code" class="mt-1 text-xs text-red-600">@{{ formErrors.postal_code[0] }}
                                </p>
                            </div>
                        </div>
                        <div v-if="form.customer_type !== 'individual'" class="grid grid-cols-2 gap-4">
                            {{-- Latitude --}}
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                    Latitude <span class="text-red-500">*</span>
                                </label>

                                <input type="number" step="any" v-model="form.latitude"
                                    :required="form.customer_type === 'shop'" placeholder="e.g. 11.24790870"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <p v-if="formErrors.latitude" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.latitude[0] }}
                                </p>
                            </div>

                            {{-- Longitude --}}
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                    Longitude <span class="text-red-500">*</span>
                                </label>

                                <input type="number" step="any" v-model="form.longitude"
                                    :required="form.customer_type === 'shop'" placeholder="e.g. 76.00426130"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <p v-if="formErrors.longitude" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.longitude[0] }}
                                </p>
                            </div>
                        </div>

                        {{-- Divider --}}
                        <div class="flex items-center gap-3 pt-1">
                            <span class="h-px flex-1 bg-zinc-100"></span>
                            <span class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">Assignment</span>
                            <span class="h-px flex-1 bg-zinc-100"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Country
                                    <span class="text-red-500">*</span></label>
                                <select v-model="form.country_id" v-on:change="onFormCountryChange"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select country</option>
                                    <option v-for="c in countries" :key="c.id" :value="c.id">
                                        @{{ c.name }}</option>
                                </select>
                                <p v-if="formErrors.country_id" class="mt-1 text-xs text-red-600">@{{ formErrors.country_id[0] }}
                                </p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branch
                                    <span class="text-red-500">*</span></label>
                                <select v-model="form.branch_id" v-on:change="onFormBranchChange"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null">— None —</option>
                                    <option v-for="b in formBranches" :key="b.id" :value="b.id">
                                        @{{ b.name }}</option>
                                </select>
                                <p v-if="formErrors.branch_id" class="mt-1 text-xs text-red-600">@{{ formErrors.branch_id[0] }}
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Salesman
                                    <span class="text-red-500">*</span></label>
                                <select v-model="form.salesman_id" v-on:change="onFormSalesmanChange"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null">— None —</option>
                                    <option v-for="s in filteredSalesmen" :key="s.id" :value="s.id">
                                        @{{ s.name }}</option>
                                </select>
                                <p v-if="formErrors.salesman_id" class="mt-1 text-xs text-red-600">@{{ formErrors.salesman_id[0] }}
                                </p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Customer
                                    Group <span class="text-red-500">*</span></label>
                                <select v-model="form.customer_group_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null" disabled>Select group</option>
                                    <option v-for="g in customerGroups" :key="g.id" :value="g.id">
                                        @{{ g.name }}</option>
                                </select>
                                <p v-if="formErrors.customer_group_id" class="mt-1 text-xs text-red-600">
                                    @{{ formErrors.customer_group_id[0] }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Route</label>
                                <select v-model="form.route_id" required
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                    <option :value="null">— None —</option>
                                    <option v-for="r in formRoutes" :key="r.id" :value="r.id">
                                        @{{ r.name }}</option>
                                </select>
                                <p v-if="!form.branch_id" class="mt-1 text-xs text-zinc-400">Showing all routes. Select a
                                    branch to narrow the list.</p>
                                <p v-if="formErrors.route_id" class="mt-1 text-xs text-red-600">@{{ formErrors.route_id[0] }}
                                </p>
                            </div>
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Area
                                    <span v-if="form.branch_id" class="text-red-500">*</span></label>
                                <select v-model="form.area_id" :disabled="!form.branch_id"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60">
                                    <option :value="null">— Select area —</option>
                                    <option v-for="area in formAreas" :key="area.id" :value="area.id">
                                        @{{ area.name }}</option>
                                </select>
                                <p v-if="formErrors.area_id" class="mt-1 text-xs text-red-600">@{{ formErrors.area_id[0] }}</p>
                            </div>
                        </div>



                        {{-- Status --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Status
                                <span class="text-red-500">*</span></label>
                            <select v-model="form.status"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <p v-if="formErrors.status" class="mt-1 text-xs text-red-600">@{{ formErrors.status[0] }}</p>
                        </div>

                        {{-- Notes --}}
                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Notes</label>
                            <textarea v-model="form.notes" rows="3" placeholder="Optional notes about this customer"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"></textarea>
                            <p v-if="formErrors.notes" class="mt-1 text-xs text-red-600">@{{ formErrors.notes[0] }}</p>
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
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Add Customer' : 'Save Changes') }}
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
