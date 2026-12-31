import { createApp } from "vue";
import { confirmDelete } from "./confirm";

const mountEl = document.getElementById("catalog-allocations-app");

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const destroyBaseUrl = mountEl.dataset.destroyBaseUrl;
    const batchAllocationsBaseUrl = mountEl.dataset.batchAllocationsBaseUrl;
    const catalogs = JSON.parse(mountEl.dataset.catalogs || "[]");
    const branches = JSON.parse(mountEl.dataset.branches || "[]");

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultStats = () => ({
        total_batches: 0,
        total_available: 0,
        total_allocated: 0,
        total_remaining: 0,
    });

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken,
                "X-Requested-With": "XMLHttpRequest",
                ...(options.body ? { "Content-Type": "application/json" } : {}),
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
                batches: [],
                catalogs,
                branches,
                stats: defaultStats(),
                loading: true,
                loadError: "",

                search: "",
                catalogFilter: 0,
                branchFilter: null,
                dateFrom: "",
                dateTo: "",
                availableMin: null,
                availableMax: null,
                allocatedMin: null,
                allocatedMax: null,
                availability: "all",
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

                showAllocationsModal: false,
                viewBatch: null,
                batchAllocations: [],
                loadingAllocations: false,

                toast: { show: false, message: "", type: "success" },
                toastTimer: null,

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchBatches();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.branchFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                if (this.availableMin !== null && this.availableMin !== "") count += 1;
                if (this.availableMax !== null && this.availableMax !== "") count += 1;
                if (this.allocatedMin !== null && this.allocatedMin !== "") count += 1;
                if (this.allocatedMax !== null && this.allocatedMax !== "") count += 1;
                if (this.availability !== "all") count += 1;
                if (this.sortBy !== "created_at" || this.sortDir !== "desc") count += 1;
                return count;
            },
        },

        methods: {
            async fetchBatches() {
                this.loading = true;
                this.loadError = "";

                const params = new URLSearchParams({
                    search: this.search,
                    catalog_id: this.catalogFilter,
                    availability: this.availability,
                    sort_by: this.sortBy,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                if (this.branchFilter) params.set("branch_id", this.branchFilter);
                if (this.dateFrom) params.set("date_from", this.dateFrom);
                if (this.dateTo) params.set("date_to", this.dateTo);
                if (this.availableMin !== null && this.availableMin !== "") params.set("available_min", this.availableMin);
                if (this.availableMax !== null && this.availableMax !== "") params.set("available_max", this.availableMax);
                if (this.allocatedMin !== null && this.allocatedMin !== "") params.set("allocated_min", this.allocatedMin);
                if (this.allocatedMax !== null && this.allocatedMax !== "") params.set("allocated_max", this.allocatedMax);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.batches = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || "Unable to load batches.";
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchBatches();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchBatches();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.branchFilter = null;
                this.dateFrom = "";
                this.dateTo = "";
                this.availableMin = null;
                this.availableMax = null;
                this.allocatedMin = null;
                this.allocatedMax = null;
                this.availability = "all";
                this.sortBy = "created_at";
                this.sortDir = "desc";
                this.page = 1;
                this.fetchBatches();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchBatches();
            },

            catalogLabel(catalog) {
                return catalog.code ? `${catalog.name} (${catalog.code})` : catalog.name;
            },

            branchLabel(branch) {
                return branch.code ? `${branch.name} (${branch.code})` : branch.name;
            },

            initialsFor(name) {
                const trimmed = (name || "").trim();
                if (!trimmed) return "?";
                return trimmed
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((word) => word[0].toUpperCase())
                    .join("");
            },

            allocationPercent(batch) {
                if (!batch.available_stock) return 0;
                return Math.round((batch.allocated_stock / batch.available_stock) * 100);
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

            allocateUrl(batch) {
                return `${batchAllocationsBaseUrl}/${batch.id}/allocate`;
            },

            async openAllocationsModal(batch) {
                this.viewBatch = batch;
                this.showAllocationsModal = true;
                await this.loadBatchAllocations(batch);
            },

            async loadBatchAllocations(batch) {
                this.loadingAllocations = true;
                this.batchAllocations = [];

                try {
                    const payload = await request(`${batchAllocationsBaseUrl}/${batch.id}/allocations`);
                    this.batchAllocations = payload.data;
                } catch (error) {
                    this.showToast(error.message || "Unable to load allocations.", "error");
                } finally {
                    this.loadingAllocations = false;
                }
            },

            closeAllocationsModal() {
                this.showAllocationsModal = false;
                this.viewBatch = null;
                this.batchAllocations = [];
            },

            async confirmCancelAllocation(allocation) {
                const confirmed = await confirmDelete({
                    title: "Cancel allocation?",
                    text: `This will return <strong>${allocation.quantity}</strong> unit(s) to the batch's available stock for allocation <strong>${allocation.code}</strong>.`,
                    confirmText: "Cancel allocation",
                });

                if (!confirmed) return;

                try {
                    await request(`${destroyBaseUrl}/${allocation.id}`, { method: "DELETE" });
                    this.showToast(`Allocation ${allocation.code} was cancelled.`);

                    if (this.viewBatch) {
                        await this.loadBatchAllocations(this.viewBatch);
                    }
                    await this.fetchBatches();
                } catch (error) {
                    this.showToast(error.message || "Unable to cancel allocation.", "error");
                }
            },

            showToast(message, type = "success") {
                clearTimeout(this.toastTimer);
                this.toast = { show: true, message, type };
                this.toastTimer = setTimeout(() => {
                    this.toast.show = false;
                }, 3200);
            },
        },
    }).mount(mountEl);
}
