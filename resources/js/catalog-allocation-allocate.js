import { createApp } from "vue";
import { confirmDelete } from "./confirm";

const mountEl = document.getElementById("catalog-allocation-allocate-app");

if (mountEl) {
    const storeUrl = mountEl.dataset.storeUrl;
    const showUrlBase = mountEl.dataset.showUrlBase;
    const allocationsUrl = mountEl.dataset.allocationsUrl;
    const destroyBaseUrl = mountEl.dataset.destroyBaseUrl;
    const initialBatch = JSON.parse(mountEl.dataset.batch);
    const salesmen = JSON.parse(mountEl.dataset.salesmen || "[]");

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    let rowUidCounter = 0;
    const emptyRow = () => ({
        uid: ++rowUidCounter,
        salesman_id: null,
        quantity: null,
        notes: "",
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
                batch: initialBatch,
                salesmen,

                mode: "individual",
                rows: [emptyRow()],
                errors: {},
                saving: false,

                allocations: [],
                loadingAllocations: true,

                toast: { show: false, message: "", type: "success" },
                toastTimer: null,
            };
        },

        mounted() {
            this.loadAllocations();
        },

        computed: {
            totalQty() {
                return this.rows.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0);
            },

            remainingAfter() {
                return this.batch.remaining_stock - this.totalQty;
            },

            usagePercent() {
                if (!this.batch.remaining_stock) return 0;
                return (this.totalQty / this.batch.remaining_stock) * 100;
            },
        },

        methods: {
            salesmanLabel(salesman) {
                return salesman.employee_code ? `${salesman.name} (${salesman.employee_code})` : salesman.name;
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

            salesmanNameById(id) {
                const salesman = this.salesmen.find((s) => s.id === id);
                return salesman ? salesman.name : "";
            },

            stepQuantity(row, delta) {
                const next = (Number(row.quantity) || 0) + delta;
                row.quantity = next <= 0 ? null : next;
            },

            availableSalesmenFor(row) {
                const chosen = this.rows.filter((r) => r.uid !== row.uid).map((r) => r.salesman_id);
                return this.salesmen.filter((s) => !chosen.includes(s.id));
            },

            rowError(index, field) {
                const key = `allocations.${index}.${field}`;
                return this.errors[key] ? this.errors[key][0] : "";
            },

            setMode(mode) {
                this.mode = mode;
                if (mode === "individual" && this.rows.length > 1) {
                    this.rows = [this.rows[0]];
                }
            },

            addRow() {
                this.rows.push(emptyRow());
            },

            removeRow(index) {
                this.rows.splice(index, 1);
            },

            async submit() {
                this.saving = true;
                this.errors = {};

                const body = JSON.stringify({
                    catalog_batch_id: this.batch.id,
                    allocations: this.rows.map((row) => ({
                        salesman_id: row.salesman_id,
                        quantity: row.quantity,
                        notes: row.notes || null,
                    })),
                });

                try {
                    const payload = await request(storeUrl, { method: "POST", body });
                    this.showToast(payload.message);
                    this.mode = "individual";
                    this.rows = [emptyRow()];
                    await Promise.all([this.refreshBatch(), this.loadAllocations()]);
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

            async refreshBatch() {
                try {
                    const payload = await request(`${showUrlBase}/${this.batch.id}`);
                    this.batch = payload.data;
                } catch (error) {
                    this.showToast(error.message || "Unable to refresh batch.", "error");
                }
            },

            async loadAllocations() {
                this.loadingAllocations = true;

                try {
                    const payload = await request(allocationsUrl);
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
                    text: `This will return <strong>${allocation.quantity}</strong> unit(s) to the batch's available stock for allocation <strong>${allocation.code}</strong>.`,
                    confirmText: "Cancel allocation",
                });

                if (!confirmed) return;

                try {
                    await request(`${destroyBaseUrl}/${allocation.id}`, { method: "DELETE" });
                    this.showToast(`Allocation ${allocation.code} was cancelled.`);
                    await Promise.all([this.refreshBatch(), this.loadAllocations()]);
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
