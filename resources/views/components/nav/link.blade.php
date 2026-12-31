@props(['route', 'icon', 'label'])

@php
    $isActive = str_contains($route, '.')
        ? request()->routeIs(\Illuminate\Support\Str::beforeLast($route, '.') . '.*')
        : request()->routeIs($route);
@endphp

<a
    href="{{ Route::has($route) ? route($route) : '#' }}"
    class="group flex items-center gap-2.5 rounded-xl px-2.5 py-2.5 text-sm font-medium transition
        {{ $isActive
            ? 'bg-brand-maroon text-white shadow-md shadow-black/20'
            : 'text-white/55 hover:bg-white/5 hover:text-white' }}"
>
    <span class="flex size-7 shrink-0 items-center justify-center rounded-lg {{ $isActive ? 'bg-white/10 text-brand-gold-light' : 'text-white/45 group-hover:text-brand-gold-light' }}">
        <x-icon :name="$icon" class="size-4" />
    </span>
    <span class="flex-1 truncate">{{ $label }}</span>
</a>
