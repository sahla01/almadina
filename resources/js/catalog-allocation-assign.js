import { createApp } from "vue";
import { confirmDelete } from "./confirm";

const mountEl = document.getElementById("catalog-allocation-assign-app");

if (mountEl) {
    const storeUrl = mountEl.dataset.storeUrl;
    const availableUrl = mountEl.dataset.availableUrl;
    const salesmanAllocationsBaseUrl = mountEl.dataset.salesmanAllocationsBaseUrl;
    const destroyBaseUrl = mountEl.dataset.destroyBaseUrl;
    const salesmen = JSON.parse(mountEl.dataset.salesmen || "[]");
    const preselectedSalesmanId = Number(mountEl.dataset.preselectedSalesmanId || 0) || null;

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    let rowUidCounter = 0;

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
                salesmen,
                salesmanId: null,
                salesmanSearch: "",
                catalogSearch: "",

                availableBatches: [],
                loadingBatches: false,

                rows: [],
                errors: {},
                saving: false,

                allocations: [],
                loadingAllocations: false,

                toast: { show: false, message: "", type: "success" },
                toastTimer: null,
            };
        },

        mounted() {
            if (preselectedSalesmanId) {
                const salesman = this.salesmen.find((item) => item.id === preselectedSalesmanId);
                if (salesman) {
                    this.selectSalesman(salesman);
                }
            }
        },

        computed: {
            selectedSalesman() {
                return this.salesmen.find((salesman) => salesman.id === this.salesmanId) || null;
            },

            filteredSalesmen() {
                const term = this.salesmanSearch.trim().toLowerCase();
                if (!term) {
                    return this.salesmen;
                }

                return this.salesmen.filter((salesman) => {
                    return [salesman.name, salesman.employee_code, salesman.branch]
                        .filter(Boolean)
                        .some((value) => String(value).toLowerCase().includes(term));
                });
            },

            selectedBatchIds() {
                return this.rows.map((row) => row.catalog_batch_id);
            },

            filteredBatches() {
                const term = this.catalogSearch.trim().toLowerCase();

                return this.availableBatches.filter((batch) => {
                    if (this.selectedBatchIds.includes(batch.id)) {
                        return false;
                    }

                    if (!term) {
                        return true;
                    }

                    return [batch.catalog, batch.catalog_code, batch.batch_number]
                        .filter(Boolean)
                        .some((value) => String(value).toLowerCase().includes(term));
                });
            },

            totalQty() {
                return this.rows.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0);
            },

            currentHoldings() {
                return this.allocations.reduce((sum, allocation) => {
                    return sum + Math.max(0, (allocation.quantity || 0) - (allocation.consumed_quantity || 0) - (allocation.returned_quantity || 0));
                }, 0);
            },

            hasInvalidQty() {
                return this.rows.some((row) => {
                    const quantity = Number(row.quantity) || 0;
                    return quantity < 1 || quantity > row.remaining_stock;
                });
            },
        },

        methods: {
            initialsFor(name) {
                const trimmed = (name || "").trim();
                if (!trimmed) return "?";
                return trimmed
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((word) => word[0].toUpperCase())
                    .join("");
            },

            rowError(index, field) {
                const key = `allocations.${index}.${field}`;
                return this.errors[key] ? this.errors[key][0] : "";
            },

            async selectSalesman(salesman) {
                if (this.salesmanId === salesman.id) {
                    return;
                }

                this.salesmanId = salesman.id;
                this.rows = [];
                this.errors = {};
                this.catalogSearch = "";
                await Promise.all([this.loadAvailableBatches(), this.loadAllocations()]);
            },

            addBatch(batch) {
                if (this.selectedBatchIds.includes(batch.id)) {
                    return;
                }

                this.rows.push({
                    uid: ++rowUidCounter,
                    catalog_batch_id: batch.id,
                    catalog: batch.catalog,
                    catalog_code: batch.catalog_code,
                    batch_number: batch.batch_number,
                    remaining_stock: batch.remaining_stock,
                    quantity: 1,
                    notes: "",
                });
            },

            removeRow(index) {
                this.rows.splice(index, 1);
            },

            stepQuantity(row, delta) {
                const next = (Number(row.quantity) || 0) + delta;
                row.quantity = next <= 0 ? 1 : Math.min(next, row.remaining_stock);
            },

            async submit() {
                this.saving = true;
                this.errors = {};

                const body = JSON.stringify({
                    salesman_id: this.salesmanId,
                    allocations: this.rows.map((row) => ({
                        catalog_batch_id: row.catalog_batch_id,
                        quantity: row.quantity,
                        notes: row.notes || null,
                    })),
                });

                try {
                    const payload = await request(storeUrl, { method: "POST", body });
                    this.showToast(payload.message);
                    this.rows = [];
                    await Promise.all([this.loadAvailableBatches(), this.loadAllocations()]);
                } catch (error) {
                    if (error.status === 422) {
                        this.errors = error.errors;
                    } else {
                        this.showToast(error.message, "error");
                    }
                } finally {
                    this.saving = false;
                }
            },

            async loadAvailableBatches() {
                if (!this.salesmanId) {
                    this.availableBatches = [];
                    return;
                }

                this.loadingBatches = true;

                try {
                    const payload = await request(`${availableUrl}?salesman_id=${this.salesmanId}`);
                    this.availableBatches = payload.data;
                } catch (error) {
                    this.showToast(error.message || "Unable to load catalogs.", "error");
                } finally {
                    this.loadingBatches = false;
                }
            },

            async loadAllocations() {
                if (!this.salesmanId) {
                    this.allocations = [];
                    return;
                }

                this.loadingAllocations = true;

                try {
                    const payload = await request(`${salesmanAllocationsBaseUrl}/${this.salesmanId}/allocations`);
                    this.allocations = payload.data;
                } catch (error) {
                    this.showToast(error.message || "Unable to load allocations.", "error");
                } finally {
                    this.loadingAllocations = false;
                }
            },

            async confirmCancelAllocation(allocation) {
                const confirmed = await confirmDelete({
                    title: "Cancel allocation?",
                    text: `This will return <strong>${allocation.quantity}</strong> unit(s) of <strong>${allocation.catalog}</strong> to available stock for allocation <strong>${allocation.code}</strong>.`,
                    confirmText: "Cancel allocation",
                });

                if (!confirmed) return;

                try {
                    await request(`${destroyBaseUrl}/${allocation.id}`, { method: "DELETE" });
                    this.showToast(`Allocation ${allocation.code} was cancelled.`);
                    await Promise.all([this.loadAvailableBatches(), this.loadAllocations()]);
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
