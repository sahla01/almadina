import { createApp } from 'vue';

const el = document.getElementById('route-show-app');

if (el) {
    const customers = JSON.parse(el.dataset.customers || '[]');
    const stats = JSON.parse(el.dataset.stats || '{}');

    const DEFAULT_CENTER = [24.4539, 54.3773];
    const DEFAULT_ZOOM = 7;
    const OSRM_URL = 'https://router.project-osrm.org/route/v1/driving';

    function haversineKm(lat1, lng1, lat2, lng2) {
        const toRad = (deg) => (deg * Math.PI) / 180;
        const dLat = toRad(lat2 - lat1);
        const dLng = toRad(lng2 - lng1);
        const a =
            Math.sin(dLat / 2) ** 2 +
            Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;

        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    /**
     * Greedy nearest-neighbour tour starting from a chosen customer.
     */
    function orderByNearest(mapped, startId) {
        if (mapped.length === 0) {
            return [];
        }

        const remaining = [...mapped];
        let startIndex = remaining.findIndex((c) => c.id === startId);

        if (startIndex < 0) {
            startIndex = 0;
        }

        const ordered = [];
        let current = remaining.splice(startIndex, 1)[0];
        ordered.push({ ...current, sequence: 1, distance_from_previous_km: 0 });

        while (remaining.length > 0) {
            let nearestIndex = 0;
            let nearestDistance = Infinity;

            remaining.forEach((candidate, index) => {
                const distance = haversineKm(current.lat, current.lng, candidate.lat, candidate.lng);

                if (distance < nearestDistance) {
                    nearestDistance = distance;
                    nearestIndex = index;
                }
            });

            current = remaining.splice(nearestIndex, 1)[0];
            ordered.push({
                ...current,
                sequence: ordered.length + 1,
                distance_from_previous_km: nearestDistance,
            });
        }

        return ordered;
    }

    function buildGoogleMapsUrl(stops) {
        if (stops.length === 0) {
            return null;
        }

        const path = stops.map((stop) => `${stop.lat},${stop.lng}`).join('/');

        return `https://www.google.com/maps/dir/${path}`;
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';

        return div.innerHTML;
    }

    function buildPopup(stop) {
        const name = escapeHtml(stop.name);
        const code = escapeHtml(stop.code);
        const address = escapeHtml([stop.address, stop.city].filter(Boolean).join(', ') || 'No address on file');

        return `
            <div style="min-width:210px;max-width:250px;font-family:inherit;overflow:hidden;border-radius:12px;">
                <div style="height:3px;background:linear-gradient(90deg,#c9a227,#2563eb);"></div>
                <div style="padding:0.8rem 0.95rem 0.95rem;">
                    <div style="display:flex;align-items:center;gap:0.55rem;">
                        <span style="display:flex;align-items:center;justify-content:center;width:1.85rem;height:1.85rem;flex-shrink:0;border-radius:9999px;background:#5c1630;color:#f0d78c;font-size:0.7rem;font-weight:700;box-shadow:0 1px 3px rgba(0,0,0,0.2);">${stop.sequence}</span>
                        <p style="margin:0;font-size:0.875rem;font-weight:650;color:#18181b;line-height:1.25;">${name}</p>
                    </div>
                    <p style="margin:0.45rem 0 0;font-size:0.7rem;font-family:ui-monospace,monospace;color:#71717a;letter-spacing:0.02em;">${code}</p>
                    <p style="margin:0.4rem 0 0;font-size:0.75rem;color:#71717a;line-height:1.35;">${address}</p>
                </div>
            </div>
        `;
    }

    function markerColors(stop, total) {
        if (stop.sequence === 1) {
            return { bg: '#10b981', border: '#fff' };
        }

        if (stop.sequence === total) {
            return { bg: '#ef4444', border: '#fff' };
        }

        return { bg: '#2563eb', border: '#fff' };
    }

    const routeMap = {
        map: null,
        markers: new Map(),
        routeLine: null,
        defaultMapHeight: '560px',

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

        clear() {
            if (!this.map) {
                return;
            }

            this.markers.forEach((marker) => this.map.removeLayer(marker));
            this.markers.clear();

            if (this.routeLine) {
                this.map.removeLayer(this.routeLine);
                this.routeLine = null;
            }
        },

        render(stops, geometry) {
            if (!this.map) {
                return;
            }

            this.clear();

            if (stops.length === 0) {
                this.map.setView(DEFAULT_CENTER, DEFAULT_ZOOM);

                return;
            }

            stops.forEach((stop) => {
                const colors = markerColors(stop, stops.length);
                const icon = window.L.divIcon({
                    className: '',
                    html: `<div style="display:flex;align-items:center;justify-content:center;width:1.85rem;height:1.85rem;border-radius:9999px;background:${colors.bg};color:#fff;font-size:0.7rem;font-weight:700;border:2px solid ${colors.border};box-shadow:0 1px 4px rgba(0,0,0,0.35);">${stop.sequence}</div>`,
                    iconSize: [30, 30],
                    iconAnchor: [15, 15],
                    popupAnchor: [0, -15],
                });

                const marker = window.L.marker([stop.lat, stop.lng], { icon }).addTo(this.map);
                marker.bindPopup(buildPopup(stop), { className: 'brand-popup', minWidth: 200, maxWidth: 240 });
                this.markers.set(stop.id, marker);
            });

            if (geometry && geometry.length > 1) {
                this.routeLine = window.L.polyline(geometry, {
                    color: '#2563eb',
                    weight: 4,
                    opacity: 0.85,
                    lineJoin: 'round',
                }).addTo(this.map);
            } else if (stops.length > 1) {
                this.routeLine = window.L.polyline(
                    stops.map((stop) => [stop.lat, stop.lng]),
                    {
                        color: '#2563eb',
                        weight: 3,
                        dashArray: '6 8',
                        opacity: 0.75,
                    },
                ).addTo(this.map);
            }

            const boundsPoints =
                geometry && geometry.length > 1
                    ? geometry
                    : stops.map((stop) => [stop.lat, stop.lng]);

            const bounds = window.L.latLngBounds(boundsPoints);
            this.map.fitBounds(bounds, { padding: [40, 40], maxZoom: 15 });

            setTimeout(() => this.map.invalidateSize(), 150);
        },

        focus(stop) {
            const marker = this.markers.get(stop.id);

            if (!marker || !this.map) {
                return;
            }

            this.map.setView(marker.getLatLng(), Math.max(this.map.getZoom(), 14));
            marker.openPopup();
        },

        initFullscreenToggle(mapEl) {
            const wrapper = mapEl.parentElement;
            const toggleBtn = wrapper?.querySelector('[data-map-fullscreen-toggle]');

            if (!wrapper || !toggleBtn) {
                return;
            }

            const expandIcon = toggleBtn.querySelector('[data-fullscreen-icon="expand"]');
            const collapseIcon = toggleBtn.querySelector('[data-fullscreen-icon="collapse"]');
            const requestFullscreen = wrapper.requestFullscreen || wrapper.webkitRequestFullscreen;
            const exitFullscreen = document.exitFullscreen || document.webkitExitFullscreen;

            if (!requestFullscreen) {
                toggleBtn.classList.add('hidden');

                return;
            }

            toggleBtn.addEventListener('click', () => {
                const isFullscreen =
                    document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper;

                if (isFullscreen) {
                    exitFullscreen?.call(document);
                } else {
                    requestFullscreen.call(wrapper);
                }
            });

            const onFullscreenChange = () => {
                const isFullscreen =
                    document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper;

                mapEl.style.height = isFullscreen ? '100vh' : this.defaultMapHeight;
                expandIcon?.classList.toggle('hidden', isFullscreen);
                collapseIcon?.classList.toggle('hidden', !isFullscreen);
                toggleBtn.setAttribute(
                    'aria-label',
                    isFullscreen ? 'Exit fullscreen map' : 'Toggle fullscreen map',
                );

                setTimeout(() => this.map?.invalidateSize(), 200);
            };

            document.addEventListener('fullscreenchange', onFullscreenChange);
            document.addEventListener('webkitfullscreenchange', onFullscreenChange);
        },
    };

    async function fetchOsrmRoute(stops) {
        if (stops.length < 2) {
            return { geometry: null, distanceKm: 0, legDistancesKm: [] };
        }

        // Public OSRM is capped around 100 waypoints; keep the request modest.
        const limited = stops.slice(0, 100);
        const coords = limited.map((stop) => `${stop.lng},${stop.lat}`).join(';');
        const url = `${OSRM_URL}/${coords}?overview=full&geometries=geojson&steps=false`;

        const response = await fetch(url);

        if (!response.ok) {
            throw new Error('Unable to load driving directions.');
        }

        const payload = await response.json();

        if (payload.code !== 'Ok' || !payload.routes?.[0]) {
            throw new Error('No driving route found for these stops.');
        }

        const route = payload.routes[0];
        const geometry = (route.geometry?.coordinates || []).map(([lng, lat]) => [lat, lng]);
        const legDistancesKm = (route.legs || []).map((leg) => (leg.distance || 0) / 1000);

        return {
            geometry,
            distanceKm: (route.distance || 0) / 1000,
            legDistancesKm,
        };
    }

    createApp({
        data() {
            const mapped = customers.filter((c) => c.has_location);

            return {
                customers,
                stats: {
                    total: stats.total || 0,
                    active: stats.active || 0,
                    inactive: stats.inactive || 0,
                    mapped: stats.mapped || 0,
                },
                startCustomerId: mapped[0]?.id ?? null,
                orderedStops: [],
                totalDistanceKm: 0,
                googleMapsUrl: null,
                routing: false,
                routeError: '',
                activeStopId: null,
                tableSearch: '',
                tableStatus: '',
                mapReady: false,
            };
        },

        computed: {
            mappedCustomers() {
                return this.customers.filter((c) => c.has_location);
            },
            unmappedCustomers() {
                return this.customers.filter((c) => !c.has_location);
            },
            formattedDistance() {
                if (this.orderedStops.length === 0) {
                    return '0 km';
                }

                return this.formatKm(this.totalDistanceKm);
            },
            filteredCustomers() {
                const search = this.tableSearch.trim().toLowerCase();
                const status = this.tableStatus;

                return this.customers.filter((c) => {
                    if (status && c.status !== status) {
                        return false;
                    }

                    if (!search) {
                        return true;
                    }

                    const haystack = [
                        c.name,
                        c.shop_name,
                        c.code,
                        c.phone,
                        c.contact_person,
                        c.group,
                        c.city,
                    ]
                        .filter(Boolean)
                        .join(' ')
                        .toLowerCase();

                    return haystack.includes(search);
                });
            },
        },

        mounted() {
            routeMap.ensure(() => {
                routeMap.init(document.getElementById('route-directions-map'));
                this.mapReady = true;
                this.rebuildRoute();
            });
        },

        methods: {
            formatKm(km) {
                if (km == null || Number.isNaN(km)) {
                    return '0 km';
                }

                if (km < 10) {
                    return `${km.toFixed(2)} km`;
                }

                return `${km.toFixed(1)} km`;
            },

            initials(name) {
                if (!name) {
                    return '??';
                }

                return name
                    .split(/\s+/)
                    .filter(Boolean)
                    .slice(0, 2)
                    .map((part) => part[0])
                    .join('')
                    .toUpperCase();
            },

            markerClass(stop) {
                if (stop.sequence === 1) {
                    return 'bg-emerald-500';
                }

                if (stop.sequence === this.orderedStops.length) {
                    return 'bg-red-500';
                }

                return 'bg-blue-600';
            },

            focusStop(stop) {
                this.activeStopId = stop.id;
                routeMap.focus(stop);
            },

            applyLegDistances(stops, legDistancesKm) {
                return stops.map((stop, index) => {
                    if (index === 0) {
                        return { ...stop, distance_from_previous_km: 0 };
                    }

                    const legKm = legDistancesKm[index - 1];

                    return {
                        ...stop,
                        distance_from_previous_km:
                            legKm != null ? legKm : stop.distance_from_previous_km,
                    };
                });
            },

            async rebuildRoute() {
                this.routeError = '';
                this.activeStopId = null;

                const ordered = orderByNearest(this.mappedCustomers, this.startCustomerId);

                this.orderedStops = ordered;
                this.googleMapsUrl = buildGoogleMapsUrl(ordered);

                const haversineTotal = ordered.reduce(
                    (sum, stop) => sum + (stop.distance_from_previous_km || 0),
                    0,
                );
                this.totalDistanceKm = haversineTotal;

                if (!this.mapReady) {
                    return;
                }

                if (ordered.length === 0) {
                    routeMap.render([], null);

                    return;
                }

                if (ordered.length === 1) {
                    routeMap.render(ordered, null);

                    return;
                }

                this.routing = true;

                try {
                    const { geometry, distanceKm, legDistancesKm } = await fetchOsrmRoute(ordered);

                    this.orderedStops = this.applyLegDistances(ordered, legDistancesKm);
                    this.totalDistanceKm = distanceKm || haversineTotal;
                    routeMap.render(this.orderedStops, geometry);
                } catch (error) {
                    this.routeError =
                        error.message ||
                        'Driving directions unavailable — showing straight-line order.';
                    routeMap.render(ordered, null);
                } finally {
                    this.routing = false;
                }
            },
        },
    }).mount(el);
}
