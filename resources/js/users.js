import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('users-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const countries = JSON.parse(mountEl.dataset.countries || '[]');
    const branches = JSON.parse(mountEl.dataset.branches || '[]');
    const roles = JSON.parse(mountEl.dataset.roles || '[]');

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultForm = () => ({
        id: null,
        name: '',
        email: '',
        phone: '',
        role: '',
        country_id: null, // null = All
        branch_ids: [],
        password: '',
        password_confirmation: '',
        is_active: true,
    });

    const defaultStats = () => ({ total: 0, active: 0, inactive: 0, admins: 0 });

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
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
                users: [],
                stats: defaultStats(),
                loading: true,
                loadError: '',
                showPassword: false,
                showConfirmPassword: false,

                search: '',
                statusFilter: 'all',
                roleFilter: 'all',
                sortKey: 'id',
                sortDir: 'desc',

                page: 1,
                perPage: 10,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                searchDebounce: null,

                showModal: false,
                modalMode: 'create',
                form: defaultForm(),
                formErrors: {},
                saving: false,

                deleting: false,

                toast: { show: false, message: '', type: 'success' },
                toastTimer: null,

                countries,
                branches,
                roles,

                expandedRows: new Set(),
            };
        },
        computed: {
                    filteredBranches() {
            // "All" selected → show branches from all countries
            if (!this.form.country_id) {
                return this.branches;
            }

            const countryId = Number(this.form.country_id);

            return this.branches.filter(
                branch => Number(branch.country_id) === countryId
            );
        },
        },

        mounted() {
            this.fetchUsers();
        },

        methods: {
           onCountryChange() {
                const countryId = this.form.country_id
                    ? Number(this.form.country_id)
                    : null;
            
                // All selected → keep currently selected branches
                // because all branches are valid.
                if (!countryId) {
                    return;
                }
            
                // Specific country selected → remove branches
                // that don't belong to the selected country.
                const allowedBranchIds = new Set(
                    this.filteredBranches.map(branch => Number(branch.id))
                );
            
                this.form.branch_ids = (this.form.branch_ids || [])
                    .map(id => Number(id))
                    .filter(id => allowedBranchIds.has(id));
            },
            isSuperAdminUser(user) {
                return !!user?.is_super_admin || user?.role === 'Super Admin';
            },

            async fetchUsers() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    search: this.search,
                    status: this.statusFilter,
                    role: this.roleFilter,
                    sort_by: this.sortKey,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);

                    this.users = Array.isArray(payload.data) ? payload.data : [];

                    this.stats = payload.stats ?? defaultStats();

                    this.page = payload.current_page ?? 1;
                    this.lastPage = payload.last_page ?? 1;
                    this.total = payload.total ?? 0;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || 'Unable to load users.';
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchUsers();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchUsers();
            },

            sortBy(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortKey = key;
                    this.sortDir = 'asc';
                }

                this.page = 1;
                this.fetchUsers();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchUsers();
            },

            openCreateModal() {
                this.modalMode = 'create';
                this.form = defaultForm();
                this.formErrors = {};
                this.showModal = true;
            },

            openEditModal(user) {
                if (this.isSuperAdminUser(user)) {
                    this.showToast('Super Admin accounts cannot be edited.', 'error');
                    return;
                }

                this.modalMode = 'edit';
                const branchIds = Array.isArray(user.branch_ids) && user.branch_ids.length
                    ? user.branch_ids.map((id) => Number(id))
                    : (user.branch_id ? [Number(user.branch_id)] : []);
                this.form = {
                    id: user.id,
                    name: user.name,
                    email: user.email,
                    phone: user.phone || '',
                    role: user.role || '',
                    country_id: user.country_id || null,
                    branch_ids: branchIds,
                    password: '',
                    password_confirmation: '',
                    is_active: !!user.is_active,
                };
                this.formErrors = {};
                this.showModal = true;
            },

            isBranchSelected(branchId) {
                const id = Number(branchId);
                return Array.isArray(this.form.branch_ids)
                    && this.form.branch_ids.some((selected) => Number(selected) === id);
            },

            toggleBranch(branchId, event) {
                const id = Number(branchId);
                const checked = event?.target?.checked ?? !this.isBranchSelected(id);
                const current = Array.isArray(this.form.branch_ids)
                    ? this.form.branch_ids.map((value) => Number(value))
                    : [];

                if (checked) {
                    if (!current.includes(id)) {
                        this.form.branch_ids = [...current, id];
                    }
                } else {
                    this.form.branch_ids = current.filter((value) => value !== id);
                }
            },

            selectAllBranches() {
                this.form.branch_ids = this.filteredBranches.map((branch) => Number(branch.id));
            },

            clearBranches() {
                this.form.branch_ids = [];
            },

            closeModal() {
                if (this.saving) return;
                this.showModal = false;
            },

            async submitForm() {
                this.saving = true;
                this.formErrors = {};

                const body = JSON.stringify({
                    name: this.form.name,
                    email: this.form.email,
                    phone: this.form.phone || null,
                    role: this.form.role || null,
                    country_id: this.form.country_id || null,
                    branch_ids: Array.isArray(this.form.branch_ids)
                        ? this.form.branch_ids.map((id) => Number(id)).filter((id) => !Number.isNaN(id))
                        : [],
                    password: this.form.password,
                    password_confirmation: this.form.password_confirmation,
                    is_active: this.form.is_active,
                });

                try {
                    let payload;

                    if (this.modalMode === 'create') {
                        payload = await request(storeUrl, { method: 'POST', body });
                        this.showToast(`${payload.data.name} was added.`);
                        this.page = 1;
                    } else {
                        payload = await request(`${baseUrl}/${this.form.id}`, { method: 'PUT', body });
                        this.showToast(`${payload.data.name} was updated.`);
                    }

                    this.showModal = false;
                    await this.fetchUsers();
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

            async toggleActive(user) {
                if (this.isSuperAdminUser(user)) {
                    this.showToast('Super Admin accounts cannot change status.', 'error');
                    return;
                }

                const previous = user.is_active;
                user.is_active = !previous;

                try {
                    await request(`${baseUrl}/${user.id}/toggle`, { method: 'PATCH' });
                    await this.fetchUsers();
                } catch (error) {
                    user.is_active = previous;
                    this.showToast(error.message || 'Unable to update status.', 'error');
                }
            },

            async confirmDelete(user) {
                if (this.isSuperAdminUser(user)) {
                    this.showToast('Super Admin accounts cannot be deleted.', 'error');
                    return;
                }

                const confirmed = await confirmDelete({
                    title: 'Delete user?',
                    text: `This will remove <strong>${user.name}</strong> from the list.`,
                });

                if (!confirmed) return;

                this.deleting = true;

                try {
                    await request(`${baseUrl}/${user.id}`, { method: 'DELETE' });
                    this.showToast(`${user.name} was deleted.`);

                    if (this.users.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchUsers();
                } catch (error) {
                    this.showToast(error.message || 'Unable to delete user.', 'error');
                } finally {
                    this.deleting = false;
                }
            },

            showToast(message, type = 'success') {
                clearTimeout(this.toastTimer);
                this.toast = { show: true, message, type };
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
