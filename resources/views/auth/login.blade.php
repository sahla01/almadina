<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-dvh">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign In — {{ config('app.name', 'Al Madina Group') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/login.js'])
</head>
<body class="h-dvh overflow-hidden bg-brand-soft font-sans text-base text-brand-ink antialiased">
    <div
        id="app"
        class="h-dvh"
        data-login-url="{{ route('login.store') }}"
        data-dashboard-url="{{ route('dashboard') }}"
    >
        <div class="relative flex h-dvh w-full overflow-hidden">
            {{-- Soft page ambient for mobile --}}
            <div class="pointer-events-none absolute inset-0 lg:hidden">
                <div class="absolute -top-24 -right-16 size-72 rounded-full bg-brand-maroon/15 blur-3xl"></div>
                <div class="absolute -bottom-20 -left-10 size-64 rounded-full bg-brand-gold/20 blur-3xl"></div>
            </div>

            {{-- Immersive brand panel --}}
            <div class="relative hidden h-dvh w-[54%] overflow-hidden lg:flex lg:flex-col">
                <div class="absolute inset-0 bg-linear-to-br from-brand-sidebar via-brand-dark to-brand-maroon"></div>

                {{-- Decorative layers --}}
                <div class="pointer-events-none absolute inset-0 opacity-[0.12]"
                     style="background-image:
                        linear-gradient(rgba(255,255,255,0.35) 1px, transparent 1px),
                        linear-gradient(90deg, rgba(255,255,255,0.35) 1px, transparent 1px);
                        background-size: 40px 40px;"></div>
                <div class="animate-sheen pointer-events-none absolute inset-y-0 left-0 w-1/2 -skew-x-12 bg-linear-to-r from-transparent via-white/10 to-transparent"></div>
                <div class="animate-float-slow pointer-events-none absolute -top-24 -left-20 size-[28rem] rounded-full bg-brand-gold/20 blur-3xl"></div>
                <div class="animate-float pointer-events-none absolute right-0 bottom-0 size-96 rounded-full bg-brand-maroon/50 blur-3xl"></div>
                <div class="pointer-events-none absolute top-1/3 right-16 size-48 rounded-full border border-white/10"></div>
                <div class="pointer-events-none absolute top-[28%] right-24 size-28 rounded-full border border-brand-gold/25"></div>

                {{-- Large soft logo watermark --}}
                <div class="pointer-events-none absolute -right-10 bottom-8 h-80 w-80 overflow-hidden opacity-[0.07] xl:h-96 xl:w-96">
                    <img
                        src="{{ asset('images/logo.png') }}"
                        alt=""
                        aria-hidden="true"
                        class="absolute top-0 left-1/2 h-[26rem] w-auto -translate-x-1/2 brightness-200 contrast-125"
                    >
                </div>

                <div class="relative flex h-full flex-1 flex-col justify-between p-10 xl:p-14">
                    {{-- Brand mark --}}
                    <div class="animate-pop-in flex items-center gap-4">
                        <div class="relative">
                            <div class="animate-pulse-soft pointer-events-none absolute -inset-4 rounded-full bg-brand-gold/25 blur-2xl"></div>
                            <div class="relative flex size-14 items-center justify-center overflow-hidden rounded-2xl bg-white shadow-xl shadow-black/25 ring-1 ring-white/20">
                                <img
                                    src="{{ asset('images/logo.png') }}"
                                    alt="Al Madina Group"
                                    class="h-10 w-auto"
                                >
                            </div>
                        </div>
                        <div>
                            <p class="text-base font-semibold tracking-wide text-white">Al Madina Group</p>
                            <p class="text-xs font-medium tracking-[0.18em] text-brand-gold-light/90 uppercase">Salesmen Tracker</p>
                        </div>
                    </div>

                    {{-- Hero copy --}}
                    <div class="max-w-xl animate-fade-up space-y-7 [animation-delay:120ms]">
                        <div class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/10 px-3 py-1.5 text-xs font-semibold tracking-wide text-brand-gold-light backdrop-blur-sm">
                            <span class="relative flex size-1.5">
                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex size-1.5 rounded-full bg-emerald-400"></span>
                            </span>
                            Live field operations platform
                        </div>

                        <div class="space-y-4">
                            <div class="animate-draw-line h-px w-16 bg-linear-to-r from-brand-gold to-transparent"></div>
                            <h1 class="text-4xl leading-[1.12] font-semibold tracking-tight text-white xl:text-5xl">
                                Command your sales force
                                <span class="mt-1 block bg-linear-to-r from-brand-gold-light via-white to-brand-gold-light bg-clip-text font-medium text-transparent">across the Gulf.</span>
                            </h1>
                            <p class="max-w-md text-base leading-relaxed text-white/70">
                                Track visits, dispatch catalogs, and monitor salesman performance from one secure admin workspace.
                            </p>
                        </div>

                        {{-- Feature cards --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur-sm transition hover:bg-white/10">
                                <span class="mb-3 flex size-9 items-center justify-center rounded-xl bg-brand-gold/15 text-brand-gold-light">
                                    <x-icon name="map-pin" class="size-4" />
                                </span>
                                <p class="text-sm font-semibold text-white">Live Visits</p>
                                <p class="mt-1 text-xs leading-relaxed text-white/55">GPS-aware field activity in real time</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur-sm transition hover:bg-white/10">
                                <span class="mb-3 flex size-9 items-center justify-center rounded-xl bg-brand-gold/15 text-brand-gold-light">
                                    <x-icon name="book-open" class="size-4" />
                                </span>
                                <p class="text-sm font-semibold text-white">Catalog Stock</p>
                                <p class="mt-1 text-xs leading-relaxed text-white/55">Batch tracking & branch allocations</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/5 p-4 backdrop-blur-sm transition hover:bg-white/10">
                                <span class="mb-3 flex size-9 items-center justify-center rounded-xl bg-brand-gold/15 text-brand-gold-light">
                                    <x-icon name="chart-bar" class="size-4" />
                                </span>
                                <p class="text-sm font-semibold text-white">Insights</p>
                                <p class="mt-1 text-xs leading-relaxed text-white/55">Performance reports that matter</p>
                            </div>
                        </div>
                    </div>

                    {{-- Regions + stats --}}
                    <div class="animate-fade-in space-y-5 [animation-delay:280ms]">
                        <div class="flex flex-wrap items-end gap-8">
                            <div>
                                <p class="text-2xl font-semibold tracking-tight text-white">4</p>
                                <p class="text-xs font-medium tracking-wide text-white/45 uppercase">Regions</p>
                            </div>
                            <div class="h-10 w-px bg-white/15"></div>
                            <div>
                                <p class="text-2xl font-semibold tracking-tight text-white">24/7</p>
                                <p class="text-xs font-medium tracking-wide text-white/45 uppercase">Monitoring</p>
                            </div>
                            <div class="h-10 w-px bg-white/15"></div>
                            <div>
                                <p class="text-2xl font-semibold tracking-tight text-white">100%</p>
                                <p class="text-xs font-medium tracking-wide text-white/45 uppercase">Visibility</p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            @foreach (['Oman', 'UAE', 'Qatar', 'Bahrain'] as $region)
                                <span class="rounded-full border border-white/15 bg-white/5 px-3.5 py-1.5 text-xs font-medium tracking-wider text-white/75 uppercase backdrop-blur-sm transition hover:border-brand-gold/40 hover:bg-white/10 hover:text-white">
                                    {{ $region }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Form panel --}}
            <div class="relative flex h-dvh w-full flex-1 flex-col justify-center overflow-y-auto px-5 py-8 sm:px-10 lg:w-[46%] lg:bg-white lg:px-12 xl:px-16">
                <div class="mx-auto my-auto w-full max-w-[26rem] animate-fade-up">
                    {{-- Mobile brand header --}}
                    <div class="mb-8 text-center lg:hidden">
                        <div class="mx-auto mb-4 flex size-16 items-center justify-center overflow-hidden rounded-2xl bg-white shadow-lg shadow-brand-dark/10 ring-1 ring-brand-rose">
                            <img
                                src="{{ asset('images/logo.png') }}"
                                alt="Al Madina Group"
                                class="h-12 w-auto animate-pop-in"
                            >
                        </div>
                        <p class="text-sm font-semibold text-brand-dark">Al Madina Group</p>
                        <p class="mt-0.5 text-xs font-medium tracking-[0.16em] text-brand-maroon uppercase">Salesmen Tracker</p>
                    </div>

                    <div class="relative overflow-hidden rounded-3xl border border-brand-rose/80 bg-white/95 p-7 shadow-2xl shadow-brand-dark/10 ring-1 ring-white backdrop-blur-sm sm:p-9 lg:border-brand-rose/60 lg:shadow-xl lg:shadow-brand-dark/[0.06]">
                        {{-- Accent bar --}}
                        <div class="absolute inset-x-0 top-0 h-1.5 bg-linear-to-r from-brand-sidebar via-brand-maroon to-brand-gold"></div>

                        {{-- Soft corner glow --}}
                        <div class="pointer-events-none absolute -top-16 -right-16 size-40 rounded-full bg-brand-maroon/10 blur-3xl"></div>
                        <div class="pointer-events-none absolute -bottom-20 -left-12 size-36 rounded-full bg-brand-gold/10 blur-3xl"></div>

                        <div class="relative mb-8">
                            <div class="mb-4 inline-flex items-center gap-2 rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold tracking-wide text-brand-maroon ring-1 ring-brand-rose">
                                <span class="size-1.5 rounded-full bg-brand-maroon"></span>
                                Welcome back
                            </div>
                            <h2 class="text-2xl font-semibold tracking-tight text-brand-dark sm:text-[1.7rem]">
                                Sign in to continue
                            </h2>
                            <p class="mt-2 text-sm leading-relaxed text-brand-muted sm:text-base">
                                Access your dashboard, reports, and field operations.
                            </p>
                        </div>

                        <div
                            id="general-error"
                            class="relative mb-6 hidden flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm text-red-700"
                            role="alert"
                        >
                            <x-icon name="exclamation-circle" class="mt-0.5 size-4 shrink-0 text-red-500" :stroke-width="1.5" />
                            <span id="general-error-text"></span>
                        </div>

                        <form id="login-form" novalidate class="relative space-y-5">
                            <div>
                                <label for="email" class="mb-1.5 block text-xs font-semibold tracking-[0.1em] text-brand-muted uppercase">
                                    Email Address
                                </label>
                                <div class="group relative">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                                        <x-icon name="envelope" class="size-4 text-brand-muted transition group-focus-within:text-brand-maroon" :stroke-width="1.5" />
                                    </div>
                                    <input
                                        id="email"
                                        name="email"
                                        type="email"
                                        autocomplete="email"
                                        required
                                        placeholder="you@company.com"
                                        class="block w-full rounded-2xl border border-brand-rose bg-brand-soft/60 py-3.5 pr-4 pl-11 text-base text-brand-ink shadow-sm transition duration-200 placeholder:text-brand-muted/55 focus:border-brand-maroon focus:bg-white focus:ring-4 focus:ring-brand-maroon/10 focus:outline-none"
                                    >
                                </div>
                                <p id="email-error" class="mt-1.5 hidden text-sm text-red-600"></p>
                            </div>

                            <div>
                                <label for="password" class="mb-1.5 block text-xs font-semibold tracking-[0.1em] text-brand-muted uppercase">
                                    Password
                                </label>
                                <div class="group relative">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5">
                                        <x-icon name="lock-closed" class="size-4 text-brand-muted transition group-focus-within:text-brand-maroon" :stroke-width="1.5" />
                                    </div>
                                    <input
                                        id="password"
                                        name="password"
                                        type="password"
                                        autocomplete="current-password"
                                        required
                                        placeholder="Enter your password"
                                        class="block w-full rounded-2xl border border-brand-rose bg-brand-soft/60 py-3.5 pr-12 pl-11 text-base text-brand-ink shadow-sm transition duration-200 placeholder:text-brand-muted/55 focus:border-brand-maroon focus:bg-white focus:ring-4 focus:ring-brand-maroon/10 focus:outline-none"
                                    >
                                    <button
                                        id="toggle-password"
                                        type="button"
                                        class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-brand-muted transition hover:text-brand-dark"
                                        aria-label="Show password"
                                    >
                                        <x-icon id="eye-open" name="eye" class="size-4" :stroke-width="1.5" />
                                        <x-icon id="eye-closed" name="eye-slash" class="hidden size-4" :stroke-width="1.5" />
                                    </button>
                                </div>
                                <p id="password-error" class="mt-1.5 hidden text-sm text-red-600"></p>
                            </div>

                            <div class="flex items-center justify-between pt-0.5">
                                <label class="group flex cursor-pointer items-center gap-2.5">
                                    <input
                                        id="remember"
                                        name="remember"
                                        type="checkbox"
                                        class="size-4 rounded border-brand-rose text-brand-dark transition focus:ring-brand-maroon/30"
                                    >
                                    <span class="text-sm text-brand-muted transition group-hover:text-brand-dark">Remember me</span>
                                </label>
                                <span class="inline-flex items-center gap-1 text-xs font-medium text-brand-muted">
                                    <x-icon name="shield-check" class="size-3.5 text-brand-maroon" />
                                    Secure login
                                </span>
                            </div>

                            <button
                                id="submit-btn"
                                type="submit"
                                class="group relative mt-1 w-full overflow-hidden rounded-2xl bg-linear-to-r from-brand-sidebar via-brand-dark to-brand-maroon px-4 py-3.5 text-sm font-semibold tracking-[0.12em] text-white uppercase shadow-lg shadow-brand-dark/25 transition duration-300 hover:shadow-xl hover:shadow-brand-dark/30 focus:ring-2 focus:ring-brand-maroon/40 focus:ring-offset-2 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span class="absolute inset-0 -translate-x-full bg-linear-to-r from-transparent via-white/15 to-transparent transition-transform duration-700 ease-out group-hover:translate-x-full"></span>
                                <span class="relative flex items-center justify-center gap-2">
                                    <svg
                                        id="submit-spinner"
                                        class="hidden size-4 animate-spin"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                    >
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <span id="submit-label">Sign In</span>
                                    <x-icon name="chevron-right" class="size-4 opacity-80 transition group-hover:translate-x-0.5" />
                                </span>
                            </button>
                        </form>

                        <div class="relative mt-7 flex items-center gap-3">
                            <div class="h-px flex-1 bg-brand-rose"></div>
                            <p class="text-xs font-medium tracking-wide text-brand-muted uppercase">Gulf operations</p>
                            <div class="h-px flex-1 bg-brand-rose"></div>
                        </div>

                        <div class="relative mt-4 flex flex-wrap justify-center gap-2">
                            @foreach (['Oman', 'UAE', 'Qatar', 'Bahrain'] as $region)
                                <span class="rounded-full bg-brand-soft px-2.5 py-1 text-xs font-medium text-brand-muted ring-1 ring-brand-rose">
                                    {{ $region }}
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <p class="mt-8 text-center text-xs font-light tracking-wider text-brand-muted">
                        &copy; {{ date('Y') }} {{ config('app.name', 'Al Madina Group') }}. All rights reserved.
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
