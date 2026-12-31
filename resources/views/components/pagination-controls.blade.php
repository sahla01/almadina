@props(['pageExpr', 'lastPageExpr', 'goToPage', 'visibleWhen'])

<div v-if="{{ $visibleWhen }}" class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-6 py-4 sm:flex-row">
    <p class="text-xs text-zinc-500">Page {!! '{'.'{ ' . $pageExpr . ' }'.'}' !!} of {!! '{'.'{ ' . $lastPageExpr . ' }'.'}' !!}</p>
    <div class="flex items-center gap-1.5">
        <button type="button" v-on:click="{{ $goToPage }}({{ $pageExpr }} - 1)" :disabled="{{ $pageExpr }} <= 1"
            class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
            aria-label="Previous page">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
            </svg>
        </button>

        <button v-for="p in {{ $lastPageExpr }}" :key="p" type="button" v-on:click="{{ $goToPage }}(p)"
            :class="p === {{ $pageExpr }} ? 'bg-brand-dark text-white' : 'text-zinc-600 hover:bg-zinc-100'"
            class="flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition">
            @{{ p }}
        </button>

        <button type="button" v-on:click="{{ $goToPage }}({{ $pageExpr }} + 1)" :disabled="{{ $pageExpr }} >= {{ $lastPageExpr }}"
            class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
            aria-label="Next page">
            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
            </svg>
        </button>
    </div>
</div>
