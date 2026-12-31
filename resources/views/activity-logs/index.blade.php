@extends('layouts.admin')

@section('title', 'Activity Logs')
@section('subtitle', 'Audit trail of portal and API actions across users, branches, and devices')

@push('head')
    @vite('resources/js/activity-logs.js')
@endpush

@section('content')
    <div id="activity-logs-app" class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ route('activity-logs.data') }}"
        data-show-url-template="{{ url('/activity-logs') }}/__ID__"
        data-purge-url="{{ route('activity-logs.purge') }}"
        data-can-delete="{{ $canDelete ? '1' : '0' }}"
        data-branches='@json($branches)'
        data-users='@json($users)'
        data-filter-options='@json($filterOptions)'
        v-cloak>

        <div class="grid grid-cols-2 gap-3 xl:grid-cols-6">
            <x-ui.compact-stat icon="clipboard-list" label="Total logs" tone="brand">
                @{{ stats.total }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="calendar" label="Today" tone="emerald" delay="40">
                @{{ stats.today }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="globe" label="Web portal" tone="violet" delay="80">
                @{{ stats.web }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="device-phone-mobile" label="API / mobile" tone="amber" delay="120">
                @{{ stats.api }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Success" tone="emerald" delay="160">
                @{{ stats.success }}
            </x-ui.compact-stat>
            <x-ui.compact-stat icon="exclamation-circle" label="Failed" tone="rose" delay="200">
                @{{ stats.failed }}
            </x-ui.compact-stat>
        </div>

        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">User activity</h2>
                    <p class="text-xs text-zinc-400">
                        <span class="font-semibold tabular-nums text-zinc-600">@{{ from }}–@{{ to }}</span>
                        of @{{ total }} events
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50">
                        <input type="checkbox" v-model="onlyFailed" v-on:change="onFilterChange" class="size-3.5 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30">
                        Failures only
                    </label>
                    <button type="button" v-on:click="fetchLogs" class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-50">
                        <x-icon name="arrow-path" class="size-3.5" />
                        Refresh
                    </button>
                    <template v-if="canDelete">
                        <button type="button" v-on:click="deleteSelected" :disabled="selectedIds.length === 0 || purging"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-medium text-red-700 transition hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-40">
                            Remove selected
                            <span v-if="selectedIds.length" class="rounded-full bg-red-600 px-1.5 text-xs font-bold text-white">@{{ selectedIds.length }}</span>
                        </button>
                        <button type="button" v-on:click="openPurgeModal"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-red-300 bg-red-600 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700">
                            Purge logs
                        </button>
                    </template>
                </div>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="search" v-on:input="onSearchInput"
                            placeholder="Search user, event, IP, route…"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    <select v-model="sourceFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All sources</option>
                        <option v-for="source in sourceOptions" :key="source" :value="source">@{{ sourceLabel(source) }}</option>
                    </select>

                    <select v-model="logNameFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All modules</option>
                        <option v-for="name in logNameOptions" :key="name" :value="name">@{{ name }}</option>
                    </select>

                    <select v-model="eventFilter" v-on:change="onFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="">All events</option>
                        <option v-for="event in eventOptions" :key="event" :value="event">@{{ event }}</option>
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
                    </button>
                </div>

                <div v-show="showAdvancedFilters"
                    class="animate-fade-up mt-3 grid grid-cols-1 gap-3 border-t border-zinc-100 pt-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">User</label>
                        <select v-model="userFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All users</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">@{{ user.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</label>
                        <select v-model="branchFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">All branches</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                @{{ branch.code ? branch.name + ' (' + branch.code + ')' : branch.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Status</label>
                        <select v-model="statusFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="">All statuses</option>
                            <option value="success">Success</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Device</label>
                        <select v-model="deviceFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="">All devices</option>
                            <option value="desktop">Desktop</option>
                            <option value="mobile">Mobile</option>
                            <option value="tablet">Tablet</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date from</label>
                        <input type="date" v-model="dateFrom" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Date to</label>
                        <input type="date" v-model="dateTo" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Platform</label>
                        <select v-model="platformFilter" v-on:change="onFilterChange"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="">All platforms</option>
                            <option value="windows">Windows</option>
                            <option value="macos">macOS</option>
                            <option value="android">Android</option>
                            <option value="ios">iOS</option>
                            <option value="linux">Linux</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="button" v-on:click="clearAdvancedFilters" :disabled="activeFilterCount === 0"
                            class="text-xs font-semibold tracking-wide text-zinc-500 uppercase transition hover:text-brand-dark disabled:cursor-not-allowed disabled:opacity-40">
                            Clear advanced filters
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="loading" class="space-y-2 p-4">
                <div v-for="n in 8" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">@{{ loadError }}</p>
                <button type="button" v-on:click="fetchLogs"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">Try again</button>
            </div>

            <div v-else-if="logs.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="clipboard-list" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No activity logs found</p>
                <p class="max-w-sm text-xs text-zinc-500">Portal and API actions will appear here as users log in and change data.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th v-if="canDelete" class="w-10 px-3 py-2.5">
                                <input type="checkbox" :checked="allPageSelected" v-on:change="toggleSelectAllPage"
                                    class="size-3.5 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30"
                                    aria-label="Select all on page">
                            </th>
                            <th class="px-3 py-2.5">When</th>
                            <th class="px-3 py-2.5">User</th>
                            <th class="px-3 py-2.5">Event</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Source</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Device</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">IP</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="log in logs" :key="log.id" class="transition hover:bg-brand-gold/[0.04]"
                            :class="selectedIds.includes(log.id) ? 'bg-brand-gold/[0.06]' : ''">
                            <td v-if="canDelete" class="px-3 py-2.5">
                                <input type="checkbox" :value="log.id" v-model="selectedIds"
                                    class="size-3.5 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30"
                                    :aria-label="'Select log ' + log.id">
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <div class="text-xs font-medium text-zinc-700">@{{ log.created_at }}</div>
                                <div class="text-xs text-zinc-400">@{{ log.created_at_human }}</div>
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="text-xs font-semibold text-zinc-800">@{{ log.user?.name || 'System / guest' }}</div>
                                <div class="text-xs text-zinc-400">@{{ log.user?.email || '—' }}</div>
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-semibold text-zinc-600">@{{ log.log_name || '—' }}</span>
                                    <span class="text-xs font-semibold text-zinc-800">@{{ log.event || '—' }}</span>
                                </div>
                                <div class="mt-0.5 max-w-xs truncate text-xs text-zinc-500" :title="log.description">@{{ log.description || '—' }}</div>
                            </td>
                            <td class="hidden px-3 py-2.5 lg:table-cell">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="sourceBadgeClass(log.source)">
                                    @{{ sourceLabel(log.source) }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-2.5 text-xs text-zinc-600 xl:table-cell">
                                <div>@{{ log.device_type || '—' }}</div>
                                <div class="text-zinc-400">@{{ log.platform || '' }}</div>
                            </td>
                            <td class="hidden px-3 py-2.5 font-mono text-xs text-zinc-500 xl:table-cell">@{{ log.ip_address || '—' }}</td>
                            <td class="px-3 py-2.5">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="log.status === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'">
                                    @{{ log.status || '—' }}
                                </span>
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button" v-on:click="openDetail(log)"
                                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                                        View
                                    </button>
                                    <button v-if="canDelete" type="button" v-on:click="deleteOne(log)"
                                        class="text-xs font-semibold tracking-wide text-red-600 uppercase hover:text-red-800">
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="!loading && !loadError && logs.length > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-400">Page <span class="font-semibold tabular-nums text-zinc-600">@{{ page }}</span> of @{{ lastPage }}</p>
                <div class="flex items-center gap-1.5">
                    <button type="button" v-on:click="goToPage(page - 1)" :disabled="page <= 1"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Previous page">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                    <button v-for="p in visiblePages" :key="p" type="button" v-on:click="goToPage(p)"
                        :class="p === page ? 'bg-brand-dark text-white' : 'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-7 items-center justify-center rounded-lg text-xs font-semibold transition">
                        @{{ p }}
                    </button>
                    <button type="button" v-on:click="goToPage(page + 1)" :disabled="page >= lastPage"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Next page">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Detail drawer --}}
        <div v-if="detailOpen" class="fixed inset-0 z-50 flex justify-end">
            <div class="absolute inset-0 bg-zinc-900/40 " v-on:click="closeDetail"></div>
            <div class="relative flex h-full w-full max-w-lg flex-col bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                    <div>
                        <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Activity detail</p>
                        <h3 class="mt-0.5 text-sm font-semibold text-zinc-900">@{{ detail?.event || 'Event' }}</h3>
                        <p class="text-xs text-zinc-500">@{{ detail?.created_at_formatted || detail?.created_at }}</p>
                    </div>
                    <button type="button" v-on:click="closeDetail"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700"
                        aria-label="Close">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div v-if="detailLoading" class="space-y-3 p-5">
                    <div v-for="n in 6" :key="n" class="h-8 animate-pulse rounded-lg bg-zinc-100"></div>
                </div>

                <div v-else-if="detail" class="flex flex-1 flex-col overflow-hidden">
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <dl class="grid grid-cols-2 gap-3 text-xs">
                        <div class="col-span-2">
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Description</dt>
                            <dd class="mt-1 text-sm text-zinc-800">@{{ detail.description || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Module</dt>
                            <dd class="mt-1 font-medium text-zinc-800">@{{ detail.log_name || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Status</dt>
                            <dd class="mt-1">
                                <span class="inline-flex rounded-full px-2 py-0.5 font-semibold"
                                    :class="detail.status === 'success' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'">
                                    @{{ detail.status }}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">User</dt>
                            <dd class="mt-1 font-medium text-zinc-800">@{{ detail.user?.name || 'System / guest' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Role</dt>
                            <dd class="mt-1 text-zinc-700">@{{ detail.user?.role || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Source</dt>
                            <dd class="mt-1 font-medium text-zinc-800">@{{ sourceLabel(detail.source) }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">HTTP</dt>
                            <dd class="mt-1 font-mono text-zinc-700">@{{ detail.http_method || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Route</dt>
                            <dd class="mt-1 break-all text-zinc-700">@{{ detail.route_name || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">IP address</dt>
                            <dd class="mt-1 font-mono text-zinc-700">@{{ detail.ip_address || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Device</dt>
                            <dd class="mt-1 text-zinc-700">@{{ detail.device_type || '—' }} / @{{ detail.platform || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Branch</dt>
                            <dd class="mt-1 text-zinc-700">@{{ detail.branch || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Country</dt>
                            <dd class="mt-1 text-zinc-700">@{{ detail.country || '—' }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">URL</dt>
                            <dd class="mt-1 break-all text-zinc-600">@{{ detail.url || '—' }}</dd>
                        </div>
                        <div class="col-span-2" v-if="detail.error_message">
                            <dt class="font-semibold tracking-wider text-red-400 uppercase">Error</dt>
                            <dd class="mt-1 text-red-600">@{{ detail.error_message }}</dd>
                        </div>
                        <div class="col-span-2" v-if="detail.subject_label">
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">Subject</dt>
                            <dd class="mt-1 text-zinc-700">@{{ detail.subject_label }}</dd>
                        </div>
                        <div class="col-span-2" v-if="detail.user_agent">
                            <dt class="font-semibold tracking-wider text-zinc-400 uppercase">User agent</dt>
                            <dd class="mt-1 break-all text-zinc-500">@{{ detail.user_agent }}</dd>
                        </div>
                    </dl>

                    <div v-if="detail.properties && Object.keys(detail.properties).length">
                        <p class="mb-1.5 text-xs font-semibold tracking-wider text-zinc-400 uppercase">Properties</p>
                        <pre class="max-h-64 overflow-auto rounded-xl border border-zinc-100 bg-zinc-50 p-3 text-xs leading-relaxed text-zinc-700">@{{ formatProperties(detail.properties) }}</pre>
                    </div>
                </div>
                <div v-if="canDelete" class="border-t border-zinc-100 px-5 py-3">
                    <button type="button" v-on:click="deleteOne(detail)" :disabled="purging"
                        class="w-full rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold tracking-wide text-red-700 uppercase transition hover:bg-red-100 disabled:opacity-50">
                        Permanently delete this log
                    </button>
                </div>
                </div>
            </div>
        </div>

        {{-- Purge modal --}}
        <div v-if="purgeOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-zinc-900/40" v-on:click="closePurgeModal"></div>
            <div class="relative w-full max-w-md rounded-2xl border border-zinc-200 bg-white p-5 shadow-2xl">
                <h3 class="text-sm font-semibold text-zinc-900">Permanently remove activity logs</h3>
                <p class="mt-1 text-xs text-zinc-500">This hard-deletes rows from the database and cannot be undone.</p>

                <div class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Mode</label>
                        <select v-model="purgeMode"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option value="older_than">Older than N days</option>
                            <option value="filtered">Match current filters</option>
                            <option value="selected">Selected rows only</option>
                            <option value="all">All logs (dangerous)</option>
                        </select>
                    </div>

                    <div v-if="purgeMode === 'older_than'">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Keep last (days)</label>
                        <input type="number" min="1" max="3650" v-model.number="purgeOlderThanDays"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <p class="mt-1 text-xs text-zinc-400">Logs older than this many days will be permanently deleted.</p>
                    </div>

                    <div v-if="purgeMode === 'selected'">
                        <p class="rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-600">
                            <span class="font-semibold tabular-nums text-zinc-800">@{{ selectedIds.length }}</span> selected log(s) will be removed.
                        </p>
                    </div>

                    <div v-if="purgeMode === 'filtered'">
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                            Removes every log matching the filters currently applied on this page (search, source, module, dates, etc.).
                        </p>
                    </div>

                    <div v-if="purgeMode === 'all'">
                        <p class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">
                            Removes <strong>all</strong> activity logs in your access scope. Type <strong>DELETE</strong> below to confirm.
                        </p>
                    </div>

                    <div v-if="purgeMode === 'filtered' || purgeMode === 'all'">
                        <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Type DELETE to confirm</label>
                        <input type="text" v-model="purgeConfirm"
                            placeholder="DELETE"
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 font-mono text-xs text-zinc-700 focus:border-red-400 focus:bg-white focus:ring-2 focus:ring-red-200 focus:outline-none">
                    </div>

                    <p v-if="purgeError" class="text-xs font-medium text-red-600">@{{ purgeError }}</p>
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" v-on:click="closePurgeModal"
                        class="rounded-lg px-3 py-2 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100">
                        Cancel
                    </button>
                    <button type="button" v-on:click="runPurge" :disabled="purging || !canSubmitPurge"
                        class="rounded-lg bg-red-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40">
                        @{{ purging ? 'Removing…' : 'Permanently delete' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection
