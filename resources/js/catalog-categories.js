import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('catalog-categories-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultForm = () => ({
        id: null,
        parent_id: null,
        code: '',
        name: '',
        description: '',
        is_active: true,
    });

    const defaultStats = () => ({ total: 0, active: 0, inactive: 0, roots: 0 });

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

    function collectIds(nodes, ids) {
        nodes.forEach((node) => {
            ids.push(node.id);
            collectIds(node.children, ids);
        });
    }

    function findNode(nodes, id) {
        for (const node of nodes) {
            if (node.id === id) return node;
            const found = findNode(node.children, id);
            if (found) return found;
        }
        return null;
    }

    createApp({
        data() {
            return {
                categories: [],
                stats: defaultStats(),
                loading: true,
                loadError: '',

                search: '',
                statusFilter: 'all',
                searchDebounce: null,

                page: 1,
                perPage: 10,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                expanded: {},
                rowDetailsOpen: new Set(),

                showModal: false,
                modalMode: 'create',
                form: defaultForm(),
                formErrors: {},
                saving: false,

                deleting: false,

                toast: { show: false, message: '', type: 'success' },
                toastTimer: null,
            };
        },

        mounted() {
            this.fetchCategories();
        },

        computed: {
            isFiltering() {
                return this.search.trim() !== '' || this.statusFilter !== 'all';
            },

            visibleRows() {
                const rows = [];

                const walk = (nodes, depth, parentVisible) => {
                    nodes.forEach((node) => {
                        if (parentVisible) {
                            rows.push({ node, depth });
                        }

                        const expanded = parentVisible && this.isExpanded(node.id);
                        walk(node.children, depth + 1, expanded);
                    });
                };

                walk(this.categories, 0, true);

                return rows;
            },

            parentSelectOptions() {
                const excludedIds = new Set();

                if (this.modalMode === 'edit' && this.form.id) {
                    const collect = (node) => {
                        excludedIds.add(node.id);
                        node.children.forEach(collect);
                    };

                    const node = findNode(this.categories, this.form.id);
                    if (node) collect(node);
                }

                const options = [];

                const walk = (nodes, depth) => {
                    nodes.forEach((node) => {
                       if (!excludedIds.has(node.id) && node.is_active) {
                            options.push({
                                id: node.id,
                                name: node.name,
                                depth
                            });
                        }
                        walk(node.children, depth + 1);
                                            });
                                        };

                walk(this.categories, 0);

                return options;
            },
        },

        methods: {
            async fetchCategories() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    search: this.search,
                    status: this.statusFilter,
                    per_page: this.perPage,
                    page: this.page,
                });

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.categories = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;

                    if (this.isFiltering) {
                        const ids = [];
                        collectIds(this.categories, ids);
                        ids.forEach((id) => {
                            this.expanded[id] = true;
                        });
                    }
                } catch (error) {
                    this.loadError = error.message || 'Unable to load catalog categories.';
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchCategories();
                }, 350);
            },

            onStatusFilterChange() {
                this.page = 1;
                this.fetchCategories();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchCategories();
            },

            isExpanded(id) {
                return !!this.expanded[id];
            },

            toggleExpand(id) {
                this.expanded[id] = !this.expanded[id];
            },

            expandAll() {
                const ids = [];
                collectIds(this.categories, ids);
                ids.forEach((id) => {
                    this.expanded[id] = true;
                });
            },

            collapseAll() {
                this.expanded = {};
            },

            isRowDetailsOpen(id) {
                return this.rowDetailsOpen.has(id);
            },

            toggleRowDetails(id) {
                if (this.rowDetailsOpen.has(id)) {
                    this.rowDetailsOpen.delete(id);
                } else {
                    this.rowDetailsOpen.add(id);
                }
            },

            descendantSummary(node) {
                let categories = 0;
                let catalogs = node.catalogs_count || 0;

                const walk = (current) => {
                    current.children.forEach((child) => {
                        categories += 1;
                        catalogs += child.catalogs_count || 0;
                        walk(child);
                    });
                };

                walk(node);

                return { categories, catalogs };
            },

            openCreateModal(parentId = null) {
                this.modalMode = 'create';
                this.form = { ...defaultForm(), parent_id: parentId };
                this.formErrors = {};
                this.showModal = true;
            },

            openEditModal(node) {
                this.modalMode = 'edit';
                this.form = {
                    id: node.id,
                    parent_id: node.parent_id,
                    code: node.code,
                    name: node.name,
                    description: node.description || '',
                    is_active: !!node.is_active,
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
                    description: this.form.description || null,
                    parent_id: this.form.parent_id || null,
                    is_active: this.form.is_active,
                });

                try {
                    let payload;

                    if (this.modalMode === 'create') {
                        payload = await request(storeUrl, { method: 'POST', body });
                        this.showToast(`${payload.data.name} was added.`);

                        if (!this.form.parent_id) {
                            this.page = 1;
                        }
                    } else {
                        payload = await request(`${baseUrl}/${this.form.id}`, { method: 'PUT', body });
                        this.showToast(`${payload.data.name} was updated.`);
                    }

                    if (this.form.parent_id) {
                        this.expanded[this.form.parent_id] = true;
                    }

                    this.showModal = false;
                    await this.fetchCategories();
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

            async toggleActive(node) {
                const previous = node.is_active;
                node.is_active = !previous;

                try {
                    await request(`${baseUrl}/${node.id}/toggle`, { method: 'PATCH' });
                    await this.fetchCategories();
                } catch (error) {
                    node.is_active = previous;
                    this.showToast(error.message || 'Unable to update status.', 'error');
                }
            },

            async confirmDelete(node) {
                const summary = this.descendantSummary(node);
                const extras = [];

                if (summary.categories > 0) {
                    extras.push(`${summary.categories} subcategor${summary.categories === 1 ? 'y' : 'ies'}`);
                }

                if (summary.catalogs > 0) {
                    extras.push(`${summary.catalogs} catalog${summary.catalogs === 1 ? '' : 's'}`);
                }

                const text = extras.length
                    ? `This will remove <strong>${node.name}</strong> and cannot be undone.<br><br>This will also delete ${extras.join(' and ')}.`
                    : `This will remove <strong>${node.name}</strong> and cannot be undone.`;

                const confirmed = await confirmDelete({ title: 'Delete category?', text });

                if (!confirmed) return;

                this.deleting = true;

                try {
                    await request(`${baseUrl}/${node.id}`, { method: 'DELETE' });
                    this.showToast(`${node.name} was deleted.`);

                    if (!node.parent_id && this.categories.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchCategories();
                } catch (error) {
                    this.showToast(error.message || 'Unable to delete category.', 'error');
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
        },
    }).mount(mountEl);
}
