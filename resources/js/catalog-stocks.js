import { createApp } from "vue";
import { confirmDelete } from "./confirm";

const mountEl = document.getElementById("catalog-stocks-app");

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const catalogs = JSON.parse(mountEl.dataset.catalogs || "[]");
    const branches = JSON.parse(mountEl.dataset.branches || "[]");

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const emptyItem = () => ({
        uid: Date.now() + Math.random(),
        id: null,
        catalog_id: null,
        quantity: 1,
        allocated_stock: 0,
    });

    const defaultForm = () => ({
        id: null,
        stock_number: "",
        branch_id: null,
        distribution_date: new Date().toISOString().slice(0, 10),
        notes: "",
        items: [emptyItem()],
    });

    const defaultStats = () => ({
        total_stocks: 0,
        total_available: 0,
        catalogs_tracked: 0,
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
                stocks: [],
                catalogs,
                branches,
                today: new Date().toISOString().slice(0, 10),
                stats: defaultStats(),
                loading: true,
                loadError: "",

                search: "",
                catalogFilter: 0,
                branchFilter: null,
                dateFrom: "",
                dateTo: "",
                stockMin: null,
                stockMax: null,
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

                showModal: false,
                modalMode: "create",
                form: defaultForm(),
                formErrors: {},
                saving: false,
                editLocked: false,

                toast: { show: false, message: "", type: "success" },
                toastTimer: null,
                expandedRows: new Set(),
                activeCatalogDropdown: null,
                catalogSearches: {},
            };
        },

        mounted() {
            this.fetchStocks();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.branchFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                if (this.stockMin !== null && this.stockMin !== "") count += 1;
                if (this.stockMax !== null && this.stockMax !== "") count += 1;
                if (this.sortBy !== "created_at" || this.sortDir !== "desc")
                    count += 1;
                return count;
            },

            formTotalQuantity() {
                return this.form.items.reduce(
                    (sum, row) => sum + (Number(row.quantity) || 0),
                    0,
                );
            },
        },

        methods: {
            async fetchStocks() {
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

                if (this.branchFilter) params.set("branch_id", this.branchFilter);
                if (this.dateFrom) params.set("date_from", this.dateFrom);
                if (this.dateTo) params.set("date_to", this.dateTo);
                if (this.stockMin !== null && this.stockMin !== "")
                    params.set("stock_min", this.stockMin);
                if (this.stockMax !== null && this.stockMax !== "")
                    params.set("stock_max", this.stockMax);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.stocks = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || "Unable to load stocks.";
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchStocks();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchStocks();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.branchFilter = null;
                this.dateFrom = "";
                this.dateTo = "";
                this.stockMin = null;
                this.stockMax = null;
                this.sortBy = "created_at";
                this.sortDir = "desc";
                this.page = 1;
                this.fetchStocks();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchStocks();
            },

            catalogLabel(catalog) {
                return catalog.code
                    ? `${catalog.name} (${catalog.code})`
                    : catalog.name;
            },

            branchLabel(branch) {
                return branch.code
                    ? `${branch.name} (${branch.code})`
                    : branch.name;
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

            addItemRow() {
                this.form.items.push(emptyItem());
            },

            removeItemRow(index) {
                if (this.form.items.length <= 1) {
                    return;
                }

                this.form.items.splice(index, 1);
            },

            isCatalogSelectedElsewhere(catalogId, currentIndex) {
                return this.form.items.some(
                    (row, index) =>
                        index !== currentIndex &&
                        Number(row.catalog_id) === Number(catalogId),
                );
            },

            openCreateModal() {
                this.modalMode = "create";
                this.form = defaultForm();
                this.formErrors = {};
                this.showModal = true;
                this.editLocked = false;
            },

            openEditModal(stock) {
                this.modalMode = "edit";

                this.form = {
                    id: stock.id,
                    stock_number: stock.stock_number,
                    branch_id: Number(stock.branch_id),
                    distribution_date: stock.distribution_date || "",
                    notes: stock.notes || "",
                    items: (stock.items || []).map((item) => ({
                        uid: item.id,
                        id: item.id,
                        catalog_id: Number(item.catalog_id),
                        quantity: Number(item.quantity),
                        allocated_stock: Number(item.allocated_stock || 0),
                    })),
                };

                this.editLocked = this.form.items.some(
                    (item) => Number(item.allocated_stock || 0) > 0
                );
                // this.editLocked = Boolean(stock.edit_locked);

                if (this.form.items.length === 0) {
                    this.form.items = [emptyItem()];
                }

                this.formErrors = {};
                this.showModal = true;
            },

            closeModal() {
                if (this.saving) return;
                this.showModal = false;
            },

            async submitForm() {
                if (this.modalMode === "edit" && this.editLocked) {
                   return;
               }
                this.saving = true;
                this.formErrors = {};

                const payloadBody = {
                    branch_id: this.form.branch_id,
                    distribution_date: this.form.distribution_date || null,
                    notes: this.form.notes || null,
                    items: this.form.items.map((row) => ({
                        id: row.id || null,
                        catalog_id: row.catalog_id,
                        quantity: row.quantity,
                    })),
                };
                payloadBody.branch_id = this.form.branch_id;

                // if (this.modalMode === "create") {
                //     payloadBody.branch_id = this.form.branch_id;
                // }

                try {
                    let payload;

                    if (this.modalMode === "create") {
                        payload = await request(storeUrl, {
                            method: "POST",
                            body: JSON.stringify(payloadBody),
                        });
                        this.showToast(
                            `Stock ${payload.data.stock_number} was created.`,
                        );
                        this.page = 1;
                    } else {
                        payload = await request(`${baseUrl}/${this.form.id}`, {
                            method: "PUT",
                            body: JSON.stringify(payloadBody),
                        });
                        this.showToast(
                            `Stock ${payload.data.stock_number} was updated.`,
                        );
                    }

                    this.showModal = false;
                    await this.fetchStocks();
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

            async confirmDeleteStock(stock) {
                if (this.hasAllocatedStock(stock)) {
        this.showToast(
            `Stock ${stock.stock_number} cannot be deleted because some catalog stock has already been allocated.`,
            "error"
        );

        return;
    }
                const confirmed = await confirmDelete({
                    title: "Delete stock receipt?",
                    text: `This will permanently remove stock <strong>${stock.stock_number}</strong> and its catalog lines. This cannot be undone.`,
                });

                if (!confirmed) return;

                try {
                    await request(`${baseUrl}/${stock.id}`, {
                        method: "DELETE",
                    });
                    this.showToast(`Stock ${stock.stock_number} was deleted.`);

                    if (this.stocks.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchStocks();
                } catch (error) {
                    this.showToast(
                        error.message || "Unable to delete stock.",
                        "error",
                    );
                }
            },

            showToast(message, type = "success") {
                clearTimeout(this.toastTimer);
                this.toast = { show: true, message, type };
                this.toastTimer = setTimeout(() => {
                    this.toast.show = false;
                }, 3200);
            },

            hasAllocatedStock(stock) {
                return (stock.items || []).some(
                    (item) => Number(item.allocated_stock || 0) > 0
                );
            },

            catalogSearchText(row) {
                 if (this.activeCatalogDropdown === row.uid) {
                     return this.catalogSearches[row.uid] ?? "";
                 }
             
                 const selected = this.catalogs.find(
                     catalog => Number(catalog.id) === Number(row.catalog_id)
                 );
             
                 return selected ? this.catalogLabel(selected) : "";
            },
             
             openCatalogDropdown(uid) {
                 this.activeCatalogDropdown = uid;
             
                 const row = this.form.items.find(item => item.uid === uid);
             
                 if (row) {
                     const selected = this.catalogs.find(
                         catalog => Number(catalog.id) === Number(row.catalog_id)
                     );
             
                     this.catalogSearches[uid] = selected
                         ? this.catalogLabel(selected)
                         : "";
                 }
            },
             
             onCatalogSearch(uid, value) {
                 this.activeCatalogDropdown = uid;
                 this.catalogSearches[uid] = value;
            },
             
             filteredCatalogOptions(row, rowIndex) {
                 const search = (this.catalogSearches[row.uid] || "")
                     .trim()
                     .toLowerCase();
             
                 return this.catalogs.filter(catalog => {
                     const matchesSearch =
                         !search ||
                         (catalog.name || "").toLowerCase().includes(search) ||
                         (catalog.code || "").toLowerCase().includes(search);
             
                     return matchesSearch &&
                         !this.isCatalogSelectedElsewhere(catalog.id, rowIndex);
                 });
            },
             
             selectCatalog(row, catalog) {
                 row.catalog_id = catalog.id;
                 this.catalogSearches[row.uid] = this.catalogLabel(catalog);
                 this.activeCatalogDropdown = null;
            },
             
             clearCatalogSelection(row) {
                if (Number(row.allocated_stock) > 0) return;

                row.catalog_id = null;
                this.catalogSearches[row.uid] = "";
                this.activeCatalogDropdown = row.uid;
            },
        },
    }).mount(mountEl);
}