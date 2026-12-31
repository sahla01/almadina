
import Chart from 'chart.js/auto';

const app = document.getElementById('dashboard-app');

if (app) {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function animateCount(el) {
        const target = Number(el.dataset.target || 0);

        if (prefersReducedMotion || !target) {
            el.textContent = target.toLocaleString();
            return;
        }

        const duration = 1100;
        const start = performance.now();

        function tick(now) {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = Math.round(target * eased).toLocaleString();

            if (progress < 1) requestAnimationFrame(tick);
        }

        requestAnimationFrame(tick);
    }

    const countEls = app.querySelectorAll('[data-count-up]');

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        animateCount(entry.target);
                        observer.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.4 }
        );

        countEls.forEach((el) => observer.observe(el));
    } else {
        countEls.forEach(animateCount);
    }

    const trendCanvas = document.getElementById('visits-trend-chart');
    const salesmanSelect = document.getElementById('salesmen');
    let visitsTrendChart = null;
    if (trendCanvas) {
        const labels = JSON.parse(trendCanvas.dataset.labels || '[]');
        const values = JSON.parse(trendCanvas.dataset.values || '[]');

        visitsTrendChart = new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Visits',
                        data: values,
                        borderColor: '#5c1630',
                        backgroundColor: (context) => {
                            const { ctx, chartArea } = context.chart;
                            if (!chartArea) return 'rgba(201, 162, 39, 0.15)';
                            const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                            gradient.addColorStop(0, 'rgba(201, 162, 39, 0.32)');
                            gradient.addColorStop(1, 'rgba(201, 162, 39, 0)');
                            return gradient;
                        },
                        borderWidth: 2.5,
                        tension: 0.4,
                        fill: true,
                        pointRadius: 0,
                        pointHoverRadius: 5,
                        pointHitRadius: 20,
                        pointHoverBackgroundColor: '#c9a227',
                        pointHoverBorderColor: '#fff',
                        pointHoverBorderWidth: 2,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 1200, easing: 'easeOutQuart' },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#5c1630',
                        padding: 10,
                        cornerRadius: 8,
                        displayColors: false,
                        callbacks: {
                            label: (item) => `${item.parsed.y} ${item.parsed.y === 1 ? 'visit' : 'visits'}`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#71717a', font: { size: 11 } },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f4f4f5' },
                        ticks: { precision: 0, color: '#a1a1aa', font: { size: 11 } },
                    },
                },
            },
        });
    }

    // Salesman filter
    if (salesmanSelect) {
        salesmanSelect.addEventListener('change', async () => {
            const salesmanId = salesmanSelect.value;
            try {
                const url = salesmanId
                    ? `/dashboard/visits-trend?salesman_id=${salesmanId}`
                    : '/dashboard/visits-trend';

                const response = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await response.json();

                if (!visitsTrendChart) return;

                visitsTrendChart.data.labels = data.map(
                    item => item.day
                );

                visitsTrendChart.data.datasets[0].data = data.map(
                    item => item.value
                );

                visitsTrendChart.update();

                const totalEl = document.getElementById('trend-week-total');
                const avgEl = document.getElementById('trend-week-avg');
                const bestDayEl = document.getElementById('trend-best-day');
                const bestDaySubEl = document.getElementById('trend-best-day-sub');

                if (Array.isArray(data) && data.length > 0) {
                    const values = data.map(item => Number(item.value) || 0);
                    const total = values.reduce((sum, v) => sum + v, 0);
                    const avg = values.length > 0 ? (total / values.length).toFixed(1) : 0;
                    const best = [...data].sort((a, b) => (Number(b.value) || 0) - (Number(a.value) || 0))[0];

                    if (totalEl) totalEl.textContent = total.toLocaleString();
                    if (avgEl) avgEl.textContent = avg;
                    if (bestDayEl) bestDayEl.textContent = best && Number(best.value) > 0 ? best.day : '—';
                    if (bestDaySubEl) bestDaySubEl.textContent = `Best day (${best ? (best.value || 0) : 0})`;
                }

            } catch (error) {
                console.error('Visits Trend error:', error);
            }
        });
    }

    const mapEl = document.getElementById('dashboard-customer-map');

    if (mapEl) {
        loadLeaflet(() => initCustomerMap(mapEl));
    }
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = value ?? '';
    return div.innerHTML;
}

function debounce(fn, delay) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
}

async function geocodeCities(query) {
    const params = new URLSearchParams({
        format: 'jsonv2',
        q: query,
        addressdetails: '1',
        limit: '6',
    });

    const response = await fetch(`https://nominatim.openstreetmap.org/search?${params.toString()}`, {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) throw new Error('Geocoding request failed');

    const results = await response.json();

    return results.map((result) => ({
        id: result.place_id,
        label: result.display_name.split(',').slice(0, 3).join(', '),
        lat: parseFloat(result.lat),
        lng: parseFloat(result.lon),
        boundingBox: Array.isArray(result.boundingbox) ? result.boundingbox.map(Number) : null,
    }));
}

function initialsOf(name) {
    const trimmed = (name || '').trim();
    if (!trimmed) return '?';

    const parts = trimmed.split(/\s+/);
    const first = parts[0].charAt(0) || '';
    const last = parts.length > 1 ? parts[parts.length - 1].charAt(0) : '';

    return (first + last).toUpperCase();
}

function popupIcon(pathD) {
    return `<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#a1a1aa" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;">${pathD}</svg>`;
}

const POPUP_ICON_PATHS = {
    tag: '<path d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" /><path d="M6 6h.008v.008H6V6Z" />',
    pin: '<path d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />',
    phone: '<path d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 6.75Z" />',
};

function buildPopupContent(point, groupColor) {
    const primaryName = point.shop_name || point.name || 'Customer';
    const subName = point.shop_name && point.name && point.shop_name !== point.name ? escapeHtml(point.name) : null;
    const name = escapeHtml(primaryName);
    const city = point.city ? escapeHtml(point.city) : null;
    const code = point.code ? escapeHtml(point.code) : null;
    const phone = point.phone ? escapeHtml(point.phone) : null;
    const groupName = escapeHtml(point.customer_group || 'Ungrouped');

    const detailRows = [
        code ? { icon: POPUP_ICON_PATHS.tag, text: code, mono: true } : null,
        city ? { icon: POPUP_ICON_PATHS.pin, text: city } : null,
        phone ? { icon: POPUP_ICON_PATHS.phone, text: phone } : null,
    ].filter(Boolean);

    return `
        <div style="min-width:220px;max-width:260px;overflow:hidden;font-family:inherit;">
            <div style="height:4px;background:${groupColor};"></div>
            <div style="padding:0.875rem 1rem 1rem;">
                <div style="display:flex;align-items:center;gap:0.625rem;">
                    <span style="display:flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;flex-shrink:0;border-radius:9999px;background:color-mix(in srgb, ${groupColor} 16%, white);color:${groupColor};font-size:0.7rem;font-weight:700;letter-spacing:0.02em;">${escapeHtml(initialsOf(primaryName))}</span>
                    <div style="min-width:0;flex:1;">
                        <p style="margin:0;font-size:0.875rem;font-weight:600;line-height:1.3;color:#18181b;">${name}</p>
                        ${subName ? `<p style="margin:0.0625rem 0 0;font-size:0.7rem;color:#a1a1aa;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${subName}</p>` : ''}
                    </div>
                </div>

                <div style="margin-top:0.625rem;display:flex;flex-wrap:wrap;gap:0.375rem;">
                    <span style="display:inline-flex;align-items:center;border-radius:9999px;padding:0.1875rem 0.5rem;font-size:0.65rem;font-weight:600;background:color-mix(in srgb, ${groupColor} 14%, white);color:${groupColor};">${groupName}</span>
                </div>

                ${detailRows.length > 0 ? `
                <div style="margin-top:0.75rem;border-top:1px solid #f4f4f5;padding-top:0.625rem;display:flex;flex-direction:column;gap:0.375rem;">
                    ${detailRows.map((row) => `
                        <div style="display:flex;align-items:center;gap:0.4375rem;font-size:0.75rem;color:#52525b;${row.mono ? 'font-family:ui-monospace,monospace;' : ''}">
                            ${popupIcon(row.icon)}<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${row.text}</span>
                        </div>
                    `).join('')}
                </div>` : ''}

                ${point.url ? `
                <a href="${point.url}" class="brand-popup-cta" style="margin-top:0.75rem;display:flex;align-items:center;justify-content:center;gap:0.3rem;border-radius:0.5rem;background:#5c1630;color:#fff;padding:0.5rem 0;font-size:0.75rem;font-weight:600;text-decoration:none;">
                    View Profile
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                </a>` : ''}
            </div>
        </div>
    `;
}

function loadLeaflet(callback) {
    if (typeof window.L !== 'undefined') {
        callback();
        return;
    }

    let script = document.querySelector('#leaflet-js');

    if (!script) {
        script = document.createElement('script');
        script.id = 'leaflet-js';
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        document.body.appendChild(script);
    }

    script.addEventListener('load', callback, { once: true });
}

function initCustomerMap(mapEl) {
    const points = JSON.parse(mapEl.dataset.points || '[]');

    if (points.length === 0) return;

    const groupColors = JSON.parse(mapEl.dataset.groupColors || '{}');
    const fallbackColor = mapEl.dataset.fallbackColor || '#71717a';

    const map = window.L.map(mapEl, { scrollWheelZoom: false }).setView([points[0].lat, points[0].lng], 6);

    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors',
    maxZoom: 19,
}).addTo(map)

    const bounds = [];
    const markerEntries = [];

    points.forEach((point) => {
        const color = groupColors[point.customer_group_id] || fallbackColor;

        const marker = window.L.circleMarker([point.lat, point.lng], {
            radius: 8,
            fillColor: color,
            color: '#fff',
            weight: 2,
            fillOpacity: 0.9,
        }).addTo(map);

        marker.bindPopup(buildPopupContent(point, color), {
            className: 'brand-popup',
            minWidth: 220,
            maxWidth: 260,
        });

        markerEntries.push({ marker, point, color });
        bounds.push([point.lat, point.lng]);
    });

    const fullBounds = bounds.length > 1 ? window.L.latLngBounds(bounds) : null;

    if (fullBounds) {
        map.fitBounds(fullBounds, { padding: [30, 30] });
    }

    setTimeout(() => map.invalidateSize(), 150);

    initMapFullscreenToggle(mapEl, map);
    initMapSearch(mapEl, map, markerEntries, fullBounds);
}

function initMapSearch(mapEl, map, markerEntries, fullBounds) {
    const wrapper = mapEl.parentElement;
    if (!wrapper) return;

    const toggleBtn = wrapper.querySelector('[data-map-search-toggle]');
    const panel = wrapper.querySelector('[data-map-search-panel]');
    const closeBtn = wrapper.querySelector('[data-map-search-close]');
    const input = wrapper.querySelector('[data-map-search-input]');
    const resultsEl = wrapper.querySelector('[data-map-search-results]');
    const emptyEl = wrapper.querySelector('[data-map-search-empty]');
    const hintEl = wrapper.querySelector('[data-map-search-hint]');
    const modeButtons = wrapper.querySelectorAll('[data-map-search-mode]');

    if (!toggleBtn || !panel || !input || markerEntries.length === 0) {
        toggleBtn?.classList.add('hidden');
        return;
    }

    let mode = 'customers';
    let cityGeocodeRequestId = 0;
    const debouncedGeocodeCities = debounce((query, callback) => {
        geocodeCities(query)
            .then((places) => callback(null, places))
            .catch((error) => callback(error, []));
    }, 450);

    function setActiveTab() {
        modeButtons.forEach((btn) => {
            const isActive = btn.dataset.mapSearchMode === mode;
            btn.classList.toggle('bg-white', isActive);
            btn.classList.toggle('text-zinc-900', isActive);
            btn.classList.toggle('shadow-sm', isActive);
            btn.classList.toggle('text-zinc-500', !isActive);
        });
    }

    function showAllMarkers() {
        markerEntries.forEach(({ marker }) => {
            if (!map.hasLayer(marker)) marker.addTo(map);
        });
    }

    function showOnlyMarkers(entries) {
        const keep = new Set(entries.map((entry) => entry.marker));

        markerEntries.forEach(({ marker }) => {
            const shouldShow = keep.has(marker);
            const isShown = map.hasLayer(marker);

            if (shouldShow && !isShown) marker.addTo(map);
            if (!shouldShow && isShown) map.removeLayer(marker);
        });
    }

    function fitToEntries(entries) {
        if (entries.length === 0) return;

        if (entries.length === 1) {
            map.setView([entries[0].point.lat, entries[0].point.lng], Math.max(map.getZoom(), 13));
            return;
        }

        map.fitBounds(window.L.latLngBounds(entries.map((entry) => [entry.point.lat, entry.point.lng])), { padding: [40, 40] });
    }

    function clearResults() {
        resultsEl.innerHTML = '';
    }

    function renderCustomerResults(query) {
        const matches = markerEntries.filter(({ point }) => {
            if (!query) return true;
            const haystack = [point.name, point.shop_name, point.code, point.address].filter(Boolean).join(' ').toLowerCase();
            return haystack.includes(query);
        });

        showOnlyMarkers(matches);
        clearResults();

        if (query && matches.length === 0) {
            emptyEl.classList.remove('hidden');
            hintEl.classList.add('hidden');
            return;
        }

        emptyEl.classList.add('hidden');

        if (!query) {
            hintEl.classList.remove('hidden');
            return;
        }

        hintEl.classList.add('hidden');
        fitToEntries(matches);

        const shown = matches.slice(0, 20);

        shown.forEach(({ marker, point, color }) => {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left transition hover:bg-zinc-50';
            const primaryTitle = point.shop_name || point.name || 'Customer';
            const subTitle = [
                point.shop_name && point.name && point.shop_name !== point.name ? point.name : null,
                point.city,
                point.code,
            ].filter(Boolean).join(' · ');

            row.innerHTML = `
                <span class="size-2 shrink-0 rounded-full" style="background:${color}"></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-zinc-800">${escapeHtml(primaryTitle)}</span>
                    <span class="block truncate text-xs text-zinc-400">${escapeHtml(subTitle)}</span>
                </span>
            `;
            row.addEventListener('click', () => {
                map.setView(marker.getLatLng(), Math.max(map.getZoom(), 14));
                marker.openPopup();
                closePanel();
            });
            resultsEl.appendChild(row);
        });

        if (matches.length > shown.length) {
            const more = document.createElement('p');
            more.className = 'px-2 py-1.5 text-xs text-zinc-400';
            more.textContent = `+${matches.length - shown.length} more match${matches.length - shown.length === 1 ? '' : 'es'} shown on the map`;
            resultsEl.appendChild(more);
        }
    }

    function renderShopResults(query) {
        const matches = markerEntries.filter(({ point }) => {
            if (!query) return Boolean(point.shop_name);
            const shop = (point.shop_name || '').toLowerCase();
            return shop.includes(query);
        });

        showOnlyMarkers(matches);
        clearResults();

        if (query && matches.length === 0) {
            emptyEl.classList.remove('hidden');
            hintEl.classList.add('hidden');
            return;
        }

        emptyEl.classList.add('hidden');

        if (!query) {
            hintEl.classList.remove('hidden');
            return;
        }

        hintEl.classList.add('hidden');
        fitToEntries(matches);

        const shown = matches.slice(0, 20);

        shown.forEach(({ marker, point, color }) => {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left transition hover:bg-zinc-50';
            const shopTitle = point.shop_name || point.name || 'Unnamed Shop';
            const subTitle = [
                point.name && point.name !== point.shop_name ? point.name : null,
                point.city,
                point.code,
            ].filter(Boolean).join(' · ');

            row.innerHTML = `
                <span class="size-2 shrink-0 rounded-full" style="background:${color}"></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-zinc-800">${escapeHtml(shopTitle)}</span>
                    <span class="block truncate text-xs text-zinc-400">${escapeHtml(subTitle)}</span>
                </span>
            `;
            row.addEventListener('click', () => {
                map.setView(marker.getLatLng(), Math.max(map.getZoom(), 14));
                marker.openPopup();
                closePanel();
            });
            resultsEl.appendChild(row);
        });

        if (matches.length > shown.length) {
            const more = document.createElement('p');
            more.className = 'px-2 py-1.5 text-xs text-zinc-400';
            more.textContent = `+${matches.length - shown.length} more match${matches.length - shown.length === 1 ? '' : 'es'} shown on the map`;
            resultsEl.appendChild(more);
        }
    }

    function renderCityResults(query) {
        const cityMap = new Map();

        markerEntries.forEach((entry) => {
            const city = entry.point.city;
            if (!city) return;
            if (!cityMap.has(city)) cityMap.set(city, []);
            cityMap.get(city).push(entry);
        });

        const localCities = Array.from(cityMap.entries())
            .filter(([city]) => !query || city.toLowerCase().includes(query))
            .sort((a, b) => a[0].localeCompare(b[0]));

        clearResults();
        hintEl.classList.add('hidden');

        const localSection = document.createElement('div');
        resultsEl.appendChild(localSection);

        if (localCities.length > 0) {
            emptyEl.classList.add('hidden');

            const visibleEntries = localCities.flatMap(([, entries]) => entries);
            showOnlyMarkers(visibleEntries);
            if (query) fitToEntries(visibleEntries);

            if (query) {
                const heading = document.createElement('p');
                heading.className = 'px-2 pt-1 pb-1 text-xs font-semibold tracking-wide text-zinc-400 uppercase';
                heading.textContent = 'Your customers';
                localSection.appendChild(heading);
            }

            localCities.forEach(([city, entries]) => {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'flex w-full items-center justify-between gap-2 rounded-lg px-2 py-2 text-left transition hover:bg-zinc-50';
                row.innerHTML = `
                    <span class="flex items-center gap-2 truncate text-sm font-medium text-zinc-800">
                        ${popupIcon(POPUP_ICON_PATHS.pin)}${escapeHtml(city)}
                    </span>
                    <span class="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-500">${entries.length}</span>
                `;
                row.addEventListener('click', () => {
                    showOnlyMarkers(entries);
                    fitToEntries(entries);
                });
                localSection.appendChild(row);
            });
        } else if (!query) {
            emptyEl.classList.remove('hidden');
            showAllMarkers();
        }

        if (!query) return;

        // Any city worldwide, not just ones with plotted customers — via OpenStreetMap's Nominatim geocoder.
        if (query.length < 3) return;

        const geocodeSection = document.createElement('div');
        geocodeSection.className = localCities.length > 0 ? 'mt-1 border-t border-zinc-100 pt-1' : '';
        resultsEl.appendChild(geocodeSection);

        const loadingMsg = document.createElement('p');
        loadingMsg.className = 'px-2 py-2 text-xs text-zinc-400';
        loadingMsg.textContent = 'Searching more places…';
        geocodeSection.appendChild(loadingMsg);

        const requestId = ++cityGeocodeRequestId;

        debouncedGeocodeCities(query, (error, places) => {
            if (requestId !== cityGeocodeRequestId) return; // superseded by a newer query

            geocodeSection.innerHTML = '';

            if (error) {
                const msg = document.createElement('p');
                msg.className = 'px-2 py-2 text-xs text-zinc-400';
                msg.textContent = 'Unable to search more places right now.';
                geocodeSection.appendChild(msg);
                return;
            }

            if (places.length === 0) {
                if (localCities.length === 0) emptyEl.classList.remove('hidden');
                return;
            }

            emptyEl.classList.add('hidden');

            const heading = document.createElement('p');
            heading.className = 'px-2 pt-1 pb-1 text-xs font-semibold tracking-wide text-zinc-400 uppercase';
            heading.textContent = 'More places';
            geocodeSection.appendChild(heading);

            places.forEach((place) => {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-left transition hover:bg-zinc-50';
                row.innerHTML = `
                    ${popupIcon(POPUP_ICON_PATHS.pin)}
                    <span class="min-w-0 flex-1 truncate text-sm text-zinc-700">${escapeHtml(place.label)}</span>
                `;
                row.addEventListener('click', () => {
                    showAllMarkers();

                    if (place.boundingBox) {
                        const [south, north, west, east] = place.boundingBox;
                        map.fitBounds([[south, west], [north, east]], { padding: [30, 30] });
                    } else {
                        map.setView([place.lat, place.lng], 12);
                    }
                });
                geocodeSection.appendChild(row);
            });
        });
    }

    function runQuery() {
        const query = input.value.trim().toLowerCase();

        if (mode === 'customers') {
            renderCustomerResults(query);
        } else if (mode === 'shops') {
            renderShopResults(query);
        } else {
            renderCityResults(query);
        }
    }

    function openPanel() {
        panel.classList.remove('hidden');
        setTimeout(() => input.focus(), 50);
    }

    function closePanel() {
        panel.classList.add('hidden');
    }

    toggleBtn.addEventListener('click', () => {
        if (panel.classList.contains('hidden')) {
            openPanel();
        } else {
            closePanel();
        }
    });

    closeBtn?.addEventListener('click', closePanel);

    modeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            mode = btn.dataset.mapSearchMode;
            input.value = '';
            if (mode === 'city') {
                input.placeholder = 'Search city…';
            } else if (mode === 'shops') {
                input.placeholder = 'Search shop name…';
            } else {
                input.placeholder = 'Search customer, shop, code…';
            }
            setActiveTab();
            showAllMarkers();
            if (fullBounds) map.fitBounds(fullBounds, { padding: [30, 30] });
            runQuery();
            input.focus();
        });
    });

    input.addEventListener('input', runQuery);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
            closePanel();
        }
    });

    setActiveTab();
}

function initMapFullscreenToggle(mapEl, map) {
    const wrapper = mapEl.parentElement;
    const toggleBtn = wrapper?.querySelector('[data-map-fullscreen-toggle]');

    if (!wrapper || !toggleBtn) return;

    const expandIcon = toggleBtn.querySelector('[data-fullscreen-icon="expand"]');
    const collapseIcon = toggleBtn.querySelector('[data-fullscreen-icon="collapse"]');

    const requestFullscreen = wrapper.requestFullscreen || wrapper.webkitRequestFullscreen;
    const exitFullscreen = document.exitFullscreen || document.webkitExitFullscreen;

    if (!requestFullscreen) {
        toggleBtn.classList.add('hidden');
        return;
    }

    toggleBtn.addEventListener('click', () => {
        const isFullscreen = document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper;

        if (isFullscreen) {
            exitFullscreen?.call(document);
        } else {
            requestFullscreen.call(wrapper);
        }
    });

    function onFullscreenChange() {
        const isFullscreen = document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper;

        // Clear inline height on exit so Tailwind responsive height classes apply
        // (important for short viewports / 1080p @ 150% scale).
        mapEl.style.height = isFullscreen ? '100vh' : '';
        expandIcon?.classList.toggle('hidden', isFullscreen);
        collapseIcon?.classList.toggle('hidden', !isFullscreen);
        toggleBtn.setAttribute('aria-label', isFullscreen ? 'Exit fullscreen map' : 'Toggle fullscreen map');

        setTimeout(() => map.invalidateSize(), 200);
    }

    document.addEventListener('fullscreenchange', onFullscreenChange);
    document.addEventListener('webkitfullscreenchange', onFullscreenChange);

}

document.addEventListener('DOMContentLoaded', () => {
    const branchSelect = document.getElementById('salesmanBranch');
    const select = document.getElementById('salesmanPeriod');
    const tbody = document.getElementById('activeSalesmenTableBody');
    const dateRangeInput = document.getElementById('salesmanDateRange');
    const resetButton = document.getElementById('salesmanResetFilter');
    const sectionEl = document.getElementById('activeSalesmenSection');
    const emptyEl = document.getElementById('activeSalesmenEmpty');
    const wrapperEl = document.getElementById('activeSalesmenTableWrapper');
    const paginationEl = document.getElementById('activeSalesmenPagination');
    const infoEl = document.getElementById('activeSalesmenPaginationInfo');
    const controlsEl = document.getElementById('activeSalesmenPaginationControls');

    const perPage = 10;
    let currentPage = 1;
    let activeSalesmenData = [];

    if (sectionEl && sectionEl.dataset.activeSalesmen) {
        try {
            activeSalesmenData = JSON.parse(sectionEl.dataset.activeSalesmen || '[]');
        } catch (e) {
            activeSalesmenData = [];
        }
    }

    let startDate = '';
    let endDate = '';

    function resetActiveSalesmenFilter() {
        startDate = '';
        endDate = '';

        if (branchSelect) {
            branchSelect.value = '';
        }

        if (select) {
            select.value = 'day';
        }

        if (dateRangeInput) {
            dateRangeInput.value = '';

            if (dateRangeInput._flatpickr) {
                dateRangeInput._flatpickr.clear();
            }
        }

        loadActiveSalesmen();
    }

    function formatDate(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function currentRangeForPeriod(period) {
        if (startDate && endDate) {
            return {
                start: startDate,
                end: endDate,
            };
        }

        const now = new Date();

        if (period === 'week') {
            const start = new Date(now);
            start.setDate(now.getDate() - ((now.getDay() + 6) % 7));

            const end = new Date(start);
            end.setDate(start.getDate() + 6);

            return {
                start: formatDate(start),
                end: formatDate(end),
            };
        }

        if (period === 'month') {
            const start = new Date(now.getFullYear(), now.getMonth(), 1);
            const end = new Date(now.getFullYear(), now.getMonth() + 1, 0);

            return {
                start: formatDate(start),
                end: formatDate(end),
            };
        }

        const today = formatDate(now);
        return {
            start: today,
            end: today,
        };
    }

    function escapeHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function reportLink(path, salesmanId, visitType = 'follow_up') {
        const period = select ? select.value : 'day';
        const range = currentRangeForPeriod(period);
        const resolvedVisitType = visitType === 'visit' ? 'follow_up' : visitType;
        const params = new URLSearchParams({
            salesman_id: String(salesmanId),
            date_from: range.start,
            date_to: range.end,
            visit_type: resolvedVisitType,
        });

        return `${path}?${params.toString()}`;
    }

    function customerReportLink(salesmanId) {
        return `/reports/customer-performance?salesman_id=${encodeURIComponent(salesmanId)}`;
    }

    function renderPagination(total, page) {
        const totalPages = Math.ceil(total / perPage);
        const from = total === 0 ? 0 : (page - 1) * perPage + 1;
        const to = Math.min(page * perPage, total);

        if (infoEl) {
            infoEl.textContent = `Showing ${from}–${to} of ${total}`;
        }

        if (!controlsEl) return;

        if (paginationEl) {
            paginationEl.classList.toggle('hidden', total <= perPage);
        }

        if (totalPages <= 1) {
            controlsEl.innerHTML = '';
            return;
        }

        let html = `
            <button type="button" class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                data-page="${page - 1}" ${page <= 1 ? 'disabled' : ''} aria-label="Previous page">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                </svg>
            </button>
        `;

        for (let p = 1; p <= totalPages; p++) {
            if (
                p === 1 ||
                p === totalPages ||
                (p >= page - 1 && p <= page + 1)
            ) {
                const isActive = p === page;
                html += `
                    <button type="button" class="flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition ${
                        isActive
                            ? 'bg-[#6f1838] text-white shadow-sm'
                            : 'text-zinc-600 hover:bg-zinc-100'
                    }" data-page="${p}">
                        ${p}
                    </button>
                `;
            } else if (p === page - 2 || p === page + 2) {
                html += `<span class="flex size-8 items-center justify-center text-xs text-zinc-400">…</span>`;
            }
        }

        html += `
            <button type="button" class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                data-page="${page + 1}" ${page >= totalPages ? 'disabled' : ''} aria-label="Next page">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                </svg>
            </button>
        `;

        controlsEl.innerHTML = html;

        controlsEl.querySelectorAll('button[data-page]').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                const targetPage = Number(btn.dataset.page);
                if (targetPage >= 1 && targetPage <= totalPages && targetPage !== page) {
                    currentPage = targetPage;
                    renderActiveSalesmenTable();
                }
            });
        });
    }

    function renderActiveSalesmenTable() {
        if (!tbody) return;

        const total = activeSalesmenData.length;

        if (total === 0) {
            if (emptyEl) emptyEl.classList.remove('hidden');
            if (wrapperEl) wrapperEl.classList.add('hidden');
            return;
        }

        if (emptyEl) emptyEl.classList.add('hidden');
        if (wrapperEl) wrapperEl.classList.remove('hidden');

        const totalPages = Math.max(1, Math.ceil(total / perPage));
        if (currentPage > totalPages) {
            currentPage = totalPages;
        }
        if (currentPage < 1) {
            currentPage = 1;
        }

        const startIdx = (currentPage - 1) * perPage;
        const pageSalesmen = activeSalesmenData.slice(startIdx, startIdx + perPage);

        let html = '';
        pageSalesmen.forEach((salesman) => {
            html += `
                <tr class="transition-colors duration-200 hover:bg-[#fff9e6]" data-salesman-id="${salesman.id}">
                    <td class="px-6 py-4 font-medium text-[#2d1b24]">
                        <a href="${reportLink('/reports/visit-dispatch', salesman.id, 'all')}" class="transition hover:text-[#6f1838] hover:underline">
                            ${escapeHtml(salesman.name)}
                        </a>
                    </td>
                    <td class="px-6 py-4 text-[#6f6470]">
                        <a data-visits
                            href="${reportLink('/reports/visit-dispatch', salesman.id, 'follow_up')}"
                            class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                            ${salesman.visits ?? 0}
                        </a>
                    </td>
                    <td class="px-6 py-4 text-[#6f6470]">
                        <a data-dispatches
                            href="${reportLink('/reports/visit-dispatch', salesman.id, 'distribution')}"
                            class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                            ${salesman.dispatches ?? 0}
                        </a>
                    </td>
                    <td class="px-6 py-4 text-[#6f6470]">
                        <a data-new-customers
                            href="${customerReportLink(salesman.id)}"
                            class="inline-flex items-center font-medium text-[#6f6470] transition hover:text-[#6f1838] hover:underline">
                            ${salesman.new_customers ?? 0}
                        </a>
                    </td>
                </tr>
            `;
        });

        tbody.innerHTML = html;
        renderPagination(total, currentPage);
    }

    async function loadActiveSalesmen() {
        if (!select || !tbody) {
            return;
        }

        const period = select.value;

        try {
            const params = new URLSearchParams({
                period: period,
            });

            if (branchSelect && branchSelect.value) {
                params.append('branch_id', branchSelect.value);
            }

            if (startDate && endDate) {
                params.append('start_date', startDate);
                params.append('end_date', endDate);
            }

            const response = await fetch(
                `/dashboard/active-salesmen?${params.toString()}`,
                {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                    },
                }
            );

            if (!response.ok) {
                throw new Error(`HTTP error: ${response.status}`);
            }

            const salesmen = await response.json();
            activeSalesmenData = Array.isArray(salesmen) ? salesmen : [];
            currentPage = 1;
            renderActiveSalesmenTable();
        } catch (error) {
            console.error('Active Salesmen:', error);
        }
    }

    if (tbody) {
        renderActiveSalesmenTable();
    }

    if (select) {

        select.addEventListener(
            'change',
            () => {
                startDate = '';
                endDate = '';

                if (dateRangeInput) {

                    dateRangeInput.value = '';

                    if (dateRangeInput._flatpickr) {
                        dateRangeInput._flatpickr.clear();
                    }
                }

                loadActiveSalesmen();
            }
        );
    }

    if (branchSelect) {
        branchSelect.addEventListener('change', () => {
            loadActiveSalesmen();
        });
    }

    if (resetButton) {

        resetButton.addEventListener(
            'click',
            resetActiveSalesmenFilter
        );
    }

    if (
        dateRangeInput &&
        typeof flatpickr !== 'undefined'
    ) {

        flatpickr(
            dateRangeInput,
            {
                mode: 'range',
                dateFormat: 'Y-m-d',

                onChange: function (
                    selectedDates
                ) {

                    if (
                        selectedDates.length === 2
                    ) {

                        startDate =
                            flatpickr.formatDate(
                                selectedDates[0],
                                'Y-m-d'
                            );

                        endDate =
                            flatpickr.formatDate(
                                selectedDates[1],
                                'Y-m-d'
                            );

                        loadActiveSalesmen();
                    }
                },
            }
        );
    }

    loadActiveSalesmen();

    function formatLocalDateTimes() {
        document.querySelectorAll('[data-local-datetime]').forEach(function (el) {
            var iso = el.getAttribute('data-local-datetime');
            if (!iso) return;
            var date = new Date(iso);
            if (Number.isNaN(date.getTime())) return;
            var day = String(date.getDate()).padStart(2, '0');
            var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            var month = months[date.getMonth()];
            var year = date.getFullYear();
            var timeStr = date.toLocaleTimeString('en-US', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: true,
            });
            el.textContent = day + ' ' + month + ' ' + year + ', ' + timeStr;
        });
    }

    formatLocalDateTimes();

});
