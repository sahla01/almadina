@props(['icon', 'label', 'items' => []])

@php
    $routeIsActive = fn (string $route) => str_contains($route, '.')
        // ? request()->routeIs(explode('.', $route)[0] . '.*')
        ? request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.') . '.*')
        : request()->routeIs($route);
    $isGroupActive = collect($items)->contains(fn ($item) => $routeIsActive($item['route']));
@endphp

<div class="nav-group" data-open="{{ $isGroupActive ? '1' : '0' }}">
    <button
        type="button"
        class="nav-group-toggle group flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2.5 text-left text-sm font-medium transition
            {{ $isGroupActive
                ? 'bg-white/10 text-white'
                : 'text-white/55 hover:bg-white/5 hover:text-white' }}"
    >
        <span class="flex size-7 shrink-0 items-center justify-center rounded-lg {{ $isGroupActive ? 'bg-brand-maroon/40 text-brand-gold-light' : 'text-white/45 group-hover:text-brand-gold-light' }}">
            <x-icon :name="$icon" class="size-4" />
        </span>
        <span class="flex-1 truncate">{{ $label }}</span>
        <x-icon
            name="chevron-right"
            :stroke-width="2"
            class="nav-chevron size-3.5 shrink-0 text-white/35 transition-transform duration-200 {{ $isGroupActive ? 'rotate-90 text-brand-gold-light' : '' }}"
        />
    </button>
    <div
        class="nav-submenu grid transition-all duration-200 ease-out {{ $isGroupActive ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0' }}"
        style="overflow: hidden"
    >
        <div class="min-h-0 space-y-0.5 py-1 pl-3">
            @foreach ($items as $item)
                @php $itemActive = $routeIsActive($item['route']); @endphp
                <a
                    href="{{ Route::has($item['route']) ? route($item['route']) : '#' }}"
                    class="flex items-center gap-2 rounded-lg py-2 pr-2 pl-3 text-sm transition
                        {{ $itemActive
                            ? 'bg-brand-maroon/90 font-medium text-white shadow-sm shadow-black/15'
                            : 'text-white/45 hover:bg-white/5 hover:text-white' }}"
                >
                    <span class="size-1.5 shrink-0 rounded-full {{ $itemActive ? 'bg-brand-gold-light' : 'bg-white/25' }}"></span>
                    <span class="flex-1 truncate">{{ $item['label'] }}</span>
                    @if (!empty($item['badge']))
                        <span class="rounded-full bg-brand-gold/20 px-1.5 py-0.5 text-xs font-semibold text-brand-gold-light">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
</div>
