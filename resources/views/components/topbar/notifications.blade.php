{{-- Notification bell + dropdown panel --}}
<div class="relative">
    <button
        id="notifications-button"
        type="button"
        class="relative flex size-9 items-center justify-center rounded-xl text-brand-muted transition hover:bg-brand-soft hover:text-brand-dark"
        aria-label="Notifications"
        aria-haspopup="true"
        aria-expanded="false"
        data-index-url="{{ route('web.notifications.index') }}"
        data-read-all-url="{{ route('web.notifications.read-all') }}"
        data-read-url-base="{{ url('web/notifications') }}"
    >
        <x-icon name="bell" class="size-5" />
        <span
            id="notifications-badge"
            class="absolute top-1.5 right-1.5 hidden size-2 rounded-full bg-brand-maroon ring-2 ring-white"
        ></span>
    </button>

    {{-- Dropdown panel --}}
    <div
        id="notifications-panel"
        class="absolute right-0 z-50 mt-2 hidden w-80 origin-top-right rounded-2xl border border-brand-rose bg-white shadow-xl shadow-brand-dark/10 sm:w-96"
        role="dialog"
        aria-label="Notifications"
    >
        {{-- Header --}}
        <div class="flex items-center justify-between border-b border-brand-rose/60 px-4 py-3">
            <span class="text-sm font-semibold text-brand-ink">Notifications</span>
            <button
                id="notifications-read-all"
                type="button"
                class="text-xs font-medium text-brand-maroon hover:underline"
            >
                Mark all as read
            </button>
        </div>

        {{-- List --}}
        <ul
            id="notifications-list"
            class="max-h-80 divide-y divide-brand-rose/40 overflow-y-auto overscroll-contain"
        >
            <li id="notifications-empty" class="hidden px-4 py-6 text-center text-sm text-brand-muted">
                No notifications yet.
            </li>
            <li id="notifications-loading" class="px-4 py-6 text-center text-sm text-brand-muted">
                Loading…
            </li>
        </ul>
    </div>
</div>
