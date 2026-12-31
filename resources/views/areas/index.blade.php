@extends('layouts.admin')

@section('title', 'Areas')
@section('subtitle', 'Manage areas under countries and branches')

@push('head')
    @vite('resources/js/areas.js')
@endpush

@section('content')
    <div id="areas-app" data-next-code="{{ $nextCode }}" class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ route('areas.data') }}" data-store-url="{{ route('areas.store') }}"
        data-base-url="{{ url('/areas') }}" data-countries='@json($countries)'
        data-branches='@json($branches)' v-cloak>

        {{-- Compact stat strip --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <x-ui.compact-stat icon="map-pin" label="Total" tone="brand">
                @{{ stats.total }}
            </x-ui.compact-stat>

            <x-ui.compact-stat icon="shield-check" label="Active" tone="emerald" delay="40">
                @{{ stats.active }}
            </x-ui.compact-stat>

            <x-ui.compact-stat icon="archive-box" label="Inactive" tone="rose" delay="80">
                @{{ stats.inactive }}
            </x-ui.compact-stat>
        </div>

        {{-- Unified workspace --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">

            {{-- Header --}}
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-zinc-50/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">

                <div>
                    <h2 class="text-sm font-semibold text-zinc-900">
                        Areas
                    </h2>

                    <p class="text-xs text-zinc-500">
                        Showing
                        <span class="font-semibold tabular-nums text-zinc-600">
                            @{{ areas.length }}
                        </span>
                        of @{{ total }} areas
                    </p>
                </div>

                <button type="button" v-on:click="openCreate"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">

                    <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>

                    Add Area
                </button>
            </div>

            {{-- Toolbar --}}
            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">

                    {{-- Search --}}
                    <div class="relative min-w-0 flex-1 sm:max-w-xs">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>

                        <input type="text" v-model="search" v-on:input="fetchAreas" placeholder="Search area..."
                            class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>

                    {{-- Status --}}
                    <select v-model="status" v-on:change="fetchAreas"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                        <option value="all">All statuses</option>
                        <option value="active">Active only</option>
                        <option value="inactive">Inactive only</option>
                    </select>

                    {{-- Country --}}
                    <select v-model="countryId" v-on:change="onCountryFilterChange"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                        <option :value="null">All countries</option>

                        <option v-for="country in countries" :key="country.id" :value="country.id">
                            @{{ country.name }}
                        </option>
                    </select>

                    {{-- Branch --}}
                    <select v-model="branchId" v-on:change="fetchAreas"
                        class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                        <option :value="null">All branches</option>

                        <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                            @{{ branch.name }}
                        </option>
                    </select>

                </div>
            </div>

            {{-- Loading --}}
            <div v-if="loading" class="space-y-2 p-4">

                <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100">
                </div>
            </div>

            {{-- Error --}}
            <div v-else-if="loadError" class="flex flex-col items-center gap-2 px-6 py-12 text-center">

                <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-500">
                    <x-icon name="exclamation-circle" class="size-5" />
                </span>

                <p class="text-sm font-semibold text-zinc-700">
                    @{{ loadError }}
                </p>

                <button type="button" v-on:click="fetchAreas"
                    class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                    Try again
                </button>
            </div>

            {{-- Empty --}}
            <div v-else-if="areas.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">

                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="map-pin" class="size-5" />
                </span>

                <p class="text-sm font-semibold text-zinc-700">
                    No areas found
                </p>

                <p class="max-w-xs text-xs text-zinc-500">
                    Try adjusting your search or filters, or add a new area.
                </p>
            </div>

            {{-- Table --}}
            <div v-else class="overflow-x-auto">

                <table class="w-full text-left text-sm">

                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="px-3 py-2.5">
                                Code
                            </th>
                            <th class="px-3 py-2.5">
                                Area
                            </th>

                            <th class="px-3 py-2.5">
                                Country
                            </th>

                            <th class="px-3 py-2.5">
                                Branch
                            </th>

                            <th class="px-3 py-2.5">
                                Status
                            </th>

                            <th class="px-3 py-2.5 text-right">
                                Actions
                            </th>

                        </tr>
                    </thead>

                    <tbody class="divide-y divide-zinc-100">

                        <tr v-for="area in areas" :key="area.id" class="transition hover:bg-brand-gold/[0.04]">
                            <td class="px-3 py-2.5">
                                <span v-if="area.code"
                                    class="inline-flex items-center rounded-md bg-brand-dark px-2 py-1 text-xs font-bold tracking-wide text-brand-gold-light">
                                    @{{ area.code }}
                                </span>

                                <span v-else class="text-xs text-zinc-400">
                                    —
                                </span>
                            </td>
                            {{-- Area --}}
                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-2">

                                    <span
                                        class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-dark/5 text-brand-dark">
                                        <x-icon name="map-pin" class="size-3.5" />
                                    </span>

                                    <span class="text-xs font-semibold text-zinc-800 sm:text-sm">
                                        @{{ area.name }}
                                    </span>

                                </div>
                            </td>

                            {{-- Country --}}
                            <td class="px-3 py-2.5 text-xs text-zinc-600">
                                @{{ area.country || '—' }}
                            </td>

                            {{-- Branch --}}
                            <td class="px-3 py-2.5 text-xs text-zinc-600">
                                @{{ area.branch || '—' }}
                            </td>

                            {{-- Status Toggle --}}
                            <td class="px-3 py-2.5">
                                <button type="button" v-on:click="toggle(area)"
                                    :class="area.is_active ? 'bg-emerald-500' : 'bg-zinc-200'"
                                    class="relative inline-flex h-5 w-9 items-center rounded-full transition"
                                    :aria-label="area.is_active ? 'Deactivate area' : 'Activate area'">

                                    <span :class="area.is_active ? 'translate-x-[18px]' : 'translate-x-0.5'"
                                        class="inline-block size-4 transform rounded-full bg-white shadow transition">
                                    </span>

                                </button>
                            </td>

                            {{-- Actions --}}
                            <td class="px-3 py-2.5">

                                <div class="flex items-center justify-end gap-1">

                                    {{-- Edit --}}
                                    <button type="button" v-on:click="openEdit(area)"
                                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-brand-dark"
                                        aria-label="Edit">

                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                            stroke="currentColor">

                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                                        </svg>
                                    </button>

                                    {{-- Delete --}}
                                    <button type="button" v-on:click="remove(area)"
                                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-red-50 hover:text-red-600"
                                        aria-label="Delete">

                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                            stroke="currentColor">

                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.682-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                        </svg>
                                    </button>

                                </div>

                            </td>

                        </tr>

                    </tbody>


                </table>
                {{-- Pagination --}}
<div
    v-if="lastPage > 1"
    class="flex items-center justify-between border-t border-zinc-100 px-4 py-3"
>
    <p class="text-xs text-zinc-500">
        Showing
        <span class="font-semibold text-zinc-700">
            @{{ total ? ((page - 1) * perPage + 1) : 0 }}
        </span>
        -
        <span class="font-semibold text-zinc-700">
            @{{ Math.min(page * perPage, total) }}
        </span>
        of
        <span class="font-semibold text-zinc-700">
            @{{ total }}
        </span>
        areas
    </p>

    <div class="flex items-center gap-1">
        <button
            type="button"
            v-on:click="previousPage"
            :disabled="page === 1"
            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200 text-zinc-500 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40"
        >
            ‹
        </button>

        <button
            v-for="pageNumber in lastPage"
            :key="pageNumber"
            type="button"
            v-on:click="goToPage(pageNumber)"
            :class="pageNumber === page
                ? 'bg-brand-dark text-brand-gold-light'
                : 'border border-zinc-200 text-zinc-600 hover:bg-zinc-50'"
            class="flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition"
        >
            @{{ pageNumber }}
        </button>

        <button
            type="button"
            v-on:click="nextPage"
            :disabled="page === lastPage"
            class="flex size-8 items-center justify-center rounded-lg border border-zinc-200 text-zinc-500 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40"
        >
            ›
        </button>
    </div>
</div>

            </div>

        </div>

        {{-- Add/Edit Modal --}}
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">

            <div class="absolute inset-0 bg-black/50 animate-fade-in"></div>

            <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-xl">

                <form v-on:submit.prevent="save">

                    {{-- Modal Header --}}
                    <div class="flex items-center justify-between border-b border-zinc-100 px-6 py-5">

                        <h3 class="text-base font-semibold text-zinc-900">
                            @{{ editing ? 'Edit Area' : 'Add Area' }}
                        </h3>

                        <button type="button" v-on:click="showModal = false"
                            class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">

                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">

                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>

                        </button>
                    </div>

                    {{-- Modal Body --}}
                    <div class="space-y-4 px-6 py-5">
                        {{-- Area Code --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Area Code
                            </label>

                            <input type="text" v-model="form.code" readonly
                                class="w-full cursor-not-allowed rounded-lg border border-zinc-200 bg-zinc-100 px-3 py-2.5 text-sm font-mono font-semibold text-zinc-600">
                        </div>

                        {{-- Country --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Country
                            </label>

                            <select v-model="form.country_id" v-on:change="onCountryChange"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <option :value="null">
                                    Select country
                                </option>

                                <option v-for="country in countries" :key="country.id" :value="country.id">
                                    @{{ country.name }}
                                </option>

                            </select>

                            <p v-if="errors.country_id?.[0]" class="mt-1 text-xs text-red-600">
                                @{{ errors.country_id[0] }}
                            </p>
                        </div>

                        {{-- Branch --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Branch
                            </label>

                            <select v-model="form.branch_id"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                <option :value="null">
                                    Select branch
                                </option>

                                <option v-for="branch in filteredBranches" :key="branch.id" :value="branch.id">
                                    @{{ branch.name }}
                                </option>

                            </select>

                            <p v-if="errors.branch_id?.[0]" class="mt-1 text-xs text-red-600">
                                @{{ errors.branch_id[0] }}
                            </p>
                        </div>

                        {{-- Area Name --}}
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">
                                Area Name
                            </label>

                            <input type="text" v-model="form.name" placeholder="Enter area name"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-sm text-zinc-800 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                            <p v-if="errors.name?.[0]" class="mt-1 text-xs text-red-600">
                                @{{ errors.name[0] }}
                            </p>
                        </div>

                        {{-- Status --}}
                        <label
                            class="flex items-center justify-between rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2.5">

                            <div>
                                <span class="text-xs font-semibold text-zinc-700">
                                    Area Status
                                </span>

                                <p class="mt-0.5 text-[11px] text-zinc-500">
                                    @{{ form.is_active ? 'Active' : 'Inactive' }}
                                </p>
                            </div>

                            <button type="button" v-on:click="form.is_active = !form.is_active"
                                :class="form.is_active ? 'bg-emerald-500' : 'bg-zinc-200'"
                                class="relative inline-flex h-5 w-9 items-center rounded-full transition">

                                <span :class="form.is_active ? 'translate-x-[18px]' : 'translate-x-0.5'"
                                    class="inline-block size-4 transform rounded-full bg-white shadow transition">
                                </span>

                            </button>

                        </label>

                        <p v-if="errors.is_active?.[0]" class="text-xs text-red-600">
                            @{{ errors.is_active[0] }}
                        </p>

                    </div>

                    {{-- Footer --}}
                    <div class="flex items-center justify-end gap-3 border-t border-zinc-100 px-6 py-4">

                        <button type="button" v-on:click="showModal = false"
                            class="rounded-lg px-4 py-2.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100">
                            Cancel
                        </button>

                        <button type="submit" :disabled="saving"
                            class="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">

                            <svg v-if="saving" class="size-4 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">

                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4">
                                </circle>

                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z">
                                </path>

                            </svg>

                            @{{ saving ? 'Saving…' : (editing ? 'Save Changes' : 'Add Area') }}

                        </button>

                    </div>

                </form>
            </div>
        </div>

    </div>
@endsection
