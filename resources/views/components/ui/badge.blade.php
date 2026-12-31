@props(['variant' => 'neutral'])

@php
    $variants = [
        'success' => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/20',
        'warning' => 'bg-amber-50 text-amber-700 ring-1 ring-amber-600/20',
        'danger' => 'bg-red-50 text-red-700 ring-1 ring-red-600/20',
        'neutral' => 'bg-brand-soft text-brand-muted ring-1 ring-brand-rose',
        'gold' => 'bg-brand-gold/10 text-brand-dark ring-1 ring-brand-gold/25',
        'brand' => 'bg-brand-rose text-brand-dark ring-1 ring-brand-maroon/15',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold', $variants[$variant] ?? $variants['neutral']]) }}>
    {{ $slot }}
</span>
