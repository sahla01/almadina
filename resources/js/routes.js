import { createApp } from 'vue';

const el = document.getElementById('routes-app');

if (el) {
    const dataUrl = el.dataset.dataUrl;
    const storeUrl = el.dataset.storeUrl;
    const baseUrl = el.dataset.baseUrl;
    const branches = JSON.parse(el.dataset.branches || '[]');
    const flashSuccess = el.dataset.flashSuccess || null;

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    const IMAGE_MAX_DIMENSION = 1000;
    const IMAGE_MAX_SOURCE_SIZE = 5 * 1024 * 1024;

    function resizeImage(file, maxDimension = IMAGE_MAX_DIMENSION, quality = 0.85) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();

            reader.onerror = () => reject(new Error('Unable to read that file.'));
            reader.onload = (event) => {
                const img = new Image();

                img.onerror = () => reject(new Error('Unable to process that image.'));
                img.onload = () => {
                    const ratio = Math.min(maxDimension / img.width, maxDimension / img.height, 1);
                    const width = Math.max(1, Math.round(img.width * ratio));
                    const height = Math.max(1, Math.round(img.height * ratio));

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;

                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    const outputType = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                    const outputName = file.name.replace(/\.\w+$/, outputType === 'image/png' ? '.png' : '.jpg');

                    canvas.toBlob(
                        (blob) => {
                            if (!blob) {
                                reject(new Error('Unable to process that image.'));
                                return;
                            }
                            resolve(new File([blob], outputName, { type: outputType }));
                        },
                        outputType,
                        quality,
                    );
                };
                img.src = event.target.result;
            };

            reader.readAsDataURL(file);
        });
    }

    async function request(url, options = {}) {
        const isFormData = options.body instanceof FormData;

        const response = await fetch(url, {
            ...options,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
                ...(options.body && !isFormData ? { 'Content-Type': 'application/json' } : {}),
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
                routes: [],
                statuses: [],
                stats: {
                    total: 0,
                    active: 0,
                    inactive: 0,
                    customers: 0,
                    empty: 0,
                    branches: 0,
                },
                loading: true,
                loadError: null,
                branches,
                baseUrl,
                filters: {
                    search: '',
                    status: '',
                    branch_id: null,
                    coverage: '',
                    sort_by: 'created_at',
                    sort_dir: 'desc',
                },
                showAdvancedFilters: false,
                page: 1,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,
                showModal: false,
                modalMode: 'create',
                editingRouteId: null,
                form: {
                    branch_id: null,
                    name: '',
                    description: '',
                    is_active: true,
                },
                formErrors: {},
                saving: false,

                imageFile: null,
                imagePreview: '',
                imageRemoved: false,
                imageDragOver: false,
                imageProcessing: false,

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
                return !!(
                    this.filters.search
                    || this.filters.status
                    || this.filters.branch_id
                    || this.filters.coverage
                    || this.filters.sort_by !== 'created_at'
                    || this.filters.sort_dir !== 'desc'
                );
            },
            activeFilterCount() {
                let count = 0;
                if (this.filters.branch_id) count += 1;
                if (this.filters.coverage) count += 1;
                if (this.filters.sort_by !== 'created_at' || this.filters.sort_dir !== 'desc') count += 1;
                return count;
            },
            visiblePages() {
                const maxButtons = 7;
                if (this.lastPage <= maxButtons) {
                    return Array.from({ length: this.lastPage }, (_, i) => i + 1);
                }

                const half = Math.floor(maxButtons / 2);
                let start = Math.max(1, this.page - half);
                let end = start + maxButtons - 1;

                if (end > this.lastPage) {
                    end = this.lastPage;
                    start = Math.max(1, end - maxButtons + 1);
                }

                return Array.from({ length: end - start + 1 }, (_, i) => start + i);
            },
        },
        mounted() {
            const params = new URLSearchParams(window.location.search);
            this.filters.search = params.get('search') || '';
            this.filters.status = params.get('status') || '';
            this.filters.branch_id = params.get('branch_id') ? parseInt(params.get('branch_id'), 10) : null;
            this.filters.coverage = params.get('coverage') || '';
            this.filters.sort_by = params.get('sort_by') || 'created_at';
            this.filters.sort_dir = params.get('sort_dir') || 'desc';
            this.page = parseInt(params.get('page') || '1', 10);

            if (this.filters.branch_id || this.filters.coverage || this.filters.sort_by !== 'created_at' || this.filters.sort_dir !== 'desc') {
                this.showAdvancedFilters = true;
            }

            this.fetchRoutes();

            if (flashSuccess) {
                this.showToast('success', flashSuccess);
            }
        },
        methods: {
            async fetchRoutes() {
                this.loading = true;
                this.loadError = null;

                const params = new URLSearchParams();
                params.set('page', this.page);
                if (this.filters.search) params.set('search', this.filters.search);
                if (this.filters.status) params.set('status', this.filters.status);
                if (this.filters.branch_id) params.set('branch_id', this.filters.branch_id);
                if (this.filters.coverage) params.set('coverage', this.filters.coverage);
                if (this.filters.sort_by) params.set('sort_by', this.filters.sort_by);
                if (this.filters.sort_dir) params.set('sort_dir', this.filters.sort_dir);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);

                    this.routes = payload.data;
                    this.statuses = payload.statuses || [];
                    this.stats = {
                        total: 0,
                        active: 0,
                        inactive: 0,
                        customers: 0,
                        empty: 0,
                        branches: 0,
                        ...(payload.stats || {}),
                    };

                    if (payload.meta) {
                        this.page = payload.meta.current_page;
                        this.lastPage = payload.meta.last_page;
                        this.total = payload.meta.total;
                        this.from = payload.meta.from || 0;
                        this.to = payload.meta.to || 0;
                    }

                    this.syncUrl();
                } catch (error) {
                    this.loadError = 'Unable to load routes. Please try again.';
                } finally {
                    this.loading = false;
                }
            },
            syncUrl() {
                const params = new URLSearchParams();
                if (this.filters.search) params.set('search', this.filters.search);
                if (this.filters.status) params.set('status', this.filters.status);
                if (this.filters.branch_id) params.set('branch_id', this.filters.branch_id);
                if (this.filters.coverage) params.set('coverage', this.filters.coverage);
                if (this.filters.sort_by && this.filters.sort_by !== 'created_at') params.set('sort_by', this.filters.sort_by);
                if (this.filters.sort_dir && this.filters.sort_dir !== 'desc') params.set('sort_dir', this.filters.sort_dir);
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
                this.fetchRoutes();
            },
            clearFilters() {
                this.filters = {
                    search: '',
                    status: '',
                    branch_id: null,
                    coverage: '',
                    sort_by: 'created_at',
                    sort_dir: 'desc',
                };
                this.page = 1;
                this.fetchRoutes();
            },
            clearAdvancedFilters() {
                this.filters.branch_id = null;
                this.filters.coverage = '';
                this.filters.sort_by = 'created_at';
                this.filters.sort_dir = 'desc';
                this.applyFilters();
            },
            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },
            filterByStatus(status) {
                this.filters.status = this.filters.status === status ? '' : status;
                this.applyFilters();
            },
            filterByCoverage(coverage) {
                this.filters.coverage = this.filters.coverage === coverage ? '' : coverage;
                if (coverage) {
                    this.showAdvancedFilters = true;
                }
                this.applyFilters();
            },
            sortBy(key) {
                if (this.filters.sort_by === key) {
                    this.filters.sort_dir = this.filters.sort_dir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.filters.sort_by = key;
                    this.filters.sort_dir = key === 'name' ? 'asc' : 'desc';
                }
                this.applyFilters();
            },
            toggleSortDir() {
                this.filters.sort_dir = this.filters.sort_dir === 'asc' ? 'desc' : 'asc';
                this.applyFilters();
            },
            goToPage(page) {
                if (page < 1 || page > this.lastPage) return;
                this.page = page;
                this.fetchRoutes();
            },
            routeCode(id) {
                return `RT-${String(id).padStart(3, '0')}`;
            },
            initialsFor(name) {
                if (!name) return 'RT';
                const parts = String(name).trim().split(/\s+/).filter(Boolean);
                if (parts.length === 0) return 'RT';
                if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
                return (parts[0][0] + parts[1][0]).toUpperCase();
            },
            resetForm() {
                this.form = { branch_id: null, name: '', description: '', is_active: true };
                this.formErrors = {};
            },
            resetImageState() {
                this.imageFile = null;
                this.imagePreview = '';
                this.imageRemoved = false;
                this.imageDragOver = false;
                this.imageProcessing = false;
            },
            openCreateModal() {
                this.modalMode = 'create';
                this.editingRouteId = null;
                this.resetForm();
                this.resetImageState();
                this.showModal = true;
            },
            openEditModal(route) {
                this.modalMode = 'edit';
                this.editingRouteId = route.id;
                this.form = {
                    branch_id: route.branch_id || null,
                    name: route.name,
                    description: route.description || '',
                    is_active: route.is_active,
                };
                this.formErrors = {};
                this.resetImageState();
                this.imagePreview = route.image_url || '';
                this.showModal = true;
            },
            closeModal() {
                if (this.saving) return;
                this.showModal = false;
            },
            onImageSelect(event) {
                const file = event.target.files && event.target.files[0];
                if (file) this.handleImageFile(file);
                event.target.value = '';
            },
            onImageDrop(event) {
                this.imageDragOver = false;
                const file = event.dataTransfer.files && event.dataTransfer.files[0];
                if (file) this.handleImageFile(file);
            },
            async handleImageFile(file) {
                if (!file.type.startsWith('image/')) {
                    this.showToast('error', 'Please choose an image file.');
                    return;
                }

                if (file.size > IMAGE_MAX_SOURCE_SIZE) {
                    this.showToast('error', 'Image must be smaller than 5MB.');
                    return;
                }

                this.imageProcessing = true;

                try {
                    const resized = await resizeImage(file);
                    this.imageFile = resized;
                    this.imagePreview = URL.createObjectURL(resized);
                    this.imageRemoved = false;
                } catch (error) {
                    this.showToast('error', error.message || 'Unable to process that image.');
                } finally {
                    this.imageProcessing = false;
                }
            },
            removeImage() {
                this.imageFile = null;
                this.imagePreview = '';
                this.imageRemoved = true;
            },
            async submitForm() {
                this.saving = true;
                this.formErrors = {};

                const isEdit = this.modalMode === 'edit';
                const url = isEdit ? `${baseUrl}/${this.editingRouteId}` : storeUrl;

                const body = new FormData();
                body.append('branch_id', this.form.branch_id ?? '');
                body.append('name', this.form.name);
                body.append('description', this.form.description || '');
                body.append('is_active', this.form.is_active ? '1' : '0');

                if (this.imageFile) {
                    body.append('image', this.imageFile);
                } else if (isEdit && this.imageRemoved) {
                    body.append('remove_image', '1');
                }

                if (isEdit) {
                    body.append('_method', 'PUT');
                }

                try {
                    const payload = await request(url, {
                        method: 'POST',
                        body,
                    });

                    this.showModal = false;
                    this.showToast('success', payload.message || 'Saved successfully.');
                    this.fetchRoutes();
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
            async toggleActive(route) {
                const previous = route.is_active;
                route.is_active = !route.is_active;

                const body = new FormData();
                body.append('branch_id', route.branch_id ?? '');
                body.append('name', route.name);
                body.append('description', route.description || '');
                body.append('is_active', route.is_active ? '1' : '0');
                body.append('_method', 'PUT');

                try {
                    await request(`${baseUrl}/${route.id}`, {
                        method: 'POST',
                        body,
                    });
                    this.showToast('success', `${route.name} is now ${route.is_active ? 'active' : 'inactive'}.`);
                    this.fetchRoutes();
                } catch (error) {
                    route.is_active = previous;
                    this.showToast('error', 'Unable to update status. Please try again.');
                }
            },
            confirmDeleteRoute(route) {
                this.deleteTarget = route;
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
                    this.fetchRoutes();
                } catch (error) {
                    this.showToast('error', 'Unable to delete. Please try again.');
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
