@extends('layouts.admin')

@section('title', $routeModel->name)
@section('subtitle', 'Route customers, visit order & directions')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @vite('resources/js/routes-show.js')
@endpush

@section('content')
    @php
        $isActive = (bool) $routeModel->is_active;
        $routeCode = 'RT-'.str_pad((string) $routeModel->id, 3, '0', STR_PAD_LEFT);
        $initials = strtoupper(substr($routeModel->name, 0, 2));
        $mappedCount = (int) ($stats['mapped'] ?? 0);
        $totalCount = (int) ($stats['total'] ?? 0);
        $mappedPct = $totalCount > 0 ? min(100, (int) round(($mappedCount / $totalCount) * 100)) : 0;
    @endphp

    <div
        id="route-show-app"
        class="mx-auto max-w-[1600px] space-y-4"
        data-customers='@json($customersPayload)'
        data-stats='@json($stats)'
        data-route-name="{{ $routeModel->name }}"
        v-cloak
    >
        {{-- Compact identity header --}}
        <div class="animate-fade-up relative overflow-hidden rounded-2xl bg-brand-dark text-white shadow-lg shadow-zinc-900/10">
            <div class="pointer-events-none absolute inset-0"
                 style="background:
                    radial-gradient(ellipse 60% 80% at 0% 100%, rgba(201,162,39,0.22) 0%, transparent 55%),
                    radial-gradient(ellipse 50% 60% at 100% 0%, rgba(201,162,39,0.12) 0%, transparent 50%),
                    linear-gradient(135deg, rgba(255,255,255,0.04) 0%, transparent 40%);">
            </div>

            {{-- Decorative map grid --}}
            <div class="pointer-events-none absolute inset-0 opacity-[0.07]"
                 style="background-image:
                    linear-gradient(rgba(255,255,255,0.35) 1px, transparent 1px),
                    linear-gradient(90deg, rgba(255,255,255,0.35) 1px, transparent 1px);
                    background-size: 28px 28px;">
            </div>

            {{-- Top strip --}}
            <div class="relative z-10 flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-4 py-2.5 sm:px-5">
                <a href="{{ route('routes.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-white/60 transition hover:text-brand-gold-light">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/>
                    </svg>
                    Routes
                </a>
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center gap-1 rounded-full bg-brand-gold/20 px-2 py-0.5 text-xs font-bold tracking-wider text-brand-gold-light uppercase ring-1 ring-brand-gold/25">
                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/>
                        </svg>
                        Route customers
                    </span>
                    <a
                        v-if="googleMapsUrl"
                        :href="googleMapsUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light"
                    >
                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/>
                        </svg>
                        Open in Google Maps
                    </a>
                </div>
            </div>

            {{-- Identity + KPIs --}}
            <div class="relative z-10 p-4 sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-6">
                    <div class="flex min-w-0 flex-1 items-start gap-3.5 sm:items-center sm:gap-4">
                        <div class="relative shrink-0">
                            @if ($routeModel->image_url)
                                <img src="{{ $routeModel->image_url }}" alt=""
                                     class="size-14 rounded-2xl object-cover ring-1 ring-white/15 shadow-lg shadow-black/20 sm:size-16">
                            @else
                                <div class="flex size-14 items-center justify-center rounded-2xl border border-white/15 bg-gradient-to-br from-brand-gold/30 to-brand-gold/10 text-xl font-bold tracking-tight text-brand-gold-light shadow-lg shadow-black/20 sm:size-16 sm:text-2xl">
                                    {{ $initials }}
                                </div>
                            @endif
                            <span class="absolute -right-0.5 -bottom-0.5 size-3.5 rounded-full ring-2 ring-brand-dark {{ $isActive ? 'bg-emerald-400' : 'bg-zinc-400' }}"
                                  title="{{ $isActive ? 'Active' : 'Inactive' }}"></span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
                                <span class="rounded-md bg-brand-gold/20 px-2 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light ring-1 ring-brand-gold/25">
                                    {{ $routeCode }}
                                </span>
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold
                                    {{ $isActive ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-400/30' : 'bg-white/10 text-white/55 ring-1 ring-white/10' }}">
                                    <span class="size-1.5 rounded-full {{ $isActive ? 'bg-emerald-400' : 'bg-white/40' }}"></span>
                                    {{ $isActive ? 'Active' : 'Inactive' }}
                                </span>
                                @if ($routeModel->branch)
                                    <span class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        {{ $routeModel->branch->name }}
                                    </span>
                                @endif
                                <span class="inline-flex items-center gap-1 rounded-full bg-sky-500/20 px-2 py-0.5 text-xs font-medium text-sky-200 ring-1 ring-sky-400/25">
                                    <svg class="size-2.5" fill="currentColor" viewBox="0 0 8 8"><circle cx="4" cy="4" r="3"/></svg>
                                    {{ $mappedCount }}/{{ $totalCount }} geo tagged
                                </span>
                            </div>

                            <h1 class="truncate text-xl font-bold tracking-tight sm:text-2xl">{{ $routeModel->name }}</h1>

                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-white/55">
                                @if ($routeModel->description)
                                    <span class="line-clamp-1 max-w-xl font-medium text-white/70">{{ $routeModel->description }}</span>
                                @else
                                    <span class="font-medium text-white/50">Visit order &amp; driving directions for assigned customers</span>
                                @endif
                                <span class="inline-flex items-center gap-1">
                                    <span class="text-white/30">·</span>
                                    Updated {{ $routeModel->updated_at?->diffForHumans() ?? '—' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- KPI strip --}}
                    <div class="grid w-full grid-cols-2 gap-2 sm:grid-cols-4 lg:w-auto lg:min-w-[28rem] lg:shrink-0">
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Customers</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight">@{{ stats.total }}</p>
                            <p class="text-xs text-white/40">on this route</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Active</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-emerald-300">@{{ stats.active }}</p>
                            <p class="text-xs text-white/40">@{{ stats.inactive }} inactive</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Mapped</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-sky-300">@{{ stats.mapped }}</p>
                            <p class="text-xs text-white/40">{{ $mappedPct }}% with GPS</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Distance</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-brand-gold-light">
                                <span v-if="routing" class="text-base">…</span>
                                <span v-else>@{{ formattedDistance }}</span>
                            </p>
                            <p class="text-xs text-white/40">@{{ orderedStops.length }} stops</p>
                        </div>
                    </div>
                </div>

                {{-- Coverage bar --}}
                <div class="mt-4 rounded-xl border border-white/10 bg-white/[0.05] px-3 py-2.5 backdrop-blur-sm">
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Location coverage</p>
                        <p class="text-xs font-medium tabular-nums text-white/60">
                            <span class="font-bold text-white/90">{{ $mappedCount }}</span>
                            / {{ $totalCount }} mapped
                            <span class="ml-1 text-white/40">({{ $mappedPct }}%)</span>
                        </p>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-white/10">
                        <div class="h-full rounded-full bg-gradient-to-r from-sky-400 to-brand-gold transition-all"
                             style="width: {{ $mappedPct }}%"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Route directions --}}
        <div class="animate-fade-up overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div class="grid grid-cols-1 lg:grid-cols-[340px_1fr] xl:grid-cols-[360px_1fr]">
                {{-- Sidebar --}}
                <div class="flex flex-col border-b border-zinc-100 lg:border-r lg:border-b-0">
                    <div class="border-b border-zinc-100 bg-zinc-50/60 px-4 py-4 sm:px-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-2.5">
                                <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-dark text-brand-gold-light shadow-sm">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z"/>
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <h2 class="text-sm font-semibold text-zinc-900">Route directions</h2>
                                    <p class="mt-0.5 text-xs leading-relaxed text-zinc-500">
                                        Pick a start stop — nearest-neighbour order, then live driving directions.
                                    </p>
                                </div>
                            </div>
                            <span
                                v-if="routing"
                                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-sky-50 px-2 py-1 text-xs font-bold tracking-wide text-sky-700 ring-1 ring-sky-100"
                            >
                                <svg class="size-3 animate-spin" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182"/>
                                </svg>
                                Routing
                            </span>
                        </div>

                        <div class="mt-4">
                            <label class="mb-1.5 block text-xs font-semibold tracking-wider text-zinc-400 uppercase">Start from</label>
                            <select
                                v-model="startCustomerId"
                                v-on:change="rebuildRoute"
                                class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2.5 text-xs font-medium text-zinc-700 shadow-sm transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                            >
                                <option v-if="mappedCustomers.length === 0" :value="null">No mapped customers</option>
                                <option v-for="c in mappedCustomers" :key="c.id" :value="c.id">
                                    @{{ c.name }} (@{{ c.code }})
                                </option>
                            </select>
                        </div>

                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <div class="relative overflow-hidden rounded-xl border border-zinc-100 bg-gradient-to-br from-zinc-50 to-white px-3 py-2.5">
                                <div class="pointer-events-none absolute -top-4 -right-4 size-12 rounded-full bg-sky-400/10"></div>
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Stops</p>
                                <p class="mt-0.5 text-xl font-bold tabular-nums text-zinc-900">@{{ orderedStops.length }}</p>
                            </div>
                            <div class="relative overflow-hidden rounded-xl border border-sky-100 bg-gradient-to-br from-sky-50 to-white px-3 py-2.5">
                                <div class="pointer-events-none absolute -top-4 -right-4 size-12 rounded-full bg-sky-400/15"></div>
                                <p class="text-xs font-semibold tracking-wider text-sky-500/80 uppercase">Distance</p>
                                <p class="mt-0.5 text-xl font-bold tabular-nums text-sky-700">
                                    <span v-if="routing">…</span>
                                    <span v-else>@{{ formattedDistance }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <a
                                v-if="googleMapsUrl"
                                :href="googleMapsUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-brand-dark px-3 py-2.5 text-xs font-semibold text-brand-gold-light shadow-sm transition hover:bg-brand-darker"
                            >
                                <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z"/></svg>
                                Open in Google Maps
                            </a>
                            <button
                                type="button"
                                v-on:click="rebuildRoute"
                                :disabled="mappedCustomers.length === 0 || routing"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 py-2.5 text-xs font-semibold text-zinc-600 shadow-sm transition hover:border-zinc-300 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <svg class="size-3.5" :class="{ 'animate-spin': routing }" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182"/>
                                </svg>
                                Rebuild
                            </button>
                        </div>

                        <p v-if="routeError" class="mt-3 flex items-start gap-1.5 rounded-lg border border-amber-200/80 bg-amber-50 px-2.5 py-2 text-xs font-medium text-amber-700">
                            <svg class="mt-0.5 size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/>
                            </svg>
                            <span>@{{ routeError }}</span>
                        </p>
                    </div>

                    {{-- Ordered stops timeline --}}
                    <div class="max-h-[420px] flex-1 overflow-y-auto lg:max-h-[520px]">
                        <div v-if="orderedStops.length === 0" class="flex flex-col items-center gap-2.5 px-4 py-12 text-center">
                            <span class="flex size-12 items-center justify-center rounded-2xl bg-gradient-to-br from-zinc-100 to-zinc-50 text-zinc-400 ring-1 ring-zinc-200/80">
                                <x-icon name="map-pin" class="size-5" />
                            </span>
                            <p class="text-sm font-semibold text-zinc-700">No mapped stops</p>
                            <p class="max-w-[240px] text-xs leading-relaxed text-zinc-500">
                                Assign GPS coordinates to customers on this route to build directions and a visit order.
                            </p>
                        </div>

                        <div v-else class="px-3 py-3 sm:px-4">
                            <p class="mb-2.5 px-1 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                Visit order · @{{ orderedStops.length }} stops
                            </p>
                            <ol class="relative space-y-0">
                                <li
                                    v-for="(stop, index) in orderedStops"
                                    :key="stop.id"
                                    class="relative flex gap-3 pb-3 last:pb-0"
                                >
                                    {{-- Timeline rail --}}
                                    <div class="relative flex w-8 shrink-0 flex-col items-center">
                                        <span
                                            class="relative z-10 flex size-8 items-center justify-center rounded-full text-xs font-bold text-white shadow-md ring-2 ring-white"
                                            :class="markerClass(stop)"
                                        >
                                            @{{ stop.sequence }}
                                        </span>
                                        <span
                                            v-if="index < orderedStops.length - 1"
                                            class="absolute top-8 bottom-0 w-0.5 bg-gradient-to-b from-zinc-200 to-zinc-100"
                                        ></span>
                                    </div>

                                    <button
                                        type="button"
                                        v-on:click="focusStop(stop)"
                                        class="min-w-0 flex-1 rounded-xl border px-3 py-2.5 text-left transition"
                                        :class="activeStopId === stop.id
                                            ? 'border-sky-200 bg-sky-50/80 shadow-sm shadow-sky-900/5 ring-1 ring-sky-100'
                                            : 'border-zinc-100 bg-zinc-50/50 hover:border-zinc-200 hover:bg-white hover:shadow-sm'"
                                    >
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-semibold text-zinc-800">@{{ stop.name }}</p>
                                                <p class="mt-0.5 truncate text-xs text-zinc-500">
                                                    <span class="font-mono">@{{ stop.code }}</span>
                                                    <span v-if="stop.phone"> · @{{ stop.phone }}</span>
                                                </p>
                                            </div>
                                            <svg class="mt-0.5 size-3.5 shrink-0 text-zinc-300" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                                            </svg>
                                        </div>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span
                                                v-if="stop.sequence === 1"
                                                class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-1.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100"
                                            >
                                                <span class="size-1 rounded-full bg-emerald-500"></span>
                                                Starting point
                                            </span>
                                            <span
                                                v-else-if="stop.sequence === orderedStops.length"
                                                class="inline-flex items-center gap-1 rounded-md bg-red-50 px-1.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-100"
                                            >
                                                <span class="size-1 rounded-full bg-red-500"></span>
                                                Final stop · @{{ formatKm(stop.distance_from_previous_km) }}
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-1.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-sky-100"
                                            >
                                                → @{{ formatKm(stop.distance_from_previous_km) }} from previous
                                            </span>
                                            <span
                                                v-if="stop.city"
                                                class="truncate text-xs font-medium text-zinc-400"
                                            >@{{ stop.city }}</span>
                                        </div>
                                    </button>
                                </li>
                            </ol>
                        </div>

                        <div v-if="unmappedCustomers.length > 0" class="border-t border-amber-100/80 bg-gradient-to-br from-amber-50/70 to-orange-50/30 px-4 py-3.5 sm:px-5">
                            <div class="mb-2 flex items-center gap-2">
                                <span class="flex size-6 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                                    </svg>
                                </span>
                                <p class="text-xs font-semibold tracking-wider text-amber-800/80 uppercase">
                                    Missing location · @{{ unmappedCustomers.length }}
                                </p>
                            </div>
                            <ul class="space-y-1">
                                <li
                                    v-for="c in unmappedCustomers"
                                    :key="'u-'+c.id"
                                    class="flex items-center gap-2 rounded-lg bg-white/60 px-2.5 py-1.5 text-xs text-zinc-600 ring-1 ring-amber-100/60"
                                >
                                    <span class="size-1.5 shrink-0 rounded-full bg-amber-400"></span>
                                    <span class="min-w-0 truncate font-medium text-zinc-700">@{{ c.name }}</span>
                                    <span class="shrink-0 font-mono text-zinc-400">@{{ c.code }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                {{-- Map --}}
                <div id="route-directions-map-wrapper" class="relative min-h-[360px] bg-zinc-100 lg:min-h-[560px]">
                    <div class="pointer-events-none absolute inset-x-0 top-0 z-[500] h-10 bg-gradient-to-b from-white/40 to-transparent"></div>

                    <div class="absolute top-3 left-3 z-[1000] flex flex-wrap items-center gap-1.5">
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/95 px-2.5 py-1.5 text-xs font-semibold text-zinc-700 shadow-md ring-1 ring-zinc-200/80 backdrop-blur-sm">
                            <span class="size-2 rounded-full bg-emerald-500"></span>
                            Start
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/95 px-2.5 py-1.5 text-xs font-semibold text-zinc-700 shadow-md ring-1 ring-zinc-200/80 backdrop-blur-sm">
                            <span class="size-2 rounded-full bg-blue-600"></span>
                            Stops
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/95 px-2.5 py-1.5 text-xs font-semibold text-zinc-700 shadow-md ring-1 ring-zinc-200/80 backdrop-blur-sm">
                            <span class="size-2 rounded-full bg-red-500"></span>
                            End
                        </span>
                    </div>

                    <button
                        type="button"
                        data-map-fullscreen-toggle
                        aria-label="Toggle fullscreen map"
                        class="absolute top-3 right-3 z-[1000] flex size-9 items-center justify-center rounded-xl bg-white/95 text-zinc-600 shadow-md ring-1 ring-zinc-200/80 backdrop-blur-sm transition hover:bg-white hover:text-brand-dark"
                    >
                        <x-icon name="arrows-expand" data-fullscreen-icon="expand" class="size-4" />
                        <x-icon name="arrows-collapse" data-fullscreen-icon="collapse" class="hidden size-4" />
                    </button>

                    <div id="route-directions-map" class="relative z-0 h-full min-h-[360px] w-full lg:min-h-[560px]" style="height: 560px;"></div>
                </div>
            </div>
        </div>

        {{-- Customers table --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">
                <div class="flex items-center gap-2.5">
                    <span class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z"/>
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Route customers</h2>
                        <p class="text-xs text-zinc-400">All shops assigned to this route</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light">
                    @{{ filteredCustomers.length }} shown
                </span>
            </div>

            <div class="border-b border-zinc-100 px-4 py-3 sm:px-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative min-w-0 flex-1 sm:max-w-md">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input
                            type="text"
                            v-model="tableSearch"
                            placeholder="Search by shop, code, phone, or contact…"
                            class="w-full rounded-xl border border-zinc-200 bg-white py-2 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 shadow-sm transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                        >
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="tableStatus"
                            class="rounded-xl border border-zinc-200 bg-white px-2.5 py-2 text-xs font-medium text-zinc-700 shadow-sm transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                        >
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div v-if="filteredCustomers.length === 0" class="flex flex-col items-center gap-2.5 px-6 py-14 text-center">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-gradient-to-br from-zinc-100 to-zinc-50 text-zinc-400 ring-1 ring-zinc-200/80">
                    <x-icon name="users" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No customers found</p>
                <p class="max-w-xs text-xs leading-relaxed text-zinc-500">
                    @{{ customers.length === 0 ? 'No customers are assigned to this route yet.' : 'Try adjusting your search or filters.' }}
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="px-3 py-2.5 sm:px-4">Customer</th>
                            <th class="hidden px-3 py-2.5 sm:table-cell">Customer code</th>
                            <th class="hidden px-3 py-2.5 md:table-cell">Contact</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Phone</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell">Group</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">City</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="c in filteredCustomers" :key="c.id" class="group transition hover:bg-brand-gold/[0.04]">
                            <td class="px-3 py-3 sm:px-4">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-50 to-sky-100/80 text-xs font-bold tracking-wide text-sky-700 ring-1 ring-sky-100 shadow-sm">
                                        @{{ initials(c.name) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-zinc-800 sm:text-sm">@{{ c.name }}</p>
                                        <p class="truncate text-xs text-zinc-400 sm:hidden">@{{ c.code }}</p>
                                        <p v-if="c.shop_name" class="hidden truncate text-xs text-zinc-400 sm:block">@{{ c.shop_name }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden px-3 py-3 font-mono text-xs text-zinc-600 sm:table-cell">@{{ c.code }}</td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 md:table-cell">@{{ c.contact_person || '—' }}</td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell">
                                <a v-if="c.phone" :href="'tel:' + c.phone" class="font-medium transition hover:text-brand-gold">@{{ c.phone }}</a>
                                <span v-else>—</span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 xl:table-cell">
                                <span v-if="c.group" class="inline-flex rounded-md bg-zinc-50 px-1.5 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-zinc-100">@{{ c.group }}</span>
                                <span v-else>—</span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell">
                                <span class="inline-flex items-center gap-1.5">
                                    @{{ c.city || '—' }}
                                    <span
                                        v-if="c.has_location"
                                        class="inline-flex items-center gap-0.5 rounded-full bg-sky-50 px-1.5 py-0.5 text-xs font-bold tracking-wide text-sky-700 ring-1 ring-sky-100 uppercase"
                                        title="GPS available"
                                    >
                                        <span class="size-1 rounded-full bg-sky-500"></span>
                                        GPS
                                    </span>
                                    <span
                                        v-else
                                        class="size-1.5 rounded-full bg-amber-400"
                                        title="No GPS"
                                    ></span>
                                </span>
                            </td>
                            <td class="px-3 py-3">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="c.status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80' : 'bg-zinc-100 text-zinc-500 ring-1 ring-zinc-200/80'"
                                >
                                    <span class="size-1.5 rounded-full" :class="c.status === 'active' ? 'bg-emerald-500' : 'bg-zinc-400'"></span>
                                    @{{ c.status === 'active' ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex items-center justify-end">
                                    <a
                                        :href="c.show_url"
                                        class="inline-flex items-center gap-1 rounded-lg border border-transparent px-2 py-1.5 text-xs font-semibold text-zinc-500 opacity-70 transition group-hover:opacity-100 hover:border-sky-100 hover:bg-sky-50 hover:text-sky-700"
                                        aria-label="View customer"
                                    >
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                        </svg>
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="filteredCustomers.length > 0" class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 bg-zinc-50/40 px-4 py-2.5 sm:px-5">
                <p class="text-xs text-zinc-500">
                    Showing <span class="font-semibold tabular-nums text-zinc-700">@{{ filteredCustomers.length }}</span>
                    of <span class="font-semibold tabular-nums text-zinc-700">@{{ customers.length }}</span> customers
                </p>
                <div class="flex items-center gap-3 text-xs text-zinc-400">
                    <span class="inline-flex items-center gap-1">
                        <span class="size-1.5 rounded-full bg-sky-500"></span>
                        GPS mapped
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <span class="size-1.5 rounded-full bg-amber-400"></span>
                        Missing GPS
                    </span>
                </div>
            </div>
        </div>
    </div>
@endsection
