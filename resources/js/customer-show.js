import { createApp } from 'vue';

const el = document.getElementById('customer-show-app');

if (el) {
    const parseArray = (value) => {
        const parsed = JSON.parse(value || '[]');

        return Array.isArray(parsed) ? parsed : [];
    };
    const formatNumber = (value) => {
        const number = Number(value);

        return new Intl.NumberFormat().format(Number.isFinite(number) ? number : 0);
    };
    const updateLocationUrl = el.dataset.updateLocationUrl;
    const visitsUrl         = el.dataset.visitsUrl;
    const dispatchesUrl = el.dataset.dispatchesUrl;
    const hasCoordinates    = el.dataset.hasCoordinates === 'true';
    const initialLat        = el.dataset.latitude || '';
    const initialLng        = el.dataset.longitude || '';
    const customerName      = el.dataset.customerName || '';
    const customerCatalogSummaryRaw = parseArray(el.dataset.customerCatalogSummary);

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error     = new Error(payload.message || 'Something went wrong.');
            error.status    = response.status;
            error.errors    = payload.errors || {};
            throw error;
        }

        return payload;
    }

    // Init Leaflet map after Vue mounts
    let leafletMap = null;
    let leafletMarker = null;

    function initMap(lat, lng) {
        if (typeof window.L === 'undefined') return;

        const mapEl = document.getElementById('customer-map');
        if (!mapEl) return;

        if (leafletMap) {
            leafletMap.setView([lat, lng], 15);
            if (leafletMarker) {
                leafletMarker.setLatLng([lat, lng]);
            }
            return;
        }

        leafletMap = window.L.map('customer-map', {
            scrollWheelZoom: false,
            zoomControl: true,
        }).setView([lat, lng], 15);

    window.L.tileLayer(
        'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png',
        {
            attribution:
                '&copy; OpenStreetMap &copy; CARTO',
            maxZoom: 20,
        }
    ).addTo(leafletMap);

        leafletMarker = window.L.marker([lat, lng])
            .addTo(leafletMap)
            .bindPopup(customerName);

        setTimeout(() => leafletMap.invalidateSize(), 150);
    }

    createApp({
        data() {
            return {
                // Location modal
                showLocationModal: false,
                locationSaving:    false,

                // Customer photo modal
                showPhotoModal: false,
                photoUrl: '',
                locationForm: {
                    latitude:  initialLat,
                    longitude: initialLng,
                },
                locationErrors: {},
                // Dispatches
                dispatches:          [],
                dispatchesLoading:   true,
                dispatchSearch:      '',
                dispatchStartDate: '',
                dispatchEndDate: '',
                dispatchPage:        1,
                dispatchLastPage:    1,
                dispatchTotal:       0,
                dispatchDebounce:    null,

                // Visits
                visits:            [],
                visitsLoading:     true,
                visitSearch:       '',
                visitStartDate:    '',
                visitEndDate:      '',
                visitPage:         1,
                visitLastPage:     1,
                visitTotal:        0,
                visitDebounce:     null,

                // Toast
                toast: { show: false, type: 'success', message: '' },
                toastTimer: null,

                expandedRows: new Set(),

                // Customer Catalog Summary
                catalogSummaryList: customerCatalogSummaryRaw,
                catalogSummarySearch: '',
                catalogSummarySelected: '',
                catalogSummaryPage: 1,
                catalogSummaryPerPage: 5,
            };
        },

        computed: {
            uniqueCatalogOptions() {
                const map = new Map();
                for (const item of this.catalogSummaryList) {
                    if (item.catalog_id && !map.has(item.catalog_id)) {
                        map.set(item.catalog_id, item);
                    }
                }
                return Array.from(map.values()).sort((a, b) =>
                    String(a.catalog_name || '').localeCompare(String(b.catalog_name || ''))
                );
            },

            filteredCatalogSummary() {
                const q = this.catalogSummarySearch.trim().toLowerCase();
                const sel = this.catalogSummarySelected;

                return this.catalogSummaryList.filter((item) => {
                    if (sel && String(item.catalog_id) !== String(sel)) {
                        return false;
                    }
                    if (!q) {
                        return true;
                    }
                    return [item.catalog_name, item.catalog_code]
                        .filter(Boolean)
                        .some((val) => String(val).toLowerCase().includes(q));
                });
            },

            catalogSummaryTotalPages() {
                return Math.max(1, Math.ceil(this.filteredCatalogSummary.length / this.catalogSummaryPerPage));
            },

            paginatedCatalogSummary() {
                const start = (this.catalogSummaryPage - 1) * this.catalogSummaryPerPage;
                return this.filteredCatalogSummary.slice(start, start + this.catalogSummaryPerPage);
            },

            catalogSummaryTotalCount() {
                return this.filteredCatalogSummary.reduce((sum, item) => sum + (Number(item.count) || 0), 0);
            },
        },

        mounted() {
            this.fetchVisits();
            this.fetchDispatches();

            if (hasCoordinates && initialLat && initialLng) {
                const loadMap = () => {
                    if (typeof window.L !== 'undefined') {
                        this.$nextTick(() => {
                            initMap(
                                parseFloat(initialLat),
                                parseFloat(initialLng)
                            );
                        });
                    } else {
                        setTimeout(loadMap, 100);
                    }
                };

                loadMap();
            }
        },

        methods: {
            openPhotoModal(url) {
                 if (!url) return;
             
                 this.photoUrl = url;
                 this.showPhotoModal = true;
             },
             
             closePhotoModal() {
                 this.showPhotoModal = false;
                 this.photoUrl = '';
             },
            // ---------- Location ----------
            openLocationModal() {
                this.locationErrors = {};
                this.locationForm   = {
                    latitude:  initialLat,
                    longitude: initialLng,
                };
                this.showLocationModal = true;
            },

            closeLocationModal() {
                if (this.locationSaving) return;
                this.showLocationModal = false;
            },

            clearLocation() {
                this.locationForm = { latitude: '', longitude: '' };
                this.locationErrors = {};
            },

            async submitLocation() {
                this.locationSaving = true;
                this.locationErrors = {};

                try {
                    const payload = await request(updateLocationUrl, {
                        method: 'PATCH',
                        body: JSON.stringify({
                            latitude:  this.locationForm.latitude === '' ? null : this.locationForm.latitude,
                            longitude: this.locationForm.longitude === '' ? null : this.locationForm.longitude,
                        }),
                    });

                    this.showLocationModal = false;
                    this.showToast('success', payload.message || 'Location updated successfully.');

                    // Reload page so map renders with fresh data
                    setTimeout(() => window.location.reload(), 800);
                } catch (error) {
                    if (error.status === 422 && error.errors) {
                        this.locationErrors = {
                            latitude:  error.errors.latitude?.[0] || '',
                            longitude: error.errors.longitude?.[0] || '',
                        };
                    } else {
                        this.showToast('error', 'Unable to update location. Please try again.');
                    }
                } finally {
                    this.locationSaving = false;
                }
            },

            //----------- duispatch -------
            async fetchDispatches() {
              this.dispatchesLoading = true;

              const params = new URLSearchParams({
                  page: this.dispatchPage,
              });

              if (this.dispatchSearch) {
                  params.set('search', this.dispatchSearch);
              }

              if (this.dispatchStartDate) {
                  params.set('start_date', this.dispatchStartDate);
              }

              if (this.dispatchEndDate) {
                  params.set('end_date', this.dispatchEndDate);
              }

              try {
                  const payload = await request(
                      `${dispatchesUrl}?${params.toString()}`
                  );

                  this.dispatches = Array.isArray(payload.data) ? payload.data : [];
                  this.dispatchPage = payload.current_page || 1;
                  this.dispatchLastPage = payload.last_page || 1;
                  this.dispatchTotal = payload.total || 0;
              } catch {
                  this.dispatches = [];
              } finally {
                  this.dispatchesLoading = false;
              }
          },
          onDispatchDateChange() {
              this.dispatchPage = 1;
              this.fetchDispatches();
          },

          onDispatchSearch() {
              clearTimeout(this.dispatchDebounce);

              this.dispatchDebounce = setTimeout(() => {
                  this.dispatchPage = 1;
                  this.fetchDispatches();
              }, 350);
          },

          goToDispatchPage(page) {
              if (
                  page < 1 ||
                  page > this.dispatchLastPage ||
                  page === this.dispatchPage
              ) {
                  return;
              }

              this.dispatchPage = page;
              this.fetchDispatches();
          },

            // ---------- Visits ----------
            async fetchVisits() {
                 const params = new URLSearchParams({
        page: this.visitPage,
    });

    if (this.visitSearch) {
        params.set('search', this.visitSearch);
    }

    if (this.visitStartDate) {
        params.set('start_date', this.visitStartDate);
    }

    if (this.visitEndDate) {
        params.set('end_date', this.visitEndDate);
    }

    try {
        const payload = await request(
            `${visitsUrl}?${params.toString()}`
        );

        this.visits = Array.isArray(payload.data)
            ? payload.data.map((visit) => ({
                ...visit,
                dispatches: Array.isArray(visit.dispatches) ? visit.dispatches : [],
            }))
            : [];
        this.visitPage = payload.current_page || 1;
        this.visitLastPage = payload.last_page || 1;
        this.visitTotal = payload.total || 0;
    } catch {
        this.visits = [];
    } finally {
        this.visitsLoading = false;
    }
},

            onVisitSearch() {
                clearTimeout(this.visitDebounce);
                this.visitDebounce = setTimeout(() => {
                    this.visitPage = 1;
                    this.fetchVisits();
                }, 350);
            },
            onVisitDateChange() {
    this.visitPage = 1;
    this.fetchVisits();
},

            goToVisitPage(page) {
                if (page < 1 || page > this.visitLastPage || page === this.visitPage) return;
                this.visitPage = page;
                this.fetchVisits();
            },

            // ---------- Helpers ----------
            formatDate(dateStr) {
                if (!dateStr) return '—';

                const d = new Date(typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr);
                if (isNaN(d.getTime())) return '—';

                return `${String(d.getDate()).padStart(2, '0')}-${String(d.getMonth() + 1).padStart(2, '0')}-${d.getFullYear()}`;
            },

            formatTime(dateStr) {
                if (!dateStr) return '—';

                const d = new Date(typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr);
                if (isNaN(d.getTime())) return '—';

                return d.toLocaleTimeString('en-IN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
            },

            formatType(type) {
                if (!type) return '—';
                return type.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
            },

            dispatchSummary(dispatches) {
                if (!Array.isArray(dispatches) || dispatches.length === 0) {
                    return 'None';
                }

                const totalQty = dispatches.reduce(
                    (sum, item) => sum + (Number(item.quantity) || 0),
                    0,
                );
                const count = dispatches.length;
                const catalogLabel = count === 1 ? '1 catalog' : `${count} catalogs`;

                return `${catalogLabel} · ${totalQty} pcs`;
            },

            showToast(type, message) {
                clearTimeout(this.toastTimer);
                this.toast      = { show: true, type, message };
                this.toastTimer = setTimeout(() => { this.toast.show = false; }, 3200);
            },

            toggleRow(id) {
                if (this.expandedRows.has(id)) {
                    this.expandedRows.delete(id);
                } else {
                    this.expandedRows.add(id);
                }
            },

            isRowExpanded(id) {
                return this.expandedRows.has(id);
            },

            goToCatalogSummaryPage(p) {
                if (p >= 1 && p <= this.catalogSummaryTotalPages) {
                    this.catalogSummaryPage = p;
                }
            },

            onCatalogSummarySelect() {
                this.catalogSummaryPage = 1;
            },

            formatNumber(value) {
                return formatNumber(value);
            },
        },
    }).mount(el);
}

// Load Leaflet dynamically
(function loadLeaflet() {
    if (typeof window.L !== 'undefined') {
        return;
    }

    if (!document.querySelector('#leaflet-css')) {
        const link = document.createElement('link');
        link.id = 'leaflet-css';
        link.rel = 'stylesheet';
        link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        document.head.appendChild(link);
    }

    if (!document.querySelector('#leaflet-js')) {
        const script = document.createElement('script');
        script.id = 'leaflet-js';
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        document.body.appendChild(script);
    }
})();
