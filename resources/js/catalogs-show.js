import { createApp } from 'vue';

const mountEl = document.getElementById('catalog-show-app');

if (mountEl) {
    const parseArray = (value) => {
        const parsed = JSON.parse(value || '[]');

        return Array.isArray(parsed) ? parsed : [];
    };
    const salesmen = parseArray(mountEl.dataset.salesmen);
    const batches = parseArray(mountEl.dataset.batches);
    const allocations = parseArray(mountEl.dataset.allocations);
    const customerSummary = parseArray(mountEl.dataset.customerCatalogSummary);
    const customersWithoutCatalog = parseArray(mountEl.dataset.customersWithoutCatalog);
    const dispatchHistory = parseArray(mountEl.dataset.dispatchHistory);
    const damageReturnHistory = parseArray(mountEl.dataset.damageReturnHistory);
    const catalogCode = mountEl.dataset.catalogCode || 'catalog';

    const urlParams = new URLSearchParams(window.location.search);
    const selectedBranchId = urlParams.get('branch_id') || mountEl.dataset.selectedBranchId || '';

    createApp({
        data() {
            return {
                catalogCode,
                selectedBranchId,
                salesmen,
                batches,
                allocations,
                customerSummary,
                customersWithoutCatalog,
                dispatchHistory,
                damageReturnHistory,
                dispatchPage: 1,
                dispatchPerPage: 10,
                damageReturnPage: 1,
                damageReturnPerPage: 10,
                customerSummarySearch: '',
                customerSummaryPage: 1,
                customerSummaryPerPage: 5,
                customersWithoutCatalogSearch: '',
                customersWithoutCatalogPage: 1,
                customersWithoutCatalogPerPage: 5,
                salesmanSearch: '',
                stockFilter: 'all',
                sortBy: 'remaining',
                sortDir: 'desc',
                allocationSearch: '',
                allocationStatusFilter: 'all',
                allocationStockFilter: 'all',
                allocationSortBy: 'quantity',
                allocationSortDir: 'desc',
            };
        },

        computed: {
            remainingCount() {
                return this.salesmen.filter((row) => row.remaining > 0).length;
            },

            depletedCount() {
                return this.salesmen.filter((row) => row.remaining <= 0).length;
            },

            filteredSalesmen() {
                const q = this.salesmanSearch.trim().toLowerCase();

                let rows = this.salesmen.filter((row) => {
                    if (this.stockFilter === 'remaining' && row.remaining <= 0) {
                        return false;
                    }
                    if (this.stockFilter === 'empty' && row.remaining > 0) {
                        return false;
                    }
                    if (!q) {
                        return true;
                    }

                    return [row.name, row.employee_code, row.branch]
                        .filter(Boolean)
                        .some((value) => String(value).toLowerCase().includes(q));
                });

                const dir = this.sortDir === 'asc' ? 1 : -1;
                const key = this.sortBy;

                rows = [...rows].sort((a, b) => {
                    const av = a[key] ?? 0;
                    const bv = b[key] ?? 0;

                    if (typeof av === 'string' || typeof bv === 'string') {
                        return String(av).localeCompare(String(bv)) * dir;
                    }

                    return (av - bv) * dir;
                });

                return rows;
            },

            allocationsQtyTotal() {
                return this.allocations.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0);
            },

            allocationRemainingCount() {
                return this.allocations.filter((row) => row.remaining > 0).length;
            },

            allocationDepletedCount() {
                return this.allocations.filter((row) => row.remaining <= 0).length;
            },

            filteredAllocations() {
                const q = this.allocationSearch.trim().toLowerCase();

                let rows = this.allocations.filter((row) => {
                    if (this.allocationStatusFilter !== 'all' && row.status !== this.allocationStatusFilter) {
                        return false;
                    }
                    if (this.allocationStockFilter === 'remaining' && row.remaining <= 0) {
                        return false;
                    }
                    if (this.allocationStockFilter === 'empty' && row.remaining > 0) {
                        return false;
                    }
                    if (!q) {
                        return true;
                    }

                    return [
                        row.code,
                        row.salesman,
                        row.employee_code,
                        row.batch_number,
                        row.branch,
                        row.batch_branch,
                    ]
                        .filter(Boolean)
                        .some((value) => String(value).toLowerCase().includes(q));
                });

                const dir = this.allocationSortDir === 'asc' ? 1 : -1;
                const key = this.allocationSortBy;

                rows = [...rows].sort((a, b) => {
                    const av = a[key] ?? 0;
                    const bv = b[key] ?? 0;

                    if (typeof av === 'string' || typeof bv === 'string') {
                        return String(av).localeCompare(String(bv)) * dir;
                    }

                    return (av - bv) * dir;
                });

                return rows;
            },

            filteredCustomerSummary() {
                const q = this.customerSummarySearch.trim().toLowerCase();

                if (!q) {
                    return this.customerSummary;
                }

                return this.customerSummary.filter((item) => {
                    return [item.shop_name, item.customer_name, item.customer_code, item.salesman_name]
                        .filter(Boolean)
                        .some((val) => String(val).toLowerCase().includes(q));
                });
            },

            customerSummaryTotalPages() {
                return Math.max(1, Math.ceil(this.filteredCustomerSummary.length / this.customerSummaryPerPage));
            },

            paginatedCustomerSummary() {
                const start = (this.customerSummaryPage - 1) * this.customerSummaryPerPage;
                return this.filteredCustomerSummary.slice(start, start + this.customerSummaryPerPage);
            },

            customerSummaryTotalCount() {
                return this.filteredCustomerSummary.reduce((sum, item) => sum + (Number(item.count) || 0), 0);
            },

            filteredCustomersWithoutCatalog() {
                const q = this.customersWithoutCatalogSearch.trim().toLowerCase();

                if (!q) {
                    return this.customersWithoutCatalog;
                }

                return this.customersWithoutCatalog.filter((item) => {
                    return [item.shop_name, item.customer_name, item.customer_code, item.salesman_name, item.phone]
                        .filter(Boolean)
                        .some((val) => String(val).toLowerCase().includes(q));
                });
            },

            customersWithoutCatalogTotalPages() {
                return Math.max(1, Math.ceil(this.filteredCustomersWithoutCatalog.length / this.customersWithoutCatalogPerPage));
            },

            paginatedCustomersWithoutCatalog() {
                const start = (this.customersWithoutCatalogPage - 1) * this.customersWithoutCatalogPerPage;
                return this.filteredCustomersWithoutCatalog.slice(start, start + this.customersWithoutCatalogPerPage);
            },

            dispatchTotalPages() {
                return Math.max(1, Math.ceil(this.dispatchHistory.length / this.dispatchPerPage));
            },

            paginatedDispatches() {
                const start = (this.dispatchPage - 1) * this.dispatchPerPage;
                return this.dispatchHistory.slice(start, start + this.dispatchPerPage);
            },

            dispatchPaginationPages() {
                return this.getPaginationPages(this.dispatchPage, this.dispatchTotalPages);
            },

            damageReturnTotalPages() {
                return Math.max(1, Math.ceil(this.damageReturnHistory.length / this.damageReturnPerPage));
            },

            paginatedDamageReturns() {
                const start = (this.damageReturnPage - 1) * this.damageReturnPerPage;
                return this.damageReturnHistory.slice(start, start + this.damageReturnPerPage);
            },

            damageReturnPaginationPages() {
                return this.getPaginationPages(this.damageReturnPage, this.damageReturnTotalPages);
            },
        },

        methods: {
            goToDispatchPage(p) {
                if (p >= 1 && p <= this.dispatchTotalPages) {
                    this.dispatchPage = p;
                }
            },

            goToDamageReturnPage(p) {
                if (p >= 1 && p <= this.damageReturnTotalPages) {
                    this.damageReturnPage = p;
                }
            },

            getPaginationPages(currentPage, totalPages) {
                if (totalPages <= 7) {
                    return Array.from({ length: totalPages }, (_, i) => i + 1);
                }
                if (currentPage <= 4) {
                    return [1, 2, 3, 4, 5, '...', totalPages];
                }
                if (currentPage >= totalPages - 3) {
                    return [1, '...', totalPages - 4, totalPages - 3, totalPages - 2, totalPages - 1, totalPages];
                }
                return [1, '...', currentPage - 1, currentPage, currentPage + 1, '...', totalPages];
            },

            goToCustomerSummaryPage(p) {
                if (p >= 1 && p <= this.customerSummaryTotalPages) {
                    this.customerSummaryPage = p;
                }
            },

            goToCustomersWithoutCatalogPage(p) {
                if (p >= 1 && p <= this.customersWithoutCatalogTotalPages) {
                    this.customersWithoutCatalogPage = p;
                }
            },

            formatDate(dateValue) {
                if (!dateValue || dateValue === '—') {
                    return '—';
                }

                const date = new Date(
                    typeof dateValue === 'string' ? dateValue.replace(' ', 'T') : dateValue
                );
                if (Number.isNaN(date.getTime())) {
                    return dateValue;
                }

                return date.toLocaleDateString('en-GB', {
                    day: '2-digit',
                    month: 'short',
                    year: 'numeric',
                });
            },

            formatDispatchDate(dateValue) {
                return this.formatDate(dateValue);
            },

            formatTime(dateValue) {
                if (!dateValue || dateValue === '—') {
                    return '';
                }

                const date = new Date(
                    typeof dateValue === 'string' ? dateValue.replace(' ', 'T') : dateValue
                );
                if (Number.isNaN(date.getTime())) {
                    return '';
                }

                return date.toLocaleTimeString('en-IN', {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true,
                });
            },
            toggleSort(column) {
                if (this.sortBy === column) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.sortBy = column;
                    this.sortDir = 'desc';
                }
            },

            toggleAllocationSort(column) {
                if (this.allocationSortBy === column) {
                    this.allocationSortDir = this.allocationSortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    this.allocationSortBy = column;
                    this.allocationSortDir = 'desc';
                }
            },

            formatNumber(value) {
                return new Intl.NumberFormat().format(Number(value) || 0);
            },

            initials(name) {
                if (!name || name === '—') {
                    return '?';
                }

                return String(name)
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((part) => part.charAt(0).toUpperCase())
                    .join('');
            },

            batchBarWidth(batch) {
                const total = Number(batch.available_stock) || 0;
                if (total <= 0) {
                    return 0;
                }

                return Math.min(100, ((Number(batch.allocated_stock) || 0) / total) * 100);
            },

            onBranchChange(event) {
                const branchId = this.selectedBranchId || (event && event.target ? event.target.value : '');
                const url = new URL(window.location.href);
                if (branchId) {
                    url.searchParams.set('branch_id', branchId);
                } else {
                    url.searchParams.delete('branch_id');
                }
                window.location.href = url.toString();
            },

            downloadCsv(filename, headers, rows) {
                const escape = (val) => {
                    if (val === null || val === undefined) return '""';
                    const str = String(val).replace(/"/g, '""');
                    return `"${str}"`;
                };

                const csvContent = '\uFEFF' + [
                    headers.map(escape).join(','),
                    ...rows.map(row => row.map(escape).join(','))
                ].join('\r\n');

                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', filename);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            },

            exportCustomerSummaryExcel() {
                const dateStr = new Date().toISOString().slice(0, 10);
                const filename = `${this.catalogCode || 'catalog'}_customer_catalog_summary_${dateStr}.csv`;
                const headers = [
                    'Customer Code',
                    'Shop Name',
                    'Customer Name',
                    'Salesman',
                    'Dispatched Quantity',
                    // 'Opening Stock Quantity',
                    // 'Total Holding Quantity',
                ];

                const items = this.filteredCustomerSummary;
                const rows = items.map((item) => [
                    item.customer_code || '—',
                    item.shop_name || '—',
                    item.customer_name || '—',
                    item.salesman_name || '—',
                    item.dispatch_quantity ?? 0,
                    // item.opening_stock_quantity ?? 0,
                    // item.count ?? 0,
                ]);

                this.downloadCsv(filename, headers, rows);
            },

            exportCustomersWithoutCatalogExcel() {
                const dateStr = new Date().toISOString().slice(0, 10);
                const filename = `${this.catalogCode || 'catalog'}_customers_without_this_catalog_${dateStr}.csv`;
                const headers = [
                    'Customer Code',
                    'Shop Name',
                    'Customer Name',
                    'Phone',
                    'Assigned Salesman',
                ];

                const items = this.filteredCustomersWithoutCatalog;
                const rows = items.map((item) => [
                    item.customer_code || '—',
                    item.shop_name || '—',
                    item.customer_name || '—',
                    item.phone || '—',
                    item.salesman_name || '—',
                ]);

                this.downloadCsv(filename, headers, rows);
            },
        },
    }).mount(mountEl);

    document.addEventListener('change', (e) => {
        if (e.target && e.target.id === 'catalogBranchFilter') {
            const branchId = e.target.value;
            const url = new URL(window.location.href);
            if (branchId) {
                url.searchParams.set('branch_id', branchId);
            } else {
                url.searchParams.delete('branch_id');
            }
            if (url.toString() !== window.location.href) {
                window.location.href = url.toString();
            }
        }
    });
}
