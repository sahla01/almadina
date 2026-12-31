@props([
    'icon',
    'label',
    'value' => null,
    'delay' => 0,
    'tone' => 'brand',
    'meta' => null,
])

@php
    $tones = [
        'brand' => [
            'blob' => 'bg-brand-maroon/10 group-hover:bg-brand-maroon/20',
            'icon' => 'bg-gradient-to-br from-brand-dark to-brand-maroon text-brand-gold-light shadow-brand-dark/15',
        ],
        'emerald' => [
            'blob' => 'bg-emerald-400/10 group-hover:bg-emerald-400/20',
            'icon' => 'bg-gradient-to-br from-emerald-500 to-emerald-600 text-white shadow-emerald-900/15',
        ],
        'amber' => [
            'blob' => 'bg-amber-400/10 group-hover:bg-amber-400/20',
            'icon' => 'bg-gradient-to-br from-amber-500 to-amber-600 text-white shadow-amber-900/15',
        ],
        'rose' => [
            'blob' => 'bg-brand-rose group-hover:bg-brand-maroon/15',
            'icon' => 'bg-gradient-to-br from-brand-maroon to-brand-dark text-white shadow-brand-dark/15',
        ],
        'violet' => [
            'blob' => 'bg-violet-400/10 group-hover:bg-violet-400/20',
            'icon' => 'bg-gradient-to-br from-violet-500 to-purple-600 text-white shadow-purple-900/15',
        ],
        'gold' => [
            'blob' => 'bg-brand-gold/10 group-hover:bg-brand-gold/20',
            'icon' => 'bg-gradient-to-br from-brand-gold to-amber-500 text-white shadow-amber-900/15',
        ],
        'sky' => [
            'blob' => 'bg-sky-400/10 group-hover:bg-sky-400/20',
            'icon' => 'bg-gradient-to-br from-sky-500 to-sky-600 text-white shadow-sky-900/15',
        ],
    ];

    $palette = $tones[$tone] ?? $tones['brand'];
@endphp

<div
    {{ $attributes->class([
        'animate-fade-up group relative overflow-hidden rounded-2xl border border-white bg-white p-3.5 shadow-sm shadow-brand-dark/[0.04] ring-1 ring-brand-rose/40 transition hover:-translate-y-0.5 hover:shadow-md hover:ring-brand-maroon/10',
    ]) }}
    @if ($delay > 0) style="animation-delay: {{ $delay }}ms" @endif
>
    <div class="pointer-events-none absolute -top-6 -right-6 size-20 rounded-full blur-xl transition {{ $palette['blob'] }}"></div>
    <div class="relative flex items-center gap-3">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl shadow-sm {{ $palette['icon'] }}">
            <x-icon :name="$icon" class="size-4.5" />
        </span>
        <div class="min-w-0">
            <p class="text-xs font-semibold tracking-wide text-brand-muted uppercase">{{ $label }}</p>
            <p class="mt-0.5 text-xl font-bold tracking-tight text-brand-ink tabular-nums">
                @if ($value !== null)
                    {{ $value }}
                @else
                    {{ $slot }}
                @endif
            </p>
            @if ($meta)
                <p class="mt-0.5 text-xs font-medium text-brand-muted">{{ $meta }}</p>
            @endif
        </div>
    </div>
</div>
