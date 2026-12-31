import { createApp, markRaw } from 'vue';
import Chart from 'chart.js/auto';

const mountEl = document.getElementById('customer-performance-report-app');

if (mountEl) {
    const query = new URLSearchParams(window.location.search);
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || '[]');
    const salesmanOptions = JSON.parse(mountEl.dataset.salesmen || '[]');
    const customers = JSON.parse(mountEl.dataset.customers || '[]');
    const catalogs = JSON.parse(mountEl.dataset.catalogs || '[]');
    const salesmen = JSON.parse(mountEl.dataset.salesmen || '[]');
    const customerGroups = JSON.parse(mountEl.dataset.customerGroups || '[]');
    const incomingDateFrom = query.get('date_from');
    const incomingDateTo = query.get('date_to');
    const incomingSalesmanId = query.get('salesman_id');
    const incomingStatus = query.get('status');
    const incomingBranchId = query.get('branch_id');
    const incomingCustomerId = query.get('customer_id');
    const incomingCatalogId = query.get('catalog_id');
    const incomingCustomerGroupId = query.get('customer_group_id');

    const COLORS = {
        dark: '#5c1630',
        gold: '#c9a227',
        sky: '#0ea5e9',
        violet: '#8b5cf6',
        emerald: '#10b981',
        rose: '#f43f5e',
        amber: '#f59e0b',
    };

    const GROUP_PALETTE = [COLORS.sky, COLORS.gold, COLORS.violet, COLORS.emerald, COLORS.rose, COLORS.amber, COLORS.dark];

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

            const resolvedDateFrom = incomingDateFrom || formatDate(today);
            const resolvedDateTo = incomingDateTo || formatDate(today);
            const incomingCustomerId = query.get('customer_id');

            return {
                branchOptions,
                salesmanOptions,
                customers,
                catalogs,
                salesmen,
                customerGroups,

                filters: {
                    dateFrom: resolvedDateFrom,
                    dateTo: resolvedDateTo,
                    branchId: incomingBranchId ? Number(incomingBranchId) : null,
                    salesmanId: incomingSalesmanId ? Number(incomingSalesmanId) : null,
                    customerId: incomingCustomerId ? Number(incomingCustomerId) : null,
                    customerGroupId: incomingCustomerGroupId ? Number(incomingCustomerGroupId) : null,
                    catalogId: incomingCatalogId ? Number(incomingCatalogId) : null,
                    salesmanId: incomingSalesmanId ? Number(incomingSalesmanId) : null,
                    status: incomingStatus || 'all',
                },
                activePreset: incomingDateFrom || incomingDateTo || incomingSalesmanId ? null : 30,

                loading: true,
                hasLoadedOnce: false,
                loadError: '',

                kpis: {
                    total_customers: emptyMetric(),
                    active_customers: emptyMetric(),
                    total_visits: emptyMetric(),
                    avg_visits_per_customer: emptyMetric(),
                    dispatched_quantity: emptyMetric(),
                    customer_returned_quantity: emptyMetric(),
                    damaged_quantity: emptyMetric(),
                    lost_quantity: emptyMetric(),
                    dormant_customers: emptyMetric(),
                },
                trend: { labels: [], visits: [], customers: [] },
                branches: [],
                groups: [],
                mostVisited: [],
                needsAttention: [],
                attentionSearch: '',
                attentionPage: 1,
                attentionPerPage: 5,
                showAttentionModal: false,
                modalAttentionPage: 1,
                modalAttentionPerPage: 10,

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

                charts: {},
            };
        },

        computed: {
            filteredNeedsAttention() {
                const q = (this.attentionSearch || '').trim().toLowerCase();
                if (!q) {
                    return this.needsAttention;
                }
                return this.needsAttention.filter((c) => {
                    return [c.name, c.shop_name, c.code, c.branch, c.salesman]
                        .filter(Boolean)
                        .some((val) => String(val).toLowerCase().includes(q));
                });
            },

            attentionTotalPages() {
                return Math.max(1, Math.ceil(this.filteredNeedsAttention.length / this.attentionPerPage));
            },

            paginatedNeedsAttention() {
                const start = (this.attentionPage - 1) * this.attentionPerPage;
                return this.filteredNeedsAttention.slice(start, start + this.attentionPerPage);
            },

            modalAttentionTotalPages() {
                return Math.max(1, Math.ceil(this.filteredNeedsAttention.length / this.modalAttentionPerPage));
            },

            modalPaginatedNeedsAttention() {
                const start = (this.modalAttentionPage - 1) * this.modalAttentionPerPage;
                return this.filteredNeedsAttention.slice(start, start + this.modalAttentionPerPage);
            },

            modalFrom() {
                if (this.filteredNeedsAttention.length === 0) return 0;
                return (this.modalAttentionPage - 1) * this.modalAttentionPerPage + 1;
            },

            modalTo() {
                return Math.min(this.modalAttentionPage * this.modalAttentionPerPage, this.filteredNeedsAttention.length);
            },
        },

        mounted() {
            this.initCharts();
            this.fetchData();
            this.fetchDetails();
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
                                label: 'Customers Reached',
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

                this.charts.group = markRaw(new Chart(this.$refs.groupCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: [],
                        datasets: [
                            {
                                data: [],
                                backgroundColor: GROUP_PALETTE,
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
                            { label: 'Customers', data: [], backgroundColor: COLORS.dark, borderRadius: 6, maxBarThickness: 28 },
                            { label: 'Visits', data: [], backgroundColor: COLORS.gold, borderRadius: 6, maxBarThickness: 28 },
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
                    status: this.filters.status,
                });

                if (this.filters.branchId) params.set('branch_id', this.filters.branchId);
                if (this.filters.customerId) {
                    params.set('customer_id', this.filters.customerId);
                }
                if (this.filters.customerGroupId) {
                    params.set('customer_group_id', this.filters.customerGroupId);
                }
                if (this.filters.catalogId) params.set('catalog_id', this.filters.catalogId);
                if (this.filters.salesmanId) params.set('salesman_id', this.filters.salesmanId);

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
                    this.groups = payload.groups;
                    this.mostVisited = payload.most_visited;
                    this.needsAttention = payload.needs_attention;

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
                trendChart.data.datasets[1].data = this.trend.customers;
                trendChart.update();

                const groupChart = this.charts.group;
                groupChart.data.labels = this.groups.map((g) => g.group);
                groupChart.data.datasets[0].data = this.groups.map((g) => g.visits);
                groupChart.update();

                const branchChart = this.charts.branch;
                const topBranches = this.branches.slice(0, 10);
                branchChart.data.labels = topBranches.map((b) => b.branch);
                branchChart.data.datasets[0].data = topBranches.map((b) => b.customers);
                branchChart.data.datasets[1].data = topBranches.map((b) => b.visits);
                branchChart.update();
            },

            refresh() {
                this.details.page = 1;
                this.attentionPage = 1;
                this.modalAttentionPage = 1;
                this.fetchData();
                this.fetchDetails();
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
                this.filters.customerId  = null;
                this.filters.customerGroupId = null;
                this.filters.catalogId = null;
                this.filters.salesmanId = null;
                this.filters.status = 'all';
                this.applyThisMonth();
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
                    d.loadError = error.message || 'Unable to load the customer directory.';
                } finally {
                    d.loading = false;
                }
            },

            goToDetailsPage(page) {
                if (page < 1 || page > this.details.lastPage || page === this.details.page) return;
                this.details.page = page;
                this.fetchDetails();
            },

            displayValue(value) {
                return Number(value).toLocaleString();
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

                const header = ['Branch', 'Customers', 'Visits', 'Active Customers', 'Dispatched Quantity', ];
                const rows = this.branches.map((b) => [b.branch, b.customers, b.visits, b.active_customers, b.dispatched_quantity, ]);

                const csv = [header, ...rows]
                    .map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(','))
                    .join('\n');

                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `customer-performance-report_${this.filters.dateFrom}_to_${this.filters.dateTo}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            },

            goToAttentionPage(page) {
                if (page < 1 || page > this.attentionTotalPages || page === this.attentionPage) return;
                this.attentionPage = page;
            },

            goToModalAttentionPage(page) {
                if (page < 1 || page > this.modalAttentionTotalPages || page === this.modalAttentionPage) return;
                this.modalAttentionPage = page;
            },

            openAttentionModal() {
                this.modalAttentionPage = 1;
                this.showAttentionModal = true;
            },

            closeAttentionModal() {
                this.showAttentionModal = false;
            },

            exportAttentionCsv() {
                if (this.filteredNeedsAttention.length === 0) return;

                const formatCsvDate = (dateStr) => {
                    if (!dateStr) return 'Never';
                    const parts = String(dateStr).split('-');
                    if (parts.length === 3) {
                        return `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                    return dateStr;
                };

                const formatCsvArea = (area) => {
                    if (!area) return '';
                    return String(area)
                        .replace(/\s*\([^)]*\)/g, '')
                        .replace(/\s{2,}/g, ' ')
                        .trim();
                };

                const header = ['Sl No', 'Shop Name', 'Salesman', 'Area', 'Last Visit Date', 'Days Not Visited'];
                const rows = this.filteredNeedsAttention.map((c, index) => [
                    index + 1,
                    c.shop_name || c.name || '',
                    c.salesman || '',
                    formatCsvArea(c.area),
                    formatCsvDate(c.last_visit_date),
                    c.days_since === null ? 'Never' : c.days_since,
                ]);

                const csvLines = [];
                const selectedSalesman = this.filters.salesmanId
                    ? this.salesmen.find((s) => Number(s.id) === Number(this.filters.salesmanId))
                    : null;
                const uniqueSalesmen = [...new Set(
                    this.filteredNeedsAttention
                        .map((c) => (c.salesman || '').trim())
                        .filter((name) => name && name.toLowerCase() !== 'unassigned')
                )];
                const singleSalesmanName = selectedSalesman?.name
                    || (uniqueSalesmen.length === 1 ? uniqueSalesmen[0] : '');

                if (singleSalesmanName) {
                    csvLines.push(['', singleSalesmanName.toUpperCase(), '', '', '']);
                }

                csvLines.push(header, ...rows);

                const csv = csvLines
                    .map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(','))
                    .join('\n');

                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `customers_needing_attention_${this.filters.dateFrom}_to_${this.filters.dateTo}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            },
        },
    }).mount(mountEl);
}
