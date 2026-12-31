import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('countries-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultForm = () => ({
        id: null,
        name: '',
        code: '',
        currency: '',
        phone_code: '',
        timezone: '',
        locale: '',
        is_active: true,
    });

    const defaultStats = () => ({ total: 0, active: 0, inactive: 0, currencies: 0 });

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
                countries: [],
                stats: defaultStats(),
                loading: true,
                loadError: '',

                search: '',
                statusFilter: 'all',
                sortKey: 'name',
                sortDir: 'asc',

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

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchCountries();
        },

        methods: {
            async fetchCountries() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    search: this.search,
                    status: this.statusFilter,
                    sort_by: this.sortKey,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.countries = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || 'Unable to load countries.';
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchCountries();
                }, 350);
            },

            onStatusFilterChange() {
                this.page = 1;
                this.fetchCountries();
            },

            sortBy(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortKey = key;
                    this.sortDir = 'asc';
                }

                this.page = 1;
                this.fetchCountries();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchCountries();
            },

            openCreateModal() {
                this.modalMode = 'create';
                this.form = defaultForm();
                this.formErrors = {};
                this.showModal = true;
            },

            openEditModal(country) {
                this.modalMode = 'edit';
                this.form = {
                    id: country.id,
                    name: country.name,
                    code: country.code,
                    currency: country.currency || '',
                    phone_code: country.phone_code || '',
                    timezone: country.settings?.timezone || '',
                    locale: country.settings?.locale || '',
                    is_active: !!country.is_active,
                };
                this.formErrors = {};
                this.showModal = true;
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
                    code: this.form.code.toUpperCase(),
                    currency: this.form.currency ? this.form.currency.toUpperCase() : null,
                    phone_code: this.form.phone_code || null,
                    timezone: this.form.timezone || null,
                    locale: this.form.locale || null,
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
                    await this.fetchCountries();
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

            async toggleActive(country) {
                const previous = country.is_active;
                country.is_active = !previous;

                try {
                    await request(`${baseUrl}/${country.id}/toggle`, { method: 'PATCH' });
                    await this.fetchCountries();
                } catch (error) {
                    country.is_active = previous;
                    this.showToast(error.message || 'Unable to update status.', 'error');
                }
            },

            async confirmDelete(country) {
                const confirmed = await confirmDelete({
                    title: 'Delete country?',
                    text: `This will remove <strong>${country.name}</strong> from the list. This action can be reversed by your database administrator.`,
                });

                if (!confirmed) return;

                this.deleting = true;

                try {
                    await request(`${baseUrl}/${country.id}`, { method: 'DELETE' });
                    this.showToast(`${country.name} was deleted.`);

                    if (this.countries.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchCountries();
                } catch (error) {
                    this.showToast(error.message || 'Unable to delete country.', 'error');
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
