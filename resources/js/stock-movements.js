import { createApp } from "vue";

const mountEl = document.getElementById("stock-movements-app");

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const catalogs = JSON.parse(mountEl.dataset.catalogs || "[]");
    const branches = JSON.parse(mountEl.dataset.branches || "[]");
    const salesmen = JSON.parse(mountEl.dataset.salesmen || "[]");

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const movementTypes = [
        { value: "incoming", label: "Stock In" },
        { value: "allocated", label: "Allocated" },
        { value: "outgoing", label: "Stock Out" },
        { value: "transfer", label: "Transfer" },
        { value: "damage", label: "Damage" },
        { value: "return", label: "Return" },
    ];

    const typeBadgeClasses = {
        incoming: "bg-emerald-50 text-emerald-600",
        allocated: "bg-blue-50 text-blue-600",
        return: "bg-teal-50 text-teal-600",
        outgoing: "bg-amber-50 text-amber-600",
        damage: "bg-red-50 text-red-600",
        transfer: "bg-purple-50 text-purple-600",
    };

    const defaultStats = () => ({
        total_movements: 0,
        total_in: 0,
        total_out: 0,
        total_transferred: 0,
    });

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken,
                "X-Requested-With": "XMLHttpRequest",
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(payload.message || "Something went wrong.");
            error.status = response.status;
            error.errors = payload.errors || {};
            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            return {
                movements: [],
                catalogs,
                branches,
                salesmen,
                movementTypes,
                stats: defaultStats(),
                loading: true,
                loadError: "",

                search: "",
                catalogFilter: 0,
                movementTypeFilter: "",
                branchFilter: null,
                salesmanFilter: null,
                dateFrom: "",
                dateTo: "",
                quantityMin: null,
                quantityMax: null,
                sortBy: "created_at",
                sortDir: "desc",
                showAdvancedFilters: false,
                searchDebounce: null,

                page: 1,
                perPage: 10,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchMovements();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.branchFilter) count += 1;
                if (this.salesmanFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                if (this.quantityMin !== null && this.quantityMin !== "") count += 1;
                if (this.quantityMax !== null && this.quantityMax !== "") count += 1;
                if (this.sortBy !== "created_at" || this.sortDir !== "desc") count += 1;
                return count;
            },
        },

        methods: {
            async fetchMovements() {
                this.loading = true;
                this.loadError = "";

                const params = new URLSearchParams({
                    search: this.search,
                    catalog_id: this.catalogFilter,
                    movement_type: this.movementTypeFilter,
                    sort_by: this.sortBy,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                if (this.branchFilter) params.set("branch_id", this.branchFilter);
                if (this.salesmanFilter) params.set("salesman_id", this.salesmanFilter);
                if (this.dateFrom) params.set("date_from", this.dateFrom);
                if (this.dateTo) params.set("date_to", this.dateTo);
                if (this.quantityMin !== null && this.quantityMin !== "") params.set("quantity_min", this.quantityMin);
                if (this.quantityMax !== null && this.quantityMax !== "") params.set("quantity_max", this.quantityMax);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.movements = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || "Unable to load stock movements.";
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchMovements();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchMovements();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.branchFilter = null;
                this.salesmanFilter = null;
                this.dateFrom = "";
                this.dateTo = "";
                this.quantityMin = null;
                this.quantityMax = null;
                this.sortBy = "created_at";
                this.sortDir = "desc";
                this.page = 1;
                this.fetchMovements();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchMovements();
            },

            catalogLabel(catalog) {
                return catalog.code ? `${catalog.name} (${catalog.code})` : catalog.name;
            },

            branchLabel(branch) {
                return branch.code ? `${branch.name} (${branch.code})` : branch.name;
            },

            salesmanLabel(salesman) {
                return salesman.employee_code
                    ? `${salesman.name} (${salesman.employee_code})`
                    : salesman.name;
            },

            typeLabel(type) {
                return movementTypes.find((t) => t.value === type)?.label || type;
            },

            typeBadgeClass(type) {
                return typeBadgeClasses[type] || "bg-zinc-100 text-zinc-600";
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
        },
    }).mount(mountEl);
}
