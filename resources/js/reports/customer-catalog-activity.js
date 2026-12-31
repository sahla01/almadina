import { createApp } from 'vue';

const mountEl = document.getElementById('customer-catalog-activity-app');

if (mountEl) {
    const endpoint = mountEl.dataset.endpoint;
    const handoverUrl = mountEl.dataset.handoverUrl;
    const reportKind = mountEl.dataset.kind || 'damage';
    const branches = JSON.parse(mountEl.dataset.branches || '[]');
    const catalogs = JSON.parse(mountEl.dataset.catalogs || '[]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    createApp({
        data() {
            const urlParams = new URLSearchParams(window.location.search);
            const initialSearch = urlParams.get('search') || '';
            const initialTab = urlParams.get('kind') || (reportKind === 'return' ? 'return' : 'damage');

            return {
                branches,
                catalogs,
                tabs: [
                    { key: 'damage', label: 'Damage & Loss' },
                    { key: 'return', label: 'Customer Returns' },
                    { key: 'godown-return', label: 'Godown Returns' },
                ],
                activeTab: initialTab,
                filters: {
                    search: initialSearch,
                    branch_id: urlParams.get('branch_id') || '',
                    catalog_id: urlParams.get('catalog_id') || '',
                    date_from: '',
                    date_to: '',
                    type: '',
                    status: '',
                },
                records: [],
                totals: {},
                pagination: {},
                loading: true,
                loadError: '',
                previewImage: '',
                searchTimer: null,
            };
        },

        mounted() {
            this.fetchData();
        },

        methods: {
            async fetchData() {
                this.loading = true;
                this.loadError = '';

                const params = new URLSearchParams({
                    kind: this.activeTab,
                    per_page: '15',
                });

                Object.entries(this.filters).forEach(([key, value]) => {
                    if (value) params.set(key, value);
                });

                if (this.pagination.current_page) {
                    params.set('page', String(this.pagination.current_page));
                }

                try {
                    const response = await fetch(`${endpoint}?${params.toString()}`, {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const payload = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        throw new Error(payload.message || 'Unable to load catalog activity report.');
                    }

                    this.records = payload.data?.data || [];
                    this.pagination = payload.data || {};
                    this.totals = payload.totals || {};
                } catch (error) {
                    this.loadError = error.message;
                } finally {
                    this.loading = false;
                }
            },

            async confirmHandover(record) {
                try {
                    const response = await fetch(`${handoverUrl}/${record.id}/handover`, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const payload = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        throw new Error(payload.message || 'Unable to confirm damage handover.');
                    }

                    Object.assign(record, payload.result);
                } catch (error) {
                    this.loadError = error.message;
                }
            },

            selectTab(tab) {
                if (this.activeTab === tab) return;
                this.activeTab = tab;
                this.pagination = {};
                this.fetchData();
            },

            onSearchInput() {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => {
                    this.pagination = {};
                    this.fetchData();
                }, 300);
            },

            onFilterChange() {
                this.pagination = {};
                this.fetchData();
            },

            resetFilters() {
                this.filters = {
                    search: '',
                    branch_id: '',
                    catalog_id: '',
                    date_from: '',
                    date_to: '',
                    type: '',
                    status: '',
                };
                this.pagination = {};
                this.fetchData();
            },

            goToPage(page) {
                if (page < 1 || page > this.pagination.last_page) return;
                this.pagination.current_page = page;
                this.fetchData();
            },

            customerName(customer) {
                return customer?.shop_name || customer?.name || '—';
            },

            formatDate(value) {
                if (!value) return '—';
                const date = new Date(value);
                return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString();
            },

            showImage(url) {
                this.previewImage = url;
            },

            exportReport(format) {
                const params = new URLSearchParams({
                    kind: this.activeTab,
                });
                Object.entries(this.filters).forEach(([key, value]) => {
                    if (value) params.set(key, value);
                });
                params.set('export', format);
                window.location.href = `${window.location.pathname}?${params.toString()}`;
            },
        },
    }).mount(mountEl);
}
