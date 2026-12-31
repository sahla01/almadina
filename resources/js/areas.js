import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('areas-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;

    const countries = JSON.parse(mountEl.dataset.countries || '[]');
    const branches = JSON.parse(mountEl.dataset.branches || '[]');
    const nextCode = mountEl.dataset.nextCode || '';

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/json',
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(
                payload.message || 'Something went wrong.'
            );

            error.errors = payload.errors || {};

            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            return {
                areas: [],
                countries,
                branches,

                loading: true,
                loadError: '',

                search: '',
                status: 'all',
                countryId: null,
                branchId: null,

                is_active: true,

                page: 1,
                perPage: 15,
                lastPage: 1,
                total: 0,

                stats: {
                    total: 0,
                    active: 0,
                    inactive: 0,
                },

                showModal: false,
                editing: null,

                form: {
                    code: '',
                    country_id: null,
                    branch_id: null,
                    name: '',
                    is_active: true,
                },

                errors: {},
                saving: false,
            };
        },

        computed: {
            filteredBranches() {
                return this.form.country_id
                    ? this.branches.filter(
                          (branch) =>
                              Number(branch.country_id) ===
                              Number(this.form.country_id)
                      )
                    : [];
            },
        },

        mounted() {
            this.fetchAreas();
        },

        methods: {
            onCountryFilterChange() {
            this.branchId = null;
            this.page = 1;
            this.fetchAreas();
        },
            async fetchAreas() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    search: this.search,
                    status: this.status,
                    page: this.page,
                    per_page: this.perPage,
                });

                if (this.countryId) {
                    params.set('country_id', this.countryId);
                }

                if (this.branchId) {
                    params.set('branch_id', this.branchId);
                }

                try {
                    const payload = await request(`${dataUrl}?${params}`);

                    this.areas = payload.data || [];
                    this.stats = payload.stats || this.stats;
                    this.page = payload.current_page || 1;
                    this.lastPage = payload.last_page || 1;
                    this.total = payload.total || 0;
                } catch (error) {
                    this.loadError =
                        error.message || 'Unable to load areas.';
                } finally {
                    this.loading = false;
                }
            },

            openCreate() {
                this.editing = null;

                this.form = {
                    code: nextCode,
                    country_id: null,
                    branch_id: null,
                    name: '',
                    is_active: true,
                };

                this.errors = {};
                this.showModal = true;
            },

            openEdit(area) {
                this.editing = area;

                this.form = {
                    code: area.code,
                    country_id: area.country_id,
                    branch_id: area.branch_id,
                    name: area.name,
                    is_active: area.is_active,
                };

                this.errors = {};
                this.showModal = true;
            },

            onCountryChange() {
                this.form.branch_id = null;
            },

            async save() {
                this.saving = true;
                this.errors = {};

                try {
                    const url = this.editing
                        ? `${baseUrl}/${this.editing.id}`
                        : storeUrl;

                    await request(url, {
                        method: this.editing ? 'PUT' : 'POST',
                        body: JSON.stringify(this.form),
                    });

                    this.showModal = false;

                    await this.fetchAreas();
                } catch (error) {
                    this.errors = error.errors || {};
                } finally {
                    this.saving = false;
                }
            },

            async toggle(area) {
                await request(`${baseUrl}/${area.id}/toggle`, {
                    method: 'PATCH',
                });

                await this.fetchAreas();
            },
            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) {
                    return;
                }
            
                this.page = page;
                this.fetchAreas();
            },
            
            previousPage() {
                this.goToPage(this.page - 1);
            },
            
            nextPage() {
                this.goToPage(this.page + 1);
            },
            
            async remove(area) {
                const confirmed = await confirmDelete({
                    title: 'Delete area?',
                    text: `Delete “${area.name}”?`,
                });

                if (!confirmed) {
                    return;
                }

                try {
                    await request(`${baseUrl}/${area.id}`, {
                        method: 'DELETE',
                    });

                    await this.fetchAreas();
                } catch (error) {
                    this.loadError = error.message;
                }
            },
        },
    }).mount(mountEl);
}
