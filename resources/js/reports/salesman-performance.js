import { createApp, markRaw } from 'vue';
import Chart from 'chart.js/auto';

const mountEl = document.getElementById('salesman-performance-report-app');

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || '[]');
    const salesmanOptions = JSON.parse(mountEl.dataset.salesmen || '[]');
    const catalogOptions = JSON.parse(mountEl.dataset.catalogs || '[]');
    const query = new URLSearchParams(window.location.search);
    const incomingCatalogId = query.get('catalog_id');
    const incomingSalesmanId = query.get('salesman_id');
    const incomingBranchId = query.get('branch_id');
    const incomingDateFrom = query.get('date_from');
    const incomingDateTo = query.get('date_to');
    const incomingStatus = query.get('status');

    const COLORS = {
        dark: '#5c1630',
        gold: '#c9a227',
        sky: '#0ea5e9',
        violet: '#8b5cf6',
        emerald: '#10b981',
        rose: '#f43f5e',
        amber: '#f59e0b',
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

            return {
                branchOptions,
                salesmanOptions,
                catalogOptions,

                filters: {
                    dateFrom: incomingDateFrom || formatDate(from),
                    dateTo: incomingDateTo || formatDate(today),
                    branchId: incomingBranchId ? Number(incomingBranchId) : null,
                    salesmanId: incomingSalesmanId ? Number(incomingSalesmanId) : null,
                    catalogId: incomingCatalogId ? Number(incomingCatalogId) : null,
                    status: incomingStatus || 'all',
                },
                activePreset: 30,

                loading: true,
                hasLoadedOnce: false,
                loadError: '',

                kpis: {
                    total_salesmen: emptyMetric(),
                    total_visits: emptyMetric(),
                    avg_visits_per_salesman: emptyMetric(),
                    visit_achievement_pct: emptyMetric(),
                    dispatched_quantity: emptyMetric(),
                    customer_returned_quantity: emptyMetric(),
                    godown_returned_quantity: emptyMetric(),
                    damaged_quantity: emptyMetric(),
                    lost_quantity: emptyMetric(),
                    catalog_achievement_pct: emptyMetric(),
                },
                trend: { labels: [], visits: [], dispatched_quantity: [] },
                branches: [],
                topPerformers: [],
                needsAttention: [],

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
                                yAxisID: 'y',
                            },
                            {
                                label: 'Catalogs Distributed',
                                data: [],
                                borderColor: COLORS.gold,
                                backgroundColor: 'rgba(201, 162, 39, 0.12)',
                                tension: 0.35,
                                fill: true,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                borderWidth: 2,
                                yAxisID: 'y1',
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
                            y: { beginAtZero: true, position: 'left', grid: { color: '#f4f4f5' }, ticks: { precision: 0 } },
                            y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } },
                        },
                    },
                }));

                this.charts.branch = markRaw(new Chart(this.$refs.branchCanvas, {
                    type: 'bar',
                    data: {
                        labels: [],
                        datasets: [
                            { label: 'Salesmen', data: [], backgroundColor: COLORS.dark, borderRadius: 6, maxBarThickness: 28 },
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
                if (this.filters.salesmanId) {
                    params.set('salesman_id', this.filters.salesmanId);
                }
                if (this.filters.catalogId) {
                    params.set('catalog_id', this.filters.catalogId);
                }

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
                    this.topPerformers = payload.top_performers;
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
                trendChart.data.datasets[1].data = this.trend.dispatched_quantity;
                trendChart.update();

                const branchChart = this.charts.branch;
                const topBranches = this.branches.slice(0, 10);
                branchChart.data.labels = topBranches.map((b) => b.branch);
                branchChart.data.datasets[0].data = topBranches.map((b) => b.salesmen);
                branchChart.data.datasets[1].data = topBranches.map((b) => b.visits);
                branchChart.update();
            },

            refresh() {
                this.details.page = 1;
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
                this.filters.salesmanId = null;
                this.filters.catalogId = null;
                this.filters.status = 'all';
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
                    d.loadError = error.message || 'Unable to load the salesman directory.';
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

            displayPct(value) {
                return `${Number(value).toLocaleString()}%`;
            },

            barWidth(value, max) {
                if (!max) return 0;
                return Math.max(4, Math.round((value / max) * 100));
            },

            achievementClass(pct) {
                if (pct === null) return 'bg-zinc-100 text-zinc-500';
                if (pct >= 100) return 'bg-emerald-50 text-emerald-700';
                if (pct >= 70) return 'bg-amber-50 text-amber-700';
                return 'bg-rose-50 text-rose-700';
            },

            exportCsv() {
                if (this.branches.length === 0) return;

                const header = ['Branch', 'Salesmen', 'Visits', 'Dispatched Quantity', 'Avg Visits / Salesman'];
                const rows = this.branches.map((b) => [b.branch, b.salesmen, b.visits, b.dispatched_quantity, b.avg_visits_per_salesman, b.visit_achievement_pct]);

                const csv = [header, ...rows]
                    .map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(','))
                    .join('\n');

                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `salesman-performance-report_${this.filters.dateFrom}_to_${this.filters.dateTo}.csv`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            },
            exportReport(format) {
                const params = this.buildParams();
                params.set('export', format);
                const baseUrl = window.location.pathname;
                window.location.href = `${baseUrl}?${params.toString()}`;
            },
        },
    }).mount(mountEl);
}
