<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ config('app.name', 'Al Madina Group') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/admin.js'])
    @stack('head')
    <style>
        .leaflet-bottom {
            display: none !important;
        }
    </style>
</head>
<body class="h-full overflow-hidden bg-brand-soft font-sans text-base text-brand-ink antialiased">
    @php
        $authUser = auth()->user();
        $authUser?->loadMissing('roleRelation.permissions');

        $routePermission = config('permissions.routes', []);
        $canRoute = function (?string $route) use ($authUser, $routePermission): bool {
            if (! $authUser) {
                return false;
            }
            if ($authUser->isSuperAdmin()) {
                return true;
            }
            if (! $route || ! \Illuminate\Support\Facades\Route::has($route)) {
                return false;
            }
            $permission = $routePermission[$route] ?? null;
            if ($permission === null) {
                return false;
            }

            return $authUser->hasPermission($permission);
        };

        $navSections = [
            [
                'label' => 'Main Menu',
                'items' => [
                    ['type' => 'link', 'label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'grid'],
                    ['type' => 'link', 'label' => 'Visits & Dispatches', 'route' => 'visits.index', 'icon' => 'truck'],
                    ['type' => 'link', 'label' => 'Customers', 'route' => 'customers.index', 'icon' => 'identification'],
                    ['type' => 'link', 'label' => 'Salesmen', 'route' => 'salesmen.index', 'icon' => 'users'],
                    [
                        'type' => 'group',
                        'label' => 'Catalog & Inventory',
                        'icon' => 'archive-box',
                        'items' => [
                            ['label' => 'Catalogs', 'route' => 'catalogs.index', 'icon' => 'book-open'],
                            ['label' => 'Catalog Stock', 'route' => 'catalog-stocks.index', 'icon' => 'archive-box'],
                            ['label' => 'Daily Stock Out', 'route' => 'daily-stock-out.index', 'icon' => 'clipboard-list'],
                            ['label' => 'Containers', 'route' => 'admin.containers.index', 'icon' => 'cube'],
                            ['label' => 'Stock Movements', 'route' => 'stock-movements.index', 'icon' => 'arrow-path'],
                            ['label' => 'Catalog Allocations', 'route' => 'catalog-allocations.index', 'icon' => 'arrows-right-left'],
                            ['label' => 'Stock Transfers', 'route' => 'catalog-stock-transfers.index', 'icon' => 'truck'],
                        ],
                    ],
                    [
                        'type' => 'group',
                        'label' => 'Reports',
                        'icon' => 'chart-bar',
                        'items' => [
                            ['label' => 'Visit and Dispatch', 'route' => 'report-visit-dispatch', 'icon' => 'truck'],
                            ['label' => 'Customer Performance', 'route' => 'report-customer-performance', 'icon' => 'identification'],
                            ['label' => 'Salesman Performance', 'route' => 'report-salesman-performance', 'icon' => 'users'],
                            ['label' => 'Catalogue Performance', 'route' => 'report-catalog-performance', 'icon' => 'book-open'],
                            ['label' => 'Beat Planner', 'route' => 'report-beat-planner', 'icon' => 'map-pin'],
                            ['label' => 'Stock Transfer', 'route' => 'report-stock-transfer', 'icon' => 'arrows-right-left'],
                            ['label' => 'Catalog Stock', 'route' => 'report-catalog-stock', 'icon' => 'cube'],
                            ['label' => 'Catalog Damage / Loss', 'route' => 'report-customer-catalog-damage', 'icon' => 'exclamation-circle'],
                            ['label' => 'Catalog Returns', 'route' => 'report-customer-catalog-returns', 'icon' => 'arrow-path'],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Configuration',
                'items' => [
                    [
                        'type' => 'group',
                        'label' => 'Master Settings',
                        'icon' => 'cog',
                        'items' => [
                            ['label' => 'Countries', 'route' => 'countries.index', 'icon' => 'globe'],
                            ['label' => 'Branches', 'route' => 'branches.index', 'icon' => 'building-office'],
                            ['label' => 'Areas', 'route' => 'areas.index', 'icon' => 'map-pin'],
                            ['label' => 'Catalog Categories', 'route' => 'catalog-categories.index', 'icon' => 'building-office'],
                            ['label' => 'Users', 'route' => 'users.index', 'icon' => 'shield-check'],
                            ['label' => 'Roles & Permissions', 'route' => 'roles.index', 'icon' => 'shield-check'],
                            ['label' => 'Customer Groups', 'route' => 'customer-groups.index', 'icon' => 'shield-check'],
                            ['label' => 'Routes', 'route' => 'routes.index', 'icon' => 'map-pin'],
                            ['label' => 'Activity Logs', 'route' => 'activity-logs.index', 'icon' => 'clipboard-list'],
                        ],
                    ],
                ],
            ],
        ];

        $navSections = collect($navSections)->map(function (array $section) use ($canRoute) {
            $items = collect($section['items'])->map(function (array $nav) use ($canRoute) {
                if (($nav['type'] ?? 'link') === 'link') {
                    return $canRoute($nav['route'] ?? null) ? $nav : null;
                }

                $children = collect($nav['items'] ?? [])
                    ->filter(fn (array $item) => $canRoute($item['route'] ?? null))
                    ->values()
                    ->all();

                if ($children === []) {
                    return null;
                }

                $nav['items'] = $children;

                return $nav;
            })->filter()->values()->all();

            $section['items'] = $items;

            return $section;
        })->filter(fn (array $section) => $section['items'] !== [])->values()->all();

        $authInitials = collect(explode(' ', $authUser->name ?? 'A M'))
            ->map(fn ($p) => mb_substr($p, 0, 1))
            ->take(2)
            ->implode('');
    @endphp

    {{--
        Modern admin shell: dark brand sidebar + light content canvas.
        Permanent sidebar from 2xl (1536px+); drawer below that for scaled desktops.
    --}}
    <div id="admin-app" class="flex h-full w-full min-w-0">
        {{-- Sidebar backdrop (drawer mode below 2xl) --}}
        <div
            id="sidebar-backdrop"
            class="fixed inset-0 z-30 hidden bg-brand-sidebar/60 backdrop-blur-[2px] 2xl:hidden"
        ></div>

        {{-- Dark brand sidebar --}}
        <aside
            id="sidebar"
            class="fixed inset-y-0 left-0 z-40 flex w-[min(17.5rem,88vw)] max-w-72 -translate-x-full flex-col bg-brand-sidebar text-white transition-transform duration-300 ease-out 2xl:static 2xl:w-[17.5rem] 2xl:max-w-none 2xl:translate-x-0"
        >
            {{-- Brand mark --}}
            <div class="flex items-center gap-3 px-5 py-5">
                <div class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white shadow-md shadow-black/20 ring-1 ring-white/10">
                    <img src="{{ asset('images/logo.png') }}" alt="Al Madina Group" class="h-8 w-auto">
                </div>
                <div class="min-w-0 leading-tight">
                    <p class="truncate text-sm font-semibold tracking-wide text-white">Al Madina Group</p>
                    <p class="text-xs font-medium tracking-[0.14em] text-brand-gold-light/90 uppercase">Admin Panel</p>
                </div>
            </div>

            <nav class="mt-1 flex-1 space-y-6 overflow-y-auto overscroll-contain px-3 pb-4">
                @foreach ($navSections as $section)
                    <div>
                        <p class="mb-2 px-2.5 text-[0.7rem] font-semibold tracking-[0.16em] text-white/35 uppercase">
                            {{ $section['label'] }}
                        </p>
                        <div class="space-y-0.5">
                            @foreach ($section['items'] as $nav)
                                @if ($nav['type'] === 'link')
                                    <x-nav.link :route="$nav['route']" :icon="$nav['icon']" :label="$nav['label']" />
                                @else
                                    <x-nav.group :icon="$nav['icon']" :label="$nav['label']" :items="$nav['items']" />
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            {{-- Account card --}}
            <div class="border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl bg-white/5 px-3 py-2.5 ring-1 ring-white/10">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-maroon text-xs font-bold text-brand-gold-light ring-2 ring-white/10">
                        {{ $authInitials }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">{{ $authUser->name ?? 'Admin User' }}</p>
                        <p class="truncate text-xs font-medium tracking-wide text-white/45 uppercase">{{ $authUser->role ?? 'Admin' }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                        @csrf
                        <button
                            type="submit"
                            class="flex size-8 items-center justify-center rounded-lg text-white/45 transition hover:bg-white/10 hover:text-white"
                            title="Sign out"
                            aria-label="Sign out"
                        >
                            <x-icon name="arrow-right-on-rectangle" class="size-4" />
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main column --}}
        <div class="flex h-full min-w-0 flex-1 flex-col overflow-hidden bg-brand-soft">
            {{-- Light topbar --}}
            <header class="relative z-10 flex shrink-0 items-center justify-between gap-2 border-b border-brand-rose/70 bg-white/90 px-3 py-2.5 backdrop-blur-md sm:gap-4 sm:px-5 sm:py-3 2xl:px-6 2xl:py-3.5">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                    <button
                        id="sidebar-toggle"
                        type="button"
                        class="flex size-9 shrink-0 items-center justify-center rounded-xl text-brand-muted transition hover:bg-brand-soft hover:text-brand-dark 2xl:hidden"
                        aria-label="Toggle sidebar"
                        aria-controls="sidebar"
                        aria-expanded="false"
                    >
                        <x-icon name="bars-3" class="size-5" />
                    </button>
                    <div class="min-w-0">
                        <h1 class="truncate text-lg font-semibold tracking-tight text-brand-ink sm:text-xl">@yield('title', 'Dashboard')</h1>
                        @hasSection('subtitle')
                            <p class="hidden truncate text-sm text-brand-muted sm:block">@yield('subtitle')</p>
                        @endif
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5 sm:gap-3">
                    <div class="hidden h-8 w-px bg-brand-rose sm:block"></div>

                    <x-topbar.user-menu />
                </div>
            </header>

            {{-- Page content --}}
            <main class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-y-contain p-3 sm:p-4 lg:p-5 2xl:p-7">
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
