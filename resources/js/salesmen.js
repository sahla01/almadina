import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('salesmen-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const countries = JSON.parse(mountEl.dataset.countries || '[]');
    const branches = JSON.parse(mountEl.dataset.branches || '[]');
    const areas = JSON.parse(mountEl.dataset.areas || '[]');
    const routes = JSON.parse(mountEl.dataset.routes || '[]');

    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const emptyWeeklyRoutes = () => ({
        1: null,
        2: null,
        3: null,
        4: null,
        5: null,
        6: null,
        7: null,
    });

    const weekDays = [
        { key: 1, label: 'Mon', dot: 'bg-sky-500', text: 'text-sky-600' },
        { key: 2, label: 'Tue', dot: 'bg-cyan-500', text: 'text-cyan-600' },
        { key: 3, label: 'Wed', dot: 'bg-emerald-500', text: 'text-emerald-600' },
        { key: 4, label: 'Thu', dot: 'bg-violet-500', text: 'text-violet-600' },
        { key: 5, label: 'Fri', dot: 'bg-amber-500', text: 'text-amber-600' },
        { key: 6, label: 'Sat', dot: 'bg-rose-500', text: 'text-rose-600' },
        { key: 7, label: 'Sun', dot: 'bg-zinc-400', text: 'text-zinc-500' },
    ];

    const defaultForm = () => ({
        id: null,
        name: '',
        email: '',
        phone: '',
        country_id: null,
        branch_id: null,
        password: '',
        password_confirmation: '',
        hire_date: new Date().toISOString().slice(0, 10),
        target_customers: 0,
        target_catalogs: 0,
        target_visits: 0,
        is_active: true,
        area_ids: [],
        weekly_routes: emptyWeeklyRoutes(),
    });
    const defaultPasswordVisibility = () => ({
    password: false,
    password_confirmation: false,
});

    const defaultStats = () => ({ total: 0, active: 0, inactive: 0 });

    const AVATAR_MAX_DIMENSION = 500;
    const AVATAR_MAX_SOURCE_SIZE = 8 * 1024 * 1024;

    function resizeImage(file, maxDimension = AVATAR_MAX_DIMENSION, quality = 0.85) {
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
                salesmen: [],
                stats: defaultStats(),
                loading: true,
                loadError: '',

                search: '',
                statusFilter: 'all',
                countryFilter: null,
                branchFilter: null,
                areaFilter: null,
                hireDateFrom: '',
                hireDateTo: '',
                sortKey: 'id',
                sortDir: 'desc',
                showAdvancedFilters: false,

                page: 1,
                perPage: 10,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                searchDebounce: null,
                passwordVisibility: defaultPasswordVisibility(),

                showModal: false,
                modalMode: 'create',
                form: defaultForm(),
                formErrors: {},
                saving: false,

                avatarFile: null,
                avatarPreview: '',
                avatarRemoved: false,
                avatarDragOver: false,
                avatarProcessing: false,

                deleting: false,

                toast: { show: false, message: '', type: 'success' },
                toastTimer: null,

                countries,
                branches,
                areas,
                routes,
                weekDays,

                expandedRows: new Set(),
            };
        },

        mounted() {
            this.fetchSalesmen();
        },

        computed: {
            activePercent() {
                if (!this.stats.total) return 0;
                return Math.round((this.stats.active / this.stats.total) * 100);
            },
            inactivePercent() {
                if (!this.stats.total) return 0;
                return Math.round((this.stats.inactive / this.stats.total) * 100);
            },
            avatarInitials() {
                return this.initialsFor(this.form.name);
            },
            activeFilterCount() {
                let count = 0;
                if (this.countryFilter) count += 1;
                if (this.branchFilter) count += 1;
                if (this.areaFilter) count += 1;
                if (this.hireDateFrom) count += 1;
                if (this.hireDateTo) count += 1;
                if (this.sortKey !== 'id' || this.sortDir !== 'desc') count += 1;
                return count;
            },
            filterBranches() {
                if (!this.countryFilter) {
                    return this.branches;
                }

                return this.branches.filter(
                    (branch) => Number(branch.country_id) === Number(this.countryFilter)
                );
            },
            filterAreas() {
                if (!this.branchFilter) {
                    return this.areas;
                }

                return this.areas.filter(
                    (area) => Number(area.branch_id) === Number(this.branchFilter)
                );
            },
            branchesForCountry() {
                if (!this.form.country_id) {
                    return [];
                }

                return this.branches.filter(
                    branch =>
                        Number(branch.country_id) === Number(this.form.country_id)
                );
            },
            routesForBranch() {
                if (!this.form.branch_id) {
                    return this.routes;
                }

                return this.routes.filter(
                    (route) => route.branch_id === this.form.branch_id && (route.is_active === undefined || route.is_active)
                );
            },
            areasForBranch() {
                if (!this.form.branch_id) {
                    return [];
                }

                return this.areas.filter(
                    (area) => Number(area.branch_id) === Number(this.form.branch_id) && (area.is_active === undefined || area.is_active)
                );
            },
            routesForArea() {
                if (!this.form.area_id) {
                    return this.routes;
                }

                return this.routes.filter(
                    (route) => route.area_id === this.form.area_id && (route.is_active === undefined || route.is_active)
                );
            },
        },

        watch: {
            countryFilter(next, prev) {
                if (next !== prev) {
                    if (this.branchFilter && !this.filterBranches.some((b) => Number(b.id) === Number(this.branchFilter))) {
                        this.branchFilter = null;
                    }

                    if (this.areaFilter && !this.filterAreas.some((area) => Number(area.id) === Number(this.areaFilter))) {
                        this.areaFilter = null;
                    }
                }
            },
            branchFilter(next, prev) {
                if (next !== prev && this.areaFilter) {
                    const allowedAreaIds = new Set(this.filterAreas.map((area) => Number(area.id)));
                    if (!allowedAreaIds.has(Number(this.areaFilter))) {
                        this.areaFilter = null;
                    }
                }
            },
            'form.country_id'(newCountry, oldCountry) {
                if (newCountry !== oldCountry) {
                    const branch = this.branches.find(b => b.id === this.form.branch_id);
                    if (!branch || Number(branch.country_id) !== Number(newCountry)) {
                        this.form.branch_id = null;
                    }
                }
            },
            'form.branch_id'(next, prev) {
                if (prev === undefined || next === prev) {
                    return;
                }

                const allowed = new Set(
                    this.routesForBranch.map((route) => route.id)
                );

                for (const day of [1, 2, 3, 4, 5, 6, 7]) {
                    const current = this.form.weekly_routes[day];
                    if (current && !allowed.has(current)) {
                        this.form.weekly_routes[day] = null;
                    }
                }

                if (Array.isArray(this.form.area_ids) && this.form.area_ids.length > 0) {
                    const allowedAreaIds = new Set(this.areasForBranch.map((a) => Number(a.id)));
                    this.form.area_ids = this.form.area_ids.filter((id) => allowedAreaIds.has(Number(id)));
                }
            },
        },

        methods: {
            initialsFor(name) {
                const trimmed = (name || '').trim();
                if (!trimmed) return '?';
                return trimmed
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((word) => word[0].toUpperCase())
                    .join('');
            },

            async fetchSalesmen() {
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

                if (this.countryFilter) params.set('country_id', this.countryFilter);
                if (this.branchFilter) params.set('branch_id', this.branchFilter);
                if (this.areaFilter) params.set('area_id', this.areaFilter);
                if (this.hireDateFrom) params.set('hire_date_from', this.hireDateFrom);
                if (this.hireDateTo) params.set('hire_date_to', this.hireDateTo);

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.salesmen = payload.data;
                    this.stats = payload.stats;
                    this.page = payload.current_page;
                    this.lastPage = payload.last_page;
                    this.total = payload.total;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;
                } catch (error) {
                    this.loadError = error.message || 'Unable to load salesmen.';
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchSalesmen();
                }, 350);
            },

            onCountryFilterChange() {
                if (this.branchFilter && !this.filterBranches.some((b) => Number(b.id) === Number(this.branchFilter))) {
                    this.branchFilter = null;
                }

                if (this.areaFilter && !this.filterAreas.some((area) => Number(area.id) === Number(this.areaFilter))) {
                    this.areaFilter = null;
                }

                this.onFilterChange();
            },

            onFilterChange() {
                this.page = 1;
                this.fetchSalesmen();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.countryFilter = null;
                this.branchFilter = null;
                this.areaFilter = null;
                this.hireDateFrom = '';
                this.hireDateTo = '';
                this.sortKey = 'id';
                this.sortDir = 'desc';
                this.page = 1;
                this.fetchSalesmen();
            },

            sortBy(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortKey = key;
                    this.sortDir = 'asc';
                }

                this.page = 1;
                this.fetchSalesmen();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchSalesmen();
            },

            openCreateModal() {
                this.modalMode = 'create';
                this.form = defaultForm();
                this.passwordVisibility = defaultPasswordVisibility();
                this.formErrors = {};
                this.resetAvatarState();
                this.showModal = true;
            },

            openEditModal(salesman) {
                this.modalMode = 'edit';
                const weekly = emptyWeeklyRoutes();
                const map = salesman.weekly_route_map || {};

                for (const day of [1, 2, 3, 4, 5, 6, 7]) {
                    weekly[day] = map[day] ?? map[String(day)] ?? null;
                }

                this.form = {
                    id: salesman.id,
                    name: salesman.user ? salesman.user.name : '',
                    email: salesman.user ? salesman.user.email : '',
                    phone: salesman.user ? salesman.user.phone : '',
                    country_id: salesman.country_id || null,
                    branch_id: salesman.branch_id || null,
                    password: '',
                    password_confirmation: '',
                    hire_date: salesman.hire_date,
                    target_customers: salesman.target_customers,
                    target_catalogs: salesman.target_catalogs,
                    target_visits: salesman.target_visits,
                    is_active: !!salesman.is_active,
                    area_ids: Array.isArray(salesman.area_ids) ? [...salesman.area_ids] : [],
                    weekly_routes: weekly,
                };
                this.formErrors = {};
                this.resetAvatarState();
                this.avatarPreview = (salesman.user && salesman.user.avatar_url) || '';
                this.showModal = true;
                this.passwordVisibility = defaultPasswordVisibility();
            },

            isAreaSelected(areaId) {
                return Array.isArray(this.form.area_ids) && this.form.area_ids.some((id) => Number(id) === Number(areaId));
            },

            toggleArea(areaId) {
                const idNum = Number(areaId);
                const current = Array.isArray(this.form.area_ids) ? [...this.form.area_ids] : [];
                const idx = current.findIndex((id) => Number(id) === idNum);

                if (idx >= 0) {
                    current.splice(idx, 1);
                } else {
                    current.push(idNum);
                }

                this.form.area_ids = current;
            },

            selectAllAreas() {
                this.form.area_ids = this.areasForBranch.map((area) => Number(area.id));
            },

            clearAreas() {
                this.form.area_ids = [];
            },

            copyMondayToWeekdays() {
                const mondayRoute = this.form.weekly_routes[1];
                for (const day of [2, 3, 4, 5]) {
                    this.form.weekly_routes[day] = mondayRoute;
                }
            },

            clearWeeklyRoutes() {
                this.form.weekly_routes = emptyWeeklyRoutes();
            },

            closeModal() {
                if (this.saving) return;
                this.showModal = false;
            },

            resetAvatarState() {
                this.avatarFile = null;
                this.avatarPreview = '';
                this.avatarRemoved = false;
                this.avatarDragOver = false;
                this.avatarProcessing = false;
            },

            onAvatarSelect(event) {
                const file = event.target.files && event.target.files[0];
                if (file) this.handleAvatarFile(file);
                event.target.value = '';
            },

            onAvatarDrop(event) {
                this.avatarDragOver = false;
                const file = event.dataTransfer.files && event.dataTransfer.files[0];
                if (file) this.handleAvatarFile(file);
            },

            async handleAvatarFile(file) {
                if (!file.type.startsWith('image/')) {
                    this.showToast('Please choose an image file.', 'error');
                    return;
                }

                if (file.size > AVATAR_MAX_SOURCE_SIZE) {
                    this.showToast('Image must be smaller than 8MB.', 'error');
                    return;
                }

                this.avatarProcessing = true;

                try {
                    const resized = await resizeImage(file);
                    this.avatarFile = resized;
                    this.avatarPreview = URL.createObjectURL(resized);
                    this.avatarRemoved = false;
                } catch (error) {
                    this.showToast(error.message || 'Unable to process that image.', 'error');
                } finally {
                    this.avatarProcessing = false;
                }
            },

            removeAvatar() {
                this.avatarFile = null;
                this.avatarPreview = '';
                this.avatarRemoved = true;
            },

            async submitForm() {
                this.saving = true;
                this.formErrors = {};

                const body = new FormData();
                body.append('name', this.form.name);
                body.append('email', this.form.email);
                body.append('phone', this.form.phone || '');
                body.append('country_id', this.form.country_id ?? '');
                body.append('branch_id', this.form.branch_id ?? '');
                body.append('password', this.form.password);
                body.append('password_confirmation', this.form.password_confirmation);
                body.append('hire_date', this.form.hire_date || '');
                body.append('target_customers', this.form.target_customers);
                body.append('target_catalogs', this.form.target_catalogs);
                body.append('target_visits', this.form.target_visits);
                body.append('is_active', this.form.is_active ? '1' : '0');

                for (const day of [1, 2, 3, 4, 5, 6, 7]) {
                    const routeId = this.form.weekly_routes[day];
                    body.append(
                        `weekly_routes[${day}]`,
                        routeId === null || routeId === undefined ? '' : String(routeId)
                    );
                }

                if (Array.isArray(this.form.area_ids)) {
                    for (const areaId of this.form.area_ids) {
                        body.append('area_ids[]', String(areaId));
                    }
                }

                if (this.avatarFile) {
                    body.append('avatar', this.avatarFile);
                } else if (this.modalMode === 'edit' && this.avatarRemoved) {
                    body.append('remove_avatar', '1');
                }

                try {
                    let payload;

                    if (this.modalMode === 'create') {
                        payload = await request(storeUrl, { method: 'POST', body });
                        this.showToast(`Salesman was added.`);
                        this.page = 1;
                    } else {
                        body.append('_method', 'PUT');
                        payload = await request(`${baseUrl}/${this.form.id}`, { method: 'POST', body });
                        this.showToast(`Salesman was updated.`);
                    }

                    this.showModal = false;
                    await this.fetchSalesmen();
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

            async toggleActive(salesman) {
                const previous = salesman.is_active;
                salesman.is_active = !previous;

                try {
                    await request(`${baseUrl}/${salesman.id}/toggle`, { method: 'PATCH' });
                    await this.fetchSalesmen();
                } catch (error) {
                    salesman.is_active = previous;
                    this.showToast(error.message || 'Unable to update status.', 'error');
                }
            },

            async confirmDelete(salesman) {
                const confirmed = await confirmDelete({
                    title: 'Delete salesman?',
                    text: `This will remove the salesman from the list.`,
                });

                if (!confirmed) return;

                this.deleting = true;

                try {
                    await request(`${baseUrl}/${salesman.id}`, { method: 'DELETE' });
                    this.showToast(`Salesman was deleted.`);

                    if (this.salesmen.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }

                    await this.fetchSalesmen();
                } catch (error) {
                    this.showToast(error.message || 'Unable to delete salesman.', 'error');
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
