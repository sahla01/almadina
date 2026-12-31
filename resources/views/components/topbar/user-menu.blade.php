<div class="relative">
    <button
        id="user-menu-button"
        type="button"
        class="flex items-center gap-2.5 rounded-full border border-brand-rose bg-white py-1 pr-2.5 pl-1 shadow-sm shadow-brand-dark/[0.03] transition hover:border-brand-maroon/30 hover:bg-brand-soft"
    >
        <span class="flex size-8 items-center justify-center rounded-full bg-brand-dark text-xs font-semibold text-brand-gold-light">
            {{ collect(explode(' ', auth()->user()->name ?? 'A M'))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
        </span>
        <span class="hidden min-w-0 text-left sm:block">
            <span class="block max-w-[9rem] truncate text-sm font-semibold text-brand-ink xl:max-w-[12rem]">{{ auth()->user()->name ?? 'Admin User' }}</span>
        </span>
        <x-icon name="chevron-down" class="hidden size-4 shrink-0 text-brand-muted transition sm:block" />
    </button>

    <div
        id="user-menu"
        class="absolute right-0 z-50 mt-2 hidden w-60 origin-top-right rounded-2xl border border-brand-rose bg-white py-1.5 shadow-xl shadow-brand-dark/10"
    >
        <div class="border-b border-brand-rose/60 px-4 py-3">
            <p class="truncate text-sm font-semibold text-brand-ink">{{ auth()->user()->name ?? 'Admin User' }}</p>
            <p class="truncate text-sm text-brand-muted">{{ auth()->user()->email ?? '' }}</p>
        </div>
        {{-- <div class="py-1">
            <a href="#" class="flex items-center gap-2.5 px-4 py-2 text-sm text-brand-muted transition hover:bg-brand-soft hover:text-brand-dark">
                <x-icon name="user-circle" class="size-4 text-brand-muted" />
                Your Profile
            </a>
            <a href="#" class="flex items-center gap-2.5 px-4 py-2 text-sm text-brand-muted transition hover:bg-brand-soft hover:text-brand-dark">
                <x-icon name="adjustments" class="size-4 text-brand-muted" />
                Account Settings
            </a>
        </div> --}}
        <div class="my-1 border-t border-brand-rose/60"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-2.5 px-4 py-2 text-left text-sm text-red-600 transition hover:bg-red-50">
                <x-icon name="arrow-right-on-rectangle" class="size-4" />
                Sign Out
            </button>
        </form>
    </div>
</div>
