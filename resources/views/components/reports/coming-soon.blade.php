@props(['icon' => 'chart-bar', 'points' => []])

<div class="mx-auto flex max-w-2xl flex-col items-center rounded-2xl border border-zinc-200/80 bg-white px-8 py-16 text-center shadow-sm shadow-zinc-900/[0.03]">
    <span class="flex size-14 items-center justify-center rounded-2xl bg-brand-dark text-brand-gold-light shadow-sm">
        <x-icon :name="$icon" class="size-7" />
    </span>
    <h2 class="mt-5 text-lg font-semibold text-zinc-900">Report coming soon</h2>
    <p class="mt-2 max-w-md text-sm text-zinc-500">
        {{ $slot }}
    </p>

    @if (count($points))
        <ul class="mt-6 grid w-full gap-2 text-left sm:grid-cols-2">
            @foreach ($points as $point)
                <li class="flex items-center gap-2 rounded-lg bg-zinc-50 px-3 py-2 text-xs font-medium text-zinc-600">
                    <span class="size-1.5 shrink-0 rounded-full bg-brand-gold"></span>
                    {{ $point }}
                </li>
            @endforeach
        </ul>
    @endif
</div>
