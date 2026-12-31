import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('customers-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const countries = JSON.parse(mountEl.dataset.countries || '[]');
    const branches = JSON.parse(mountEl.dataset.branches || '[]');
    const areas = JSON.parse(mountEl.dataset.areas || '[]');
    const salesmen = JSON.parse(mountEl.dataset.salesmen || '[]');
    const customerGroups = JSON.parse(mountEl.dataset.customerGroups || '[]');
    const routes = JSON.parse(mountEl.dataset.routes || '[]');

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultForm = () => ({
        id: null,
        code: '',
        customer_type: 'shop',
        name: '',
        shop_name: '',
        contact_person: '',
        email: '',
        phone: '',
        address: '',
        vat_number: '',
        city: '',
        state: '',
        latitude: '',
        longitude: '',
        postal_code: '',
        country_id: null,
        branch_id: null,
        area_id: null,
        salesman_id: null,
        customer_group_id: null,
        route_id: null,
        status: 'active',
        notes: '',
    });

    const defaultStats = () => ({
        total: 0,
        active: 0,
        inactive: 0,
    });

    async function request(url, options = {}) {
        const isFormData = options.body instanceof FormData;

        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body && !isFormData ? { 'Content-Type': 'application/json' } : {}),
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(payload.message || 'Something went wrong.');
            error.status = response.status;
            error.errors = payload.errors || {};
            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            return {
                customers: [],
                stats: defaultStats(),
                loading: true,
                loadError: '',

                search: '',
                statusFilter: 'all',
                customerTypeFilter: 'all',
                countryFilter: null,
                branchFilter: null,
                salesmanFilter: null,
                groupFilter: null,
                routeFilter: null,
                areaFilter: null,
                cityFilter: '',
                sortKey: 'id',
                sortDir: 'desc',
                showAdvancedFilters: false,
                image_url: null,

                page: 1,
                perPage: 15,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                searchDebounce: null,
                selectedImage: null,
                imagePreviewUrl: null,

                showModal: false,
                modalMode: 'create',
                form: defaultForm(),
                formErrors: {},
                saving: false,
                // selectedImage: null,

                deleting: false,

                toast: {
                    show: false,
                    message: '',
                    type: 'success',
                },
                toastTimer: null,

                countries,
                branches,
                areas,
                salesmen,
                customerGroups,
                routes,

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchCustomers();
        },

        computed: {
             filteredSalesmen() {
        if (!this.form.branch_id) {
            return [];
        }

        return this.salesmen.filter(
            salesman => Number(salesman.branch_id) === Number(this.form.branch_id)
        );
    },
            activePercent() {
                if (!this.stats.total) return 0;
                return Math.round((this.stats.active / this.stats.total) * 100);
            },
            inactivePercent() {
                if (!this.stats.total) return 0;
                return Math.round((this.stats.inactive / this.stats.total) * 100);
            },
            activeFilterCount() {
                let count = 0;
                if (this.customerTypeFilter !== 'all') count += 1;
                if (this.countryFilter) count += 1;
                if (this.branchFilter) count += 1;
                if (this.areaFilter) count +=1;
                if (this.salesmanFilter) count += 1;
                if (this.groupFilter) count += 1;
                if (this.routeFilter) count += 1;
                if (this.cityFilter) count += 1;
                if (this.sortKey !== 'id' || this.sortDir !== 'desc') count += 1;
                return count;
            },
            filterBranches() {
                if (!this.countryFilter) return this.branches;
                return this.branches.filter((b) => b.country_id === this.countryFilter);
            },
            formBranches() {
                if (!this.form.country_id) return this.branches;
                return this.branches.filter((b) => b.country_id === this.form.country_id);
            },
            formAreas() {
                if (!this.form.branch_id) return [];
                let areas = this.areas.filter((area) => Number(area.branch_id) === Number(this.form.branch_id));

                if (this.form.salesman_id) {
                    const selectedSalesman = this.salesmen.find((s) => Number(s.id) === Number(this.form.salesman_id));
                    if (selectedSalesman && Array.isArray(selectedSalesman.area_ids) && selectedSalesman.area_ids.length > 0) {
                        const allowedAreaIds = new Set(selectedSalesman.area_ids.map(Number));
                        areas = areas.filter((area) => allowedAreaIds.has(Number(area.id)));
                    }
                }

                return areas;
            },
            filteredSalesmen() {
                if (!this.form.branch_id) {
                    return [];
                }

                return this.salesmen.filter(
                    salesman => Number(salesman.branch_id) === Number(this.form.branch_id)
                );
            },
            filterRoutes() {
                if (!this.branchFilter) return this.routes;
                return this.routes.filter((r) => r.branch_id === this.branchFilter && (r.is_active === undefined || r.is_active));
            },
          formRoutes() {
    const countryId = this.form.country_id
        ? Number(this.form.country_id)
        : null;

    const branchId = this.form.branch_id
        ? Number(this.form.branch_id)
        : null;

    return this.routes.filter((route) => {
        // Only active routes
        if (route.is_active !== undefined && !route.is_active) {
            return false;
        }

        // Branch selected → filter by branch
        if (branchId) {
            return Number(route.branch_id) === branchId;
        }

        // Branch not selected → filter by country
        if (countryId) {
            return Number(route.country_id) === countryId;
        }

        // No country and no branch selected
        return false;
    });
},
        },

        methods: {
            onBranchChange() {
    this.form.salesman_id = '';
},
            initialsFor(name) {
                const trimmed = (name || '').trim();
                if (!trimmed) return '?';
                return trimmed
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((word) => word[0].toUpperCase())
                    .join('');
            },

           async fetchCustomers() {
    this.loading = true;
    this.loadError = '';

    const search = (this.search || '').trim();

    const params = new URLSearchParams({
        search,
        status: this.statusFilter,
        customer_type: this.customerTypeFilter,
        sort_by: this.sortKey,
        sort_dir: this.sortDir,
        per_page: this.perPage,
        page: this.page,
    });

    if (this.countryFilter) params.set('country_id', this.countryFilter);
    if (this.branchFilter) params.set('branch_id', this.branchFilter);
    if (this.areaFilter) params.set('area_id', this.areaFilter);
    if (this.salesmanFilter) params.set('salesman_id', this.salesmanFilter);
    if (this.groupFilter) params.set('customer_group_id', this.groupFilter);
    if (this.routeFilter) params.set('route_id', this.routeFilter);
    if (this.cityFilter) params.set('city', this.cityFilter);

    try {
        const payload = await request(`${dataUrl}?${params.toString()}`);

        // Important:
        // Ignore response if it is not for the current search text.
        if (search !== this.search.trim()) {
            return;
        }

        this.customers = payload.data;
        this.stats = payload.stats;
        this.page = payload.current_page;
        this.lastPage = payload.last_page;
        this.total = payload.total;
        this.from = payload.from ?? 0;
        this.to = payload.to ?? 0;

    } catch (error) {
        this.loadError = error.message || 'Unable to load customers.';
    } finally {
        this.loading = false;
    }
},
            onSearchInput() {
                clearTimeout(this.searchDebounce);

                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchCustomers();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchCustomers();
            },

            onCountryFilterChange() {
                if (this.branchFilter && !this.filterBranches.some((b) => b.id === this.branchFilter)) {
                    this.branchFilter = null;
                }

                this.onBranchFilterChange();
            },

            onBranchFilterChange() {
                if (this.routeFilter && !this.filterRoutes.some((r) => r.id === this.routeFilter)) {
                    this.routeFilter = null;
                }

                this.onFilterChange();
            },

            onFormCountryChange() {
                if (this.form.branch_id && !this.formBranches.some((b) => b.id === this.form.branch_id)) {
                    this.form.branch_id = null;
                }

                this.onFormBranchChange();
            },

            onFormBranchChange() {
                if (this.form.salesman_id && !this.filteredSalesmen.some((s) => Number(s.id) === Number(this.form.salesman_id))) {
                    this.form.salesman_id = null;
                }
                if (this.form.area_id && !this.formAreas.some((area) => Number(area.id) === Number(this.form.area_id))) {
                    this.form.area_id = null;
                }
                if (this.form.route_id && !this.formRoutes.some((r) => Number(r.id) === Number(this.form.route_id))) {
                    this.form.route_id = null;
                }
            },

            onFormSalesmanChange() {
                if (this.form.area_id && !this.formAreas.some((area) => Number(area.id) === Number(this.form.area_id))) {
                    this.form.area_id = null;
                }
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.countryFilter = null;
                this.customerTypeFilter = 'all';
                this.branchFilter = null;
                this.areaFilter = null;
                this.salesmanFilter = null;
                this.groupFilter = null;
                this.routeFilter = null;
                this.cityFilter = '';
                this.sortKey = 'id';
                this.sortDir = 'desc';
                this.page = 1;
                this.fetchCustomers();
            },

            clearAllFilters() {
                this.search = '';
                this.statusFilter = 'all';
                this.clearAdvancedFilters();
            },

            sortBy(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortKey = key;
                    this.sortDir = 'asc';
                }

                this.page = 1;
                this.fetchCustomers();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) {
                    return;
                }

                this.page = page;
                this.fetchCustomers();
            },

            openCreateModal() {
                this.modalMode = 'create';
                this.form = defaultForm();
                this.formErrors = {};
                this.clearImagePreview();
                this.selectedImage = null;
                this.showModal = true;
            },

           openEditModal(customer) {
            this.modalMode = 'edit';
            this.formErrors = {};

            this.clearImagePreview();

            this.form = {
                id: customer.id,
                code: customer.code,
                customer_type: customer.customer_type || 'shop',
                name: customer.name,
                shop_name: customer.shop_name || '',
                contact_person: customer.contact_person || '',
                email: customer.email || '',
                phone: customer.phone || '',
                address: customer.address || '',
                vat_number: customer.vat_number || '',
                city: customer.city || '',
                state: customer.state || '',
                postal_code: customer.postal_code || '',
                latitude: customer.latitude ?? '',
                longitude: customer.longitude ?? '',
                country_id: customer.country_id || null,
                branch_id: customer.branch_id || null,
                area_id: customer.area_id || null,
                salesman_id: customer.salesman_id || null,
                customer_group_id: customer.customer_group_id || null,
                route_id: customer.route_id || null,
                status: customer.status || 'active',
                notes: customer.notes || '',
                image_url: customer.image_url || null,
            };

            this.selectedImage = null;
            this.showModal = true;
        },

         removeCustomerImage() {
             this.clearImagePreview();
             this.selectedImage = null;

             if (this.$refs.customerImageInput) {
                 this.$refs.customerImageInput.value = '';
             }
         },
         clearImagePreview() {
             if (this.imagePreviewUrl) {
                 URL.revokeObjectURL(this.imagePreviewUrl);
                 this.imagePreviewUrl = null;
             }
         },
            closeModal() {
                if (this.saving) {
                    return;
                }

                this.showModal = false;
            },

           handleImageChange(event) {
                const file = event.target.files?.[0] || null;

                this.clearImagePreview();

                this.selectedImage = file;

                if (file) {
                    this.imagePreviewUrl = URL.createObjectURL(file);
                }
            },

            async submitForm() {
                this.saving = true;
                this.formErrors = {};

                const body = new FormData();
                const fields = {
                    customer_type: this.form.customer_type,
                    name: this.form.name,
                    shop_name: this.form.shop_name || null,
                    contact_person: this.form.contact_person || null,
                    email: this.form.email || null,
                    phone: this.form.phone || null,
                    vat_number: this.form.vat_number ? this.form.vat_number.trim() : '',
                    address: this.form.address || null,
                    city: this.form.city || null,
                    state: this.form.state || null,
                    postal_code: this.form.postal_code || null,
                    latitude: this.form.customer_type === 'individual' ? null : this.form.latitude,
                    longitude: this.form.customer_type === 'individual' ? null : this.form.longitude,
                    country_id: this.form.country_id,
                    branch_id: this.form.branch_id || null,
                    area_id: this.form.area_id || null,
                    salesman_id: this.form.salesman_id || null,
                    customer_group_id: this.form.customer_group_id,
                    route_id: this.form.route_id || null,
                    status: this.form.status,
                    notes: this.form.notes || null,
                };

                Object.entries(fields).forEach(([key, value]) => {
                    if (value !== null) {
                        body.append(key, value);
                    }
                });

                body.set('customer_type', this.form.customer_type || 'shop');

                if (this.selectedImage) {
                    body.append('image', this.selectedImage);
                }

                try {
                    if (this.modalMode === 'create') {
                        await request(storeUrl, {
                            method: 'POST',
                            body,
                        });

                        this.showToast('Customer was added successfully.');
                        this.page = 1;
                    } else {
                        body.append('_method', 'PUT');

                        await request(`${baseUrl}/${this.form.id}`, {
                            method: 'POST',
                            body,
                        });

                        this.showToast('Customer was updated successfully.');
                    }

                    this.showModal = false;
                    await this.fetchCustomers();
                } catch (error) {
                    if (error.status === 422) {
                        this.formErrors = error.errors;
                    } else {
                        this.showToast(error.message, 'error');
                    }
                } finally {
                    this.saving = false;
                }
            },

            async handleDelete(customer) {
                const confirmed = await confirmDelete({
                    title: 'Delete customer?',
                    text: `This will remove "${customer.name}" from the list.`,
                });

                if (!confirmed) {
                    return;
                }

                this.deleting = true;

                try {
                    await request(`${baseUrl}/${customer.id}`, {
                        method: 'DELETE',
                    });

                    this.showToast('Customer was deleted.');

                    if (this.customers.length === 1 && this.page > 1) {
                        this.page--;
                    }

                    await this.fetchCustomers();
                } catch (error) {
                    this.showToast(
                        error.message || 'Unable to delete customer.',
                        'error'
                    );
                } finally {
                    this.deleting = false;
                }
            },

            showToast(message, type = 'success') {
                clearTimeout(this.toastTimer);

                this.toast = {
                    show: true,
                    message,
                    type,
                };

                this.toastTimer = setTimeout(() => {
                    this.toast.show = false;
                }, 3200);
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
