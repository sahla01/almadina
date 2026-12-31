import { createApp } from 'vue';

const mountEl = document.getElementById('visits-dispatches-app');

if (mountEl) {
    const overviewUrl = mountEl.dataset.overviewUrl;
    const visitsUrl = mountEl.dataset.visitsUrl;
    const dispatchesUrl = mountEl.dataset.dispatchesUrl;
    const requestedTab = new URLSearchParams(window.location.search).get('tab');
    const customers = JSON.parse(mountEl.dataset.customers || '[]');
    const catalogs = JSON.parse(mountEl.dataset.catalogs || '[]');
    const salesmen = JSON.parse(mountEl.dataset.salesmen || '[]');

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

    createApp({
        data() {
            return {
                activeTab: requestedTab === 'dispatches' ? 'dispatches' : 'visits',

                overview: {
                    total_visits: 0,
                    total_dispatches: 0,
                    dispatched_quantity: 0,
                    customers_reached: 0,
                },
                overviewLoading: true,

                customers,
                catalogs,
                salesmen,
                selectedImages: [],
                selectedImageIndex: 0,
                visits: {
                    items: [],
                    stats: { total: 0, distribution: 0, new_customer: 0, follow_up: 0, customers: 0 },
                    loading: true,
                    loaded: false,
                    loadError: '',

                    search: '',
                    typeFilter: 'all',
                    salesmanFilter: null,
                    customerFilter: null,
                    dateFrom: '',
                    dateTo: '',
                    sortBy: 'visit_date',
                    sortDir: 'desc',
                    showAdvancedFilters: false,
                    searchDebounce: null,

                    page: 1,
                    perPage: 10,
                    lastPage: 1,
                    total: 0,
                    from: 0,
                    to: 0,

                    expandedRows: new Set(),
                },

                dispatches: {
                  items: [],
                  stats: { total: 0, quantity: 0, salesmen: 0, catalogs: 0 },
                  loading: true,
                  loaded: false,
                  loadError: '',

                  search: '',
                  catalogFilter: 0,
                  salesmanFilter: null,
                  customerFilter: null,
                  dateFrom: '',
                  dateTo: '',
                  quantityMin: null,
                  quantityMax: null,
                  sortBy: 'dispatched_at',
                  sortDir: 'desc',
                  showAdvancedFilters: false,
                  searchDebounce: null,

                  page: 1,
                  perPage: 10,
                  lastPage: 1,
                  total: 0,
                  from: 0,
                  to: 0,
              },
            };
        },

       mounted() {
    this.fetchOverview();
    this.fetchVisits();
    this.fetchDispatches();
},

        computed: {
            visitsActiveFilterCount() {
                const v = this.visits;
                let count = 0;
                if (v.salesmanFilter) count += 1;
                if (v.customerFilter) count += 1;
                if (v.dateFrom) count += 1;
                if (v.dateTo) count += 1;
                if (v.sortBy !== 'visit_date' || v.sortDir !== 'desc') count += 1;
                return count;
            },

            dispatchesActiveFilterCount() {
                const d = this.dispatches;
                let count = 0;
                if (d.salesmanFilter) count += 1;
                if (d.dateFrom) count += 1;
                if (d.dateTo) count += 1;
                if (d.customerFilter) count += 1;
                if (d.quantityMin !== null && d.quantityMin !== '') count += 1;
                if (d.quantityMax !== null && d.quantityMax !== '') count += 1;
                if (d.sortBy !== 'dispatched_at' || d.sortDir !== 'desc') count += 1;
                return count;
            },
        },

        methods: {
            formatDate(dateValue) {
                if (!dateValue) {
                    return '—';
                }

                const date = new Date(dateValue);
                if (Number.isNaN(date.getTime())) {
                    return '—';
                }

                return `${String(date.getDate()).padStart(2, '0')}-${String(
                    date.getMonth() + 1
                ).padStart(2, '0')}-${date.getFullYear()}`;
            },

            formatTime(dateValue) {
                if (!dateValue) {
                    return '—';
                }

                const date = new Date(dateValue);
                if (Number.isNaN(date.getTime())) {
                    return '—';
                }

                return date.toLocaleTimeString('en-IN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
            },

            openImage(images, index = 0) {
                 if (!images || !images.length) return;

                 this.selectedImages = images;
                 this.selectedImageIndex = index;
             },

             closeImage() {
                 this.selectedImages = [];
                 this.selectedImageIndex = 0;
             },

             nextImage() {
                 if (!this.selectedImages.length) return;

                 this.selectedImageIndex =
                     (this.selectedImageIndex + 1) % this.selectedImages.length;
             },

             previousImage() {
                 if (!this.selectedImages.length) return;

                 this.selectedImageIndex =
                     (this.selectedImageIndex - 1 + this.selectedImages.length)
                     % this.selectedImages.length;
             },
            async fetchOverview() {
                this.overviewLoading = true;
                try {
                    this.overview = await request(overviewUrl);
                } catch (error) {
                    // Overview cards silently keep zeros; the tab tables surface real errors.
                } finally {
                    this.overviewLoading = false;
                }
            },

            switchTab(tab) {
                this.activeTab = tab;
                if (tab === 'visits' && !this.visits.loaded) this.fetchVisits();
                if (tab === 'dispatches' && !this.dispatches.loaded) this.fetchDispatches();
            },

            jumpToVisit(code) {
                this.activeTab = 'visits';
                this.visits.search = code || '';
                this.visits.page = 1;
                this.fetchVisits();
            },

            async fetchVisits() {
                const v = this.visits;
                v.loading = true;
                v.loadError = '';

                const params = new URLSearchParams({
                    search: v.search,
                    visit_type: v.typeFilter,
                    sort_by: v.sortBy,
                    sort_dir: v.sortDir,
                    per_page: v.perPage,
                    page: v.page,
                });

                if (v.salesmanFilter) params.set('salesman_id', v.salesmanFilter);
                if (v.customerFilter) params.set('customer_id', v.customerFilter);
                if (v.dateFrom) params.set('date_from', v.dateFrom);
                if (v.dateTo) params.set('date_to', v.dateTo);

                try {
                    const payload = await request(`${visitsUrl}?${params.toString()}`);
                    v.items = payload.data;
                    v.stats = payload.stats;
                    v.page = payload.current_page;
                    v.lastPage = payload.last_page;
                    v.total = payload.total;
                    v.from = payload.from ?? 0;
                    v.to = payload.to ?? 0;
                    v.loaded = true;
                } catch (error) {
                    v.loadError = error.message || 'Unable to load visits.';
                } finally {
                    v.loading = false;
                }
            },

            onVisitsSearchInput() {
                clearTimeout(this.visits.searchDebounce);
                this.visits.searchDebounce = setTimeout(() => {
                    this.visits.page = 1;
                    this.fetchVisits();
                }, 350);
            },

            onVisitsFilterChange() {
                this.visits.page = 1;
                this.fetchVisits();
            },

            clearVisitsAdvancedFilters() {
                const v = this.visits;
                v.salesmanFilter = null;
                v.customerFilter = null;
                v.dateFrom = '';
                v.dateTo = '';
                v.sortBy = 'visit_date';
                v.sortDir = 'desc';
                v.page = 1;
                this.fetchVisits();
            },

            clearAllVisitsFilters() {
                this.visits.search = '';
                this.visits.typeFilter = 'all';
                this.clearVisitsAdvancedFilters();
            },

            goToVisitsPage(page) {
                if (page < 1 || page > this.visits.lastPage || page === this.visits.page) return;
                this.visits.page = page;
                this.fetchVisits();
            },

            toggleVisitRow(id) {
                if (this.visits.expandedRows.has(id)) {
                    this.visits.expandedRows.delete(id);
                } else {
                    this.visits.expandedRows.add(id);
                }
            },

            isVisitRowExpanded(id) {
                return this.visits.expandedRows.has(id);
            },

            async fetchDispatches() {
                const d = this.dispatches;
                d.loading = true;
                d.loadError = '';

                const params = new URLSearchParams({
                    search: d.search,
                    catalog_id: d.catalogFilter,
                    sort_by: d.sortBy,
                    sort_dir: d.sortDir,
                    per_page: d.perPage,
                    page: d.page,
                });

                if (d.salesmanFilter) params.set('salesman_id', d.salesmanFilter);
                if (d.dateFrom) params.set('date_from', d.dateFrom);
                if (d.dateTo) params.set('date_to', d.dateTo);
                if (d.customerFilter) params.set('customer_id', d.customerFilter);
                if (d.quantityMin !== null && d.quantityMin !== '') params.set('quantity_min', d.quantityMin);
                if (d.quantityMax !== null && d.quantityMax !== '') params.set('quantity_max', d.quantityMax);

                try {
                    const payload = await request(`${dispatchesUrl}?${params.toString()}`);
                    d.items = payload.data;
                    d.stats = payload.stats;
                    d.page = payload.current_page;
                    d.lastPage = payload.last_page;
                    d.total = payload.total;
                    d.from = payload.from ?? 0;
                    d.to = payload.to ?? 0;
                    d.loaded = true;
                } catch (error) {
                    d.loadError = error.message || 'Unable to load dispatches.';
                } finally {
                    d.loading = false;
                }
            },

            onDispatchesSearchInput() {
                clearTimeout(this.dispatches.searchDebounce);
                this.dispatches.searchDebounce = setTimeout(() => {
                    this.dispatches.page = 1;
                    this.fetchDispatches();
                }, 350);
            },

            onDispatchesFilterChange() {
                this.dispatches.page = 1;
                this.fetchDispatches();
            },

            clearDispatchesAdvancedFilters() {
                const d = this.dispatches;
                d.salesmanFilter = null;
                d.dateFrom = '';
                d.dateTo = '';
                d.customerFilter = null;
                d.quantityMin = null;
                d.quantityMax = null;
                d.sortBy = 'dispatched_at';
                d.sortDir = 'desc';
                d.page = 1;
                this.fetchDispatches();
            },

            clearAllDispatchesFilters() {
                this.dispatches.search = '';
                this.dispatches.catalogFilter = 0;
                this.clearDispatchesAdvancedFilters();
            },

            goToDispatchesPage(page) {
                if (page < 1 || page > this.dispatches.lastPage || page === this.dispatches.page) return;
                this.dispatches.page = page;
                this.fetchDispatches();
            },

            typeBadgeClass(type) {
                if (type === 'distribution') return 'bg-sky-50 text-sky-700';
                if (type === 'new_customer') return 'bg-brand-gold/10 text-brand-dark';
                return 'bg-violet-50 text-violet-700';
            },

            typeLabel(type) {
                if (type === 'distribution') return 'Distribution';
                if (type === 'new_customer') return 'New Customer';
                if (type === 'follow_up') return 'Visit';
                return type;
            },

            salesmanLabel(salesman) {
                return salesman.employee_code ? `${salesman.name} (${salesman.employee_code})` : salesman.name;
            },

            customerLabel(customer) {
                return customer.code ? `${customer.name} (${customer.code})` : customer.name;
            },

            catalogLabel(catalog) {
                return catalog.code ? `${catalog.name} (${catalog.code})` : catalog.name;
            },

            initialsFor(name) {
                const trimmed = (name || '').trim();
                if (!trimmed) return '?';
                return trimmed
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((word) => word[0].toUpperCase())
                    .join('');
            },
        },
    }).mount(mountEl);
}
