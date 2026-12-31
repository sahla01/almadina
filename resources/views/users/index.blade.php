@extends('layouts.admin')

@section('title', 'Users')
@section('subtitle', 'Manage system users and their roles')

@push('head')
    @vite('resources/js/users.js')
@endpush

@section('content')
    <div id="users-app" class="mx-auto max-w-[1600px] space-y-4" data-data-url="{{ route('users.data') }}"
        data-store-url="{{ route('users.store') }}" data-base-url="{{ url('/users') }}"
        data-countries='@json($countries)' data-branches='@json($branches)'
        data-roles='@json($roles)' v-cloak>
        {{-- Compact stat strip --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="users" label="Total" tone="brand">@{{ stats.total }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Active" tone="emerald"
                delay="40">@{{ stats.active }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="archive-box" label="Inactive" tone="rose"
                delay="80">@{{ stats.inactive }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="identification" label="Admins" tone="gold"
                delay="120">@{{ stats.admins }}</x-ui.compact-stat>
        </div>

        {{-- Unified workspace: header + toolbar + table --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            {{-- Header strip --}}
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">All Users</h2>
                    <p class="text-xs text-zinc-500">
                        Showing <span
                            class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} users
                    </p>
                </div>
                <button type="button" v-on:click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Add User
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
                            placeholder="Search by name, email or phone…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <select v-model="statusFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
                    </select>
                    <select v-model="roleFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All roles</option>
                        <option v-for="r in roles" :key="r" :value="r">@{{ r }}
                        </option>
                    </select>
                </div>
            </div>

            {{-- Loading skeleton --}}
            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 5" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            {{-- Empty state --}}
            <div v-else-if="users.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="users" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No users found</p>
                <p class="max-w-xs text-xs text-zinc-500">Try adjusting your search or filters, or add a new user.</p>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="w-9 px-2 py-2.5 sm:px-3 lg:hidden"></th>
                            <th class="cursor-pointer px-3 py-2.5 select-none" v-on:click="sortBy('name')">Name</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Email</th>
                            <th class="px-3 py-2.5">Role</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Country</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <template v-for="user in users" :key="user.id">
                            <tr class="transition hover:bg-brand-gold/[0.04]">
                                <td class="py-2.5 pl-2 sm:pl-3 lg:hidden">
                                    <button type="button" v-on:click="toggleRow(user.id)"
                                        class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        :aria-label="isRowExpanded(user.id) ? 'Collapse details' : 'Expand details'">
                                        <svg class="size-3.5 transition-transform duration-200"
                                            :class="isRowExpanded(user.id) ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                        </svg>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="text-xs font-semibold text-zinc-800 sm:text-sm">@{{ user.name }}</span>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ user.email }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex items-center rounded-md bg-zinc-50 px-2 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-inset ring-zinc-500/10">@{{ user.role }}</span>
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">@{{ user.country ? user.country.name : '—' }}
                                </td>
                                <td class="hidden px-3 py-2.5 text-xs text-zinc-600 lg:table-cell">
                                    <span
                                        v-if="user.branch_names && user.branch_names.length">@{{ user.branch_names.join(', ') }}</span>
                                    <span v-else-if="user.branch">@{{ user.branch.name }}</span>
                                    <span v-else>—</span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <template v-if="isSuperAdminUser(user)">
                                        <span
                                            class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                            :class="user.is_active ?
                                                'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/15' :
                                                'bg-zinc-100 text-zinc-500 ring-1 ring-inset ring-zinc-500/10'"
                                            title="Super Admin status cannot be changed here">
                                            @{{ user.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </template>
                                    <button v-else type="button" v-on:click="toggleActive(user)"
                                        :class="user.is_active ? 'bg-emerald-500' : 'bg-zinc-200'"
                                        class="relative inline-flex h-5 w-9 items-center rounded-full transition"
                                        :title="user.is_active ? 'Deactivate' : 'Activate'">
                                        <span :class="user.is_active ? 'translate-x-[18px]' : 'translate-x-0.5'"
                                            class="inline-block size-4 transform rounded-full bg-white shadow transition"></span>
                                    </button>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center justify-end gap-1">
                                        <template v-if="isSuperAdminUser(user)">
                                            <span class="text-[11px] font-medium text-zinc-400"
                                                title="Super Admin accounts cannot be edited or deleted">Protected</span>
                                        </template>
                                        <template v-else>
                                            <button type="button" v-on:click="openEditModal(user)"
                                                class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                                aria-label="Edit" title="Edit">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24"
                                                    stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                                </svg>
                                            </button>
                                            <button type="button" v-on:click="confirmDelete(user)"
                                                class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-50 hover:text-red-600"
                                                aria-label="Delete" title="Delete">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24"
                                                    stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                </svg>
                                            </button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="isRowExpanded(user.id)" class="bg-zinc-50/80 lg:hidden">
                                <td colspan="5" class="px-4 py-3 sm:px-5">
                                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Email
                                            </dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ user.email }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Country</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">@{{ user.country ? user.country.name : '—' }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Branches</dt>
                                            <dd class="mt-0.5 text-xs font-medium text-zinc-700">
                                                <span
                                                    v-if="user.branch_names && user.branch_names.length">@{{ user.branch_names.join(', ') }}</span>
                                                <span v-else-if="user.branch">@{{ user.branch.name }}</span>
                                                <span v-else>—</span>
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
            <div v-if="!loading && !loadError && users.length > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-500">Page @{{ page }} of @{{ lastPage }}</p>
                <div class="flex items-center gap-1.5">
                    <button type="button" v-on:click="goToPage(page - 1)" :disabled="page <= 1"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                    <button v-for="p in lastPage" :key="p" type="button" v-on:click="goToPage(p)"
                        :class="p === page ? 'bg-brand-dark text-white' : 'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition">
                        @{{ p }}
                    </button>
                    <button type="button" v-on:click="goToPage(page + 1)" :disabled="page >= lastPage"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Add/Edit modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeModal"></div>

            <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-xl">
                <form v-on:submit.prevent="submitForm">
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-zinc-900">
                            @{{ modalMode === 'create' ? 'Add User' : 'Edit User' }}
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
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">User
                                Name</label>
                            <input type="text" v-model="form.name" placeholder="e.g. John Doe"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <p v-if="formErrors.name" class="mt-1 text-xs text-red-600">@{{ formErrors.name[0] }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Email</label>
                                <input type="email" v-model="form.email" placeholder="e.g. john@example.com"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.email" class="mt-1 text-xs text-red-600">@{{ formErrors.email[0] }}</p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Phone</label>
                                <input type="text" @input="form.phone = form.phone.replace(/[^0-9+]/g, '')"
                                    minlength="9" maxlength="16" pattern="\+?[0-9]{9,15}" inputmode="tel"
                                    v-model="form.phone" placeholder="e.g. +971 50 123 4567"
                                    class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <p v-if="formErrors.phone" class="mt-1 text-xs text-red-600">@{{ formErrors.phone[0] }}</p>
                            </div>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Role</label>
                            <select v-model="form.role"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option :value="null" disabled>Select role</option>
                                <option v-for="r in roles" :key="r" :value="r">
                                    @{{ r }}</option>
                            </select>
                            <p v-if="formErrors.role" class="mt-1 text-xs text-red-600">@{{ formErrors.role[0] }}</p>
                        </div>

                        <div>
                            <label
                                class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Country</label>
                            <select v-model="form.country_id" v-on:change="onCountryChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option :value="null">All</option>

                                <option v-for="country in countries" :key="country.id" :value="country.id">
                                    @{{ country.name }}
                                </option>
                            </select>
                            <p v-if="formErrors.country_id" class="mt-1 text-xs text-red-600">@{{ formErrors.country_id[0] }}</p>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <label
                                    class="block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Branches</label>
                                <div v-if="filteredBranches.length" class="flex items-center gap-2">
                                    <button type="button" v-on:click="selectAllBranches"
                                        class="text-[11px] font-medium text-brand-dark hover:underline">Select all</button>
                                    <span class="text-zinc-300">|</span>
                                    <button type="button" v-on:click="clearBranches"
                                        class="text-[11px] font-medium text-zinc-500 hover:underline">Clear</button>
                                </div>
                            </div>
                            <p class="mb-2 text-xs text-zinc-500">Select one or more branches this user can access.</p>
                            <div
                                class="max-h-40 space-y-1.5 overflow-y-auto rounded-lg border border-zinc-200 bg-zinc-50 p-2.5">
                                <label v-for="branch in filteredBranches" :key="'branch-' + branch.id"
                                    class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 transition hover:bg-white">
                                    <input type="checkbox" :checked="isBranchSelected(branch.id)"
                                        v-on:change="toggleBranch(branch.id, $event)"
                                        class="size-4 rounded border-zinc-300 text-brand-gold focus:ring-brand-gold/30">
                                    <span class="text-sm text-zinc-700">@{{ branch.name }}</span>
                                </label>
                                <p v-if="!filteredBranches.length" class="px-2 py-1 text-xs text-zinc-400">No branches
                                    available.</p>
                            </div>
                            <p v-if="formErrors.branch_ids" class="mt-1 text-xs text-red-600">@{{ formErrors.branch_ids[0] }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Password</label>
                                <div class="relative">
                                    <input v-model="form.password" :type="showPassword ? 'text' : 'password'"
                                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 pr-10 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                        autocomplete="new-password">

                                    <button type="button" v-on:click="showPassword = !showPassword"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-zinc-400 hover:text-zinc-600"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'">
                                        <svg v-if="!showPassword" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>

                                        <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M10.584 10.587a2 2 0 002.829 2.828" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9.88 5.09A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a9.97 9.97 0 01-4.132 5.411" />
                                        </svg>
                                    </button>
                                </div>
                                <p v-if="formErrors.password" class="mt-1 text-xs text-red-600">@{{ formErrors.password[0] }}
                                </p>
                            </div>

                            <div>
                                <label
                                    class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Confirm
                                    Password</label>
                                <div class="relative">
                                    <input v-model="form.password_confirmation"
                                        :type="showConfirmPassword ? 'text' : 'password'"
                                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 pr-10 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                        autocomplete="new-password">

                                    <button type="button" v-on:click="showConfirmPassword = !showConfirmPassword"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-zinc-400 hover:text-zinc-600"
                                        :aria-label="showConfirmPassword ? 'Hide password' : 'Show password'">
                                        <!-- Eye -->
                                        <svg v-if="!showConfirmPassword" xmlns="http://www.w3.org/2000/svg"
                                            class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                            stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>

                                        <!-- Eye Off -->
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M10.584 10.587a2 2 0 002.829 2.828" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9.88 5.09A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a9.97 9.97 0 01-4.132 5.411" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <label
                            class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 mt-2">
                            <input type="checkbox" v-model="form.is_active"
                                class="size-4 rounded border-zinc-300 text-brand-gold focus:ring-brand-gold/30">
                            <span class="text-sm text-zinc-700">User is active</span>
                        </label>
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
                            @{{ saving ? 'Saving…' : (modalMode === 'create' ? 'Add User' : 'Save Changes') }}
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
