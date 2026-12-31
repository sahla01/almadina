@extends('layouts.admin')

@section('title', $customer->shop_name)
@section('subtitle', 'Customer profile, location & visit history')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @vite('resources/js/customer-show.js')
@endpush

@section('content')
    @php
        $initials = strtoupper(substr($customer->shop_name, 0, 2));
        $hasCoordinates = $customer->latitude !== null && $customer->longitude !== null;
        $fullAddress = collect([$customer->address, $customer->city, $customer->state, $customer->postal_code])
            ->filter()
            ->implode(', ');
        $lastVisit = $stats['last_visit_date'] ? \Illuminate\Support\Carbon::parse($stats['last_visit_date']) : null;
        $completionRate =
            $stats['total_visits'] > 0 ? round(($stats['completed_visits'] / $stats['total_visits']) * 100) : 0;
        $visitTypeCount = $stats['visit_types']->count();
        $isActive = $customer->status === 'active';
    @endphp

    <div id="customer-show-app" class="mx-auto max-w-[1600px] space-y-4" data-customer-id="{{ $customer->id }}"
        data-update-location-url="{{ route('customers.update-location', $customer) }}"
        data-visits-url="{{ route('customers.visits.data', $customer) }}"
        data-dispatches-url="{{ route('customers.dispatches.data', $customer) }}"
        data-has-coordinates="{{ $hasCoordinates ? 'true' : 'false' }}" data-latitude="{{ $customer->latitude }}"
        data-longitude="{{ $customer->longitude }}" data-customer-name="{{ $customer->name }}"
        data-customer-catalog-summary='@json($customerCatalogSummary)' v-cloak>
        {{-- Compact identity header --}}
        <div
            class="animate-fade-up relative overflow-hidden rounded-2xl bg-brand-dark text-white shadow-lg shadow-zinc-900/10">
            <div class="pointer-events-none absolute inset-0"
                style="background:
                    radial-gradient(ellipse 60% 80% at 0% 100%, rgba(201,162,39,0.22) 0%, transparent 55%),
                    radial-gradient(ellipse 50% 60% at 100% 0%, rgba(201,162,39,0.12) 0%, transparent 50%),
                    linear-gradient(135deg, rgba(255,255,255,0.04) 0%, transparent 40%);">
            </div>

            {{-- Top strip --}}
            <div
                class="relative z-10 flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-4 py-2.5 sm:px-5">
                <a href="{{ route('customers.index') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-white/60 transition hover:text-brand-gold-light">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                    Customers
                </a>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($customer->phone)
                        <a href="tel:{{ $customer->phone }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 6.75Z" />
                            </svg>
                            Call
                        </a>
                    @endif
                    @if ($customer->email)
                        <a href="mailto:{{ $customer->email }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                            </svg>
                            Email
                        </a>
                    @endif
                    @if ($hasCoordinates)
                        <a href="https://www.google.com/maps?q={{ $customer->latitude }},{{ $customer->longitude }}"
                            target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                            </svg>
                            Maps
                        </a>
                    @endif
                </div>
            </div>

            {{-- Identity + KPIs --}}
            <div class="relative z-10 p-4 sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-6">
                    <div class="flex min-w-0 flex-1 items-start gap-3.5 sm:items-center sm:gap-4">
                        <div class="relative shrink-0">
                            <div
                                class="relative flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-white/15 bg-gradient-to-br from-brand-gold/30 to-brand-gold/10 text-xl font-bold tracking-tight text-brand-gold-light shadow-lg shadow-black/20 sm:size-16 sm:text-2xl">

                                @if ($customer->image_url)
                                    <button type="button" v-on:click="openPhotoModal(@js($customer->image_url))"
                                        class="group block size-full cursor-zoom-in" title="View customer photo">

                                        <img src="{{ $customer->image_url }}"
                                            alt="{{ $customer->shop_name ?? $customer->name }}"
                                            class="size-full object-cover transition-transform duration-200 group-hover:scale-105">

                                    </button>
                                @else
                                    {{ $initials }}
                                @endif

                            </div>

                            <span
                                class="absolute -right-0.5 -bottom-0.5 size-3.5 rounded-full ring-2 ring-brand-dark {{ $isActive ? 'bg-emerald-400' : 'bg-zinc-400' }}"
                                title="{{ ucfirst($customer->status) }}">
                            </span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
                                <span
                                    class="rounded-md bg-brand-gold/20 px-2 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light ring-1 ring-brand-gold/25">
                                    {{ $customer->code }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold
                                    {{ $isActive ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-400/30' : 'bg-white/10 text-white/55 ring-1 ring-white/10' }}">
                                    <span
                                        class="size-1.5 rounded-full {{ $isActive ? 'bg-emerald-400' : 'bg-white/40' }}"></span>
                                    {{ ucfirst($customer->status) }}
                                </span>
                                @if ($customer->customerGroup)
                                    <span
                                        class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        {{ $customer->customerGroup->name }}
                                    </span>
                                @endif
                                @if ($hasCoordinates)
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-sky-500/20 px-2 py-0.5 text-xs font-medium text-sky-200 ring-1 ring-sky-400/25">
                                        <svg class="size-2.5" fill="currentColor" viewBox="0 0 8 8">
                                            <circle cx="4" cy="4" r="3" />
                                        </svg>
                                        Geo tagged
                                    </span>
                                @else
                                    <span
                                        class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-medium text-amber-200/90 ring-1 ring-amber-400/20">
                                        No GPS
                                    </span>
                                @endif
                            </div>

                            <h1 class="truncate text-xl font-bold tracking-tight sm:text-2xl">{{ $customer->shop_name }}</h1>

                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-white/55">
                                @if ($customer->name)
                                    <span class="inline-flex items-center gap-1 font-medium text-white/70">
                                        <svg class="size-3 opacity-70" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" />
                                        </svg>
                                        {{ $customer->name }}
                                    </span>
                                @endif
                                @if ($customer->branch)
                                    <span class="inline-flex items-center gap-1">
                                        <span class="text-white/30">·</span>
                                        {{ $customer->branch->name }}
                                    </span>
                                @endif
                                @if ($customer->area)
                                    <span class="inline-flex items-center gap-1">
                                        <span class="text-white/30">·</span>
                                        {{ $customer->area->name }}
                                    </span>
                                @endif
                                @if ($customer->salesman?->user)
                                    <span class="inline-flex items-center gap-1">
                                        <span class="text-white/30">·</span>
                                        {{ $customer->salesman->user->name }}
                                    </span>
                                @endif
                                <span class="inline-flex items-center gap-1">
                                    <span class="text-white/30">·</span>
                                    Since {{ $customer->created_at->format('M j, Y') }}
                                    @if ($customer->registeredBy)
                                        <span class="text-white/40">by {{ $customer->registeredBy->name }}</span>
                                    @endif
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- KPI strip --}}
                    <div class="grid w-full grid-cols-2 gap-2 sm:grid-cols-4 lg:w-auto lg:min-w-[28rem] lg:shrink-0">
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Visits</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight">
                                {{ number_format($stats['total_visits']) }}</p>
                            <p class="text-xs text-white/40">{{ $visitTypeCount }}
                                type{{ $visitTypeCount === 1 ? '' : 's' }}</p>
                        </div>
                        {{-- <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Completed</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-emerald-300">
                                {{ number_format($stats['completed_visits']) }}</p>
                            <p class="text-xs text-white/40">{{ $completionRate }}% of total</p>
                        </div> --}}
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Last visit</p>
                            <p class="mt-0.5 text-lg font-bold leading-tight">
                                {{ $lastVisit ? $lastVisit->format('M j') : '—' }}
                            </p>
                            <p class="truncate text-xs text-white/40">
                                {{ $lastVisit ? $lastVisit->diffForHumans() : 'No visits yet' }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Tenure</p>
                            <p class="mt-0.5 text-lg font-bold leading-tight">{{ $customer->created_at->format('M Y') }}
                            </p>
                            <p class="text-xs text-white/40">{{ $customer->created_at->diffForHumans(null, true) }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Main grid --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">

            {{-- LEFT: profile stack --}}
            <div class="space-y-4 xl:col-span-4">
                <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] sm:p-5">

    <div class="mb-3 flex items-center justify-between gap-2">
        <div>
            <h2 class="text-sm font-semibold text-zinc-900">
                Customer Catalog Summary
            </h2>

            <p class="text-xs text-zinc-400">
                Catalog dispatch quantity for this customer
            </p>
        </div>

        <span class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-bold tabular-nums text-emerald-700">
            @{{ formatNumber(catalogSummaryTotalCount) }}
        </span>
    </div>

    {{-- Search & Dropdown Filter --}}
    <div class="mb-3 space-y-2">
        <div class="relative w-full">
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                </svg>
            </div>
            <input type="text" v-model="catalogSummarySearch" v-on:input="catalogSummaryPage = 1"
                placeholder="Search catalog name or code…"
                class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
        </div>

        <select v-if="uniqueCatalogOptions.length > 1" v-model="catalogSummarySelected" v-on:change="onCatalogSummarySelect"
            class="w-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
            <option value="">All catalogs (@{{ catalogSummaryList.length }})</option>
            <option v-for="cat in uniqueCatalogOptions" :key="cat.catalog_id" :value="cat.catalog_id">
                @{{ cat.catalog_name }} (@{{ cat.catalog_code }})
            </option>
        </select>
    </div>

    <div class="space-y-2">

        <div class="flex items-center justify-between px-3 py-1">
            <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                Catalog
            </span>

            <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                Quantity
            </span>
        </div>

        <div v-if="filteredCatalogSummary.length === 0" class="py-6 text-center text-xs text-zinc-400">
            No catalog dispatch data found.
        </div>

        <div v-else v-for="catalog in paginatedCatalogSummary" :key="catalog.catalog_id"
            class="flex items-center justify-between rounded-lg border border-zinc-100 bg-zinc-50 px-3 py-2 transition hover:bg-zinc-100/70">

            <div class="min-w-0">
                <a v-if="catalog.catalog_id" :href="`/catalogs/${catalog.catalog_id}`"
                    class="truncate text-xs font-medium text-zinc-700 hover:text-brand-dark hover:underline">
                    @{{ catalog.catalog_name }}
                </a>
                <span v-else class="truncate text-xs font-medium text-zinc-700">
                    @{{ catalog.catalog_name }}
                </span>

                <p class="mt-0.5 text-[10px] font-mono text-zinc-400">
                    @{{ catalog.catalog_code }}
                </p>
            </div>

            <span class="ml-3 min-w-10 rounded-md bg-brand-dark/10 px-2 py-1 text-center text-xs font-bold tabular-nums text-brand-dark">
                @{{ formatNumber(catalog.count) }}
            </span>

        </div>

    </div>

    {{-- Pagination --}}
    <div v-if="catalogSummaryTotalPages > 1"
        class="mt-3 flex items-center justify-between border-t border-zinc-100 pt-3">
        <button type="button" v-on:click="goToCatalogSummaryPage(catalogSummaryPage - 1)"
            :disabled="catalogSummaryPage <= 1"
            class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
            Previous
        </button>

        <span class="text-xs text-zinc-400">
            Page @{{ catalogSummaryPage }} of @{{ catalogSummaryTotalPages }}
        </span>

        <button type="button" v-on:click="goToCatalogSummaryPage(catalogSummaryPage + 1)"
            :disabled="catalogSummaryPage >= catalogSummaryTotalPages"
            class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
            Next
        </button>
    </div>

</div>

                {{-- Contact + Assignment (merged, compact) --}}
                <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">

                    <div class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">Profile</h3>
                                <p class="text-xs text-zinc-400">Contact, address & assignment</p>
                            </div>
                        </div>
                    </div>

                    <div class="p-4">
                        {{-- @if ($customer->image_url)
                            <div class="mb-3 overflow-hidden rounded-xl border border-zinc-200/80 bg-zinc-50 shadow-xs">
                                <a href="{{ $customer->image_url }}" target="_blank" rel="noopener noreferrer"
                                    class="group relative block" title="Click to view full photo">
                                    <img src="{{ $customer->image_url }}"
                                        alt="{{ $customer->shop_name ?? $customer->name }}"
                                        class="h-44 w-full object-cover transition duration-200 group-hover:scale-102">
                                    <span
                                        class="absolute right-2 bottom-2 inline-flex items-center gap-1 rounded-md bg-black/60 px-2 py-0.5 text-[11px] font-medium text-white backdrop-blur-xs">
                                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                        </svg>
                                        View photo
                                    </span>
                                </a>
                            </div>
                        @endif --}}

                        {{-- Quick contact chips --}}
                        <div class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {{-- <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Contact</p>
                                <p class="mt-0.5 truncate text-sm font-semibold text-zinc-800">
                                    {{ $customer->contact_person ?: '—' }}</p>
                            </div> --}}
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Phone</p>
                                @if ($customer->phone)
                                    <a href="tel:{{ $customer->phone }}"
                                        class="mt-0.5 block truncate text-sm font-semibold text-zinc-800 transition hover:text-brand-gold">{{ $customer->phone }}</a>
                                @else
                                    <p class="mt-0.5 text-sm font-semibold text-zinc-800">—</p>
                                @endif
                            </div>
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Email</p>
                                @if ($customer->email)
                                    <a href="mailto:{{ $customer->email }}"
                                        class="mt-0.5 block truncate text-sm font-semibold text-zinc-800 transition hover:text-brand-gold">{{ $customer->email }}</a>
                                @else
                                    <p class="mt-0.5 text-sm font-semibold text-zinc-800">—</p>
                                @endif
                            </div>
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">VAT Number</p>
                                <p class="mt-0.5 truncate text-sm font-semibold text-zinc-800">
                                    {{ $customer->vat_number ?: '—' }}</p>
                            </div>
                        </div>

                        {{-- Address --}}
                        <div class="mb-3 rounded-xl border border-dashed border-zinc-200 bg-white px-3 py-2.5">
                            <div class="flex items-start gap-2">
                                <svg class="mt-0.5 size-3.5 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24"
                                    stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                </svg>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Address</p>
                                    <p class="mt-0.5 text-sm leading-snug text-zinc-700">
                                        {{ $fullAddress ?: 'No address on file' }}</p>
                                </div>
                            </div>
                        </div>

                        {{-- Assignment meta grid --}}
                        <dl class="grid grid-cols-2 gap-x-3 gap-y-2.5 border-t border-zinc-100 pt-3">
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Country</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->country?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->branch?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Salesman</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->salesman?->user?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Group</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->customerGroup?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                    Route
                                </dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->route?->name ?? '—' }}
                                </dd>
                            </div>

                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                    Area
                                </dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $customer->area?->name ?? '—' }}
                                </dd>
                            </div>
                        </dl>

                        @if ($customer->notes)
                            <div class="mt-3 rounded-xl border border-amber-100 bg-amber-50/70 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-amber-700/70 uppercase">Notes</p>
                                <p class="mt-0.5 text-sm leading-snug text-amber-950/80">{{ $customer->notes }}</p>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Location --}}
                @if ($customer->customer_type !== 'individual')
    {{-- Location --}}
    <div
        class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">

        <div class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3">
            <div class="flex items-center gap-2.5">
                <span class="flex size-8 items-center justify-center rounded-lg bg-sky-500/10 text-sky-600">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24"
                        stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                    </svg>
                </span>

                <div>
                    <h3 class="text-sm font-semibold text-zinc-900">Location</h3>

                    <p class="text-xs text-zinc-400">
                        @if ($hasCoordinates)
                            {{ number_format((float) $customer->latitude, 5) }},
                            {{ number_format((float) $customer->longitude, 5) }}
                        @else
                            GPS not set
                        @endif
                    </p>
                </div>
            </div>

            <button type="button" v-on:click="openLocationModal"
                class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-zinc-600 shadow-sm transition hover:border-brand-gold hover:text-brand-gold">
                <svg class="size-3" fill="none" viewBox="0 0 24 24"
                    stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
                </svg>

                {{ $hasCoordinates ? 'Edit' : 'Set' }}
            </button>
        </div>

        @if ($hasCoordinates)
            <div id="customer-map" class="relative"
                style="height: 168px; width: 100%; z-index: 1;">
            </div>

            <div class="flex items-center justify-between gap-2 border-t border-zinc-100 px-3 py-2">
                <div class="flex min-w-0 flex-wrap gap-1.5">
                    <span class="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-xs font-semibold text-zinc-600">
                        Lat {{ $customer->latitude }}
                    </span>

                    <span class="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-xs font-semibold text-zinc-600">
                        Lng {{ $customer->longitude }}
                    </span>
                </div>

                <a href="https://www.google.com/maps?q={{ $customer->latitude }},{{ $customer->longitude }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-sky-600 transition hover:text-sky-700">
                    Open maps
                    <svg class="size-3" fill="none" viewBox="0 0 24 24"
                        stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M13.5 6H5.25A2.25 2.25 0 0 1 3 8.25v10.5A2.25 2.25 0 0 1 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                    </svg>
                </a>
            </div>
        @else
            <div class="flex flex-col items-center justify-center gap-2 px-4 py-8 text-center">
                <span class="flex size-11 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24"
                        stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M19.5 10.5c0 7.142-7.5 11.25-7.5 0S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                    </svg>
                </span>

                <div>
                    <p class="text-sm font-medium text-zinc-600">No location pinned</p>
                    <p class="mt-0.5 text-xs text-zinc-400">
                        Add GPS so the team can navigate here.
                    </p>
                </div>

                <button type="button" v-on:click="openLocationModal"
                    class="mt-1 inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-darker">
                    Set location
                </button>
            </div>
        @endif
    </div>
@endif


            </div>

            {{-- Customer Catalog Summary --}}



            {{-- RIGHT: Visit history --}}
            <div class="space-y-4 xl:col-span-8">
                {{-- Dispatch History --}}
                <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm">

                    {{-- Dispatch Header --}}
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                </svg>
                            </span>

                            <div>
                                <h2 class="text-sm font-semibold text-zinc-900">
                                    Visit & Dispatch history
                                </h2>

                                <p class="text-xs text-zinc-400">
                                    Catalog dispatches for this customer
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                    <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24"
                                        stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                    </svg>
                                </div>
                                <input type="text" v-model="dispatchSearch" v-on:input="onDispatchSearch"
                                    placeholder="Search catalog..."
                                    class="w-44 rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none sm:w-52">
                            </div>
                            <input type="date" v-model="dispatchStartDate" v-on:change="onDispatchDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                            <input type="date" v-model="dispatchEndDate" v-on:change="onDispatchDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">


                            <span
                                class="inline-flex items-center rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light">
                                @{{ dispatchTotal }} total
                            </span>
                        </div>
                    </div>

                    {{-- Dispatch table --}}
                    <div v-if="dispatchesLoading" class="p-4">
                        Loading...
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="border-b border-zinc-100 bg-zinc-50/50">
                                <tr class="text-xs font-semibold text-zinc-500">
                                    <th class="px-4 py-3">Code</th>
                                    <th class="px-4 py-3">Date</th>
                                    <th class="px-4 py-3">Catalog</th>
                                    <th class="px-4 py-3">Salesman</th>
                                    <th class="px-4 py-3">Quantity</th>
                                    <th class="px-4 py-3">Notes</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-zinc-100">
                                <tr v-for="dispatch in dispatches" :key="dispatch.id">
                                    <td class="px-4 py-3">
                                        <span
                                            class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                            @{{ dispatch.code || ('D' + String(dispatch.id).padStart(5, '0')) }}
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap text-xs">
                                        <div class="font-medium text-zinc-700">@{{ formatDate(dispatch.dispatch_date) }}</div>
                                        <div class="text-[11px] text-zinc-400 font-normal">@{{ formatTime(dispatch.dispatch_date) }}</div>
                                    </td>

                                    <td class="px-4 py-3 text-xs">
                                        @{{ dispatch.catalog_name || '—' }}
                                    </td>

                                    <td class="px-4 py-3 text-xs">
                                        @{{ dispatch.salesman_name || '—' }}
                                    </td>

                                    <td class="px-4 py-3 text-xs">
                                        @{{ dispatch.quantity || 0 }} pcs
                                    </td>

                                    <td class="px-4 py-3 text-xs text-zinc-500">
                                        @{{ dispatch.notes || '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                </div>



                <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                </svg>
                            </span>
                            <div>
                                <h2 class="text-sm font-semibold text-zinc-900">Visit History Only</h2>
                                <p class="text-xs text-zinc-400">Field visits for this customer</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">


                            {{-- Search --}}
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                                    <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24"
                                        stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                    </svg>
                                </div>

                                <input type="text" v-model="visitSearch" v-on:input="onVisitSearch"
                                    placeholder="Search code, type or salesman…"
                                    class="w-44 rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none sm:w-52">
                            </div>

                            {{-- Start Date --}}
                            <input type="date" v-model="visitStartDate" v-on:change="onVisitDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                title="Start date">

                            {{-- End Date --}}
                            <input type="date" v-model="visitEndDate" v-on:change="onVisitDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                title="End date">

                            {{-- Total --}}
                            <span
                                class="inline-flex items-center rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light">
                                @{{ visitTotal }} total
                            </span>

                        </div>
                    </div>

                    {{-- Loading --}}
                    <div v-if="visitsLoading" class="space-y-2 p-4">
                        <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100">
                        </div>
                    </div>

                    {{-- Empty --}}
                    <div v-else-if="visits.length === 0" class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                        </span>
                        <p class="text-sm font-semibold text-zinc-700">No visits found</p>
                        <p class="max-w-xs text-xs text-zinc-500">No field visits match your search, or none have been
                            recorded yet.</p>
                    </div>

                    {{-- Table --}}
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                    {{-- <th class="w-9 px-2 py-2.5"></th> --}}
                                    <th class="px-3 py-2.5 sm:px-4">Code</th>
                                    <th class="px-3 py-2.5 sm:px-4">Date</th>
                                    <th class="hidden px-3 py-2.5 sm:px-4 lg:table-cell">Salesman</th>
                                    {{-- <th class="px-3 py-2.5 sm:px-4">Type</th> --}}
                                    {{-- <th class="px-3 py-2.5 sm:px-4">Dispatched</th> --}}
                                    <th class="hidden px-3 py-2.5 sm:px-4 xl:table-cell">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                <template v-for="visit in visits" :key="visit.id">
                                    <tr class="transition hover:bg-brand-gold/[0.04]">
                                        {{-- <td class="py-2.5 pl-2 sm:pl-3">
                                            <button type="button" v-on:click="toggleRow(visit.id)"
                                                class="flex size-6 items-center justify-center rounded-full text-zinc-400 transition hover:bg-zinc-100 hover:text-brand-dark"
                                                :aria-label="isRowExpanded(visit.id) ? 'Collapse details' : 'Expand details'">
                                                <svg class="size-3.5 transition-transform duration-200"
                                                    :class="isRowExpanded(visit.id) ? 'rotate-180' : ''" fill="none"
                                                    viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                </svg>
                                            </button>
                                        </td> --}}
                                        <td class="px-3 py-2.5 sm:px-4">
                                            <span
                                                class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                                @{{ visit.code }}
                                            </span>
                                        </td>
                                        <td
                                            class="px-3 py-2.5 whitespace-nowrap text-xs font-medium text-zinc-700 sm:px-4 sm:text-sm">
                                            <div class="font-medium text-zinc-700">@{{ formatDate(visit.visit_date) }}</div>
                                            <div class="text-[11px] text-zinc-400 font-normal">@{{ formatTime(visit.visit_date) }}
                                            </div>
                                        </td>
                                        <td
                                            class="hidden px-3 py-2.5 text-xs font-medium text-zinc-700 sm:px-4 lg:table-cell sm:text-sm">
                                            @{{ visit.salesman_name || '—' }}
                                        </td>
                                        {{-- <td class="px-3 py-2.5 sm:px-4">
                                            <span
                                                class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-600">
                                                @{{ formatType(visit.visit_type) }}
                                            </span>
                                        </td> --}}
                                        {{-- <td class="px-3 py-2.5 sm:px-4">
                                            <span v-if="visit.dispatches.length"
                                                class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                                                <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                                    stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                                @{{ dispatchSummary(visit.dispatches) }}
                                            </span>
                                            <span v-else
                                                class="inline-flex items-center rounded-full bg-zinc-50 px-2 py-0.5 text-xs font-medium text-zinc-400 ring-1 ring-zinc-100">
                                                None
                                            </span>
                                        </td> --}}
                                        <td
                                            class="hidden max-w-[12rem] truncate px-3 py-2.5 text-xs text-zinc-500 sm:px-4 xl:table-cell">
                                            @{{ visit.notes || '—' }}
                                        </td>
                                    </tr>
                                    <tr v-if="isRowExpanded(visit.id)" class="bg-zinc-50/80">
                                        <td colspan="7" class="px-4 py-3 sm:px-5">
                                            <dl class="mb-3 grid grid-cols-2 gap-x-4 gap-y-2 lg:hidden">
                                                <div>
                                                    <dt
                                                        class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                        Salesman</dt>
                                                    <dd class="mt-0.5 text-sm text-zinc-700">@{{ visit.salesman_name || '—' }}</dd>
                                                </div>
                                                <div class="col-span-2">
                                                    <dt
                                                        class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                        Notes</dt>
                                                    <dd class="mt-0.5 text-sm text-zinc-700">@{{ visit.notes || '—' }}</dd>
                                                </div>
                                            </dl>

                                            <p class="mb-2 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                Catalogs dispatched</p>
                                            <p v-if="!visit.dispatches.length" class="text-xs text-zinc-500">No catalogs
                                                were dispatched during this visit.</p>
                                            <ul v-else class="grid gap-1.5 sm:grid-cols-2">
                                                <li v-for="d in visit.dispatches" :key="d.id"
                                                    class="flex items-center gap-2.5 rounded-xl border border-zinc-200/80 bg-white px-2.5 py-2 shadow-sm shadow-zinc-900/[0.02]">
                                                    <img v-if="d.catalog_image_url" :src="d.catalog_image_url"
                                                        class="size-8 shrink-0 rounded-lg object-cover ring-1 ring-zinc-200"
                                                        alt="">
                                                    <span v-else
                                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400">
                                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24"
                                                            stroke-width="1.8" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                d="M2.25 15.75l5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3 12V6.75A2.25 2.25 0 0 1 5.25 4.5h13.5A2.25 2.25 0 0 1 21 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 17.25V12ZM12.75 8.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                                                        </svg>
                                                    </span>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="truncate text-xs font-semibold text-zinc-800">
                                                            @{{ d.catalog_name || '—' }}</p>
                                                        <p class="font-mono text-xs text-zinc-400">@{{ d.catalog_code }}
                                                        </p>
                                                    </div>
                                                    <span
                                                        class="shrink-0 rounded-md bg-brand-dark/5 px-1.5 py-0.5 text-xs font-bold text-brand-dark">×@{{ d.quantity }}</span>
                                                </li>
                                            </ul>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination --}}
                    <div v-if="!visitsLoading && visitLastPage > 1"
                        class="flex flex-col items-center justify-between gap-2 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                        <p class="text-xs text-zinc-500">Page @{{ visitPage }} of @{{ visitLastPage }}</p>
                        <div class="flex items-center gap-1">
                            <button type="button" v-on:click="goToVisitPage(visitPage - 1)" :disabled="visitPage <= 1"
                                class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15.75 19.5 8.25 12l7.5-7.5" />
                                </svg>
                            </button>
                            <button v-for="p in visitLastPage" :key="p" type="button"
                                v-on:click="goToVisitPage(p)"
                                :class="p === visitPage ? 'bg-brand-dark text-white shadow-sm' :
                                    'text-zinc-600 hover:bg-zinc-100'"
                                class="flex size-7 items-center justify-center rounded-lg text-xs font-semibold transition">
                                @{{ p }}
                            </button>
                            <button type="button" v-on:click="goToVisitPage(visitPage + 1)"
                                :disabled="visitPage >= visitLastPage"
                                class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>


            </div>
        </div>


        {{-- Location update modal --}}
        <div v-if="showLocationModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeLocationModal"></div>
            <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl shadow-zinc-900/20">
                <div class="flex items-center justify-between border-b border-zinc-100 bg-zinc-50/80 px-5 py-4">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">Update location</h3>
                        <p class="text-xs text-zinc-400">Set or clear GPS coordinates</p>
                    </div>
                    <button type="button" v-on:click="closeLocationModal"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <form v-on:submit.prevent="submitLocation">
                    <div class="space-y-3.5 px-5 py-4">
                        <p
                            class="rounded-lg border border-zinc-100 bg-zinc-50 px-3 py-2 text-xs leading-relaxed text-zinc-500">
                            Enter valid GPS coordinates, or clear both fields to remove the location pin.
                        </p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold tracking-wider text-zinc-500 uppercase">Latitude</label>
                                <input type="text" inputmode="decimal" step="any" v-model="locationForm.latitude"
                                    placeholder="e.g. 12.9716000"
                                    class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                    :class="locationErrors.latitude ? 'border-red-400' : ''">
                                <p v-if="locationErrors.latitude" class="mt-1 text-xs text-red-600">
                                    @{{ locationErrors.latitude }}</p>
                            </div>
                            <div>
                                <label
                                    class="mb-1 block text-xs font-semibold tracking-wider text-zinc-500 uppercase">Longitude</label>
                                <input type="text" inputmode="decimal" step="any"
                                    v-model="locationForm.longitude" placeholder="e.g. 77.5946000"
                                    class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                    :class="locationErrors.longitude ? 'border-red-400' : ''">
                                <p v-if="locationErrors.longitude" class="mt-1 text-xs text-red-600">
                                    @{{ locationErrors.longitude }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center justify-between border-t border-zinc-100 bg-zinc-50/50 px-5 py-3.5">
                        <button type="button" v-on:click="clearLocation" :disabled="locationSaving"
                            class="rounded-lg px-3 py-2 text-xs font-medium text-zinc-500 transition hover:bg-zinc-100">
                            Clear
                        </button>
                        <div class="flex gap-2">
                            <button type="button" v-on:click="closeLocationModal"
                                class="rounded-lg px-3 py-2 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100">Cancel</button>
                            <button type="submit" :disabled="locationSaving"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">
                                <svg v-if="locationSaving" class="size-3.5 animate-spin text-brand-gold-light"
                                    fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                                @{{ locationSaving ? 'Saving…' : 'Save location' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Customer photo modal --}}
        <div v-if="showPhotoModal" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/80 p-4 sm:p-6"
            v-on:click.self="closePhotoModal">

            {{-- Close button --}}
            <button type="button" v-on:click="closePhotoModal"
                class="absolute top-4 right-4 z-10 flex size-10 items-center justify-center rounded-full bg-white/10 text-white backdrop-blur-sm transition hover:bg-white/20"
                aria-label="Close photo">

                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>

            {{-- Image container --}}
            <div class="relative flex max-h-[90vh] max-w-[95vw] items-center justify-center" v-on:click.stop>

                <img :src="photoUrl" alt="{{ $customer->shop_name ?? $customer->name }}"
                    class="max-h-[88vh] max-w-full rounded-2xl object-contain shadow-2xl">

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
