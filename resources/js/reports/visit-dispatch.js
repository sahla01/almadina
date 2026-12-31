import { createApp, markRaw } from 'vue';
import Chart from 'chart.js/auto';

const mountEl = document.getElementById('visit-dispatch-report-app');

if (mountEl) {
    const query = new URLSearchParams(window.location.search);
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const dispatchDetailsEndpoint = mountEl.dataset.dispatchDetailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || '[]');
    const salesmen = JSON.parse(mountEl.dataset.salesmen || '[]');
    const customers = JSON.parse(mountEl.dataset.customers || '[]');
    const catalogs = JSON.parse(mountEl.dataset.catalogs || '[]');
    const incomingDateFrom = query.get('date_from');
    const incomingDateTo = query.get('date_to');
    const incomingSalesmanId = query.get('salesman_id');
    const incomingCatalogId = query.get('catalog_id');
    const rawIncomingVisitType = query.get('visit_type');
    const incomingVisitType = rawIncomingVisitType === 'visit' ? 'follow_up' : rawIncomingVisitType;
    const incomingBranchId = query.get('branch_id');
    const incomingCustomerId = query.get('customer_id');

    const COLORS = {
        dark: '#5c1630',
        gold: '#c9a227',
        sky: '#0ea5e9',
        violet: '#8b5cf6',
        emerald: '#10b981',
    };

    function emptyMetric() {
        return { value: 0, delta_pct: null, up: true };
    }

    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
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

    createApp({
        data() {
            const today = new Date();
            const from = new Date();
            from.setDate(1);

            const hasExplicitDateContext = Boolean(incomingDateFrom || incomingDateTo);
            const hasSalesmanOnlyContext = Boolean(incomingSalesmanId) && !hasExplicitDateContext && !incomingVisitType;

            const resolvedDateFrom = incomingDateFrom || (hasSalesmanOnlyContext ? formatDate(today) : formatDate(from));
            const resolvedDateTo = incomingDateTo || formatDate(today);

            return {
                branchOptions,
                salesmen,
                customers,
                catalogs,

                filters: {
                    dateFrom: resolvedDateFrom,
                    dateTo: resolvedDateTo,
                    branchId: incomingBranchId ? Number(incomingBranchId) : null,
                    salesmanId: incomingSalesmanId ? Number(incomingSalesmanId) : null,
                    customerId: incomingCustomerId ? Number(incomingCustomerId) : null,
                    catalogId: incomingCatalogId ? Number(incomingCatalogId) : null,
                    visitType: incomingVisitType || 'all',
                },
                activePreset: incomingDateFrom || incomingDateTo || incomingSalesmanId ? (hasSalesmanOnlyContext ? null : 30) : 30,

                loading: true,
                hasLoadedOnce: false,
                loadError: '',

                kpis: {
                    total_visits: emptyMetric(),
                    total_dispatches: emptyMetric(),
                    dispatched_quantity: emptyMetric(),
                    customer_returned_quantity: emptyMetric(),
                    godown_returned_quantity: emptyMetric(),
                    damaged_quantity: emptyMetric(),
                    lost_quantity: emptyMetric(),
                    conversion_rate: emptyMetric(),
                    active_salesmen: emptyMetric(),
                    customers_reached: emptyMetric(),
                },
                trend: { labels: [], visits: [], dispatches: [] },
                branches: [],
                visitTypes: [],
                topSalesmen: [],
                topCustomers: [],

                details: {
                    items: [],
                    loading: true,
                    loadError: '',
                    page: 1,
                    perPage: 10,
                    lastPage: 1,
                    total: 0,
                    from: 0,
                    to: 0,
                },
                dispatchDetails: {
                    items: [], loading: true, loadError: '', page: 1, perPage: 10, lastPage: 1, total: 0,
                },

                charts: {},
            };
        },

        mounted() {
            this.initCharts();
            this.fetchData();
            this.fetchDetails();
            this.fetchDispatchDetails();
        },

        methods: {
            initCharts() {
                this.charts.trend = markRaw(new Chart(this.$refs.trendCanvas, {
                    type: 'line',
                    data: {
                        labels: [],
                        datasets: [
                            {
                                label: 'Visits',
                                data: [],
                                borderColor: COLORS.dark,
                                backgroundColor: 'rgba(10, 10, 10, 0.08)',
                                tension: 0.35,
                                fill: true,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                borderWidth: 2,
                            },
                            {
                                label: 'Dispatches',
                                data: [],
                                borderColor: COLORS.gold,
                                backgroundColor: 'rgba(201, 162, 39, 0.12)',
                                tension: 0.35,
                                fill: true,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                borderWidth: 2,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 900, easing: 'easeOutQuart' },
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'top', align: 'end', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'circle' } },
                        },
                        scales: {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, grid: { color: '#f4f4f5' }, ticks: { precision: 0 } },
                        },
                    },
                }));

                this.charts.visitType = markRaw(new Chart(this.$refs.visitTypeCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: [],
                        datasets: [
                            {
                                data: [],
                                backgroundColor: [COLORS.sky, COLORS.gold, COLORS.violet],
                                borderWidth: 0,
                                hoverOffset: 6,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '68%',
                        animation: { duration: 900, easing: 'easeOutQuart' },
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'circle', padding: 16 } },
                        },
                    },
                }));

                this.charts.branch = markRaw(new Chart(this.$refs.branchCanvas, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [
                            { label: 'Visits', data: [], backgroundColor: COLORS.dark, borderRadius: 6, maxBarThickness: 28 },
                            { label: 'Dispatches', data: [], backgroundColor: COLORS.gold, borderRadius: 6, maxBarThickness: 28 },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: { duration: 900, easing: 'easeOutQuart' },
                        plugins: {
                            legend: { position: 'top', align: 'end', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'circle' } },
                        },
                        scales: {
                            x: { grid: { display: false } },
                            y: { beginAtZero: true, grid: { color: '#f4f4f5' }, ticks: { precision: 0 } },
                        },
                    },
                }));
            },

            buildParams() {
                const params = new URLSearchParams({
                    date_from: this.filters.dateFrom,
                    date_to: this.filters.dateTo,
                    visit_type: this.filters.visitType,
                });

                if (this.filters.branchId) params.set('branch_id', this.filters.branchId);
                if (this.filters.salesmanId) params.set('salesman_id', this.filters.salesmanId);
                if (this.filters.customerId) params.set('customer_id', this.filters.customerId);
                if (this.filters.catalogId) params.set('catalog_id', this.filters.catalogId);

                return params;
            },

            async fetchData() {
                this.loading = true;
                this.loadError = '';

                try {
                    const payload = await request(`${endpoint}?${this.buildParams().toString()}`);

                    this.kpis = payload.kpis;
                    this.trend = payload.trend;
                    this.branches = payload.branches;
                    this.visitTypes = payload.visit_types;
                    this.topSalesmen = payload.top_salesmen;
                    this.topCustomers = payload.top_customers;

                    this.updateCharts();
                    this.hasLoadedOnce = true;
                } catch (error) {
                    this.loadError = error.message || 'Unable to load report data.';
                } finally {
                    this.loading = false;
                }
            },

            updateCharts() {
                const trendChart = this.charts.trend;
                trendChart.data.labels = this.trend.labels;
                trendChart.data.datasets[0].data = this.trend.visits;
                trendChart.data.datasets[1].data = this.trend.dispatches;
                trendChart.update();

                const visitTypeChart = this.charts.visitType;
                visitTypeChart.data.labels = this.visitTypes.map((t) => t.label);
                visitTypeChart.data.datasets[0].data = this.visitTypes.map((t) => t.count);
                visitTypeChart.update();

                const branchChart = this.charts.branch;
                const topBranches = this.branches.slice(0, 10);
                branchChart.data.labels = topBranches.map((b) => b.branch);
                branchChart.data.datasets[0].data = topBranches.map((b) => b.visits);
                branchChart.data.datasets[1].data = topBranches.map((b) => b.dispatches);
                branchChart.update();
            },

            refresh() {
                this.details.page = 1;
                this.fetchData();
                this.fetchDetails();
                this.fetchDispatchDetails();
            },

            onFilterChange() {
                this.activePreset = null;
                this.refresh();
            },

            applyPreset(days) {
                const to = new Date();
                const from = new Date();
                from.setDate(from.getDate() - (days - 1));

                this.filters.dateFrom = formatDate(from);
                this.filters.dateTo = formatDate(to);
                this.activePreset = days;
                this.refresh();
            },

            applyThisMonth() {
                const today = new Date();
                const from = new Date(today.getFullYear(), today.getMonth(), 1);

                this.filters.dateFrom = formatDate(from);
                this.filters.dateTo = formatDate(today);
                this.activePreset = 'month';
                this.refresh();
            },

            resetFilters() {
                this.filters.branchId = null;
                this.filters.salesmanId = null;
                this.filters.customerId = null;
                this.filters.catalogId = null;
                this.filters.visitType = 'all';
                this.applyPreset(30);
            },

            async fetchDetails() {
                const d = this.details;
                d.loading = true;
                d.loadError = '';

                const params = this.buildParams();
                params.set('page', d.page);
                params.set('per_page', d.perPage);

                try {
                    const payload = await request(`${detailsEndpoint}?${params.toString()}`);
                    d.items = payload.data;
                    d.page = payload.current_page;
                    d.lastPage = payload.last_page;
                    d.total = payload.total;
                    d.from = payload.from ?? 0;
                    d.to = payload.to ?? 0;
                } catch (error) {
                    d.loadError = error.message || 'Unable to load the visit log.';
                } finally {
                    d.loading = false;
                }
            },

            async fetchDispatchDetails() {
                const d = this.dispatchDetails;
                d.loading = true;
                d.loadError = '';
                const params = this.buildParams();
                params.set('page', d.page);
                params.set('per_page', d.perPage);

                try {
                    const payload = await request(`${dispatchDetailsEndpoint}?${params.toString()}`);
                    d.items = payload.data;
                    d.page = payload.current_page;
                    d.lastPage = payload.last_page;
                    d.total = payload.total;
                } catch (error) {
                    d.loadError = error.message || 'Unable to load the dispatch log.';
                } finally {
                    d.loading = false;
                }
            },

            goToDetailsPage(page) {
                if (page < 1 || page > this.details.lastPage || page === this.details.page) return;
                this.details.page = page;
                this.fetchDetails();
            },

            goToDispatchDetailsPage(page) {
                if (page < 1 || page > this.dispatchDetails.lastPage || page === this.dispatchDetails.page) return;
                this.dispatchDetails.page = page;
                this.fetchDispatchDetails();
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

            displayValue(value) {
                return Number(value).toLocaleString();
            },

            formatDate(dateValue) {
                if (!dateValue) return '—';

                const date = new Date(dateValue);
                if (Number.isNaN(date.getTime())) return '—';

                return `${String(date.getDate()).padStart(2, '0')}-${String(
                    date.getMonth() + 1
                ).padStart(2, '0')}-${date.getFullYear()}`;
            },

            formatTime(dateValue) {
                if (!dateValue) return '—';

                const date = new Date(dateValue);
                if (Number.isNaN(date.getTime())) return '—';

                return date.toLocaleTimeString('en-IN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
            },

            barWidth(value, max) {
                if (!max) return 0;
                return Math.max(4, Math.round((value / max) * 100));
            },

            salesmanLabel(salesman) {
                return salesman.employee_code ? `${salesman.name} (${salesman.employee_code})` : salesman.name;
            },

            exportReport(format) {
                const params = this.buildParams();
                params.set('export', format);
                const baseUrl = window.location.pathname;
                window.location.href = `${baseUrl}?${params.toString()}`;
            },

            exportCsv() {
                if (this.branches.length === 0) return;

                const header = [
                    'Branch',
                    'Visits',
                    'Dispatches',
                    'Dispatched Quantity',
                    // 'Conversion Rate (%)'
                ];
                const rows = this.branches.map((b) => [
                    b.branch,
                    b.visits,
                     b.dispatches,
                     b.dispatched_quantity,
                    //  b.conversion_rate
                    ]);

                const csv = [header, ...rows]
                    .map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(','))
                    .join('\n');

                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `visit-dispatch-report_${this.filters.dateFrom}_to_${this.filters.dateTo}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            },

            exportDispatchReport(format) {
                const params = this.buildParams();
                params.set('export', format);
                params.set('export_type', 'dispatches');
                const baseUrl = window.location.pathname;
                window.location.href = `${baseUrl}?${params.toString()}`;
            },

        },
    }).mount(mountEl);
}
