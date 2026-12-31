import { createApp } from "vue";
import { confirmDelete } from "./confirm";

const mountEl = document.getElementById("activity-logs-app");

if (mountEl) {
    const dataUrl = mountEl.dataset.dataUrl;
    const showUrlTemplate = mountEl.dataset.showUrlTemplate || "";
    const purgeUrl = mountEl.dataset.purgeUrl || "";
    const canDelete = mountEl.dataset.canDelete === "1";
    const branches = JSON.parse(mountEl.dataset.branches || "[]");
    const users = JSON.parse(mountEl.dataset.users || "[]");
    const filterOptions = JSON.parse(mountEl.dataset.filterOptions || "{}");

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    const defaultStats = () => ({
        total: 0,
        today: 0,
        web: 0,
        api: 0,
        failed: 0,
        success: 0,
    });

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrfToken,
                "X-Requested-With": "XMLHttpRequest",
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = payload.errors
                ? Object.values(payload.errors).flat()[0]
                : null;
            const error = new Error(firstError || payload.message || "Something went wrong.");
            error.status = response.status;
            error.errors = payload.errors || {};
            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            return {
                logs: [],
                branches,
                users,
                canDelete,
                logNameOptions: filterOptions.log_names || [],
                eventOptions: filterOptions.events || [],
                sourceOptions: filterOptions.sources || ["web", "api"],
                stats: defaultStats(),
                loading: true,
                loadError: "",

                search: "",
                sourceFilter: "",
                logNameFilter: "",
                eventFilter: "",
                statusFilter: "",
                userFilter: null,
                branchFilter: null,
                deviceFilter: "",
                platformFilter: "",
                dateFrom: "",
                dateTo: "",
                onlyFailed: false,
                showAdvancedFilters: false,
                searchDebounce: null,

                page: 1,
                perPage: 15,
                lastPage: 1,
                total: 0,
                from: 0,
                to: 0,

                selectedIds: [],

                detailOpen: false,
                detailLoading: false,
                detail: null,

                purgeOpen: false,
                purgeMode: "older_than",
                purgeOlderThanDays: 90,
                purgeConfirm: "",
                purgeError: "",
                purging: false,
            };
        },

        mounted() {
            this.fetchLogs();
        },

        computed: {
            activeFilterCount() {
                let count = 0;
                if (this.userFilter) count += 1;
                if (this.branchFilter) count += 1;
                if (this.statusFilter) count += 1;
                if (this.deviceFilter) count += 1;
                if (this.platformFilter) count += 1;
                if (this.dateFrom) count += 1;
                if (this.dateTo) count += 1;
                return count;
            },

            visiblePages() {
                if (this.lastPage <= 7) {
                    return Array.from({ length: this.lastPage }, (_, i) => i + 1);
                }

                let start = Math.max(1, this.page - 3);
                let end = Math.min(this.lastPage, start + 6);
                start = Math.max(1, end - 6);

                return Array.from({ length: end - start + 1 }, (_, i) => start + i);
            },

            allPageSelected() {
                if (!this.logs.length) return false;
                return this.logs.every((log) => this.selectedIds.includes(log.id));
            },

            canSubmitPurge() {
                if (this.purgeMode === "selected") {
                    return this.selectedIds.length > 0;
                }
                if (this.purgeMode === "older_than") {
                    return Number(this.purgeOlderThanDays) >= 1;
                }
                if (this.purgeMode === "filtered" || this.purgeMode === "all") {
                    return this.purgeConfirm === "DELETE";
                }
                return false;
            },
        },

        methods: {
            currentFilterPayload() {
                return {
                    search: this.search || null,
                    source: this.sourceFilter || null,
                    log_name: this.logNameFilter || null,
                    event: this.eventFilter || null,
                    status: this.statusFilter || null,
                    user_id: this.userFilter || null,
                    branch_id: this.branchFilter || null,
                    device_type: this.deviceFilter || null,
                    platform: this.platformFilter || null,
                    date_from: this.dateFrom || null,
                    date_to: this.dateTo || null,
                    only_failed: this.onlyFailed || false,
                };
            },

            async fetchLogs() {
                this.loading = true;
                this.loadError = "";

                const params = new URLSearchParams({
                    search: this.search,
                    sort_by: "created_at",
                    sort_dir: "desc",
                    per_page: this.perPage,
                    page: this.page,
                });

                if (this.sourceFilter) params.set("source", this.sourceFilter);
                if (this.logNameFilter) params.set("log_name", this.logNameFilter);
                if (this.eventFilter) params.set("event", this.eventFilter);
                if (this.statusFilter) params.set("status", this.statusFilter);
                if (this.userFilter) params.set("user_id", this.userFilter);
                if (this.branchFilter) params.set("branch_id", this.branchFilter);
                if (this.deviceFilter) params.set("device_type", this.deviceFilter);
                if (this.platformFilter) params.set("platform", this.platformFilter);
                if (this.dateFrom) params.set("date_from", this.dateFrom);
                if (this.dateTo) params.set("date_to", this.dateTo);
                if (this.onlyFailed) params.set("only_failed", "1");

                try {
                    const payload = await request(`${dataUrl}?${params.toString()}`);
                    this.logs = payload.data || [];
                    this.stats = { ...defaultStats(), ...(payload.stats || {}) };
                    this.page = payload.current_page || 1;
                    this.lastPage = payload.last_page || 1;
                    this.total = payload.total || 0;
                    this.from = payload.from ?? 0;
                    this.to = payload.to ?? 0;

                    // Drop selections that are no longer on the current result set page ids still ok to keep across pages.
                    if (payload.filter_options) {
                        this.logNameOptions = payload.filter_options.log_names || this.logNameOptions;
                        this.eventOptions = payload.filter_options.events || this.eventOptions;
                        this.sourceOptions = payload.filter_options.sources || this.sourceOptions;
                    }
                } catch (error) {
                    this.loadError = error.message || "Unable to load activity logs.";
                } finally {
                    this.loading = false;
                }
            },

            onSearchInput() {
                clearTimeout(this.searchDebounce);
                this.searchDebounce = setTimeout(() => {
                    this.page = 1;
                    this.fetchLogs();
                }, 350);
            },

            onFilterChange() {
                this.page = 1;
                this.fetchLogs();
            },

            toggleAdvancedFilters() {
                this.showAdvancedFilters = !this.showAdvancedFilters;
            },

            clearAdvancedFilters() {
                this.userFilter = null;
                this.branchFilter = null;
                this.statusFilter = "";
                this.deviceFilter = "";
                this.platformFilter = "";
                this.dateFrom = "";
                this.dateTo = "";
                this.page = 1;
                this.fetchLogs();
            },

            goToPage(page) {
                if (page < 1 || page > this.lastPage || page === this.page) return;
                this.page = page;
                this.fetchLogs();
            },

            toggleSelectAllPage(event) {
                const checked = event.target.checked;
                const pageIds = this.logs.map((log) => log.id);
                if (checked) {
                    this.selectedIds = Array.from(new Set([...this.selectedIds, ...pageIds]));
                } else {
                    this.selectedIds = this.selectedIds.filter((id) => !pageIds.includes(id));
                }
            },

            sourceLabel(source) {
                if (source === "api") return "API";
                if (source === "web") return "Web";
                if (source === "system") return "System";
                return source || "—";
            },

            sourceBadgeClass(source) {
                if (source === "api") return "bg-amber-50 text-amber-700";
                if (source === "web") return "bg-violet-50 text-violet-700";
                return "bg-zinc-100 text-zinc-600";
            },

            async openDetail(log) {
                this.detailOpen = true;
                this.detailLoading = true;
                this.detail = log;

                try {
                    const url = showUrlTemplate.replace("__ID__", log.id);
                    const payload = await request(url);
                    this.detail = payload.data || log;
                } catch {
                    this.detail = log;
                } finally {
                    this.detailLoading = false;
                }
            },

            closeDetail() {
                this.detailOpen = false;
                this.detail = null;
            },

            formatProperties(properties) {
                try {
                    return JSON.stringify(properties, null, 2);
                } catch {
                    return String(properties);
                }
            },

            openPurgeModal() {
                this.purgeOpen = true;
                this.purgeError = "";
                this.purgeConfirm = "";
                this.purgeMode = this.selectedIds.length ? "selected" : "older_than";
            },

            closePurgeModal() {
                this.purgeOpen = false;
                this.purgeError = "";
                this.purgeConfirm = "";
            },

            async deleteOne(log) {
                if (!this.canDelete || !log?.id) return;

                const confirmed = await confirmDelete({
                    title: "Permanently delete log?",
                    text: "This removes the activity log from the database forever. This cannot be undone.",
                    confirmText: "Delete permanently",
                });

                if (!confirmed) return;

                this.purging = true;
                try {
                    const url = showUrlTemplate.replace("__ID__", log.id);
                    await request(url, { method: "DELETE" });
                    this.selectedIds = this.selectedIds.filter((id) => id !== log.id);
                    if (this.detail?.id === log.id) {
                        this.closeDetail();
                    }
                    if (this.logs.length === 1 && this.page > 1) {
                        this.page -= 1;
                    }
                    await this.fetchLogs();
                } catch (error) {
                    alert(error.message || "Unable to delete activity log.");
                } finally {
                    this.purging = false;
                }
            },

            async deleteSelected() {
                if (!this.canDelete || this.selectedIds.length === 0) return;

                const confirmed = await confirmDelete({
                    title: "Permanently delete selected logs?",
                    text: `This will permanently remove <strong>${this.selectedIds.length}</strong> activity log(s) from the database.`,
                    confirmText: "Delete permanently",
                });

                if (!confirmed) return;

                this.purging = true;
                try {
                    await request(purgeUrl, {
                        method: "DELETE",
                        body: JSON.stringify({
                            mode: "selected",
                            ids: this.selectedIds,
                        }),
                    });
                    this.selectedIds = [];
                    await this.fetchLogs();
                } catch (error) {
                    alert(error.message || "Unable to delete selected logs.");
                } finally {
                    this.purging = false;
                }
            },

            async runPurge() {
                if (!this.canDelete || !this.canSubmitPurge) return;

                const labels = {
                    older_than: `logs older than ${this.purgeOlderThanDays} days`,
                    filtered: "all logs matching current filters",
                    selected: `${this.selectedIds.length} selected log(s)`,
                    all: "ALL activity logs in your scope",
                };

                const confirmed = await confirmDelete({
                    title: "Confirm permanent purge?",
                    text: `This will permanently remove <strong>${labels[this.purgeMode] || "logs"}</strong>. This cannot be undone.`,
                    confirmText: "Purge permanently",
                });

                if (!confirmed) return;

                this.purging = true;
                this.purgeError = "";

                const body = { mode: this.purgeMode };

                if (this.purgeMode === "selected") {
                    body.ids = this.selectedIds;
                } else if (this.purgeMode === "older_than") {
                    body.older_than_days = this.purgeOlderThanDays;
                } else if (this.purgeMode === "filtered") {
                    Object.assign(body, this.currentFilterPayload());
                    body.confirm = this.purgeConfirm;
                } else if (this.purgeMode === "all") {
                    body.confirm = this.purgeConfirm;
                }

                try {
                    await request(purgeUrl, {
                        method: "DELETE",
                        body: JSON.stringify(body),
                    });
                    this.selectedIds = [];
                    this.closePurgeModal();
                    this.page = 1;
                    await this.fetchLogs();
                } catch (error) {
                    this.purgeError = error.message || "Unable to purge activity logs.";
                } finally {
                    this.purging = false;
                }
            },
        },
    }).mount(mountEl);
}
