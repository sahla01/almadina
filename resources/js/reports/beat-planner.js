import { createApp } from 'vue';

const mountEl = document.getElementById('beat-planner-app');

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const salesmenOptions = JSON.parse(mountEl.dataset.salesmen || '[]');

    const DEFAULT_CENTER = [24, 54];
    const DEFAULT_ZOOM = 6;

    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    }

    async function request(url) {
        const response = await fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(payload.message || 'Something went wrong.');
            error.status = response.status;
            throw error;
        }

        return payload;
    }

    function emptyPlan() {
        return {
            salesman: null,
            date: '',
            stats: {
                total_stops: 0,
                mapped_stops: 0,
                unmapped_stops: 0,
                first_stop_time: null,
                last_stop_time: null,
                route_distance_km: 0,
            },
            stops: [],
        };
    }

    function buildStopPopup(stop) {
        const name = escapeHtml(stop.shop_name || stop.customer_name);
        const address = escapeHtml([stop.address, stop.city].filter(Boolean).join(', ') || 'No address on file');
        const type = escapeHtml(stop.visit_type_label);

        return `
            <div style="min-width:200px;max-width:240px;font-family:inherit;">
                <div style="height:4px;background:#c9a227;"></div>
                <div style="padding:0.75rem 0.9rem 0.9rem;">
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <span style="display:flex;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;flex-shrink:0;border-radius:9999px;background:#5c1630;color:#c9a227;font-size:0.7rem;font-weight:700;">${stop.sequence}</span>
                        <p style="margin:0;font-size:0.85rem;font-weight:600;color:#18181b;">${name}</p>
                    </div>
                    <p style="margin:0.5rem 0 0;font-size:0.75rem;color:#71717a;">${address}</p>
                    <span style="display:inline-flex;margin-top:0.5rem;border-radius:9999px;padding:0.15rem 0.5rem;font-size:0.65rem;font-weight:600;background:rgba(201,162,39,0.12);color:#c9a227;">${type}</span>
                    <p style="margin:0.5rem 0 0;font-size:0.7rem;color:#a1a1aa;">${escapeHtml(stop.time)}</p>
                </div>
            </div>
        `;
    }

    // Leaflet is imperative by nature, so the map instance is kept outside Vue's
    // reactivity system entirely rather than fighting it with markRaw everywhere.
    const beatMap = {
        map: null,
        markers: new Map(),
        routeLine: null,

        ensure(callback) {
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
        },

        init(mapEl) {
            this.map = window.L.map(mapEl, { scrollWheelZoom: false }).setView(DEFAULT_CENTER, DEFAULT_ZOOM);

            window.L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
                attribution: '&copy; OpenStreetMap &copy; CARTO',
                maxZoom: 20,
            }).addTo(this.map);

            this.initFullscreenToggle(mapEl);
        },

        render(stops) {
            if (!this.map) return;

            this.markers.forEach((marker) => this.map.removeLayer(marker));
            this.markers.clear();

            if (this.routeLine) {
                this.map.removeLayer(this.routeLine);
                this.routeLine = null;
            }

            const mappedStops = stops.filter((stop) => stop.has_location);

            if (mappedStops.length === 0) {
                this.map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);
                return;
            }

            const icon = (stop) => window.L.divIcon({
                className: '',
                html: `<div style="display:flex;align-items:center;justify-content:center;width:1.75rem;height:1.75rem;border-radius:9999px;background:#5c1630;color:#c9a227;font-size:0.7rem;font-weight:700;border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,0.35);">${stop.sequence}</div>`,
                iconSize: [28, 28],
                iconAnchor: [14, 14],
                popupAnchor: [0, -14],
            });

            mappedStops.forEach((stop) => {
                const marker = window.L.marker([stop.lat, stop.lng], { icon: icon(stop) }).addTo(this.map);
                marker.bindPopup(buildStopPopup(stop), { className: 'brand-popup', minWidth: 200, maxWidth: 240 });
                this.markers.set(stop.id, marker);
            });

            if (mappedStops.length > 1) {
                this.routeLine = window.L.polyline(
                    mappedStops.map((stop) => [stop.lat, stop.lng]),
                    { color: '#c9a227', weight: 3, dashArray: '6 8', opacity: 0.85 },
                ).addTo(this.map);
            }

            const bounds = window.L.latLngBounds(mappedStops.map((stop) => [stop.lat, stop.lng]));
            this.map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 });

            setTimeout(() => this.map.invalidateSize(), 150);
        },

        focus(stop) {
            const marker = this.markers.get(stop.id);
            if (!marker || !this.map) return;

            this.map.setView(marker.getLatLng(), Math.max(this.map.getZoom(), 14));
            marker.openPopup();
        },

        initFullscreenToggle(mapEl) {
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

            const onFullscreenChange = () => {
                const isFullscreen = document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper;

                mapEl.style.height = isFullscreen ? '100vh' : '620px';
                expandIcon?.classList.toggle('hidden', isFullscreen);
                collapseIcon?.classList.toggle('hidden', !isFullscreen);
                toggleBtn.setAttribute('aria-label', isFullscreen ? 'Exit fullscreen map' : 'Toggle fullscreen map');

                setTimeout(() => this.map.invalidateSize(), 200);
            };

            document.addEventListener('fullscreenchange', onFullscreenChange);
            document.addEventListener('webkitfullscreenchange', onFullscreenChange);
        },
    };

    createApp({
        data() {
            const today = formatDate(new Date());

            return {
                salesmenOptions,
                today,

                filters: {
                    salesmanId: salesmenOptions[0]?.id ?? null,
                    date: today,
                },

                loading: true,
                hasLoadedOnce: false,
                loadError: '',
                activeStopId: null,

                plan: emptyPlan(),
            };
        },

        mounted() {
            beatMap.ensure(() => beatMap.init(document.getElementById('beat-planner-map')));
            this.fetchPlan();
        },

        methods: {
            async fetchPlan() {
                if (!this.filters.salesmanId) return;

                this.loading = true;
                this.loadError = '';
                this.activeStopId = null;

                const params = new URLSearchParams({
                    salesman_id: this.filters.salesmanId,
                    date: this.filters.date,
                });

                try {
                    const payload = await request(`${endpoint}?${params.toString()}`);

                    this.plan = { ...emptyPlan(), ...payload };
                    this.hasLoadedOnce = true;

                    beatMap.ensure(() => beatMap.render(this.plan.stops));
                } catch (error) {
                    this.loadError = error.message || 'Unable to load the beat plan.';
                } finally {
                    this.loading = false;
                }
            },

            focusStop(stop) {
                this.activeStopId = stop.id;
                if (stop.has_location) beatMap.focus(stop);
            },
        },
    }).mount(mountEl);
}
