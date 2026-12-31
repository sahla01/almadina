import { createApp } from "vue";
import { confirmDelete } from "./confirm";
import html2canvas from "html2canvas";

const el = document.getElementById("salesman-show-app");

if (el) {
    const visitsUrl = el.dataset.visitsUrl;
    const salesmanName = el.dataset.salesmanName;
    const employeeCode = el.dataset.employeeCode;
    const dispatchesUrl = el.dataset.dispatchesUrl;
    const historyPdfUrl = el.dataset.historyPdfUrl;
    const customersUrl = el.dataset.customersUrl;
    const transferUrl = el.dataset.transferUrl;
    const transferSalesmen = JSON.parse(el.dataset.transferSalesmen || "[]");
    const transferBranches = JSON.parse(el.dataset.transferBranches || "[]");
    const defaultTransferBranchId = el.dataset.defaultTransferBranchId || "";
    const allocations = JSON.parse(el.dataset.allocations || "[]");

    const csrfToken = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    let preparedVisitHistoryShare = null;

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken,
                "X-Requested-With": "XMLHttpRequest",
                ...(options.body ? { "Content-Type": "application/json" } : {}),
                ...options.headers,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(payload.message || "Something went wrong.");

            error.status = response.status;
            error.errors = payload.errors || {};

            throw error;
        }

        return payload;
    }

    createApp({
        data() {
            const today = new Date();
            const currentDate = [
                today.getFullYear(),
                String(today.getMonth() + 1).padStart(2, "0"),
                String(today.getDate()).padStart(2, "0"),
            ].join("-");

            return {
                dispatches: [],
                dispatchesLoading: true,
                historyVisits: [],
                historyVisitTotal: 0,
                historyVisitLastPage: 1,
                historySharePreparing: false,
                historyShareFile: null,

                dispatchSearch: "",
                dispatchStartDate: currentDate,
                dispatchEndDate: currentDate,
                dispatchPage: 1,
                dispatchLastPage: 1,
                dispatchTotal: 0,

                dispatchDebounce: null,

                expandedDispatchRows: new Set(),

                visits: [],
                visitsLoading: true,
                visitSharePreparing: false,
                visitShareReady: false,

                visitSearch: "",
                visitStartDate: currentDate,
                visitEndDate: currentDate,

                visitPage: 1,
                visitLastPage: 1,
                visitTotal: 0,

                visitDebounce: null,

                customers: [],
                customersLoading: true,

                customerSearch: "",

                customerPage: 1,
                customerLastPage: 1,
                customerTotal: 0,

                customerDebounce: null,

                selectedCustomerIds: [],

                transferSalesmen,
                transferBranches,
                showTransferModal: false,
                transferBranchId: defaultTransferBranchId
                    ? String(defaultTransferBranchId)
                    : "",
                transferTargetId: "",
                transferSaving: false,
                transferErrors: {},

                toast: {
                    show: false,
                    type: "success",
                    message: "",
                },

                toastTimer: null,

                expandedRows: new Set(),

                allocations,
                allocationSearch: "",
                allocationStatusFilter: "all",
                allocationStockFilter: "all",
                allocationSortBy: "quantity",
                allocationSortDir: "desc",
                allocationPage: 1,
                allocationPerPage: 5,
            };
        },

        computed: {
            historyLastPage() {
                return Math.max(
                    this.dispatchLastPage,
                    this.historyVisitLastPage,
                );
            },

            historyEntries() {
                const dispatchEntries = this.dispatches.map((dispatch) => ({
                    id: `dispatch-${dispatch.id}`,
                    kind: "dispatch",
                    record: dispatch,
                    date: dispatch.dispatched_at,
                }));
                const visitEntries = this.historyVisits.map((visit) => ({
                    id: `visit-${visit.id}`,
                    kind: "visit",
                    record: visit,
                    date: visit.visit_date,
                }));

                return [...dispatchEntries, ...visitEntries].sort(
                    (first, second) =>
                        new Date(second.date).getTime() -
                        new Date(first.date).getTime(),
                );
            },

            selectedCustomerCount() {
                return this.selectedCustomerIds.length;
            },

            allVisibleCustomersSelected() {
                if (this.customers.length === 0) {
                    return false;
                }

                return this.customers.every((customer) =>
                    this.isCustomerSelected(customer.id),
                );
            },

            someVisibleCustomersSelected() {
                return this.customers.some((customer) =>
                    this.isCustomerSelected(customer.id),
                );
            },

            filteredTransferSalesmen() {
                if (!this.transferBranchId) {
                    return this.transferSalesmen;
                }

                const branchId = Number(this.transferBranchId);

                return this.transferSalesmen.filter(
                    (salesman) => Number(salesman.branch_id) === branchId,
                );
            },

            allocationsQtyTotal() {
                return this.allocations.reduce(
                    (sum, row) => sum + (Number(row.quantity) || 0),
                    0,
                );
            },

            allocationsRemainingTotal() {
                return this.allocations.reduce(
                    (sum, row) => sum + (Number(row.remaining) || 0),
                    0,
                );
            },

            allocationRemainingCount() {
                return this.allocations.filter((row) => row.remaining > 0)
                    .length;
            },

            allocationDepletedCount() {
                return this.allocations.filter((row) => row.remaining <= 0)
                    .length;
            },

            filteredAllocations() {
                const q = this.allocationSearch.trim().toLowerCase();

                let rows = this.allocations.filter((row) => {
                    if (
                        this.allocationStatusFilter !== "all" &&
                        row.status !== this.allocationStatusFilter
                    ) {
                        return false;
                    }

                    if (
                        this.allocationStockFilter === "remaining" &&
                        row.remaining <= 0
                    ) {
                        return false;
                    }

                    if (
                        this.allocationStockFilter === "empty" &&
                        row.remaining > 0
                    ) {
                        return false;
                    }

                    if (!q) {
                        return true;
                    }

                    return [
                        row.code,
                        row.catalog_name,
                        row.catalog_code,
                        row.batch_number,
                        row.batch_branch,
                        row.allocated_by,
                    ]
                        .filter(Boolean)
                        .some((value) =>
                            String(value).toLowerCase().includes(q),
                        );
                });

                const dir = this.allocationSortDir === "asc" ? 1 : -1;
                const key = this.allocationSortBy;

                rows = [...rows].sort((a, b) => {
                    const av = a[key] ?? 0;
                    const bv = b[key] ?? 0;

                    if (typeof av === "string" || typeof bv === "string") {
                        return String(av).localeCompare(String(bv)) * dir;
                    }

                    return (av - bv) * dir;
                });

                return rows;
            },

            allocationLastPage() {
                return Math.max(
                    1,
                    Math.ceil(
                        this.filteredAllocations.length /
                            this.allocationPerPage,
                    ),
                );
            },

            paginatedAllocations() {
                const start =
                    (this.allocationPage - 1) * this.allocationPerPage;
                return this.filteredAllocations.slice(
                    start,
                    start + this.allocationPerPage,
                );
            },
        },

        watch: {
            allocationSearch() {
                this.allocationPage = 1;
            },
            allocationStatusFilter() {
                this.allocationPage = 1;
            },
            allocationStockFilter() {
                this.allocationPage = 1;
            },
            allocationSortBy() {
                this.allocationPage = 1;
            },
            allocationSortDir() {
                this.allocationPage = 1;
            },
        },

        mounted() {
            this.fetchVisits();
            this.fetchCustomers();
            this.fetchDispatches(1);
        },

        methods: {
            async fetchVisits() {
                this.visitsLoading = true;

                const params = new URLSearchParams({
                    page: this.visitPage,
                    per_page: 5,
                });
                if (this.visitSearch) {
                    params.set("search", this.visitSearch);
                }
                if (this.visitStartDate) {
                    params.set("start_date", this.visitStartDate);
                }

                if (this.visitEndDate) {
                    params.set("end_date", this.visitEndDate);
                }

                try {
                    const payload = await request(
                        `${visitsUrl}?${params.toString()}`,
                    );

                    this.visits = payload.data || [];

                    this.visitPage = payload.current_page || 1;

                    this.visitLastPage = payload.last_page || 1;

                    this.visitTotal = payload.total || 0;
                } catch {
                    this.visits = [];

                    this.showToast("error", "Unable to load visit history.");
                } finally {
                    this.visitsLoading = false;
                }
            },

            async fetchCustomers() {
                if (!customersUrl) {
                    this.customersLoading = false;

                    return;
                }

                this.customersLoading = true;

                const params = new URLSearchParams({
                    page: this.customerPage,
                    per_page: 5,
                });

                if (this.customerSearch) {
                    params.set("search", this.customerSearch);
                }

                try {
                    const payload = await request(
                        `${customersUrl}?${params.toString()}`,
                    );

                    this.customers = payload.data || [];

                    this.customerPage = payload.current_page || 1;

                    this.customerLastPage = payload.last_page || 1;

                    this.customerTotal = payload.total || 0;
                } catch {
                    this.customers = [];

                    this.showToast(
                        "error",
                        "Unable to load assigned customers.",
                    );
                } finally {
                    this.customersLoading = false;
                }
            },

            onVisitSearch() {
                clearTimeout(this.visitDebounce);

                this.visitDebounce = setTimeout(() => {
                    this.visitPage = 1;

                    this.fetchVisits();
                }, 350);
            },
            onVisitDateChange() {
                this.visitPage = 1;
                this.fetchVisits();
            },

            async shareHistoryOnWhatsApp() {
                if (this.historySharePreparing) return;

                this.historySharePreparing = true;

                try {
                    const params = new URLSearchParams();
                    const search = this.dispatchSearch.trim();

                    if (search) params.set("search", search);
                    if (this.dispatchStartDate) {
                        params.set("start_date", this.dispatchStartDate);
                    }
                    if (this.dispatchEndDate) {
                        params.set("end_date", this.dispatchEndDate);
                    }

                    const response = await fetch(
                        `${historyPdfUrl}?${params.toString()}`,
                        {
                            headers: {
                                Accept: "application/pdf",
                                "X-Requested-With": "XMLHttpRequest",
                            },
                        },
                    );

                    if (!response.ok) {
                        throw new Error("Unable to generate history PDF.");
                    }

                    const blob = await response.blob();

                    if (!blob.size || blob.type !== "application/pdf") {
                        throw new Error("Invalid PDF file.");
                    }

                    const disposition =
                        response.headers.get("Content-Disposition") || "";

                    const fileName =
                        disposition.match(/filename="?([^";]+)"?/i)?.[1] ||
                        "Visit-History.pdf";

                    this.historyShareFile = new File([blob], fileName, {
                        type: "application/pdf",
                    });

                    this.showToast("success", "PDF ready. Send it on WhatsApp.");
                } catch (error) {
                    console.error("PDF preparation error:", error);
                    this.showToast("error", "Unable to prepare PDF.");
                } finally {
                    this.historySharePreparing = false;
                }
            },

            async sendHistoryPdfToWhatsApp() {
                const file = this.historyShareFile;

                if (!file) {
                    this.showToast("error", "Please prepare PDF first.");
                    return;
                }

                try {
                    const canShareFile =
                        navigator.share &&
                        navigator.canShare &&
                        navigator.canShare({ files: [file] });

                    if (canShareFile) {
                        await navigator.share({ files: [file] });
                        this.showToast(
                            "success",
                            "PDF shared from the app share sheet.",
                        );
                        return;
                    }
                } catch (error) {
                    if (error.name === "AbortError") {
                        return;
                    }

                    console.error("WhatsApp PDF share error:", error);
                    this.showToast("error", "Unable to share PDF.");
                    return;
                }

                window.open(
                    "https://web.whatsapp.com/",
                    "_blank",
                    "noopener,noreferrer",
                );

                const pdfUrl = URL.createObjectURL(file);
                const link = document.createElement("a");

                link.href = pdfUrl;
                link.download = file.name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(pdfUrl), 1000);

                this.showToast(
                    "success",
                    "PDF downloaded. Attach it in WhatsApp Web to finish sending.",
                );
            },

            shareVisitsOnWhatsApp() {
                const whatsappWindow = window.open("about:blank", "_blank");

                if (!whatsappWindow) {
                    this.showToast(
                        "error",
                        "Allow pop-ups to open WhatsApp Web.",
                    );
                    return;
                }

                whatsappWindow.opener = null;

                const params = new URLSearchParams({
                    page: 1,
                    per_page: this.visitTotal || 5,
                });
                if (this.visitSearch.trim()) {
                    params.set("search", this.visitSearch.trim());
                }

                if (this.visitStartDate) {
                    params.set("start_date", this.visitStartDate);
                }

                if (this.visitEndDate) {
                    params.set("end_date", this.visitEndDate);
                }

                request(`${visitsUrl}?${params}`)
                    .then((payload) => {
                        const visits = payload.data || [];

                        if (!visits.length) {
                            whatsappWindow.close();

                            this.showToast(
                                "error",
                                "There are no visits to share.",
                            );
                            return;
                        }

                        const lines = [
                            `*Visit History - ${salesmanName}*`,
                            `Employee Code: ${employeeCode}`,
                            `Total visits: ${payload.total || visits.length}`,
                        ];

                        if (this.visitStartDate || this.visitEndDate) {
                            lines.push(
                                `Date range: ${this.visitStartDate || "Any"} to ${this.visitEndDate || "Any"}`,
                            );
                        }

                        // Clean text
                        const clean = (value) =>
                            String(value ?? "")
                                .replace(/\s+/g, " ")
                                .trim();

                        // Prepare visit data
                        const rows = visits.map((visit, index) => {
                            const visitDate = visit.visit_date
                                ? new Date(
                                      typeof visit.visit_date === "string"
                                          ? visit.visit_date.replace(" ", "T")
                                          : visit.visit_date,
                                  )
                                : null;

                            const formattedDate =
                                visitDate && !isNaN(visitDate.getTime())
                                    ? this.formatDate(visit.visit_date)
                                    : "—";

                            const shopName = clean(
                                visit.shop_name ||
                                    visit.customer_name ||
                                    "Unknown shop",
                            );

                            return {
                                sno: index + 1,
                                shop: shopName,
                                date: `${formattedDate} ${this.formatTime(visit.visit_date)}`,
                            };
                        });

                        // Add table to WhatsApp message
                        lines.push(
                            "",
                            "```",
                            "S.No | SHOP NAME",
                            "-----|------------------------------",
                            ...rows.flatMap((row) => [
                                `${String(row.sno).padEnd(4)} | ${row.shop}`,
                                `     | ${row.date}`,
                                "",
                            ]),
                            "```",
                        );

                        // Prepare WhatsApp message
                        const message = encodeURIComponent(lines.join("\n"));

                        whatsappWindow.location.href = `https://wa.me/?text=${message}`;
                    })
                    .catch(() => {
                        whatsappWindow.close();

                        this.showToast(
                            "error",
                            "Unable to prepare visit history for WhatsApp.",
                        );
                    });
            },

            async shareVisitsOnWhatsApp() {
                if (this.visitSharePreparing) {
                    return;
                }

                let container = null;
                this.visitSharePreparing = true;

                try {
                    // Get filtered visit records
                    const visitSearch = (this.visitSearch ?? "").trim();

                    const params = new URLSearchParams({
                        page: 1,
                        per_page: Math.max(Number(this.visitTotal) || 5, 1),
                    });
                    if (visitSearch) {
                        params.set("search", visitSearch);
                    }

                    if (this.visitStartDate) {
                        params.set("start_date", this.visitStartDate);
                    }

                    if (this.visitEndDate) {
                        params.set("end_date", this.visitEndDate);
                    }

                    const payload = await request(`${visitsUrl}?${params}`);
                    const visits = payload.data || [];

                    if (!visits.length) {
                        this.showToast(
                            "error",
                            "There are no visits to share.",
                        );
                        return;
                    }

                    // Escape HTML
                    const escapeHtml = (value) =>
                        String(value ?? "").replace(
                            /[&<>"']/g,
                            (char) =>
                                ({
                                    "&": "&amp;",
                                    "<": "&lt;",
                                    ">": "&gt;",
                                    '"': "&quot;",
                                    "'": "&#039;",
                                })[char],
                        );

                    // Generate visit cards
                    const visitCards = visits
                        .map((visit, index) => {
                            const customerName = String(
                                visit.customer_name ?? "",
                            ).trim();
                            const companyName = String(
                                visit.shop_name ?? "",
                            ).trim();
                            const customerDisplayName =
                                customerName || companyName || "—";
                            const companyDisplayName =
                                customerName && companyName !== customerName
                                    ? companyName
                                    : "";

                            return `
                    <div class="visit-card">

                        <div class="visit-number">
                            ${String(index + 1).padStart(2, "0")}
                        </div>

                        <div class="visit-timeline">

                            <div class="timeline-dot"></div>

                            ${
                                index !== visits.length - 1
                                    ? '<div class="timeline-line"></div>'
                                    : ""
                            }

                        </div>

                        <div class="visit-time">
                            ${escapeHtml(this.formatTime(visit.visit_date))}
                        </div>

                        <div class="visit-details">

                            <div class="visit-customer">
                                ${escapeHtml(customerDisplayName)}
                            </div>

                            ${
                                companyDisplayName
                                    ? `<div class="visit-company">${escapeHtml(companyDisplayName)}</div>`
                                    : ""
                            }

                            <div class="visit-date">
                                ${escapeHtml(this.formatDate(visit.visit_date))}
                            </div>

                        </div>

                    </div>
                `;
                        })
                        .join("");

                    // Create image container
                    container = document.createElement("div");

                    container.style.cssText = `
                width: 700px;
                position: fixed;
                left: -10000px;
                top: 0;
                background: #f5f6f8;
                font-family: Arial, sans-serif;
            `;

                    // Complete image HTML
                    container.innerHTML = `
                <style>

                    * {
                        box-sizing: border-box;
                    }

                    .visit-wrapper {
                        padding: 30px;
                        background: #f5f6f8;
                    }

                    /* Header - Original Design */

                    .visit-header {
                        background: #252525;
                        color: #fff;
                        padding: 25px;
                        border-radius: 15px;
                        margin-bottom: 25px;
                    }

                    .visit-heading {
                        color: #e5b84b;
                        font-size: 27px;
                        font-weight: 800;
                        margin-bottom: 18px;
                    }

                    .salesman-name {
                        font-size: 22px;
                        font-weight: 700;
                        margin-bottom: 10px;
                    }

                    .header-info {
                        font-size: 15px;
                        color: #eee;
                        margin-top: 8px;
                    }

                    .total-visits {
                        display: inline-block;
                        margin-top: 15px;
                        padding: 9px 16px;
                        background: #e5b84b;
                        color: #252525;
                        border-radius: 8px;
                        font-weight: 800;
                    }

                    /* Original Visit Card Design */

                    .visit-card {
                        display: flex;
                        align-items: stretch;
                        background: #fff;
                        border-radius: 12px;
                        margin-bottom: 13px;
                        padding: 18px 15px;
                        border: 1px solid #e8e8e8;
                        min-height: 100px;
                    }

                    .visit-number {
                        width: 35px;
                        flex-shrink: 0;
                        color: #a5a5a5;
                        font-size: 13px;
                        font-weight: 700;
                    }

                    .visit-timeline {
                        width: 20px;
                        position: relative;
                        flex-shrink: 0;
                        display: flex;
                        justify-content: center;
                    }

                    .timeline-dot {
                        width: 11px;
                        height: 11px;
                        background: #bd8b18;
                        border-radius: 50%;
                        position: relative;
                        z-index: 2;
                    }

                    .timeline-line {
                        position: absolute;
                        top: 12px;
                        bottom: -18px;
                        width: 2px;
                        background: #e8d4a2;
                    }

                    .visit-time {
                        width: 105px;
                        flex-shrink: 0;
                        color: #777;
                        font-size: 14px;
                        font-weight: 700;
                        padding: 0 10px;
                    }

                    .visit-details {
                        flex: 1;
                        min-width: 0;
                    }

                    /* Customer Name */

                    .visit-customer {
                        font-size: 16px;
                        font-weight: 800;
                        color: #292929;
                        margin-bottom: 5px;
                        overflow-wrap: anywhere;
                    }

                    /* Company Name */

                    .visit-company {
                        font-size: 13px;
                        font-weight: 600;
                        color: #b58212;
                        margin-top: 4px;
                        overflow-wrap: anywhere;
                    }

                    /* Visit Date */

                    .visit-date {
                        font-size: 12px;
                        color: #999;
                        margin-top: 8px;
                    }

                    .visit-footer {
                        text-align: center;
                        padding: 20px;
                        color: #888;
                        font-size: 12px;
                    }

                </style>

                <div class="visit-wrapper">

                    <div class="visit-header">

                        <div class="visit-heading">
                            VISIT HISTORY
                        </div>

                        <div class="salesman-name">
                            ${escapeHtml(salesmanName)}
                        </div>

                        <div class="header-info">
                            Employee Code:
                            ${escapeHtml(employeeCode)}
                        </div>

                        ${
                            this.visitStartDate || this.visitEndDate
                                ? `
                                    <div class="header-info">
                                        Date Range:
                                        ${escapeHtml(this.visitStartDate || "Any")}
                                        to
                                        ${escapeHtml(this.visitEndDate || "Any")}
                                    </div>
                                `
                                : ""
                        }

                        <div class="total-visits">
                            TOTAL VISITS: ${payload.total || visits.length}
                        </div>

                    </div>

                    <div class="visit-list">
                        ${visitCards}
                    </div>

                    <div class="visit-footer">
                        Generated Visit History
                    </div>

                </div>
            `;

                    document.body.appendChild(container);

                    // Generate PNG image
                    const canvas = await html2canvas(container, {
                        scale: 2,
                        backgroundColor: "#f5f6f8",
                        useCORS: true,
                        logging: false,
                    });

                    const blob = await new Promise((resolve) => {
                        canvas.toBlob(resolve, "image/png");
                    });

                    if (!blob) {
                        throw new Error("Image generation failed");
                    }

                    const file = new File([blob], "Visit-History.png", {
                        type: "image/png",
                    });

                    // Share image using Windows / Mobile Share
                    if (
                        navigator.share &&
                        navigator.canShare &&
                        navigator.canShare({
                            files: [file],
                        })
                    ) {
                        await navigator.share({
                            files: [file],
                        });

                        return;
                    }

                    // Fallback: Download image
                    const imageUrl = URL.createObjectURL(blob);

                    const link = document.createElement("a");

                    link.href = imageUrl;
                    link.download = "Visit-History.png";

                    document.body.appendChild(link);
                    link.click();
                    link.remove();

                    setTimeout(() => {
                        URL.revokeObjectURL(imageUrl);
                    }, 1000);

                    this.showToast(
                        "success",
                        "Image downloaded. Please attach it in WhatsApp.",
                    );
                } catch (error) {
                    if (error.name === "AbortError") {
                        return;
                    }

                    console.error("WhatsApp Visit History Error:", error);

                    this.showToast(
                        "error",
                        "Unable to generate or share visit history.",
                    );
                } finally {
                    if (container && container.parentNode) {
                        container.parentNode.removeChild(container);
                    }

                    this.visitSharePreparing = false;
                }
            },

            sharePreparedVisitHistory() {
                const preparedShare = preparedVisitHistoryShare;

                if (!preparedShare || !navigator.share) {
                    return;
                }

                try {
                    navigator
                        .share({
                            title: "Visit History",
                            text: preparedShare.text,
                            files: [preparedShare.file],
                        })
                        .then(() => {
                            preparedVisitHistoryShare = null;
                            this.visitShareReady = false;
                            this.showToast(
                                "success",
                                "Choose WhatsApp and a chat to send the image.",
                            );
                        })
                        .catch((error) => {
                            if (error.name === "AbortError") {
                                return;
                            }

                            console.error(
                                "WhatsApp Visit History Share Error:",
                                error,
                            );
                            this.showToast(
                                "error",
                                "Unable to open the share sheet. Try again.",
                            );
                        });
                } catch (error) {
                    console.error("WhatsApp Visit History Share Error:", error);
                    this.showToast(
                        "error",
                        "Unable to open the share sheet. Try again.",
                    );
                }
            },

            onCustomerSearch() {
                clearTimeout(this.customerDebounce);

                this.customerDebounce = setTimeout(() => {
                    this.customerPage = 1;

                    this.fetchCustomers();
                }, 350);
            },

            goToVisitPage(page) {
                if (
                    page < 1 ||
                    page > this.visitLastPage ||
                    page === this.visitPage
                ) {
                    return;
                }

                this.visitPage = page;

                this.fetchVisits();
            },

            goToCustomerPage(page) {
                if (
                    page < 1 ||
                    page > this.customerLastPage ||
                    page === this.customerPage
                ) {
                    return;
                }

                this.customerPage = page;

                this.fetchCustomers();
            },

            goToAllocationPage(page) {
                if (
                    page < 1 ||
                    page > this.allocationLastPage ||
                    page === this.allocationPage
                ) {
                    return;
                }

                this.allocationPage = page;
            },

            isCustomerSelected(id) {
                return this.selectedCustomerIds.includes(Number(id));
            },

            toggleCustomerSelection(id, checked) {
                const customerId = Number(id);

                if (checked) {
                    if (!this.isCustomerSelected(customerId)) {
                        this.selectedCustomerIds.push(customerId);
                    }

                    return;
                }

                this.selectedCustomerIds = this.selectedCustomerIds.filter(
                    (selectedId) => selectedId !== customerId,
                );
            },

            toggleSelectAllVisible(checked) {
                if (checked) {
                    const merged = new Set(this.selectedCustomerIds);

                    this.customers.forEach((customer) => {
                        merged.add(Number(customer.id));
                    });

                    this.selectedCustomerIds = Array.from(merged);

                    return;
                }

                const visibleIds = new Set(
                    this.customers.map((customer) => Number(customer.id)),
                );

                this.selectedCustomerIds = this.selectedCustomerIds.filter(
                    (id) => !visibleIds.has(id),
                );
            },

            clearCustomerSelection() {
                this.selectedCustomerIds = [];
            },

            openTransferModal() {
                if (this.selectedCustomerCount === 0) {
                    return;
                }

                if (this.transferSalesmen.length === 0) {
                    this.showToast(
                        "error",
                        "No other active salesmen are available for transfer.",
                    );

                    return;
                }

                this.transferBranchId = defaultTransferBranchId
                    ? String(defaultTransferBranchId)
                    : "";
                this.transferTargetId = "";
                this.transferErrors = {};
                this.showTransferModal = true;
            },

            closeTransferModal() {
                if (this.transferSaving) {
                    return;
                }

                this.showTransferModal = false;
                this.transferTargetId = "";
                this.transferErrors = {};
            },

            onTransferBranchChange() {
                if (!this.transferTargetId) {
                    return;
                }

                const stillVisible = this.filteredTransferSalesmen.some(
                    (salesman) =>
                        String(salesman.id) === String(this.transferTargetId),
                );

                if (!stillVisible) {
                    this.transferTargetId = "";
                }
            },

            transferSalesmanLabel(salesman) {
                const base = `${salesman.name} (${salesman.employee_code})`;

                if (!this.transferBranchId && salesman.branch_name) {
                    return `${base} · ${salesman.branch_name}`;
                }

                return base;
            },

            async submitTransfer() {
                if (
                    !transferUrl ||
                    this.transferSaving ||
                    this.selectedCustomerCount === 0
                ) {
                    return;
                }

                if (!this.transferTargetId) {
                    this.transferErrors = {
                        target_salesman_id:
                            "Choose a salesman to receive the customers.",
                    };

                    return;
                }

                const target = this.transferSalesmen.find(
                    (salesman) =>
                        String(salesman.id) === String(this.transferTargetId),
                );

                const count = this.selectedCustomerCount;
                const targetLabel = target
                    ? this.escapeHtml(
                          `${target.name} (${target.employee_code})`,
                      )
                    : "the selected salesman";

                const confirmed = await confirmDelete({
                    title: "Transfer customers?",
                    text: `Reassign <strong>${count}</strong> customer${count === 1 ? "" : "s"} to <strong>${targetLabel}</strong>?`,
                    confirmText: "Transfer",
                });

                if (!confirmed) {
                    return;
                }

                this.transferSaving = true;
                this.transferErrors = {};

                try {
                    const payload = await request(transferUrl, {
                        method: "POST",
                        body: JSON.stringify({
                            customer_ids: this.selectedCustomerIds,
                            target_salesman_id: Number(this.transferTargetId),
                        }),
                    });

                    this.showTransferModal = false;
                    this.transferTargetId = "";
                    this.clearCustomerSelection();
                    this.customerPage = 1;

                    await this.fetchCustomers();

                    this.showToast(
                        "success",
                        payload.message ||
                            "Customers transferred successfully.",
                    );
                } catch (error) {
                    const errors = error.errors || {};
                    const mapped = {};

                    Object.keys(errors).forEach((key) => {
                        const messages = errors[key];
                        mapped[key] = Array.isArray(messages)
                            ? messages[0]
                            : messages;
                    });

                    this.transferErrors = mapped;

                    this.showToast(
                        "error",
                        error.message || "Unable to transfer customers.",
                    );
                } finally {
                    this.transferSaving = false;
                }
            },

            toggleAllocationSort(column) {
                if (this.allocationSortBy === column) {
                    this.allocationSortDir =
                        this.allocationSortDir === "asc" ? "desc" : "asc";
                } else {
                    this.allocationSortBy = column;
                    this.allocationSortDir = "desc";
                }
            },

            formatNumber(value) {
                return new Intl.NumberFormat().format(Number(value) || 0);
            },

            formatDate(dateStr) {
                if (!dateStr) {
                    return "—";
                }

                const date = new Date(
                    typeof dateStr === "string"
                        ? dateStr.replace(" ", "T")
                        : dateStr,
                );
                if (isNaN(date.getTime())) {
                    return "—";
                }

                return `${String(date.getDate()).padStart(2, "0")}-${String(
                    date.getMonth() + 1,
                ).padStart(2, "0")}-${date.getFullYear()}`;
            },

            formatTime(dateStr) {
                if (!dateStr) {
                    return "—";
                }

                const date = new Date(
                    typeof dateStr === "string"
                        ? dateStr.replace(" ", "T")
                        : dateStr,
                );
                if (isNaN(date.getTime())) {
                    return "—";
                }

                return date.toLocaleTimeString("en-IN", {
                    hour: "2-digit",
                    minute: "2-digit",
                    hour12: true,
                });
            },

            formatType(type) {
                if (!type) {
                    return "—";
                }

                return type
                    .replace(/_/g, " ")
                    .replace(/\b\w/g, (char) => char.toUpperCase());
            },

            initials(name) {
                if (!name) {
                    return "—";
                }

                return String(name)
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((part) => part.charAt(0).toUpperCase())
                    .join("");
            },

            escapeHtml(value) {
                const div = document.createElement("div");
                div.textContent = value ?? "";

                return div.innerHTML;
            },

            dispatchSummary(dispatches) {
                if (!dispatches?.length) {
                    return "None";
                }

                const totalQty = dispatches.reduce(
                    (sum, d) => sum + (Number(d.quantity) || 0),
                    0,
                );

                const count = dispatches.length;

                return `${count} item${count === 1 ? "" : "s"} · ×${totalQty}`;
            },

            showToast(type, message) {
                clearTimeout(this.toastTimer);

                this.toast = {
                    show: true,
                    type,
                    message,
                };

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
            fetchDispatches(page = 1) {
                this.dispatchesLoading = true;

                const params = new URLSearchParams();

                params.set("page", page);
                params.set("per_page", 5);
                if (this.dispatchSearch.trim()) {
                    params.set("search", this.dispatchSearch.trim());
                }
                if (this.dispatchStartDate) {
                    params.set("start_date", this.dispatchStartDate);
                }

                if (this.dispatchEndDate) {
                    params.set("end_date", this.dispatchEndDate);
                }

                request(`${dispatchesUrl}?${params.toString()}`)
                    .then((payload) => {
                        const dispatches = payload.dispatches || {};
                        const visits = payload.visits || {};

                        this.dispatches = dispatches.data || [];
                        this.dispatchPage = dispatches.current_page || 1;
                        this.dispatchLastPage = dispatches.last_page || 1;
                        this.dispatchTotal = dispatches.total || 0;
                        this.historyVisits = visits.data || [];
                        this.historyVisitTotal = visits.total || 0;
                        this.historyVisitLastPage = visits.last_page || 1;
                    })
                    .catch(() => {
                        this.dispatches = [];
                        this.dispatchTotal = 0;
                        this.historyVisits = [];
                        this.historyVisitTotal = 0;
                        this.historyVisitLastPage = 1;
                    })
                    .finally(() => {
                        this.dispatchesLoading = false;
                    });
            },

            onDispatchSearch() {
                this.historyShareFile = null;
                clearTimeout(this.dispatchDebounce);

                this.dispatchDebounce = setTimeout(() => {
                    this.fetchDispatches(1);
                }, 300);
            },

            toggleDispatchRow(id) {
                const rows = new Set(this.expandedDispatchRows);

                if (rows.has(id)) {
                    rows.delete(id);
                } else {
                    rows.add(id);
                }

                this.expandedDispatchRows = rows;
            },

            isDispatchRowExpanded(id) {
                return this.expandedDispatchRows.has(id);
            },
            onDispatchDateChange() {
                this.historyShareFile = null;
                this.dispatchPage = 1;
                this.fetchDispatches(1);
            },

            formatDispatchDate(date) {
                return this.formatDate(date);
            },
        },
    }).mount(el);
}
