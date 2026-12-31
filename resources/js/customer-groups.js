import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const el = document.getElementById('customer-groups-app');

if (el) {
    const dataUrl = el.dataset.dataUrl;
    const storeUrl = el.dataset.storeUrl;
    const baseUrl = el.dataset.baseUrl;
    const flashSuccess = el.dataset.flashSuccess || null;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                ...(options.headers || {}),
            },
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch (e) {
            payload = null;
        }

        if (!response.ok) {
            const error = new Error((payload && payload.message) || 'Request failed');
            error.status = response.status;
            error.payload = payload;
            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            return {
                customerGroups: [],
                statuses: [],
                stats: { total: 0, active: 0, inactive: 0 },
                // canManage: false,
                loading: true,
                loadError: null,
                filters: {
                    search: '',
                    status: '',
                },
                page: 1,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,
                showModal: false,
                modalMode: 'create',
                editingGroupId: null,
                form: {
                    name: '',
                    description: '',
                    is_active: true,
                },
                formErrors: {},
                saving: false,
                showDeleteModal: false,
                deleteTarget: null,
                deleting: false,
                toast: {
                    show: false,
                    type: 'success',
                    message: '',
                },
                searchTimer: null,

                expandedRows: new Set(),
            };
        },
        computed: {
            hasActiveFilters() {
                return !!(this.filters.search || this.filters.status);
            },
        },
        mounted() {
            const params = new URLSearchParams(window.location.search);
            this.filters.search = params.get('search') || '';
            this.filters.status = params.get('status') || '';
            this.page = parseInt(params.get('page') || '1', 10);

            this.fetchGroups();

            if (flashSuccess) {
                this.showToast('success', flashSuccess);
            }
        },
        methods: {
            async fetchGroups() {
                this.loading = true;
                this.loadError = null;

                const params = new URLSearchParams();
                params.set('page', this.page);
                if (this.filters.search) params.set('search', this.filters.search);
                if (this.filters.status) params.set('status', this.filters.status);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);

                    this.customerGroups = payload.data;
                    this.statuses = payload.statuses || [];
                    // this.canManage = !!payload.can_manage;
                    this.stats = payload.stats || { total: 0, active: 0, inactive: 0 };

                    if (payload.meta) {
                        this.page = payload.meta.current_page;
                        this.lastPage = payload.meta.last_page;
                        this.total = payload.meta.total;
                        this.from = payload.meta.from || 0;
                        this.to = payload.meta.to || 0;
                    }

                    this.syncUrl();
                } catch (error) {
                    this.loadError = 'Unable to load customer groups. Please try again.';
                } finally {
                    this.loading = false;
                }
            },
            syncUrl() {
                const params = new URLSearchParams();
                if (this.filters.search) params.set('search', this.filters.search);
                if (this.filters.status) params.set('status', this.filters.status);
                if (this.page > 1) params.set('page', this.page);

                const query = params.toString();
                const url = window.location.pathname + (query ? `?${query}` : '');
                window.history.replaceState({}, '', url);
            },
            onSearchInput() {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => {
                    this.applyFilters();
                }, 400);
            },
            applyFilters() {
                this.page = 1;
                this.fetchGroups();
            },
            clearFilters() {
                this.filters = { search: '', status: '' };
                this.page = 1;
                this.fetchGroups();
            },
            goToPage(page) {
                if (page < 1 || page > this.lastPage) return;
                this.page = page;
                this.fetchGroups();
            },
            resetForm() {
                this.form = { name: '', description: '', is_active: true };
                this.formErrors = {};
            },
            openCreateModal() {
                this.modalMode = 'create';
                this.editingGroupId = null;
                this.resetForm();
                this.showModal = true;
            },
            openEditModal(group) {
                this.modalMode = 'edit';
                this.editingGroupId = group.id;
                this.form = {
                    name: group.name,
                    description: group.description || '',
                    is_active: group.is_active,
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

                const isEdit = this.modalMode === 'edit';
                const url = isEdit ? `${baseUrl}/${this.editingGroupId}` : storeUrl;
                const method = isEdit ? 'PUT' : 'POST';

                try {
                    const payload = await request(url, {
                        method,
                        body: JSON.stringify(this.form),
                    });

                    this.showModal = false;
                    this.showToast('success', payload.message || 'Saved successfully.');
                    this.fetchGroups();
                } catch (error) {
                    if (error.status === 422 && error.payload?.errors) {
                        this.formErrors = error.payload.errors;
                    } else {
                        this.showToast('error', 'We could not save the changes. Please try again.');
                    }
                } finally {
                    this.saving = false;
                }
            },
            async toggleActive(group) {
                const nextStatus = !group.is_active;

                if (!nextStatus && group.customers_count > 0) {
                    const confirmed = await confirmDelete({
                        title: 'Deactivate customer group?',
                        text: `<strong>${group.name}</strong> has ${group.customers_count} customer${group.customers_count === 1 ? '' : 's'} under it.<br><br>Deactivating this group will also make all of those customers inactive. Do you want to continue?`,
                        confirmText: 'Deactivate',
                    });

                    if (!confirmed) return;
                }

                const previous = group.is_active;
                group.is_active = nextStatus;

                try {
                    await request(`${baseUrl}/${group.id}`, {
                        method: 'PUT',
                        body: JSON.stringify({
                            name: group.name,
                            description: group.description,
                            is_active: group.is_active,
                        }),
                    });
                    this.showToast('success', `${group.name} is now ${group.is_active ? 'active' : 'inactive'}.`);
                    this.fetchGroups();
                } catch (error) {
                    group.is_active = previous;
                    this.showToast('error', error.message || 'Unable to update status. Please try again.');
                }
            },
            confirmDelete(group) {
                this.deleteTarget = group;
                this.showDeleteModal = true;
            },
            async deleteConfirmed() {
                if (!this.deleteTarget) return;

                this.deleting = true;

                try {
                    const payload = await request(`${baseUrl}/${this.deleteTarget.id}`, {
                        method: 'DELETE',
                    });
                    this.showDeleteModal = false;
                    this.showToast('success', payload.message || 'Deleted successfully.');
                    this.fetchGroups();
                } catch (error) {
                    this.showToast('error', error.message || 'Unable to delete. Please try again.');
                } finally {
                    this.deleting = false;
                    this.deleteTarget = null;
                }
            },
            showToast(type, message) {
                this.toast = { show: true, type, message };
                setTimeout(() => {
                    this.toast.show = false;
                }, 3000);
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
    }).mount(el);
}
