import { createApp, markRaw } from 'vue';
import Chart from 'chart.js/auto';

const mountEl = document.getElementById('catalog-stock-report-app');

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || '[]');
    const catalogOptions = JSON.parse(mountEl.dataset.catalogs || '[]');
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
        return { value: 0 };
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
                catalogOptions,
                catalogCategories,
                filters: {
                    dateFrom: formatDate(from),
                    dateTo: formatDate(today),
                    branchId: null,
                    catalogId: null,
                    catalogCategoryId: null,
                    health: 'all',
                },
                activePreset: 30,
                loading: true,
                hasLoadedOnce: false,
                loadError: '',
                kpis: {
                    on_hand: emptyMetric(),
                    available_stock: emptyMetric(),
                    current_stock: emptyMetric(),
                    allocated_stock: emptyMetric(),
                    godown_stock: emptyMetric(),
                    salesman_remaining: emptyMetric(),
                    catalogs_tracked: emptyMetric(),
                    returned: emptyMetric(),
                    customer_returned: emptyMetric(),
                    salesman_returned: emptyMetric(),
                    damaged: emptyMetric(),
                    dispatched: emptyMetric(),
                    transferred: emptyMetric(),
                    utilization_pct: emptyMetric(),
                    out_of_stock: emptyMetric(),
                    low_stock_lines: emptyMetric(),
                    aging_stock: emptyMetric(),
                },
                trend: { labels: [], incoming: [], outgoing: [] },
                movements: {
                    incoming: 0,
                    outgoing: 0,
                    transferred: 0,
                    damaged: 0,
                    returned: 0,
                },
                branches: [],
                categories: [],
                aging: [],
                topCatalogs: [],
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

        computed: {
            agingMax() {
                return this.aging.reduce((max, bucket) => Math.max(max, Number(bucket.quantity) || 0), 0);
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
                                label: 'Incoming',
                                data: [],
                                borderColor: COLORS.emerald,
                                backgroundColor: 'rgba(16, 185, 129, 0.12)',
                                tension: 0.35,
                                fill: true,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                borderWidth: 2,
                            },
                            {
                                label: 'Outgoing',
                                data: [],
                                borderColor: COLORS.rose,
                                backgroundColor: 'rgba(244, 63, 94, 0.10)',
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
                            { label: 'Current Stock', data: [], backgroundColor: COLORS.emerald, borderRadius: 6, maxBarThickness: 28 },
                            { label: 'Allocated', data: [], backgroundColor: COLORS.violet, borderRadius: 6, maxBarThickness: 28 },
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
                            y: { beginAtZero: true, stacked: false, grid: { color: '#f4f4f5' }, ticks: { precision: 0 } },
                        },
                    },
                }));
            },

            buildParams() {
                const params = new URLSearchParams({
                    date_from: this.filters.dateFrom,
                    date_to: this.filters.dateTo,
                    health: this.filters.health,
                });

                if (this.filters.branchId) params.set('branch_id', this.filters.branchId);
                if (this.filters.catalogId) params.set('catalog_id', this.filters.catalogId);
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
                    this.movements = payload.movements;
                    this.branches = payload.branches;
                    this.categories = payload.categories;
                    this.aging = payload.aging;
                    this.topCatalogs = payload.top_catalogs;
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
                trendChart.data.datasets[0].data = this.trend.incoming;
                trendChart.data.datasets[1].data = this.trend.outgoing;
                trendChart.update();

                const categoryChart = this.charts.category;
                categoryChart.data.labels = this.categories.map((category) => category.category);
                categoryChart.data.datasets[0].data = this.categories.map((category) => category.current_stock ?? category.on_hand);
                categoryChart.update();

                const branchChart = this.charts.branch;
                const topBranches = this.branches.slice(0, 10);
                branchChart.data.labels = topBranches.map((branch) => branch.branch);
                branchChart.data.datasets[0].data = topBranches.map((branch) => branch.current_stock ?? branch.available_stock);
                branchChart.data.datasets[1].data = topBranches.map((branch) => branch.allocated_stock);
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
                this.filters.health = 'all';
                this.applyPreset(30);
            },

            async fetchDetails() {
                const details = this.details;
                details.loading = true;
                details.loadError = '';

                const params = this.buildParams();
                params.set('page', details.page);
                params.set('per_page', details.perPage);

                try {
                    const payload = await request(`${detailsEndpoint}?${params.toString()}`);
                    details.items = payload.data;
                    details.page = payload.current_page;
                    details.lastPage = payload.last_page;
                    details.total = payload.total;
                    details.from = payload.from ?? 0;
                    details.to = payload.to ?? 0;
                } catch (error) {
                    details.loadError = error.message || 'Unable to load stock lines.';
                } finally {
                    details.loading = false;
                }
            },

            goToDetailsPage(page) {
                if (page < 1 || page > this.details.lastPage || page === this.details.page) {
                    return;
                }

                this.details.page = page;
                this.fetchDetails();
            },

            displayValue(value) {
                return Number(value || 0).toLocaleString();
            },

            displayPct(value) {
                return `${Number(value || 0).toLocaleString()}%`;
            },

            barWidth(value, max) {
                if (!max) {
                    return 0;
                }

                return Math.max(4, Math.round((value / max) * 100));
            },

            healthClass(health) {
                return {
                    out: 'bg-rose-50 text-rose-700',
                    critical: 'bg-rose-50 text-rose-700',
                    low: 'bg-amber-50 text-amber-700',
                    fully_allocated: 'bg-violet-50 text-violet-700',
                    healthy: 'bg-emerald-50 text-emerald-700',
                }[health] || 'bg-zinc-100 text-zinc-500';
            },

            utilizationClass(pct) {
                if (pct >= 80) {
                    return 'bg-violet-50 text-violet-700';
                }

                if (pct >= 40) {
                    return 'bg-amber-50 text-amber-700';
                }

                return 'bg-emerald-50 text-emerald-700';
            },
            exportCsv() {
    if (!this.branches.length) {
        return;
    }

    const headers = [
        'Branch',
        'Current Stock',
        'Godown Stock',
    ];

    const rows = this.branches.map((branch) => [
        branch.branch ?? '',
        branch.current_stock ?? branch.available_stock ?? 0,
        branch.godown_stock ?? 0,
    ]);

    const csv = [
        headers,
        ...rows,
    ]
        .map(row =>
            row.map(value => `"${String(value).replace(/"/g, '""')}"`).join(',')
        )
        .join('\n');

    const blob = new Blob(
        ['\uFEFF' + csv],
        { type: 'text/csv;charset=utf-8;' }
    );

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = `branch_summary_${new Date().toISOString().slice(0, 10)}.csv`;

    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);

    URL.revokeObjectURL(url);
},
            exportReport(format) {
                const params = this.buildParams();
                params.set('export', format);
                window.location.href = `${window.location.pathname}?${params.toString()}`;
            },
        },
    }).mount(mountEl);
}
