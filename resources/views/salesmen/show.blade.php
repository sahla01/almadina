@extends('layouts.admin')

@section('title', $salesman->user->name)
@section('subtitle', 'Salesman profile, targets & visit history')

@push('head')
    @vite('resources/js/salesmen-show.js')
@endpush

@section('content')
    @php
        $initials = strtoupper(substr($salesman->user->name, 0, 2));
        $lastVisit = $stats['last_visit_date'] ? \Illuminate\Support\Carbon::parse($stats['last_visit_date']) : null;
        $visitTypeCount = $stats['visit_types']->count();
        $customersCount = $stats['customers_count'];
        $catalogsDispatched = $stats['catalogs_dispatched'];
        $customersProgress =
            $salesman->target_customers > 0
                ? min(100, (int) round(($customersCount / $salesman->target_customers) * 100))
                : 0;
        $visitsProgress =
            $salesman->target_visits > 0
                ? min(100, (int) round(($stats['total_visits'] / $salesman->target_visits) * 100))
                : 0;
        $catalogsProgress =
            $salesman->target_catalogs > 0
                ? min(100, (int) round(($catalogsDispatched / $salesman->target_catalogs) * 100))
                : 0;
        $isActive = (bool) $salesman->is_active;
    @endphp

    <div id="salesman-show-app" class="mx-auto max-w-[1600px] space-y-4" data-salesman-id="{{ $salesman->id }}"
        data-salesman-name="{{ $salesman->user->name }}" data-employee-code="{{ $salesman->employee_code }}"
        data-visits-url="{{ route('salesmen.visits.data', $salesman) }}"
        data-dispatches-url="{{ route('salesmen.dispatches.data', $salesman) }}"
        data-history-pdf-url="{{ route('salesmen.history.pdf', $salesman) }}"
        data-customers-url="{{ route('salesmen.customers.data', $salesman) }}"
        data-transfer-url="{{ route('salesmen.customers.transfer', $salesman) }}"
        data-transfer-salesmen='@json($transferSalesmen)' data-transfer-branches='@json($transferBranches)'
        data-default-transfer-branch-id="{{ $salesman->branch_id }}" data-allocations='@json($allocations)'
        v-cloak>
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
                <a href="{{ route('salesmen.index') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-white/60 transition hover:text-brand-gold-light">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                    Salesmen
                </a>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($salesman->user->phone)
                        <a href="tel:{{ $salesman->user->phone }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 6.75Z" />
                            </svg>
                            Call
                        </a>
                    @endif
                    @if ($salesman->user->email)
                        <a href="mailto:{{ $salesman->user->email }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                            </svg>
                            Email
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

                                @if ($salesman->user->avatar_path)
                                    <img src="{{ asset('storage/' . $salesman->user->avatar_path) }}"
                                        alt="{{ $salesman->user->name }}" class="size-full object-cover">
                                @else
                                    {{ $initials }}
                                @endif

                            </div>
                            <span
                                class="absolute -right-0.5 -bottom-0.5 size-3.5 rounded-full ring-2 ring-brand-dark {{ $isActive ? 'bg-emerald-400' : 'bg-zinc-400' }}"
                                title="{{ $isActive ? 'Active' : 'Inactive' }}"></span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
                                <span
                                    class="rounded-md bg-brand-gold/20 px-2 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light ring-1 ring-brand-gold/25">
                                    {{ $salesman->employee_code }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold
                                    {{ $isActive ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-400/30' : 'bg-white/10 text-white/55 ring-1 ring-white/10' }}">
                                    <span
                                        class="size-1.5 rounded-full {{ $isActive ? 'bg-emerald-400' : 'bg-white/40' }}"></span>
                                    {{ $isActive ? 'Active' : 'Inactive' }}
                                </span>
                                @if ($salesman->branch)
                                    <span
                                        class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        {{ $salesman->branch->name }}
                                    </span>
                                @endif
                                @if ($salesman->country)
                                    <span
                                        class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        {{ $salesman->country->name }}
                                    </span>
                                @endif
                            </div>

                            <h1 class="truncate text-xl font-bold tracking-tight sm:text-2xl">{{ $salesman->user->name }}
                            </h1>

                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-white/55">
                                @if ($salesman->user->email)
                                    <span class="inline-flex min-w-0 items-center gap-1 truncate font-medium text-white/70">
                                        <svg class="size-3 shrink-0 opacity-70" fill="none" viewBox="0 0 24 24"
                                            stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                                        </svg>
                                        <span class="truncate">{{ $salesman->user->email }}</span>
                                    </span>
                                @endif
                                @if ($salesman->user->phone)
                                    <span class="inline-flex items-center gap-1">
                                        @if ($salesman->user->email)
                                            <span class="text-white/30">·</span>
                                        @endif
                                        {{ $salesman->user->phone }}
                                    </span>
                                @endif
                                @if ($salesman->hire_date)
                                    <span class="inline-flex items-center gap-1">
                                        <span class="text-white/30">·</span>
                                        Hired {{ $salesman->hire_date->format('M j, Y') }}
                                        <span
                                            class="text-white/40">({{ $salesman->hire_date->diffForHumans(null, true) }})</span>
                                    </span>
                                @endif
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
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Customers</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-sky-300">
                                {{ number_format($customersCount) }}</p>
                            <p class="text-xs text-white/40">of {{ number_format($salesman->target_customers) }} target</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Catalogs</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-brand-gold-light">
                                {{ number_format($catalogsDispatched) }}</p>
                            <p class="text-xs text-white/40">of {{ number_format($salesman->target_catalogs) }} target</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Last visit</p>
                            <p class="mt-0.5 text-lg font-bold leading-tight">
                                {{ $lastVisit ? $lastVisit->format('M j') : '—' }}
                            </p>
                            <p class="truncate text-xs text-white/40">
                                {{ $lastVisit ? $lastVisit->diffForHumans() : 'No visits yet' }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Weekly beat plan (read-only) --}}
        @php
            $todayIso = (int) now()->dayOfWeekIso; // 1=Mon … 7=Sun
            $assignmentsByDay = $salesman->weeklyRoutes->keyBy('day_of_week');
            $assignedDaysCount = $assignmentsByDay->count();
            $todayAssignment = $assignmentsByDay->get($todayIso);
            $dayStyles = [
                1 => ['dot' => 'bg-sky-500', 'text' => 'text-sky-700', 'soft' => 'from-sky-50'],
                2 => ['dot' => 'bg-cyan-500', 'text' => 'text-cyan-700', 'soft' => 'from-cyan-50'],
                3 => ['dot' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'soft' => 'from-emerald-50'],
                4 => ['dot' => 'bg-violet-500', 'text' => 'text-violet-700', 'soft' => 'from-violet-50'],
                5 => ['dot' => 'bg-amber-500', 'text' => 'text-amber-700', 'soft' => 'from-amber-50'],
                6 => ['dot' => 'bg-rose-500', 'text' => 'text-rose-700', 'soft' => 'from-rose-50'],
                7 => ['dot' => 'bg-zinc-400', 'text' => 'text-zinc-600', 'soft' => 'from-zinc-50'],
            ];
            $dayFullNames = [
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
                7 => 'Sunday',
            ];
        @endphp
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-100 bg-gradient-to-r from-sky-50/80 via-white to-violet-50/50 px-4 py-3.5 sm:px-5">
                <div class="flex min-w-0 items-start gap-2.5">
                    <span
                        class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-500 text-white shadow-sm shadow-sky-500/25">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-bold tracking-[0.16em] text-sky-600/80 uppercase">Weekly route assignment
                        </p>
                        <h2 class="mt-0.5 text-base font-semibold text-zinc-900">Beat plan</h2>
                        <p class="mt-0.5 text-xs text-zinc-500">
                            {{ $assignedDaysCount }}/7 days covered
                            @if ($todayAssignment?->route)
                                · Today: <span
                                    class="font-semibold text-zinc-700">{{ $todayAssignment->route->name }}</span>
                            @else
                                · Today off
                            @endif
                        </p>
                    </div>
                </div>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light shadow-sm">
                    <span class="size-1.5 animate-pulse rounded-full bg-brand-gold-light"></span>
                    Today · {{ $dayFullNames[$todayIso] }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-4 sm:p-4 lg:grid-cols-7">
                @foreach (\App\Models\SalesmanWeeklyRoute::DAY_LABELS as $dayKey => $dayLabel)
                    @php
                        $style = $dayStyles[$dayKey];
                        $isToday = $dayKey === $todayIso;
                        $assignment = $assignmentsByDay->get($dayKey);
                        $routeModel = $assignment?->route;
                        $routeCode = $routeModel
                            ? 'RT-' . str_pad((string) $routeModel->id, 3, '0', STR_PAD_LEFT)
                            : null;
                    @endphp
                    <div @class([
                        'relative flex flex-col gap-2 rounded-2xl border p-3 transition',
                        'border-brand-gold/50 bg-gradient-to-b from-brand-gold/15 via-amber-50/80 to-white shadow-md shadow-brand-gold/10 ring-2 ring-brand-gold/40' => $isToday,
                        'border-zinc-100 bg-gradient-to-b to-white shadow-sm shadow-zinc-900/[0.02] ' .
                        $style['soft'] => !$isToday && $routeModel,
                        'border-dashed border-zinc-200 bg-zinc-50/60' => !$isToday && !$routeModel,
                    ])>
                        @if ($isToday)
                            <span
                                class="absolute -top-2 left-1/2 -translate-x-1/2 rounded-full bg-brand-dark px-2 py-0.5 text-xs font-bold tracking-wider text-brand-gold-light uppercase shadow-sm">
                                Today
                            </span>
                        @endif

                        <div class="flex items-center justify-between gap-1.5 {{ $isToday ? 'mt-1' : '' }}">
                            <div class="flex items-center gap-1.5">
                                <span @class([
                                    'size-2 rounded-full ring-2 ring-white',
                                    $isToday ? 'bg-brand-gold' : $style['dot'],
                                ])></span>
                                <div>
                                    <p @class([
                                        'text-xs font-bold',
                                        $isToday ? 'text-brand-dark' : $style['text'],
                                    ])>
                                        {{ $dayLabel }}
                                    </p>
                                    <p class="hidden text-xs font-medium text-zinc-400 sm:block lg:hidden xl:block">
                                        {{ $dayFullNames[$dayKey] }}
                                    </p>
                                </div>
                            </div>
                            @if ($routeModel)
                                <span
                                    class="flex size-6 items-center justify-center rounded-lg bg-white/80 text-emerald-600 ring-1 ring-emerald-100">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                </span>
                            @else
                                <span
                                    class="flex size-6 items-center justify-center rounded-lg bg-white/60 text-zinc-300 ring-1 ring-zinc-100">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                    </svg>
                                </span>
                            @endif
                        </div>

                        @if ($routeModel)
                            <a href="{{ route('routes.show', $routeModel) }}"
                                class="group min-w-0 rounded-xl border border-white/80 bg-white/90 px-2.5 py-2 shadow-sm transition hover:border-brand-gold/40 hover:bg-white hover:shadow-md">
                                <p class="truncate text-xs font-semibold text-zinc-800 group-hover:text-brand-dark">
                                    {{ $routeModel->name }}
                                </p>
                                <p
                                    class="mt-0.5 font-mono text-xs font-bold tracking-wide text-zinc-400 group-hover:text-brand-gold">
                                    {{ $routeCode }}
                                </p>
                            </a>
                        @else
                            <div class="rounded-xl border border-dashed border-zinc-200/80 bg-white/50 px-2.5 py-2">
                                <p class="text-xs font-medium text-zinc-400">Off</p>
                                <p class="mt-0.5 text-xs text-zinc-300">No route</p>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="border-t border-zinc-100 px-4 py-2.5 sm:px-5">
                <p class="flex items-start gap-1.5 text-xs leading-relaxed text-zinc-400">
                    <svg class="mt-0.5 size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                    <span>Weekly beat plan for this salesman. Edit assignments from the salesmen list when creating or
                        updating a profile.</span>
                </p>
            </div>
        </div>

        {{-- Main grid --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">

            {{-- LEFT: profile stack --}}
            <div class="space-y-4 xl:col-span-4">

                {{-- Profile + contact --}}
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
                                <p class="text-xs text-zinc-400">Contact, assignment & tenure</p>
                            </div>
                        </div>
                    </div>

                    <div class="p-4">
                        <div class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Phone</p>
                                @if ($salesman->user->phone)
                                    <a href="tel:{{ $salesman->user->phone }}"
                                        class="mt-0.5 block truncate text-sm font-semibold text-zinc-800 transition hover:text-brand-gold">{{ $salesman->user->phone }}</a>
                                @else
                                    <p class="mt-0.5 text-sm font-semibold text-zinc-800">—</p>
                                @endif
                            </div>
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Employee code</p>
                                <p class="mt-0.5 font-mono text-sm font-semibold text-zinc-800">
                                    {{ $salesman->employee_code }}</p>
                            </div>
                            <div class="rounded-xl border border-zinc-100 bg-zinc-50/80 px-3 py-2.5 sm:col-span-2">
                                <p class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Email</p>
                                @if ($salesman->user->email)
                                    <a href="mailto:{{ $salesman->user->email }}"
                                        class="mt-0.5 block truncate text-sm font-semibold text-zinc-800 transition hover:text-brand-gold">{{ $salesman->user->email }}</a>
                                @else
                                    <p class="mt-0.5 text-sm font-semibold text-zinc-800">—</p>
                                @endif
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 gap-x-3 gap-y-2.5 border-t border-zinc-100 pt-3">
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Country</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $salesman->country?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Branch</dt>
                                <dd class="mt-0.5 truncate text-sm font-medium text-zinc-800">
                                    {{ $salesman->branch?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Areas</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-800">
                                    {{ $salesman->areas->pluck('name')->join(', ') ?: '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Hire date</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-800">
                                    {{ $salesman->hire_date?->format('M j, Y') ?? '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold tracking-wider text-zinc-400 uppercase">Status</dt>
                                <dd class="mt-0.5">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold
                                        {{ $isActive ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100' : 'bg-zinc-100 text-zinc-600 ring-1 ring-zinc-200' }}">
                                        <span
                                            class="size-1.5 rounded-full {{ $isActive ? 'bg-emerald-500' : 'bg-zinc-400' }}"></span>
                                        {{ $isActive ? 'Active' : 'Inactive' }}
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                {{-- Targets progress --}}
                <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-brand-gold/15 text-brand-gold">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">Targets</h3>
                                <p class="text-xs text-zinc-400">Progress vs assigned goals</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3.5 p-4">
                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-zinc-700">Customers</p>
                                <p class="text-xs font-medium tabular-nums text-zinc-500">
                                    <span class="font-bold text-zinc-800">{{ number_format($customersCount) }}</span>
                                    / {{ number_format($salesman->target_customers) }}
                                    <span class="ml-1 text-zinc-400">({{ $customersProgress }}%)</span>
                                </p>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-sky-500 transition-all"
                                    style="width: {{ $customersProgress }}%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-zinc-700">Visits</p>
                                <p class="text-xs font-medium tabular-nums text-zinc-500">
                                    <span
                                        class="font-bold text-zinc-800">{{ number_format($stats['total_visits']) }}</span>
                                    / {{ number_format($salesman->target_visits) }}
                                    <span class="ml-1 text-zinc-400">({{ $visitsProgress }}%)</span>
                                </p>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-emerald-500 transition-all"
                                    style="width: {{ $visitsProgress }}%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-zinc-700">Catalogs dispatched</p>
                                <p class="text-xs font-medium tabular-nums text-zinc-500">
                                    <span class="font-bold text-zinc-800">{{ number_format($catalogsDispatched) }}</span>
                                    / {{ number_format($salesman->target_catalogs) }}
                                    <span class="ml-1 text-zinc-400">({{ $catalogsProgress }}%)</span>
                                </p>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-brand-gold transition-all"
                                    style="width: {{ $catalogsProgress }}%"></div>
                            </div>
                        </div>

                        {{-- @if ($stats['visit_types']->isNotEmpty())
                            <div class="border-t border-zinc-100 pt-3">
                                <p class="mb-2 text-xs font-semibold tracking-wider text-zinc-400 uppercase">Visit mix</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($stats['visit_types'] as $type => $count)
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-100 bg-zinc-50 px-2 py-1 text-xs font-medium text-zinc-600">
                                            <span class="capitalize">{{ str_replace('_', ' ', $type) }}</span>
                                            <span
                                                class="rounded-md bg-white px-1.5 py-0.5 font-bold tabular-nums text-zinc-800 ring-1 ring-zinc-100">{{ $count }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif --}}
                    </div>
                </div>

                {{-- Tips (fills left-column space under Targets) --}}
                @php
                    $remainingAllocated = (int) ($stats['remaining_qty_total'] ?? 0);
                    $allocatedTotal = (int) ($stats['allocated_qty_total'] ?? 0);
                    $daysSinceVisit = $lastVisit ? (int) $lastVisit->diffInDays(now()) : null;
                    $tips = [];

                    if (!$isActive) {
                        $tips[] = [
                            'tone' => 'zinc',
                            'title' => 'Inactive profile',
                            'body' =>
                                'This salesman is inactive. Reactivate from the salesmen list before assigning new customers or catalog stock.',
                        ];
                    }

                    if ($daysSinceVisit === null) {
                        $tips[] = [
                            'tone' => 'amber',
                            'title' => 'No field visits yet',
                            'body' =>
                                'Visit history is empty. Once the salesman logs visits on the mobile app, they will appear in the panel on the right.',
                        ];
                    } elseif ($daysSinceVisit >= 14) {
                        $tips[] = [
                            'tone' => 'amber',
                            'title' => 'Quiet in the field',
                            'body' => "Last visit was {$daysSinceVisit} days ago. Check the beat plan and follow up if coverage is expected this week.",
                        ];
                    }

                    if ($customersProgress < 50 && $salesman->target_customers > 0) {
                        $tips[] = [
                            'tone' => 'sky',
                            'title' => 'Customer target lagging',
                            'body' => "Assigned shops are at {$customersProgress}% of target. Review routes and transfer capacity from over-assigned colleagues if needed.",
                        ];
                    }

                    if ($remainingAllocated > 0) {
                        $tips[] = [
                            'tone' => 'violet',
                            'title' => 'Catalog stock on hand',
                            'body' =>
                                number_format($remainingAllocated) .
                                ' catalog unit' .
                                ($remainingAllocated === 1 ? '' : 's') .
                                ' remain allocated. Track dispatches in Visit history and remaining balances below.',
                        ];
                    } elseif ($allocatedTotal === 0) {
                        $tips[] = [
                            'tone' => 'violet',
                            'title' => 'No catalog allocation',
                            'body' =>
                                'Allocate stock from Catalog Allocations so this salesman can dispatch catalogs during visits.',
                            'href' => route('catalog-allocations.assign', ['salesman_id' => $salesman->id]),
                            'link' => 'Assign catalogs',
                        ];
                    }

                    if ($visitsProgress >= 100 && $salesman->target_visits > 0) {
                        $tips[] = [
                            'tone' => 'emerald',
                            'title' => 'Visit target met',
                            'body' =>
                                'Field visits have reached the assigned goal. Review visit mix and catalog dispatch quality for the next period.',
                        ];
                    }

                    if (count($tips) < 3) {
                        $tips[] = [
                            'tone' => 'sky',
                            'title' => 'Transfer customers in bulk',
                            'body' =>
                                'Select assigned customers below, then Transfer to reassign shops to another active salesman without losing visit history.',
                        ];
                    }

                    if (count($tips) < 3) {
                        $tips[] = [
                            'tone' => 'emerald',
                            'title' => 'Weekly beat plan',
                            'body' =>
                                'Today’s route is highlighted above. Edit day-wise routes from the salesmen list when creating or updating this profile.',
                        ];
                    }

                    $tips = array_slice($tips, 0, 4);

                    $tipTone = [
                        'amber' => [
                            'icon_bg' => 'bg-amber-50 text-amber-600 ring-amber-100',
                            'dot' => 'bg-amber-400',
                            'link' => 'text-amber-700 hover:text-amber-800',
                        ],
                        'sky' => [
                            'icon_bg' => 'bg-sky-50 text-sky-600 ring-sky-100',
                            'dot' => 'bg-sky-400',
                            'link' => 'text-sky-700 hover:text-sky-800',
                        ],
                        'violet' => [
                            'icon_bg' => 'bg-violet-50 text-violet-600 ring-violet-100',
                            'dot' => 'bg-violet-400',
                            'link' => 'text-violet-700 hover:text-violet-800',
                        ],
                        'emerald' => [
                            'icon_bg' => 'bg-emerald-50 text-emerald-600 ring-emerald-100',
                            'dot' => 'bg-emerald-400',
                            'link' => 'text-emerald-700 hover:text-emerald-800',
                        ],
                        'zinc' => [
                            'icon_bg' => 'bg-zinc-100 text-zinc-500 ring-zinc-200',
                            'dot' => 'bg-zinc-400',
                            'link' => 'text-zinc-700 hover:text-zinc-900',
                        ],
                    ];
                @endphp
                {{-- <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div
                        class="flex items-center justify-between gap-2 border-b border-zinc-100 bg-gradient-to-r from-amber-50/80 via-white to-sky-50/40 px-4 py-3">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-amber-500 text-white shadow-sm shadow-amber-500/25">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 18v-5.25m0 0a6.01 6.01 0 0 0 1.5-.189m-1.5.189a6.01 6.01 0 0 1-1.5-.189m3.75 7.478a12.06 12.06 0 0 1-4.5 0m3.75 2.383a14.406 14.406 0 0 1-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 1 0-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-semibold text-zinc-900">Tips</h3>
                                <p class="text-xs text-zinc-400">What to check on this profile</p>
                            </div>
                        </div>
                        <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-bold tabular-nums text-zinc-500">
                            {{ count($tips) }}
                        </span>
                    </div>

                    <ul class="divide-y divide-zinc-100">
                        @foreach ($tips as $tip)
                            @php $tone = $tipTone[$tip['tone']] ?? $tipTone['zinc']; @endphp
                            <li class="flex gap-3 px-4 py-3">
                                <span
                                    class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg ring-1 {{ $tone['icon_bg'] }}">
                                    <span class="size-1.5 rounded-full {{ $tone['dot'] }}"></span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-semibold text-zinc-800">{{ $tip['title'] }}</p>
                                    <p class="mt-0.5 text-xs leading-relaxed text-zinc-500">{{ $tip['body'] }}</p>
                                    @if (!empty($tip['href']) && !empty($tip['link']))
                                        <a href="{{ $tip['href'] }}"
                                            class="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold transition {{ $tone['link'] }}">
                                            {{ $tip['link'] }}
                                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                                stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                            </svg>
                                        </a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div> --}}
            </div>

            {{-- RIGHT: Visit history --}}
            <div class="space-y-4 xl:col-span-8">
                {{-- DISPATCH HISTORY --}}
                <div id="dispatch-history" class="xl:col-span-8">
                    <div
                        class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">

                        {{-- Header --}}
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">

                            <div class="flex items-center gap-2.5">
                                <span
                                    class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M3.75 12h16.5M12 3.75v16.5" />
                                    </svg>
                                </span>

                                <div>
                                    <h2 class="text-sm font-semibold text-zinc-900">
                                        <a href="{{ route('report-visit-dispatch', ['salesman_id' => $salesman->id, 'visit_type' => 'distribution', 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]) }}"
                                            class="inline-flex items-center transition hover:text-brand-dark hover:underline">
                                            Visit & Dispatch History
                                        </a>
                                    </h2>

                                    <p class="text-xs text-zinc-400">
                                        Visits and catalog dispatches by this salesman
                                    </p>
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

                                    <input type="text" v-model="dispatchSearch" v-on:input="onDispatchSearch"
                                        placeholder="Search code, customer, catalog..."
                                        class="w-44 rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none sm:w-56">
                                </div>

                                {{-- Start Date --}}
                                <input type="date" v-model="dispatchStartDate" v-on:change="onDispatchDateChange"
                                    class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                {{-- End Date --}}
                                <input type="date" v-model="dispatchEndDate" v-on:change="onDispatchDateChange"
                                    class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                                {{-- Total --}}
                                <span
                                    class="inline-flex items-center rounded-full bg-brand-dark px-3 py-1.5 text-xs font-semibold text-brand-gold-light">
                                    @{{ dispatchTotal + historyVisitTotal }} total
                                </span>

                                <button type="button" v-if="!historyShareFile" @click="shareHistoryOnWhatsApp"
                                    :disabled="dispatchesLoading || historySharePreparing ||
                                        (dispatchTotal + historyVisitTotal) === 0"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-50">
                                    @{{ historySharePreparing ? 'Preparing PDF...' : 'Prepare PDF' }}
                                </button>

                                <button type="button" v-else @click="sendHistoryPdfToWhatsApp"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white">
                                    Send on WhatsApp
                                </button>
                            </div>
                        </div>

                        {{-- Loading --}}
                        <div v-if="dispatchesLoading" class="space-y-2 p-4">
                            <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100">
                            </div>
                        </div>

                        {{-- Empty --}}
                        <div v-else-if="historyEntries.length === 0"
                            class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                            <span class="flex size-12 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M3.75 12h16.5M12 3.75v8.5m0 0 3.25-3.25M12 12 8.75 8.75" />
                                </svg>
                            </span>

                            <p class="text-sm font-semibold text-zinc-700">
                                No visits or dispatches found
                            </p>

                            <p class="max-w-xs text-xs text-zinc-500">
                                No visits or catalog dispatches match your filters, or none have been recorded yet.
                            </p>
                        </div>

                        {{-- Table --}}
                        <div v-else class="overflow-x-auto">
                            <table class="w-full text-left text-sm">

                                <thead>
                                    <tr
                                        class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">

                                        {{-- <th class="w-9 px-2 py-2.5"></th> --}}


                                        <th class="px-3 py-2.5 sm:px-4">
                                            Code
                                        </th>

                                        <th class="px-3 py-2.5 sm:px-4">
                                            Customer
                                        </th>

                                        <th class="px-3 py-2.5 sm:px-4">
                                            Catalog
                                        </th>

                                        <th class="hidden px-3 py-2.5 sm:px-4 md:table-cell">
                                            Date
                                        </th>

                                        <th class="px-3 py-2.5 sm:px-4">
                                            Type
                                        </th>

                                        <th class="px-3 py-2.5 sm:px-4">
                                            Details
                                        </th>

                                    </tr>
                                </thead>

                                <tbody class="divide-y divide-zinc-100">

                                    <template v-for="entry in historyEntries" :key="entry.id">

                                        {{-- Main row --}}
                                        <tr class="transition hover:bg-brand-gold/[0.04]">


                                            {{-- Code --}}
                                            <td class="px-3 py-2.5 sm:px-4">
                                                <span
                                                    class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                                    @{{ entry.kind === 'dispatch' ? (entry.record.dispatch_code || entry.record.visit?.code || ('D' + String(entry.record.id).padStart(5, '0'))) : entry.record.code }}
                                                </span>
                                            </td>

                                            {{-- Customer --}}
                                            <td class="px-3 py-2.5 sm:px-4">
                                                <p class="text-xs font-semibold text-zinc-800 sm:text-sm">
                                                    @{{ entry.kind === 'dispatch' ? (entry.record.customer?.shop_name || '—') : (entry.record.shop_name || '—') }}
                                                </p>

                                                <p v-if="entry.kind === 'dispatch' ? entry.record.customer?.code : entry.record.customer_code"
                                                    class="font-mono text-xs text-zinc-400">
                                                    @{{ entry.kind === 'dispatch' ? entry.record.customer.code : entry.record.customer_code }}
                                                </p>
                                            </td>

                                            {{-- Catalog --}}
                                            <td class="px-3 py-2.5 sm:px-4">
                                                <p class="text-xs font-semibold text-zinc-800 sm:text-sm">
                                                    @{{ entry.kind === 'dispatch' ? (entry.record.catalog?.name || '—') : '—' }}
                                                </p>

                                                <p v-if="entry.kind === 'dispatch' && entry.record.catalog?.code"
                                                    class="font-mono text-xs text-zinc-400">
                                                    @{{ entry.record.catalog.code }}
                                                </p>
                                            </td>

                                            {{-- Date --}}
                                            <td
                                                class="hidden px-3 py-2.5 whitespace-nowrap text-xs font-medium text-zinc-700 sm:px-4 md:table-cell sm:text-sm">
                                                <div class="font-medium">
                                                    @{{ entry.kind === 'dispatch' ? formatDispatchDate(entry.record.dispatched_at) : formatDate(entry.record.visit_date) }}
                                                </div>
                                                <div class="text-[11px] text-zinc-400 font-normal">
                                                    @{{ formatTime(entry.date) }}
                                                </div>
                                            </td>

                                            {{-- Type --}}
                                            <td class="px-3 py-2.5 sm:px-4">
                                                <span
                                                    class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-600">
                                                    @{{ entry.kind === 'dispatch' ? 'Dispatch' : 'Visit' }}
                                                </span>
                                            </td>

                                            {{-- Details --}}
                                            <td class="px-3 py-2.5 sm:px-4">
                                                <span v-if="entry.kind === 'dispatch'"
                                                    class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                                                    @{{ entry.record.quantity }} Catalogs
                                                </span>
                                                <span v-else class="text-xs text-zinc-500">
                                                    @{{ entry.record.notes || 'Visit recorded' }}
                                                </span>
                                            </td>

                                        </tr>

                                    </template>

                                </tbody>
                            </table>
                        </div>

                        {{-- Pagination --}}
                        <div v-if="!dispatchesLoading && historyLastPage > 1"
                            class="flex items-center justify-between border-t border-zinc-100 px-4 py-3 sm:px-5">

                            <button type="button" v-on:click="fetchDispatches(dispatchPage - 1)"
                                :disabled="dispatchPage <= 1"
                                class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                                Previous
                            </button>

                            <span class="text-xs text-zinc-400">
                                Page @{{ dispatchPage }} of @{{ historyLastPage }}
                            </span>

                            <button type="button" v-on:click="fetchDispatches(dispatchPage + 1)"
                                :disabled="dispatchPage >= historyLastPage"
                                class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                                Next
                            </button>

                        </div>

                    </div>
                </div>
                {{-- <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">

                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-8 items-center justify-center rounded-lg bg-brand-dark text-brand-gold-light shadow-sm">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5M12 3.75v16.5" />
                                </svg>
                            </span>

                            <span class="text-sm font-semibold text-zinc-900">
                                Visit History
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">

                       
                            <div class="relative">
                                <div
                                    class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-zinc-400">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                    </svg>
                                </div>

                                <input type="text" v-model="visitSearch" v-on:input="onVisitSearch"
                                    placeholder="Search code, customer…"
                                    class="w-44 rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none sm:w-56">
                            </div>

                        
                            <input type="date" v-model="visitStartDate" v-on:change="onVisitDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                         
                            <input type="date" v-model="visitEndDate" v-on:change="onVisitDateChange"
                                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">

                           
                            <span
                                class="inline-flex items-center rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light">
                                @{{ visitTotal }} total
                            </span>

                            <button type="button" v-on:click="shareVisitsOnWhatsApp"
                                :disabled="visitsLoading || visitSharePreparing || visitTotal === 0"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                                <span v-if="visitSharePreparing">Preparing Image...</span>
                                <span v-else>Share on WhatsApp</span>
                            </button>

                        </div>
                    </div>

              
                    <div v-if="visitsLoading" class="space-y-2 p-4">
                        <div v-for="n in 6" :key="n" class="h-11 animate-pulse rounded-lg bg-zinc-100">
                        </div>
                    </div>

                   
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

                    
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                   
                                    <th class="px-3 py-2.5 sm:px-4">Code</th>
                                    <th class="px-3 py-2.5 sm:px-4">Customer</th>
                                    <th class="hidden px-3 py-2.5 sm:px-4 md:table-cell">Date</th>
                                    <th class="px-3 py-2.5 sm:px-4">Type</th>
                                  
                                    <th class="hidden px-3 py-2.5 sm:px-4 xl:table-cell">Notes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                <template v-for="visit in visits" :key="visit.id">
                                    <tr class="transition hover:bg-brand-gold/[0.04]">
                                       
                                        <td class="px-3 py-2.5 sm:px-4">
                                            <span
                                                class="inline-flex items-center rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                                @{{ visit.code }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2.5 sm:px-4">
                                            <p class="text-xs font-semibold text-zinc-800 sm:text-sm">
                                                @{{ visit.shop_name || '—' }}
                                            </p>
                                            <p v-if="visit.customer_code" class="font-mono text-xs text-zinc-400">
                                                @{{ visit.customer_code }}
                                            </p>
                                        </td>
                                        <td
                                            class="hidden px-3 py-2.5 whitespace-nowrap text-xs font-medium text-zinc-700 sm:px-4 md:table-cell sm:text-sm">
                                            <div class="font-medium text-zinc-700">@{{ formatDate(visit.visit_date) }}</div>
                                            <div class="text-[11px] text-zinc-400 font-normal">@{{ formatTime(visit.visit_date) }}
                                            </div>
                                        </td>
                                        <td class="px-3 py-2.5 sm:px-4">
                                            <span
                                                class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-600">
                                                @{{ formatType(visit.visit_type) }}
                                            </span>
                                        </td>
                                        
                                        <td
                                            class="hidden max-w-[12rem] truncate px-3 py-2.5 text-xs text-zinc-500 sm:px-4 xl:table-cell">
                                            @{{ visit.notes || '—' }}
                                        </td>
                                    </tr>
                                  
                                </template>
                            </tbody>
                        </table>
                    </div>

                   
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
                </div> --}}
            </div>
        </div>

        {{-- Catalog allocations --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-gradient-to-r from-violet-50/80 via-white to-amber-50/40 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="flex min-w-0 items-start gap-2.5">
                    <span
                        class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-violet-500 text-white shadow-sm shadow-violet-500/25">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-sm font-semibold text-zinc-900">Catalog allocations</h2>
                        <p class="text-xs text-zinc-400">
                            <span class="font-semibold tabular-nums text-zinc-600">@{{ allocations.length }}</span>
                            allocation<span v-if="allocations.length !== 1">s</span>
                            · total qty
                            <span class="font-semibold tabular-nums text-zinc-600">@{{ formatNumber(allocationsQtyTotal) }}</span>
                            · remaining
                            <span class="font-semibold tabular-nums text-zinc-600">@{{ formatNumber(allocationsRemainingTotal) }}</span>
                        </p>
                    </div>
                </div>
                <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
                    <div class="relative w-full sm:max-w-[14rem]">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </div>
                        <input type="text" v-model="allocationSearch" placeholder="Search catalog, code, batch…"
                            class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <select v-model="allocationStatusFilter"
                        class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <a href="{{ route('catalog-allocations.assign', ['salesman_id' => $salesman->id]) }}"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker">
                        <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        Assign catalogs
                    </a>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 border-b border-zinc-100 px-4 py-2.5 sm:px-5">
                <button type="button" v-on:click="allocationStockFilter = 'all'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'all' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    All (@{{ allocations.length }})
                </button>
                <button type="button" v-on:click="allocationStockFilter = 'remaining'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'remaining' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    Has remaining (@{{ allocationRemainingCount }})
                </button>
                <button type="button" v-on:click="allocationStockFilter = 'empty'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'empty' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    Depleted (@{{ allocationDepletedCount }})
                </button>
            </div>

            <div v-if="filteredAllocations.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                </span>
                <p class="text-sm font-semibold text-zinc-700">No allocations found</p>
                <p class="max-w-xs text-xs text-zinc-500">
                    Catalog stock allocated to this salesman will appear here with quantity and remaining balance.
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="px-4 py-2.5 sm:px-5">Catalog</th>
                            <th class="hidden px-3 py-2.5 md:table-cell">Batch</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="px-3 py-2.5 text-right">
                                <button type="button" v-on:click="toggleAllocationSort('quantity')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Qty
                                    <svg v-if="allocationSortBy === 'quantity'" class="size-3 transition"
                                        :class="allocationSortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 text-right sm:table-cell">Consumed</th>
                            <th class="px-3 py-2.5 text-right">
                                <button type="button" v-on:click="toggleAllocationSort('remaining')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Remaining
                                    <svg v-if="allocationSortBy === 'remaining'" class="size-3 transition"
                                        :class="allocationSortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 sm:table-cell">Status</th>
                            <th class="hidden px-4 py-2.5 lg:table-cell lg:px-5">Allocated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="row in paginatedAllocations" :key="row.id"
                            class="transition hover:bg-brand-gold/[0.04]">
                            <td class="px-4 py-3 sm:px-5">
                                <div class="flex items-center gap-2.5">
                                    <img v-if="row.catalog_image_url" :src="row.catalog_image_url" alt=""
                                        class="size-9 shrink-0 rounded-lg object-cover ring-1 ring-zinc-200">
                                    <span v-else
                                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-600 to-brand-dark text-xs font-bold text-brand-gold-light">
                                        @{{ initials(row.catalog_name) }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="rounded-md bg-zinc-100 px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-zinc-500">
                                                @{{ row.code || '—' }}
                                            </span>
                                            <a v-if="row.catalog_show_url" :href="row.catalog_show_url"
                                                class="truncate text-xs font-semibold text-zinc-800 transition hover:text-brand-dark sm:text-sm">
                                                @{{ row.catalog_name }}
                                            </a>
                                            <span v-else class="truncate text-xs font-semibold text-zinc-800 sm:text-sm">
                                                @{{ row.catalog_name }}
                                            </span>
                                        </div>
                                        <p class="font-mono text-xs text-zinc-400">@{{ row.catalog_code }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden px-3 py-3 md:table-cell">
                                <span
                                    class="rounded-md bg-brand-dark/5 px-1.5 py-0.5 font-mono text-xs font-semibold text-zinc-700">
                                    @{{ row.batch_number }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell">
                                @{{ row.batch_branch || '—' }}
                            </td>
                            <td class="px-3 py-3 text-right text-xs font-bold tabular-nums text-zinc-800 sm:text-sm">
                                @{{ formatNumber(row.quantity) }}
                            </td>
                            <td
                                class="hidden px-3 py-3 text-right text-xs tabular-nums text-zinc-500 sm:table-cell sm:text-sm">
                                @{{ formatNumber(row.consumed_quantity) }}
                            </td>
                            <td class="px-3 py-3 text-right">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-bold tabular-nums"
                                    :class="row.remaining > 0 ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-100' :
                                        'bg-zinc-100 text-zinc-500'">
                                    @{{ formatNumber(row.remaining) }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-3 sm:table-cell">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold tracking-wide uppercase ring-1"
                                    :class="row.status === 'active' ?
                                        'bg-emerald-50 text-emerald-700 ring-emerald-100' :
                                        'bg-zinc-100 text-zinc-500 ring-zinc-200'">
                                    @{{ row.status }}
                                </span>
                            </td>
                            <td class="hidden px-4 py-3 text-xs text-zinc-500 lg:table-cell lg:px-5">
                                <p class="tabular-nums">@{{ row.allocated_at || '—' }}</p>
                                <p v-if="row.allocated_by" class="truncate text-zinc-400">by @{{ row.allocated_by }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            <div v-if="filteredAllocations.length > 0 && allocationLastPage > 1"
                class="flex flex-col items-center justify-between gap-2 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-500">Page @{{ allocationPage }} of @{{ allocationLastPage }}</p>
                <div class="flex items-center gap-1">
                    <button type="button" v-on:click="goToAllocationPage(allocationPage - 1)"
                        :disabled="allocationPage <= 1"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                    <button v-for="p in allocationLastPage" :key="'alloc-page-' + p" type="button"
                        v-on:click="goToAllocationPage(p)"
                        :class="p === allocationPage ? 'bg-brand-dark text-white shadow-sm' :
                            'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-7 items-center justify-center rounded-lg text-xs font-semibold transition">
                        @{{ p }}
                    </button>
                    <button type="button" v-on:click="goToAllocationPage(allocationPage + 1)"
                        :disabled="allocationPage >= allocationLastPage"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Assigned customers --}}
        <div id="assigned-customers"
            class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 bg-zinc-50/60 px-4 py-3 sm:px-5">
                <div class="flex items-center gap-2.5">
                    <span
                        class="flex size-8 items-center justify-center rounded-lg bg-sky-500 text-white shadow-sm shadow-sky-500/25">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">
                            <a href="{{ route('report-customer-performance', ['salesman_id' => $salesman->id]) }}"
                                class="inline-flex items-center transition hover:text-brand-dark hover:underline">
                                Assigned customers
                            </a>
                        </h2>
                        <p class="text-xs text-zinc-400">Active shops covered by this salesman</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <svg class="size-3.5 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </div>
                        <input type="text" v-model="customerSearch" v-on:input="onCustomerSearch"
                            placeholder="Search name, code, phone…"
                            class="w-44 rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none sm:w-56">
                    </div>
                    <span
                        class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700 ring-1 ring-emerald-100">
                        Active only
                    </span>
                    <span
                        class="inline-flex items-center rounded-full bg-brand-dark px-2.5 py-1 text-xs font-bold text-brand-gold-light">
                        @{{ customerTotal }} total
                    </span>
                </div>
            </div>

            {{-- Bulk selection bar --}}
            {{-- <div v-if="selectedCustomerCount > 0"
                class="flex flex-wrap items-center justify-between gap-2 border-b border-sky-100 bg-sky-50/70 px-4 py-2.5 sm:px-5">
                <p class="text-xs font-semibold text-sky-800">
                    <span class="tabular-nums">@{{ selectedCustomerCount }}</span>
                    customer<span v-if="selectedCustomerCount !== 1">s</span> selected
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" v-on:click="clearCustomerSelection"
                        class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-100">
                        Clear
                    </button>
                    <button type="button" v-on:click="openTransferModal" :disabled="transferSalesmen.length === 0"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:cursor-not-allowed disabled:opacity-50">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                        Transfer to salesman
                    </button>
                </div>
            </div> --}}

            <div v-if="customersLoading" class="space-y-2 p-4">
                <div v-for="n in 6" :key="'c-skel-' + n" class="h-11 animate-pulse rounded-lg bg-zinc-100"></div>
            </div>

            <div v-else-if="customers.length === 0" class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                    </svg>
                </span>
                <p class="text-sm font-semibold text-zinc-700">No customers found</p>
                <p class="max-w-xs text-xs text-zinc-500">No customers match your filters, or none are assigned to this
                    salesman yet.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            {{-- <th class="w-10 px-3 py-2.5 sm:px-4">
                                <input type="checkbox"
                                    class="size-3.5 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30"
                                    :checked="allVisibleCustomersSelected"
                                    :indeterminate.prop="someVisibleCustomersSelected && !allVisibleCustomersSelected"
                                    v-on:change="toggleSelectAllVisible($event.target.checked)"
                                    aria-label="Select all customers on this page">
                            </th> --}}
                            <th class="px-3 py-2.5 sm:px-4">Customer</th>
                            <th class="hidden px-3 py-2.5 sm:table-cell sm:px-4">Code</th>
                            {{-- <th class="hidden px-3 py-2.5 md:table-cell md:px-4">Contact</th> --}}
                            <th class="hidden px-3 py-2.5 lg:table-cell lg:px-4">Area</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell lg:px-4">Phone</th>
                            <th class="hidden px-3 py-2.5 xl:table-cell xl:px-4">Route</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell lg:px-4">City</th>
                            <th class="px-3 py-2.5 sm:px-4">Status</th>
                            <th class="px-3 py-2.5 text-right sm:px-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="c in customers" :key="c.id"
                            class="group transition hover:bg-brand-gold/[0.04]"
                            :class="isCustomerSelected(c.id) ? 'bg-sky-50/50' : ''">
                            {{-- <td class="px-3 py-3 sm:px-4">
                                <input type="checkbox"
                                    class="size-3.5 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/30"
                                    :checked="isCustomerSelected(c.id)"
                                    v-on:change="toggleCustomerSelection(c.id, $event.target.checked)"
                                    :aria-label="'Select ' + c.name">
                            </td> --}}
                            <td class="px-3 py-3 sm:px-4">
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-50 to-sky-100/80 text-xs font-bold tracking-wide text-sky-700 ring-1 ring-sky-100 shadow-sm">
                                        @{{ initials(c.shop_name) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-zinc-800 sm:text-sm">
                                            @{{ c.shop_name }}</p>
                                        <p class="truncate text-xs text-zinc-400 sm:hidden">@{{ c.code }}</p>
                                        <p v-if="c.shop_name" class="hidden truncate text-xs text-zinc-400 sm:block">
                                            @{{ c.name }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden px-3 py-3 font-mono text-xs text-zinc-600 sm:table-cell sm:px-4">
                                @{{ c.code }}</td>
                            {{-- <td class="hidden px-3 py-3 text-xs text-zinc-600 md:table-cell md:px-4">
                                @{{ c.contact_person || '—' }}</td> --}}
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell lg:px-4">
                                @{{ c.area_name || '—' }}</td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell lg:px-4">
                                <a v-if="c.phone" :href="'tel:' + c.phone"
                                    class="font-medium transition hover:text-brand-gold">@{{ c.phone }}</a>
                                <span v-else>—</span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 xl:table-cell xl:px-4">
                                <span v-if="c.route_name"
                                    class="inline-flex rounded-md bg-zinc-50 px-1.5 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-zinc-100">@{{ c.route_name }}</span>
                                <span v-else>—</span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell lg:px-4">
                                <span class="inline-flex items-center gap-1.5">
                                    @{{ c.city || '—' }}
                                    <span v-if="c.has_location"
                                        class="inline-flex items-center gap-0.5 rounded-full bg-sky-50 px-1.5 py-0.5 text-xs font-bold tracking-wide text-sky-700 ring-1 ring-sky-100 uppercase"
                                        title="GPS available">
                                        <span class="size-1 rounded-full bg-sky-500"></span>
                                        GPS
                                    </span>
                                    <span v-else class="size-1.5 rounded-full bg-amber-400" title="No GPS"></span>
                                </span>
                            </td>
                            <td class="px-3 py-3 sm:px-4">
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="c.status === 'active' ?
                                        'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80' :
                                        'bg-zinc-100 text-zinc-500 ring-1 ring-zinc-200/80'">
                                    <span class="size-1.5 rounded-full"
                                        :class="c.status === 'active' ? 'bg-emerald-500' : 'bg-zinc-400'"></span>
                                    @{{ c.status === 'active' ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-3 py-3 sm:px-4">
                                <div class="flex items-center justify-end">
                                    <a :href="c.show_url"
                                        class="inline-flex items-center gap-1 rounded-lg border border-transparent px-2 py-1.5 text-xs font-semibold text-zinc-500 opacity-70 transition group-hover:opacity-100 hover:border-sky-100 hover:bg-sky-50 hover:text-sky-700"
                                        aria-label="View customer">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                        </svg>
                                        View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="!customersLoading && customerLastPage > 1"
                class="flex flex-col items-center justify-between gap-2 border-t border-zinc-100 px-4 py-3 sm:flex-row sm:px-5">
                <p class="text-xs text-zinc-500">Page @{{ customerPage }} of @{{ customerLastPage }}</p>
                <div class="flex items-center gap-1">
                    <button type="button" v-on:click="goToCustomerPage(customerPage - 1)" :disabled="customerPage <= 1"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                    <button v-for="p in customerLastPage" :key="'c-page-' + p" type="button"
                        v-on:click="goToCustomerPage(p)"
                        :class="p === customerPage ? 'bg-brand-dark text-white shadow-sm' : 'text-zinc-600 hover:bg-zinc-100'"
                        class="flex size-7 items-center justify-center rounded-lg text-xs font-semibold transition">
                        @{{ p }}
                    </button>
                    <button type="button" v-on:click="goToCustomerPage(customerPage + 1)"
                        :disabled="customerPage >= customerLastPage"
                        class="flex size-7 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Transfer customers modal --}}
        <div v-if="showTransferModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50 animate-fade-in" v-on:click="closeTransferModal"></div>
            <div class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl shadow-zinc-900/20">
                <div class="flex items-center justify-between border-b border-zinc-100 bg-zinc-50/80 px-5 py-4">
                    <div>
                        <h3 class="text-sm font-semibold text-zinc-900">Transfer customers</h3>
                        <p class="text-xs text-zinc-400">
                            Move <span class="font-semibold text-zinc-600">@{{ selectedCustomerCount }}</span>
                            selected customer<span v-if="selectedCustomerCount !== 1">s</span> to another salesman
                        </p>
                    </div>
                    <button type="button" v-on:click="closeTransferModal"
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-600">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <form v-on:submit.prevent="submitTransfer">
                    <div class="space-y-3.5 px-5 py-4">
                        <p
                            class="rounded-lg border border-amber-100 bg-amber-50/80 px-3 py-2 text-xs leading-relaxed text-amber-800">
                            These customers will be reassigned immediately. Visit history stays with the original salesman.
                        </p>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-500 uppercase">
                                Branch
                            </label>
                            <select v-model="transferBranchId" v-on:change="onTransferBranchChange"
                                class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-800 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                                <option value="">All branches</option>
                                <option v-for="b in transferBranches" :key="b.id" :value="String(b.id)">
                                    @{{ b.name }}
                                </option>
                            </select>
                            <p class="mt-1 text-xs text-zinc-400">
                                Filter target salesmen by branch
                            </p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold tracking-wider text-zinc-500 uppercase">
                                Target salesman
                            </label>
                            <select v-model="transferTargetId"
                                class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-800 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none"
                                :class="transferErrors.target_salesman_id ? 'border-red-400' : ''">
                                <option value="">Select salesman…</option>
                                <option v-for="s in filteredTransferSalesmen" :key="s.id"
                                    :value="String(s.id)">
                                    @{{ transferSalesmanLabel(s) }}
                                </option>
                            </select>
                            <p v-if="transferErrors.target_salesman_id" class="mt-1 text-xs text-red-600">
                                @{{ transferErrors.target_salesman_id }}
                            </p>
                            <p v-else-if="transferSalesmen.length === 0" class="mt-1 text-xs text-zinc-500">
                                No other active salesmen are available.
                            </p>
                            <p v-else-if="filteredTransferSalesmen.length === 0" class="mt-1 text-xs text-zinc-500">
                                No active salesmen match this branch. Try another branch or clear the filter.
                            </p>
                        </div>
                        <p v-if="transferErrors.customer_ids" class="text-xs text-red-600">
                            @{{ transferErrors.customer_ids }}
                        </p>
                    </div>
                    <div class="flex items-center justify-end gap-2 border-t border-zinc-100 bg-zinc-50/50 px-5 py-3.5">
                        <button type="button" v-on:click="closeTransferModal"
                            class="rounded-lg px-3 py-2 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100">
                            Cancel
                        </button>
                        <button type="submit" :disabled="transferSaving || !transferTargetId"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker disabled:opacity-60">
                            <svg v-if="transferSaving" class="size-3.5 animate-spin text-brand-gold-light" fill="none"
                                viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            @{{ transferSaving ? 'Transferring…' : 'Transfer customers' }}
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
