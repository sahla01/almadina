@props(['title' => null, 'subtitle' => null, 'padded' => true])

<div {{ $attributes->class(['rounded-2xl border border-white bg-white shadow-sm shadow-brand-dark/[0.04] ring-1 ring-brand-rose/40']) }}>
    @if ($title || isset($action))
        <div class="flex items-center justify-between gap-4 border-b border-brand-rose/50 px-5 py-4 sm:px-6 sm:py-5">
            <div>
                @if ($title)
                    <h2 class="text-base font-semibold text-brand-ink">{{ $title }}</h2>
                @endif
                @if ($subtitle || isset($subtitleContent))
    <div class="text-sm text-brand-muted">
        @if (isset($subtitleContent))
            {{ $subtitleContent }}
        @else
            {{ $subtitle }}
        @endif
    </div>
@endif
            </div>
            @isset($action)
                {{ $action }}
            @endisset
        </div>
    @endif

    @php
        $bodyClass = $padded ? (($title || isset($action)) ? 'px-5 py-4 sm:px-6 sm:py-5' : 'p-5 sm:p-6') : '';
    @endphp
    <div class="{{ $bodyClass }}">
        {{ $slot }}
    </div>
</div>
