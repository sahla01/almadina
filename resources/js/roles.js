import { createApp } from 'vue';
import { confirmDelete } from './confirm';

const mountEl = document.getElementById('roles-app');

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const storeUrl = mountEl.dataset.storeUrl;
    const baseUrl = mountEl.dataset.baseUrl;
    const modulesConfig = JSON.parse(mountEl.dataset.modules || '{}');
    const dashboardWidgets = JSON.parse(mountEl.dataset.dashboardWidgets || '{}');
    const canCreate = mountEl.dataset.canCreate === '1';
    const canUpdate = mountEl.dataset.canUpdate === '1';
    const canDelete = mountEl.dataset.canDelete === '1';
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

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
                roles: [],
                permissions: [],
                stats: { total: 0, system: 0, custom: 0, active: 0 },
                modulesConfig,
                dashboardWidgets,
                canCreate,
                canUpdate,
                canDelete,
                loading: true,
                loadError: '',
                selectedRole: null,
                form: {
                    name: '',
                    description: '',
                    permission_ids: [],
                    dashboard_widgets: [],
                },
                saving: false,
                showCreateModal: false,
                creating: false,
                createForm: { name: '', description: '', clone_from_role_id: null },
                createErrors: {},
                toast: null,
                toastTimer: null,
            };
        },
        computed: {
            matrixRows() {
                const byModule = {};
                this.permissions.forEach((p) => {
                    if (!byModule[p.module]) {
                        byModule[p.module] = {};
                    }
                    byModule[p.module][p.action] = p;
                });

                return Object.entries(this.modulesConfig).map(([module, meta]) => ({
                    module,
                    label: meta.label || module,
                    actions: byModule[module] || {},
                }));
            },
        },
        mounted() {
            this.fetchData();
        },
        methods: {
            showToast(message, type = 'success') {
                this.toast = { message, type };
                if (this.toastTimer) {
                    clearTimeout(this.toastTimer);
                }
                this.toastTimer = setTimeout(() => {
                    this.toast = null;
                }, 3200);
            },
            async fetchData() {
                this.loading = true;
                this.loadError = '';
                try {
                    const payload = await request(dataUrl);
                    this.roles = payload.data || [];
                    this.stats = payload.stats || this.stats;
                    this.permissions = payload.permissions || [];
                    if (payload.modules) {
                        this.modulesConfig = payload.modules;
                    }
                    if (payload.dashboard_widgets) {
                        this.dashboardWidgets = payload.dashboard_widgets;
                    }

                    if (this.selectedRole) {
                        const refreshed = this.roles.find((r) => r.id === this.selectedRole.id);
                        if (refreshed) {
                            this.selectRole(refreshed);
                        } else {
                            this.selectedRole = null;
                        }
                    }
                } catch (e) {
                    this.loadError = e.message || 'Failed to load roles.';
                } finally {
                    this.loading = false;
                }
            },
            normalizeDashboardWidgets(widgets) {
                const allowed = Object.keys(this.dashboardWidgets);

                if (allowed.length === 0) {
                    return [];
                }

                const normalized = (widgets || []).filter((widget) => allowed.includes(widget));

                return normalized.length > 0 ? normalized : [allowed[0]];
            },
            selectRole(role) {
                this.selectedRole = role;
                this.form = {
                    name: role.name,
                    description: role.description || '',
                    permission_ids: [...(role.permission_ids || [])],
                    dashboard_widgets: this.normalizeDashboardWidgets(role.dashboard_widgets),
                };
            },
            togglePermission(id) {
                if (!this.canUpdate || this.selectedRole?.is_super_admin) {
                    return;
                }
                const idx = this.form.permission_ids.indexOf(id);
                if (idx >= 0) {
                    this.form.permission_ids.splice(idx, 1);
                } else {
                    this.form.permission_ids.push(id);
                }
            },
            toggleModuleAll(row) {
                const ids = Object.values(row.actions).map((p) => p.id);
                const allOn = ids.every((id) => this.form.permission_ids.includes(id));
                if (allOn) {
                    this.form.permission_ids = this.form.permission_ids.filter((id) => !ids.includes(id));
                } else {
                    ids.forEach((id) => {
                        if (!this.form.permission_ids.includes(id)) {
                            this.form.permission_ids.push(id);
                        }
                    });
                }
            },
            selectAllPermissions() {
                this.form.permission_ids = this.permissions.map((p) => p.id);
            },
            clearAllPermissions() {
                this.form.permission_ids = [];
            },
            toggleWidget(key) {
                if (!this.canUpdate) {
                    return;
                }
                const idx = this.form.dashboard_widgets.indexOf(key);
                if (idx >= 0) {
                    if (this.form.dashboard_widgets.length === 1) {
                        return;
                    }
                    this.form.dashboard_widgets.splice(idx, 1);
                } else {
                    this.form.dashboard_widgets.push(key);
                }
            },
            selectAllWidgets() {
                this.form.dashboard_widgets = Object.keys(this.dashboardWidgets);
            },
            async saveRole() {
                if (!this.selectedRole || !this.canUpdate) {
                    return;
                }
                this.saving = true;
                try {
                    const payload = await request(`${baseUrl}/${this.selectedRole.id}`, {
                        method: 'PUT',
                        body: JSON.stringify({
                            name: this.form.name,
                            description: this.form.description,
                            permission_ids: this.form.permission_ids,
                            dashboard_widgets: this.form.dashboard_widgets,
                        }),
                    });
                    this.showToast('Role updated successfully.');
                    await this.fetchData();
                    if (payload.data) {
                        this.selectRole(payload.data);
                    }
                } catch (e) {
                    this.showToast(e.message || 'Failed to save role.', 'error');
                } finally {
                    this.saving = false;
                }
            },
            async toggleRole() {
                if (!this.selectedRole || !this.canUpdate) {
                    return;
                }
                try {
                    const payload = await request(`${baseUrl}/${this.selectedRole.id}/toggle`, {
                        method: 'PATCH',
                    });
                    this.showToast(payload.data?.is_active ? 'Role activated.' : 'Role deactivated.');
                    await this.fetchData();
                } catch (e) {
                    this.showToast(e.message || 'Failed to toggle role.', 'error');
                }
            },
            async deleteRole() {
                if (!this.selectedRole || !this.canDelete || this.selectedRole.is_system) {
                    return;
                }
                const ok = await confirmDelete({
                    title: 'Delete role?',
                    text: `Delete “${this.selectedRole.name}”? This cannot be undone.`,
                });
                if (!ok) {
                    return;
                }
                try {
                    await request(`${baseUrl}/${this.selectedRole.id}`, { method: 'DELETE' });
                    this.showToast('Role deleted.');
                    this.selectedRole = null;
                    await this.fetchData();
                } catch (e) {
                    this.showToast(e.message || 'Failed to delete role.', 'error');
                }
            },
            openCreateModal() {
                this.createForm = { name: '', description: '', clone_from_role_id: null };
                this.createErrors = {};
                this.showCreateModal = true;
            },
            closeCreateModal() {
                this.showCreateModal = false;
            },
            async createRole() {
                this.creating = true;
                this.createErrors = {};
                try {
                    const payload = await request(storeUrl, {
                        method: 'POST',
                        body: JSON.stringify(this.createForm),
                    });
                    this.showCreateModal = false;
                    this.showToast('Role created.');
                    await this.fetchData();
                    if (payload.data) {
                        this.selectRole(payload.data);
                    }
                } catch (e) {
                    this.createErrors = e.errors || {};
                    this.showToast(e.message || 'Failed to create role.', 'error');
                } finally {
                    this.creating = false;
                }
            },
        },
    }).mount(mountEl);
}
