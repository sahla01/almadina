import { createApp } from "vue";

const mountEl = document.getElementById("stock-transfer-report-app");

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const detailsEndpoint = mountEl.dataset.detailsEndpoint;
    const branchOptions = JSON.parse(mountEl.dataset.branches || "[]");
    const catalogOptions = JSON.parse(mountEl.dataset.catalogs || "[]");

    function formatDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, "0");
        const d = String(date.getDate()).padStart(2, "0");
        return `${y}-${m}-${d}`;
    }

    async function request(url) {
        const response = await fetch(url, {
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(payload.message || "Something went wrong.");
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
                filters: {
                    dateFrom: formatDate(from),
                    dateTo: formatDate(today),
                    fromBranchId: null,
                    toBranchId: null,
                    catalogId: null,
                    status: "received",
                },
                activePreset: 30,
                loading: true,
                hasLoadedOnce: false,
                loadError: "",
                kpis: {
                    total_transfers: { value: 0 },
                    total_quantity: { value: 0 },
                    catalogs_moved: { value: 0 },
                    branches_involved: { value: 0 },
                },
                corridors: [],
                movedCatalogs: [],
                details: {
                    items: [],
                    loading: true,
                    loadError: "",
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
            this.fetchData();
            this.fetchDetails();
        },

        methods: {
            buildParams() {
                const params = new URLSearchParams({
                    date_from: this.filters.dateFrom,
                    date_to: this.filters.dateTo,
                });

                if (this.filters.fromBranchId) params.set("from_branch_id", this.filters.fromBranchId);
                if (this.filters.toBranchId) params.set("to_branch_id", this.filters.toBranchId);
                if (this.filters.catalogId) params.set("catalog_id", this.filters.catalogId);
                if (this.filters.status) params.set("status", this.filters.status);

                return params;
            },

            async fetchData() {
                this.loading = true;
                this.loadError = "";

                try {
                    const payload = await request(`${endpoint}?${this.buildParams().toString()}`);
                    this.kpis = payload.kpis;
                    this.corridors = payload.corridors || [];
                    this.movedCatalogs = payload.catalogs || [];
                    this.hasLoadedOnce = true;
                } catch (error) {
                    this.loadError = error.message || "Unable to load report data.";
                } finally {
                    this.loading = false;
                }
            },

            async fetchDetails() {
                const d = this.details;
                d.loading = true;
                d.loadError = "";

                const params = this.buildParams();
                params.set("page", d.page);
                params.set("per_page", d.perPage);

                try {
                    const payload = await request(`${detailsEndpoint}?${params.toString()}`);
                    d.items = payload.data;
                    d.page = payload.current_page;
                    d.lastPage = payload.last_page;
                    d.total = payload.total;
                    d.from = payload.from ?? 0;
                    d.to = payload.to ?? 0;
                } catch (error) {
                    d.loadError = error.message || "Unable to load transfer lines.";
                } finally {
                    d.loading = false;
                }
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
                this.activePreset = "month";
                this.refresh();
            },

            resetFilters() {
                this.filters.fromBranchId = null;
                this.filters.toBranchId = null;
                this.filters.catalogId = null;
                this.filters.status = "received";
                this.applyPreset(30);
            },

            goToDetailsPage(page) {
                if (page < 1 || page > this.details.lastPage || page === this.details.page) return;
                this.details.page = page;
                this.fetchDetails();
            },

            displayValue(value) {
                return Number(value || 0).toLocaleString();
            },

            exportReport(format) {
                const params = this.buildParams();
                params.set("export", format);
                window.location.href = `${window.location.pathname}?${params.toString()}`;
            },
        },
    }).mount(mountEl);
}
