import { createApp } from "vue";

const mountEl = document.getElementById("catalog-stock-transfers-app");

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl || mountEl.dataset.receiveBaseUrl;
    const receiveBaseUrl = mountEl.dataset.receiveBaseUrl;
    const rejectBaseUrl = mountEl.dataset.rejectBaseUrl || mountEl.dataset.receiveBaseUrl;
    const availableUrl = mountEl.dataset.availableUrl;
    const showBaseUrl = mountEl.dataset.showBaseUrl;
    const catalogs = JSON.parse(mountEl.dataset.catalogs || "[]");
    const branches = JSON.parse(mountEl.dataset.branches || "[]");
    const allBranches = JSON.parse(mountEl.dataset.allBranches || mountEl.dataset.branches || "[]");

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const emptyItem = () => ({
        id: Date.now() + Math.random(),
        catalog_id: null,
        quantity: 1,
    });

    const defaultForm = () => ({
        from_branch_id: null,
        to_branch_id: null,
        transfer_date: new Date().toISOString().slice(0, 10),
        notes: "",
        items: [emptyItem()],
    });

    const defaultStats = () => ({
        total_transfers: 0,
        total_quantity: 0,
        catalogs_moved: 0,
        this_month: 0,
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
                transfers: [],
                catalogs,
                branches,
                allBranches,
                availableCatalogs: [],
                stats: defaultStats(),
                loading: true,
                loadError: "",
                loadingAvailable: false,

                search: "",
                catalogFilter: 0,
                fromBranchFilter: null,
                toBranchFilter: null,
                statusFilter: "",
                dateFrom: "",
                dateTo: "",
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

                showCreateModal: false,
                modalMode: "create",
                editingTransfer: null,
                deletingTransferId: null,
                showViewModal: false,
                form: defaultForm(),
                formErrors: {},
                saving: false,
                receivingTransferId: null,
                rejectingTransferId: null,
                viewTransfer: null,

                toast: { show: false, message: "", type: "success" },
                toastTimer: null,
                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchTransfers();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.fromBranchFilter) count += 1;
                if (this.toBranchFilter) count += 1;
                if (this.statusFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                return count;
            },

            destinationBranches() {
                const list = this.allBranches && this.allBranches.length > 0 ? this.allBranches : this.branches;
                return list.filter(
                    (branch) => Number(branch.id) !== Number(this.form.from_branch_id),
                );
            },

            formTotalQuantity() {
                return this.form.items.reduce(
                    (sum, row) => sum + (Number(row.quantity) || 0),
                    0,
                );
            },

            canSubmit() {
                if (!this.form.from_branch_id || !this.form.to_branch_id || !this.form.transfer_date) {
                    return false;
                }

                if (Number(this.form.from_branch_id) === Number(this.form.to_branch_id)) {
                    return false;
                }

                return this.form.items.every((row) => {
                    const remaining = this.remainingFor(row.catalog_id);
                    return row.catalog_id && Number(row.quantity) > 0 && Number(row.quantity) <= remaining;
                });
            },
        },

        methods: {
            async fetchTransfers() {
                this.loading = true;
                this.loadError = "";

                const params = new URLSearchParams({
                    search: this.search,
                    catalog_id: this.catalogFilter,
                    sort_by: this.sortBy,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                if (this.fromBranchFilter) params.set("from_branch_id", this.fromBranchFilter);
                if (this.toBranchFilter) params.set("to_branch_id", this.toBranchFilter);
                if (this.statusFilter) params.set("status", this.statusFilter);
                if (this.dateFrom) params.set("date_from", this.dateFrom);
                if (this.dateTo) params.set("date_to", this.dateTo);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.transfers = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || "Unable to load transfers.";
                } finally {
                    this.loading = false;
                }
            },

            async fetchAvailable() {
                if (!this.form.from_branch_id) {
                    this.availableCatalogs = [];
                    return;
                }

                this.loadingAvailable = true;

                try {
                    const payload = await request(
                        `${availableUrl}?from_branch_id=${this.form.from_branch_id}`,
                    );
                    this.availableCatalogs = payload.data || [];
                } catch (error) {
                    this.availableCatalogs = [];
                    this.showToast(error.message || "Unable to load remaining stock.", "error");
                } finally {
                    this.loadingAvailable = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchTransfers();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchTransfers();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.fromBranchFilter = null;
                this.toBranchFilter = null;
                this.statusFilter = "";
                this.dateFrom = "";
                this.dateTo = "";
                this.page = 1;
                this.fetchTransfers();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchTransfers();
            },

            catalogLabel(catalog) {
                return catalog.code ? `${catalog.name} (${catalog.code})` : catalog.name;
            },

            catalogNames(transfer) {
                const names = (transfer.items || [])
                    .map((item) => {
                        if (!item.catalog) {
                            return null;
                        }

                        return `${item.catalog} (${item.quantity})`;
                    })
                    .filter(Boolean);

                return names.length ? names.join(', ') : '—';
            },

            branchLabel(branch) {
                return branch.code ? `${branch.name} (${branch.code})` : branch.name;
            },

            remainingFor(catalogId) {
                const match = this.availableCatalogs.find(
                    (catalog) => Number(catalog.catalog_id) === Number(catalogId),
                );

                let available = match ? Number(match.remaining) : 0;

                // When editing an in-transit transfer, the items in this transfer were already deducted from source branch stock.
                // Credit back the original quantity of this transfer for this catalog so the user can keep or adjust it.
                if (this.modalMode === "edit" && this.editingTransfer && Array.isArray(this.editingTransfer.items)) {
                    const originalItem = this.editingTransfer.items.find(
                        (item) => Number(item.catalog_id) === Number(catalogId),
                    );
                    if (originalItem) {
                        available += Number(originalItem.quantity) || 0;
                    }
                }

                return available;
            },

            isCatalogSelectedElsewhere(catalogId, currentIndex) {
                return this.form.items.some(
                    (row, index) =>
                        index !== currentIndex &&
                        Number(row.catalog_id) === Number(catalogId),
                );
            },

            addItemRow() {
                this.form.items.push(emptyItem());
            },

            removeItemRow(index) {
                if (this.form.items.length <= 1) {
                    return;
                }

                this.form.items.splice(index, 1);
            },

            async onFromBranchChange() {
                if (Number(this.form.to_branch_id) === Number(this.form.from_branch_id)) {
                    this.form.to_branch_id = null;
                }

                this.form.items = [emptyItem()];
                await this.fetchAvailable();
            },

            openCreateModal() {
                this.modalMode = "create";
                this.editingTransfer = null;
                this.form = defaultForm();
                this.formErrors = {};
                this.availableCatalogs = [];
                this.showCreateModal = true;
            },

            async openEditModal(transfer) {
                if (!transfer?.can_edit) return;

                this.modalMode = "edit";
                this.editingTransfer = transfer;
                this.formErrors = {};

                // Map existing items
                const items = (transfer.items || []).map((item) => ({
                    id: Date.now() + Math.random(),
                    catalog_id: item.catalog_id,
                    quantity: item.quantity,
                }));

                this.form = {
                    from_branch_id: transfer.from_branch_id,
                    to_branch_id: transfer.to_branch_id,
                    transfer_date: transfer.transfer_date,
                    notes: transfer.notes || "",
                    items: items.length > 0 ? items : [emptyItem()],
                };

                this.showCreateModal = true;

                // Load available catalog stock for the source branch
                await this.fetchAvailable();

                // If any catalog from the transfer isn't currently in availableCatalogs (e.g. 0 remaining stock outside this transfer),
                // ensure it is present in availableCatalogs so the dropdown can display it.
                if (Array.isArray(transfer.items)) {
                    transfer.items.forEach((item) => {
                        const exists = this.availableCatalogs.some(
                            (c) => Number(c.catalog_id) === Number(item.catalog_id),
                        );
                        if (!exists && item.catalog_id) {
                            this.availableCatalogs.push({
                                catalog_id: item.catalog_id,
                                catalog: item.catalog,
                                catalog_code: item.catalog_code,
                                remaining: 0,
                            });
                        }
                    });
                }
            },

            closeCreateModal() {
                if (this.saving) return;
                this.showCreateModal = false;
                this.editingTransfer = null;
                this.modalMode = "create";
            },

            async submitTransferForm() {
                this.saving = true;
                this.formErrors = {};

                const isEdit = this.modalMode === "edit" && this.editingTransfer;
                const targetUrl = isEdit ? `${baseUrl}/${this.editingTransfer.id}` : storeUrl;
                const method = isEdit ? "PUT" : "POST";

                try {
                    const payload = await request(targetUrl, {
                        method,
                        body: JSON.stringify({
                            from_branch_id: this.form.from_branch_id,
                            to_branch_id: this.form.to_branch_id,
                            transfer_date: this.form.transfer_date,
                            notes: this.form.notes || null,
                            items: this.form.items.map((row) => ({
                                catalog_id: row.catalog_id,
                                quantity: row.quantity,
                            })),
                        }),
                    });

                    this.showToast(payload.message || (isEdit ? "Transfer updated successfully." : "Stock was transferred."));
                    this.showCreateModal = false;
                    this.editingTransfer = null;
                    this.modalMode = "create";
                    await this.fetchTransfers();
                } catch (error) {
                    if (error.status === 422) {
                        this.formErrors = error.errors;
                    } else {
                        this.showToast(error.message, "error");
                    }
                } finally {
                    this.saving = false;
                }
            },

            async deleteTransfer(transfer) {
                if (!transfer?.can_delete || this.deletingTransferId !== null) return;
                if (!window.confirm(`Are you sure you want to delete transfer ${transfer.transfer_number}? The stock will be restored to the source branch.`)) return;

                this.deletingTransferId = transfer.id;

                try {
                    const payload = await request(`${baseUrl}/${transfer.id}`, {
                        method: "DELETE",
                    });

                    if (this.viewTransfer && this.viewTransfer.id === transfer.id) {
                        this.closeViewModal();
                    }
                    await this.fetchTransfers();
                    this.showToast(payload.message || "Transfer deleted successfully.");
                } catch (error) {
                    this.showToast(error.message || "Unable to delete transfer.", "error");
                } finally {
                    this.deletingTransferId = null;
                }
            },

            statusLabel(status) {
                if (status === "received") return "Received";
                if (status === "rejected") return "Rejected";
                return "In Transit";
            },

            statusClass(status) {
                if (status === "received") return "text-emerald-700";
                if (status === "rejected") return "text-rose-700";
                return "text-amber-700";
            },

            async openViewModal(transfer) {
                this.viewTransfer = { ...transfer };
                this.showViewModal = true;

                try {
                    const payload = await request(`${showBaseUrl}/${transfer.id}`);
                    this.viewTransfer = { ...transfer, ...payload.data };
                } catch (error) {
                    this.showToast(error.message || "Unable to load transfer details.", "error");
                }
            },

            async receiveTransfer(transfer) {
                if (!transfer?.can_receive || this.receivingTransferId !== null || this.rejectingTransferId !== null) return;
                if (!window.confirm(`Confirm receipt of transfer ${transfer.transfer_number}?`)) return;

                this.receivingTransferId = transfer.id;

                try {
                    const payload = await request(
                        `${receiveBaseUrl}/${transfer.id}/receive`,
                        { method: "POST" },
                    );
                    if (this.viewTransfer && this.viewTransfer.id === transfer.id) {
                        this.closeViewModal();
                    }
                    await this.fetchTransfers();
                    this.showToast(payload.message || "Transfer receipt confirmed.");
                } catch (error) {
                    this.showToast(error.message || "Unable to confirm transfer receipt.", "error");
                } finally {
                    this.receivingTransferId = null;
                }
            },

            async rejectTransfer(transfer) {
                if (!transfer?.can_reject || this.rejectingTransferId !== null || this.receivingTransferId !== null) return;
                if (!window.confirm(`Are you sure you want to reject transfer ${transfer.transfer_number}? The stock will be restored to the source branch.`)) return;

                this.rejectingTransferId = transfer.id;

                try {
                    const payload = await request(
                        `${rejectBaseUrl}/${transfer.id}/reject`,
                        { method: "POST" },
                    );
                    if (this.viewTransfer && this.viewTransfer.id === transfer.id) {
                        this.closeViewModal();
                    }
                    await this.fetchTransfers();
                    this.showToast(payload.message || "Transfer was rejected.");
                } catch (error) {
                    this.showToast(error.message || "Unable to reject transfer.", "error");
                } finally {
                    this.rejectingTransferId = null;
                }
            },

            closeViewModal() {
                this.showViewModal = false;
                this.viewTransfer = null;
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
