const app = document.getElementById('admin-app');

if (app) {
    const sidebar = app.querySelector('#sidebar');
    const backdrop = app.querySelector('#sidebar-backdrop');
    const sidebarToggle = app.querySelector('#sidebar-toggle');
    const userMenuButton = app.querySelector('#user-menu-button');
    const userMenu = app.querySelector('#user-menu');
    const userMenuChevron = userMenuButton?.querySelector('svg');

    // Matches Tailwind `2xl` — permanent sidebar only above this width.
    // 1920×1080 @ 150% Windows scale ≈ 1280 CSS px (drawer mode).
    const desktopMq = window.matchMedia('(min-width: 1536px)');

    function setSidebarExpanded(expanded) {
        sidebarToggle?.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }

    function openSidebar() {
        if (desktopMq.matches) {
            return;
        }

        sidebar.classList.remove('-translate-x-full');
        backdrop.classList.remove('hidden');
        setSidebarExpanded(true);
    }

    function closeSidebar() {
        if (desktopMq.matches) {
            // Permanent rail: never force-hide with translate.
            backdrop.classList.add('hidden');
            setSidebarExpanded(false);

            return;
        }

        sidebar.classList.add('-translate-x-full');
        backdrop.classList.add('hidden');
        setSidebarExpanded(false);
    }

    function syncSidebarForViewport() {
        if (desktopMq.matches) {
            // Permanent mode: clear drawer state so CSS static layout wins cleanly.
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.add('hidden');
            setSidebarExpanded(false);
        } else {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
            setSidebarExpanded(false);
        }
    }

    sidebarToggle?.addEventListener('click', () => {
        if (desktopMq.matches) {
            return;
        }

        sidebar.classList.contains('-translate-x-full') ? openSidebar() : closeSidebar();
    });

    backdrop?.addEventListener('click', closeSidebar);

    // Close drawer when following a nav link (mobile / scaled desktop).
    sidebar?.querySelectorAll('a[href]').forEach((link) => {
        link.addEventListener('click', () => {
            if (!desktopMq.matches) {
                closeSidebar();
            }
        });
    });

    if (typeof desktopMq.addEventListener === 'function') {
        desktopMq.addEventListener('change', syncSidebarForViewport);
    } else if (typeof desktopMq.addListener === 'function') {
        desktopMq.addListener(syncSidebarForViewport);
    }

    userMenuButton?.addEventListener('click', (event) => {
        event.stopPropagation();
        userMenu.classList.toggle('hidden');
        userMenuChevron?.classList.toggle('rotate-180');
    });

    document.addEventListener('click', (event) => {
        if (!userMenu?.classList.contains('hidden') && !userMenu.contains(event.target) && !userMenuButton.contains(event.target)) {
            userMenu.classList.add('hidden');
            userMenuChevron?.classList.remove('rotate-180');
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeSidebar();
            userMenu?.classList.add('hidden');
            userMenuChevron?.classList.remove('rotate-180');
        }
    });

    app.querySelectorAll('.nav-group').forEach((group) => {
        const toggle = group.querySelector('.nav-group-toggle');
        const submenu = group.querySelector('.nav-submenu');
        const chevron = group.querySelector('.nav-chevron');

        toggle?.addEventListener('click', () => {
            const isOpen = group.dataset.open === '1';
            group.dataset.open = isOpen ? '0' : '1';

            submenu.classList.toggle('grid-rows-[1fr]', !isOpen);
            submenu.classList.toggle('opacity-100', !isOpen);
            submenu.classList.toggle('grid-rows-[0fr]', isOpen);
            submenu.classList.toggle('opacity-0', isOpen);
            chevron.classList.toggle('rotate-90', !isOpen);
        });
    });

    syncSidebarForViewport();

    // ── Notifications ─────────────────────────────────────────────────────────
    const notificationsButton = app.querySelector('#notifications-button');
    const notificationsPanel  = app.querySelector('#notifications-panel');
    const notificationsBadge  = app.querySelector('#notifications-badge');
    const notificationsList   = app.querySelector('#notifications-list');
    const notificationsEmpty  = app.querySelector('#notifications-empty');
    const notificationsLoading = app.querySelector('#notifications-loading');
    const readAllButton       = app.querySelector('#notifications-read-all');

    const indexUrl      = notificationsButton?.dataset.indexUrl ?? '';
    const readAllUrl    = notificationsButton?.dataset.readAllUrl ?? '';
    const readUrlBase   = notificationsButton?.dataset.readUrlBase ?? '';
    const csrfToken     = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    let notificationsPanelOpen = false;

    function formatNotificationItem(n) {
        const li = document.createElement('li');
        li.dataset.id = n.id;
        li.className = [
            'flex gap-3 px-4 py-3 transition cursor-pointer',
            n.is_read ? 'bg-white' : 'bg-brand-soft/60',
            'hover:bg-brand-soft',
        ].join(' ');
        li.innerHTML = `
            <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full ${n.is_read ? 'bg-brand-rose/60' : 'bg-brand-maroon/15'}">
                <svg xmlns="http://www.w3.org/2000/svg" class="size-3.5 ${n.is_read ? 'text-brand-muted' : 'text-brand-maroon'}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-brand-ink">${escapeHtml(n.title)}</p>
                <p class="line-clamp-2 text-xs text-brand-muted">${escapeHtml(n.message)}</p>
                <p class="mt-0.5 text-[0.68rem] text-brand-muted/70">${escapeHtml(n.created_at ?? '')}</p>
            </div>
            ${n.is_read ? '' : '<span class="mt-2 size-2 shrink-0 rounded-full bg-brand-maroon self-start"></span>'}
        `;

        if (!n.is_read) {
            li.addEventListener('click', () => markRead(n.id, li));
        }

        return li;
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function fetchNotifications() {
        if (!indexUrl) { return; }

        notificationsLoading?.classList.remove('hidden');
        notificationsEmpty?.classList.add('hidden');

        // Remove old items (keep loading + empty placeholders)
        notificationsList?.querySelectorAll('li[data-id]').forEach((el) => el.remove());

        try {
            const res  = await fetch(indexUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            const data = await res.json();

            notificationsLoading?.classList.add('hidden');

            const items = data.notifications ?? [];

            if (items.length === 0) {
                notificationsEmpty?.classList.remove('hidden');
            } else {
                items.forEach((n) => notificationsList?.appendChild(formatNotificationItem(n)));
            }

            // Badge
            if ((data.unread_count ?? 0) > 0) {
                notificationsBadge?.classList.remove('hidden');
            } else {
                notificationsBadge?.classList.add('hidden');
            }
        } catch {
            notificationsLoading?.classList.add('hidden');
            notificationsEmpty?.classList.remove('hidden');
        }
    }

    async function markRead(id, liEl) {
        try {
            await fetch(`${readUrlBase}/${id}/read`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            // Update UI without re-fetching
            liEl.classList.remove('bg-brand-soft/60');
            liEl.classList.add('bg-white');
            liEl.querySelector('.bg-brand-maroon\\/15')?.classList.replace('bg-brand-maroon/15', 'bg-brand-rose/60');
            liEl.querySelector('.text-brand-maroon')?.classList.replace('text-brand-maroon', 'text-brand-muted');
            liEl.querySelector('.size-2.bg-brand-maroon')?.remove();

            // Decrement badge
            const remaining = notificationsList?.querySelectorAll('li[data-id] .size-2.bg-brand-maroon').length ?? 0;
            if (remaining === 0) {
                notificationsBadge?.classList.add('hidden');
            }
        } catch { /* silent */ }
    }

    async function markAllRead() {
        if (!readAllUrl) { return; }
        try {
            await fetch(readAllUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
            });
            await fetchNotifications();
        } catch { /* silent */ }
    }

    function openNotifications() {
        notificationsPanelOpen = true;
        notificationsPanel?.classList.remove('hidden');
        notificationsButton?.setAttribute('aria-expanded', 'true');
        fetchNotifications();
    }

    function closeNotifications() {
        notificationsPanelOpen = false;
        notificationsPanel?.classList.add('hidden');
        notificationsButton?.setAttribute('aria-expanded', 'false');
    }

    notificationsButton?.addEventListener('click', (event) => {
        event.stopPropagation();
        notificationsPanelOpen ? closeNotifications() : openNotifications();
    });

    readAllButton?.addEventListener('click', (event) => {
        event.stopPropagation();
        markAllRead();
    });

    document.addEventListener('click', (event) => {
        if (
            notificationsPanelOpen &&
            !notificationsPanel?.contains(event.target) &&
            !notificationsButton?.contains(event.target)
        ) {
            closeNotifications();
        }
    });

    // Also close on Escape (already handled above for sidebar – extend it)
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && notificationsPanelOpen) {
            closeNotifications();
        }
    });

    // Show unread badge on initial page load without opening panel
    if (indexUrl) {
        fetch(indexUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
        })
            .then((r) => r.json())
            .then((data) => {
                if ((data.unread_count ?? 0) > 0) {
                    notificationsBadge?.classList.remove('hidden');
                }
            })
            .catch(() => {});
    }
    // ── End Notifications ─────────────────────────────────────────────────────
}

// Generic responsive row-detail toggle for static (non-Vue) tables: a
// [data-row-toggle] button reveals the [data-row-detail] row right after it.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-row-toggle]');
    if (!button) return;

    const detailRow = button.closest('tr')?.nextElementSibling;
    if (!detailRow?.hasAttribute('data-row-detail')) return;

    detailRow.classList.toggle('hidden');
    button.querySelector('svg')?.classList.toggle('rotate-180');
});
