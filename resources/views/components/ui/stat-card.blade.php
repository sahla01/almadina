@props(['icon', 'label', 'value', 'meta' => null, 'trend' => null, 'up' => true, 'delay' => 0, 'color' => null, 'countTarget' => null])

@php
    $iconColors = [
        'users' => 'bg-sky-500/10 text-sky-600',
        'map-pin' => 'bg-brand-gold/15 text-brand-gold',
        'book-open' => 'bg-violet-500/10 text-violet-600',
        'identification' => 'bg-emerald-500/10 text-emerald-600',
        'archive-box' => 'bg-brand-maroon/10 text-brand-maroon',
        'truck' => 'bg-amber-500/10 text-amber-600',
        'grid' => 'bg-brand-rose text-brand-dark',
    ];

    $iconColor = $iconColors[$color ?? $icon] ?? 'bg-brand-dark text-brand-gold-light';
@endphp

<div
    {{ $attributes->class(['group animate-fade-up rounded-2xl border border-white bg-white p-5 shadow-sm shadow-brand-dark/[0.04] ring-1 ring-brand-rose/40 transition duration-300 hover:-translate-y-0.5 hover:shadow-md hover:shadow-brand-dark/[0.07]']) }}
    style="animation-delay: {{ $delay }}ms"
>
    <div class="flex items-start justify-between">
        <span class="flex size-11 items-center justify-center rounded-2xl {{ $iconColor }} transition duration-300 group-hover:scale-105">
            <x-icon :name="$icon" class="size-5" />
        </span>
        @if ($trend)
            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $up ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                <x-icon name="trending" class="size-3 {{ $up ? '' : 'rotate-180' }}" :stroke-width="2.5" />
                {{ $trend }}
            </span>
        @endif
    </div>
    <p class="mt-4 text-2xl font-semibold tracking-tight text-brand-ink">
        @if ($countTarget !== null)
            <span data-count-up data-target="{{ $countTarget }}">0</span>
        @else
            {{ $value }}
        @endif
    </p>
    <p class="mt-1 text-sm font-medium text-brand-muted">{{ $label }}</p>
    @if ($meta)
        <p class="mt-0.5 text-sm text-brand-muted/80">{{ $meta }}</p>
    @endif
</div>
