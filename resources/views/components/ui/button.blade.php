@props(['variant' => 'primary', 'href' => null, 'type' => 'button'])

@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60';

    $variants = [
        'primary' => 'bg-brand-dark text-white hover:bg-brand-darker focus:ring-brand-maroon/40',
        'secondary' => 'border border-brand-rose bg-white text-brand-ink hover:bg-brand-soft focus:ring-brand-rose',
        'ghost' => 'text-brand-muted hover:bg-brand-soft hover:text-brand-dark focus:ring-brand-rose',
        'danger' => 'bg-red-600 text-white hover:bg-red-700 focus:ring-red-300',
    ];

    $classes = $base . ' ' . ($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
