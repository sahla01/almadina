import { createApp, markRaw } from 'vue';
import Chart from 'chart.js/auto';

const mountEl = document.getElementById('catalog-performance-report-app');

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || '[]');
    const catalogs = JSON.parse(mountEl.dataset.catalogs || '[]');
    const catalogCategories = JSON.parse(mountEl.dataset.catalogCategories || '[]');

    const COLORS = {
        dark: '#5c1630',
        gold: '#c9a227',
        sky: '#0ea5e9',
        violet: '#8b5cf6',
        emerald: '#10b981',
        rose: '#f43f5e',
        amber: '#f59e0b',
    };

    const CATEGORY_PALETTE = [COLORS.sky, COLORS.gold, COLORS.violet, COLORS.emerald, COLORS.rose, COLORS.amber, COLORS.dark];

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
                catalogs,
                catalogCategories,

                filters: {
                    dateFrom: formatDate(from),
                    dateTo: formatDate(today),
                    branchId: null,
                    catalogId: null,
                    catalogCategoryId: null,
                    status: 'all',
                },
                activePreset: 30,

                loading: true,
                hasLoadedOnce: false,
                loadError: '',

                kpis: {
                    total_catalogs: emptyMetric(),
                    dispatched_quantity: emptyMetric(),
                    customer_returned_quantity: emptyMetric(),
                    godown_returned_quantity: emptyMetric(),
                    damaged_quantity: emptyMetric(),
                    lost_quantity: emptyMetric(),
                    allocated_quantity: emptyMetric(),
                    consumption_pct: emptyMetric(),
                    available_stock: emptyMetric(),
                    low_stock_batches: emptyMetric(),
                },
                trend: { labels: [], dispatched_quantity: [], allocated_quantity: [] },
                branches: [],
                categories: [],
                topDispatched: [],
                needsAttention: [],
                stockAlerts: [],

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
                                label: 'Dispatched',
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
                                label: 'Allocated',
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

                this.charts.category = markRaw(new Chart(this.$refs.categoryCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: [],
                        datasets: [
                            {
                                data: [],
                                backgroundColor: CATEGORY_PALETTE,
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
                            { label: 'Allocated Stock', data: [], backgroundColor: COLORS.dark, borderRadius: 6, maxBarThickness: 28 },
                            { label: 'Dispatched', data: [], backgroundColor: COLORS.gold, borderRadius: 6, maxBarThickness: 28 },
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
                if (this.filters.catalogId) {params.set('catalog_id', this.filters.catalogId);}
                if (this.filters.catalogCategoryId) params.set('catalog_category_id', this.filters.catalogCategoryId);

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
                    this.categories = payload.categories;
                    this.topDispatched = payload.top_dispatched;
                    this.needsAttention = payload.needs_attention;
                    this.stockAlerts = payload.stock_alerts;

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
                trendChart.data.datasets[0].data = this.trend.dispatched_quantity;
                trendChart.data.datasets[1].data = this.trend.allocated_quantity;
                trendChart.update();

                const categoryChart = this.charts.category;
                categoryChart.data.labels = this.categories.map((c) => c.category);
                categoryChart.data.datasets[0].data = this.categories.map((c) => c.dispatched_quantity);
                categoryChart.update();

                const branchChart = this.charts.branch;
                const topBranches = this.branches.slice(0, 10);
                branchChart.data.labels = topBranches.map((b) => b.branch);
                branchChart.data.datasets[0].data = topBranches.map((b) => b.allocated_stock);
                branchChart.data.datasets[1].data = topBranches.map((b) => b.dispatched_quantity);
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
                this.filters.catalogId = null;
                this.filters.catalogCategoryId = null;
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
                    d.loadError = error.message || 'Unable to load the catalog directory.';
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

            stockLevelClass(level) {
                return level === 'Critical' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700';
            },

            exportCsv() {
                if (this.branches.length === 0) return;

                const header = ['Branch', 'Batches', 'Available Stock', 'Allocated Stock', 'Dispatched Quantity', 'Turnover %'];
                const rows = this.branches.map((b) => [b.branch, b.batches, b.available_stock, b.allocated_stock, b.dispatched_quantity, b.turnover_pct]);

                const csv = [header, ...rows]
                    .map((row) => row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(','))
                    .join('\n');

                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `catalog-performance-report_${this.filters.dateFrom}_to_${this.filters.dateTo}.csv`;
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
