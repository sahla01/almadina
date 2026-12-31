import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('catalogs-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
        const nextCodeUrl = mountEl.dataset.nextCodeUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const categories = JSON.parse(mountEl.dataset.categories || '[]');

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const defaultForm = () => ({
        id: null,
        catalog_category_id: null,
        code: '',
        name: '',
        description: '',
        version: '',
        status: 'active',
        colour_code_type: 'numeric',
        total_colour_count: 25,
        colour_codes: '',
        priority: false,
    });

    const defaultStats = () => ({ total: 0, active: 0, inactive: 0, categories: 0 });

    const IMAGE_MAX_DIMENSION = 1000;
    const FILE_MAX_SOURCE_SIZE = 8 * 1024 * 1024;
    const ALLOWED_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'];


    function isAllowedImageFile(file) {
        return ALLOWED_IMAGE_TYPES.includes(file.type) || file.type.startsWith('image/');
    }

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
                catalogs: [],
                categories,
                stats: defaultStats(),
                loading: true,
                loadError: '',

                search: '',
                statusFilter: 'all',
                categoryFilter: null,
                dateFrom: '',
                dateTo: '',
                sortBy: 'created_at',
                sortDir: 'desc',
                searchDebounce: null,
                showAdvancedFilters: false,

                page: 1,
                perPage: 10,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                showModal: false,
                modalMode: 'create',
                form: defaultForm(),
                formErrors: {},
                saving: false,

                imageFile: null,
                imagePreview: '',
                imageIsPdf: false,
                imageRemoved: false,
                imageDragOver: false,
                imageProcessing: false,

                toast: { show: false, message: '', type: 'success' },
                toastTimer: null,

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchCatalogs();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.categoryFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                if (this.sortBy !== 'created_at' || this.sortDir !== 'desc') count += 1;
                return count;
            },
        },

        methods: {
            async fetchCatalogs() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    search: this.search,
                    status: this.statusFilter,
                    sort_by: this.sortBy,
                    sort_dir: this.sortDir,
                    per_page: this.perPage,
                    page: this.page,
                });

                if (this.categoryFilter) params.set('catalog_category_id', this.categoryFilter);
                if (this.dateFrom) params.set('date_from', this.dateFrom);
                if (this.dateTo) params.set('date_to', this.dateTo);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.catalogs = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || 'Unable to load catalogs.';
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchCatalogs();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchCatalogs();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.categoryFilter = null;
                this.dateFrom = '';
                this.dateTo = '';
                this.sortBy = 'created_at';
                this.sortDir = 'desc';
                this.page = 1;
                this.fetchCatalogs();
            },

            toggleSort(column) {
                if (this.sortBy === column) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortBy = column;
                    this.sortDir = 'asc';
                }
                this.page = 1;
                this.fetchCatalogs();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchCatalogs();
            },

            formatDate(value) {
                if (!value) return '—';
                return new Date(value).toLocaleDateString(undefined, {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                });
            },

            statusBadgeClass(status) {
                if (status === 'active') return 'bg-emerald-50 text-emerald-700';
                if (status === 'discontinued') return 'bg-red-50 text-red-600';
                return 'bg-zinc-100 text-zinc-600';
            },

            async openCreateModal() {
                this.modalMode = 'create';
                this.form = defaultForm();
                this.formErrors = {};
                this.resetImageState();
                this.showModal = true;

                try {
                    const payload = await request(nextCodeUrl);
                    if (this.modalMode === 'create') {
                        this.form.code = payload.code || '';
                    }
                } catch (error) {
                    this.showToast('Unable to generate a catalog code.', 'error');
                }
            },

            openEditModal(catalog) {
                this.modalMode = 'edit';
                this.form = {
                    id: catalog.id,
                    catalog_category_id: catalog.catalog_category_id,
                    code: catalog.code,
                    name: catalog.name,
                    description: catalog.description || '',
                    version: catalog.version || '',
                    status: catalog.status,
                    colour_code_type: catalog.colour_code_type || 'numeric',
                    total_colour_count: Number(catalog.total_colour_count) > 0
                        ? Number(catalog.total_colour_count)
                        : 25,
                    colour_codes: (catalog.colour_codes || []).join('\n'),
                    priority: Boolean(Number(catalog.priority ?? 0)),
                };
                this.formErrors = {};
                this.resetImageState();
                this.imagePreview = catalog.image_url || '';
                this.imageIsPdf = Boolean(catalog.is_pdf);
                this.showModal = true;
            },

            closeModal() {
                if (this.saving) return;
                this.showModal = false;
            },

            resetImageState() {
                this.imageFile = null;
                this.imagePreview = '';
                this.imageIsPdf = false;
                this.imageRemoved = false;
                this.imageDragOver = false;
                this.imageProcessing = false;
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
    if (!isAllowedImageFile(file)) {
        this.showToast('Please choose a PNG, JPG, or WEBP image.', 'error');
        return;
    }

    if (file.size > FILE_MAX_SOURCE_SIZE) {
        this.showToast('Image must be smaller than 8MB.', 'error');
        return;
    }

    this.imageProcessing = true;

    try {
        const resized = await resizeImage(file);

        this.imageFile = resized;
        this.imagePreview = URL.createObjectURL(resized);
        this.imageIsPdf = false;
        this.imageRemoved = false;
    } catch (error) {
        this.showToast(
            error.message || 'Unable to process that image.',
            'error'
        );
    } finally {
        this.imageProcessing = false;
    }
},

            removeImage() {
                this.imageFile = null;
                this.imagePreview = '';
                this.imageIsPdf = false;
                this.imageRemoved = true;
            },

            isPdfUrl(url) {
                if (!url) return false;
                return String(url).toLowerCase().includes('.pdf');
            },

            async submitForm() {
                this.saving = true;
                this.formErrors = {};

                const body = new FormData();
                body.append('catalog_category_id', this.form.catalog_category_id ?? '');
                if (this.modalMode === 'edit') {
                    body.append('code', this.form.code);
                }
                body.append('name', this.form.name);
                body.append('description', this.form.description || '');
                body.append('version', this.form.version || '');
                body.append('status', this.form.status);
                body.append('colour_code_type', this.form.colour_code_type);
                if (this.form.colour_code_type === 'numeric') {
                    body.append('total_colour_count', this.form.total_colour_count ?? 25);
                } else {
                    body.append('colour_codes', this.form.colour_codes);
                }
                body.append('priority', this.form.priority ? '1' : '0');

                if (this.imageFile) {
                    body.append('image', this.imageFile);
                } else if (this.modalMode === 'edit' && this.imageRemoved) {
                    body.append('remove_image', '1');
                }

                try {
                    let payload;

                    if (this.modalMode === 'create') {
                        payload = await request(storeUrl, { method: 'POST', body });
                        this.showToast(`${payload.data.name} was added.`);
                        this.page = 1;
                    } else {
                        body.append('_method', 'PUT');
                        payload = await request(`${baseUrl}/${this.form.id}`, { method: 'POST', body });
                        this.showToast(`${payload.data.name} was updated.`);
                    }

                    this.showModal = false;
                    await this.fetchCatalogs();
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

            async toggleStatus(catalog) {
                const previous = catalog.status;
                catalog.status = previous === 'active' ? 'inactive' : 'active';

                try {
                    await request(`${baseUrl}/${catalog.id}/toggle`, { method: 'PATCH' });
                    await this.fetchCatalogs();
                } catch (error) {
                    catalog.status = previous;
                    this.showToast(error.message || 'Unable to update status.', 'error');
                }
            },

            async confirmDeleteCatalog(catalog) {
                const confirmed = await confirmDelete({
                    title: 'Delete catalog?',
                    text: `This will remove <strong>${catalog.name}</strong> and cannot be undone.`,
                });

                if (!confirmed) return;

                try {
                    await request(`${baseUrl}/${catalog.id}`, { method: 'DELETE' });
                    this.showToast(`${catalog.name} was deleted.`);

                    if (this.catalogs.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchCatalogs();
                } catch (error) {
                    this.showToast(error.message || 'Unable to delete catalog.', 'error');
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
