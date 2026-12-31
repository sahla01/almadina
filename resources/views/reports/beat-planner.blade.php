@extends('layouts.admin')

@section('title', 'Beat Planner')
@section('subtitle', 'Plan and review daily shop routes for each salesman')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    @vite('resources/js/reports/beat-planner.js')
@endpush

@section('content')
    <div
        id="beat-planner-app"
        class="mx-auto max-w-[1600px] space-y-6"
        data-endpoint="{{ route('report-beat-planner-data') }}"
        data-salesmen='@json($salesmen)'
        v-cloak
    >
        {{-- Banner --}}
        <div class="relative animate-fade-up overflow-hidden rounded-2xl bg-linear-to-br from-brand-dark via-brand-maroon to-brand-darker p-6 shadow-lg shadow-zinc-900/20 sm:p-8">
            <div class="pointer-events-none absolute -top-16 -right-16 size-64 rounded-full bg-brand-gold/10 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-20 -left-10 size-56 rounded-full bg-brand-gold/5 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-xs font-semibold tracking-[0.25em] text-brand-gold-light uppercase">Field Operations</p>
                    <h2 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">Sales Team Beat Planner</h2>
                    <p class="mt-2 max-w-lg text-sm font-light text-zinc-400">
                        Plan and review daily shop routes for each salesman. Shops are customers with map coordinates.
                    </p>
                </div>
                <div class="shrink-0 rounded-xl border border-white/10 bg-white/5 px-5 py-3 text-center">
                    <p class="text-xs font-semibold tracking-[0.2em] text-zinc-400 uppercase">Stops on Map</p>
                    <p class="mt-1 text-3xl font-semibold tracking-tight text-white" v-text="plan.stats.mapped_stops"></p>
                </div>
            </div>
        </div>

        {{-- Error banner --}}
        <div v-if="loadError" class="animate-fade-up flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <x-icon name="exclamation-circle" class="size-5 shrink-0" />
            <span class="flex-1">@{{ loadError }}</span>
            <button type="button" v-on:click="fetchPlan" class="shrink-0 text-xs font-semibold tracking-wide uppercase hover:text-red-900">Try again</button>
        </div>

        {{-- Stat strip --}}
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ([
                ['key' => 'total_stops', 'label' => 'Total Stops', 'icon' => 'flag', 'bg' => 'bg-indigo-500/10 text-indigo-600'],
                ['key' => 'mapped_stops', 'label' => 'Mapped', 'icon' => 'map-pin', 'bg' => 'bg-emerald-500/10 text-emerald-600'],
                ['key' => 'unmapped_stops', 'label' => 'Missing Location', 'icon' => 'exclamation-circle', 'bg' => 'bg-amber-500/10 text-amber-600'],
                ['key' => 'route_distance_km', 'label' => 'Route Distance', 'icon' => 'truck', 'bg' => 'bg-sky-500/10 text-sky-600', 'suffix' => ' km'],
            ] as $i => $tile)
                <div class="animate-fade-up group relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-zinc-900/[0.06]" style="animation-delay: {{ $i * 60 }}ms">
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl {{ $tile['bg'] }} transition duration-300 group-hover:scale-105">
                            <x-icon :name="$tile['icon']" class="size-4.5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-lg font-semibold tracking-tight text-zinc-900">
                                <span v-if="loading && !hasLoadedOnce" class="inline-block h-5 w-10 animate-pulse rounded bg-zinc-100"></span>
                                <span v-else v-text="plan.stats.{{ $tile['key'] }}"></span>{{ $tile['suffix'] ?? '' }}
                            </p>
                            <p class="truncate text-xs font-medium text-zinc-500">{{ $tile['label'] }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Filters + stops / Map --}}
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[340px_1fr]">
            <div class="space-y-6">
                {{-- Filters --}}
                <x-ui.card title="Filters">
                    <div class="space-y-4">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Select Employee</label>
                            <select v-model="filters.salesmanId"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option v-for="salesman in salesmenOptions" :key="salesman.id" :value="salesman.id">
                                    @{{ salesman.name }} (@{{ salesman.employee_code }})
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold tracking-wide text-zinc-500 uppercase">Date</label>
                            <input type="date" v-model="filters.date" :max="today"
                                class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        </div>
                        <button type="button" v-on:click="fetchPlan" :disabled="!filters.salesmanId"
                            class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-black disabled:cursor-not-allowed disabled:opacity-50">
                            <x-icon name="funnel" class="size-4" />
                            Apply Filters
                        </button>
                    </div>
                </x-ui.card>

                {{-- Today's stops --}}
                <x-ui.card :padded="false" class="overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-100 px-6 py-5">
                        <h2 class="text-sm font-semibold text-zinc-900">Today's Stops</h2>
                        <span v-if="plan.salesman" class="inline-flex items-center gap-1.5 rounded-full bg-brand-gold/10 px-2.5 py-1 text-xs font-semibold text-brand-gold">
                            @{{ plan.salesman.name }}
                        </span>
                    </div>

                    <div v-if="loading && !hasLoadedOnce" class="space-y-3 p-6">
                        <div v-for="n in 4" :key="n" class="h-14 animate-pulse rounded-lg bg-zinc-100"></div>
                    </div>

                    <div v-else-if="plan.stops.length === 0" class="flex flex-col items-center gap-3 px-6 py-12 text-center">
                        <span class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-400">
                            <x-icon name="map-pin" class="size-6" />
                        </span>
                        <p class="text-sm font-medium text-zinc-700">No mapped stops found</p>
                        <p class="text-xs text-zinc-500">Add customer visits with coordinates for this date.</p>
                    </div>

                    <ul v-else class="max-h-[420px] divide-y divide-zinc-100 overflow-y-auto">
                        <li v-for="stop in plan.stops" :key="stop.id"
                            v-on:click="focusStop(stop)"
                            class="flex cursor-pointer items-start gap-3 px-6 py-3.5 transition hover:bg-zinc-50"
                            :class="{ 'bg-brand-gold/5': activeStopId === stop.id }">
                            <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                :class="stop.has_location ? 'bg-brand-dark text-brand-gold-light' : 'bg-zinc-100 text-zinc-400'">
                                @{{ stop.sequence }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm font-medium text-zinc-800">@{{ stop.shop_name || stop.customer_name }}</p>
                                    <span class="shrink-0 text-xs text-zinc-400">@{{ stop.time }}</span>
                                </div>
                                <p class="truncate text-xs text-zinc-500">@{{ [stop.address, stop.city].filter(Boolean).join(', ') || 'No address on file' }}</p>
                                <div class="mt-1.5 flex items-center gap-1.5">
                                    <x-ui.badge variant="gold">@{{ stop.visit_type_label }}</x-ui.badge>
                                    <span v-if="!stop.has_location" class="inline-flex items-center gap-1 text-xs font-medium text-amber-600">
                                        <x-icon name="exclamation-circle" class="size-3" />
                                        No location
                                    </span>
                                </div>
                            </div>
                        </li>
                    </ul>
                </x-ui.card>
            </div>

            {{-- Map --}}
            <x-ui.card :padded="false" class="overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-5">
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-brand-dark/10 text-brand-dark">
                            <x-icon name="map-pin" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900">Route Map</h2>
                            <p class="text-xs text-zinc-500">
                                <span v-if="plan.salesman">@{{ plan.salesman.name }} · @{{ plan.date }}</span>
                                <span v-else>Select an employee and date to see the route</span>
                            </p>
                        </div>
                    </div>
                </div>

                <div id="beat-planner-map-wrapper" class="relative bg-white">
                    <button
                        type="button"
                        data-map-fullscreen-toggle
                        aria-label="Toggle fullscreen map"
                        class="absolute top-3 right-3 z-[1000] flex size-9 items-center justify-center rounded-lg bg-white text-zinc-600 shadow-md ring-1 ring-zinc-200 transition hover:bg-zinc-50 hover:text-brand-dark"
                    >
                        <x-icon name="arrows-expand" data-fullscreen-icon="expand" class="size-4" />
                        <x-icon name="arrows-collapse" data-fullscreen-icon="collapse" class="hidden size-4" />
                    </button>
                    <div id="beat-planner-map" class="relative z-0" style="height: 620px; width: 100%;"></div>
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
