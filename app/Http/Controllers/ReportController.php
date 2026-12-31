<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Salesman;
use App\Services\BeatPlannerService;
use App\Services\CatalogPerformanceReportService;
use App\Services\CatalogStockReportService;
use App\Services\CustomerPerformanceReportService;
use App\Services\SalesmanPerformanceReportService;
use App\Services\StockTransferReportService;
use App\Services\VisitDispatchReportService;
use App\Support\BranchAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private VisitDispatchReportService $visitDispatchReportService,
        private CustomerPerformanceReportService $customerPerformanceReportService,
        private SalesmanPerformanceReportService $salesmanPerformanceReportService,
        private CatalogPerformanceReportService $catalogPerformanceReportService,
        private BeatPlannerService $beatPlannerService,
        private StockTransferReportService $stockTransferReportService,
        private CatalogStockReportService $catalogStockReportService,
    ) {}

    public function visitDispatch(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {

            $filters = $this->visitDispatchFilters($request);

            $exportType = strtolower(
                $request->string('export')->toString()
            );

            $reportType = strtolower(
                $request->string('export_type', 'visits')->toString()
            );

            if ($reportType === 'visits') {

                $exportFilters = array_merge($filters, [
                    'per_page' => 100000,
                    'page' => 1,
                ]);

                $paginator = $this->visitDispatchReportService
                    ->details($exportFilters);

                $items = $paginator->items();
                $totalCount = $paginator->total();

                $branchName = 'All branches';
                if ($filters['branch_id']) {
                    $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
                }

                $salesmanName = 'All salesmen';
                if ($filters['salesman_id']) {
                    $salesmanName = Salesman::with('user')->find($filters['salesman_id'])?->user?->name ?? 'All salesmen';
                }

                $filterSummary = [
                    [
                        'label' => 'Period',
                        'value' => $filters['date_from'].' to '.$filters['date_to'],
                    ],
                    [
                        'label' => 'Branch',
                        'value' => $branchName,
                    ],
                    [
                        'label' => 'Salesman',
                        'value' => $salesmanName,
                    ],
                ];

                if (! empty($filters['customer_id'])) {
                    $customer = Customer::find($filters['customer_id']);
                    $customerName = $customer ? ($customer->shop_name ?? $customer->name) : 'Selected Customer';
                    $filterSummary[] = [
                        'label' => 'Customer',
                        'value' => $customerName,
                    ];
                }

                if (! empty($filters['catalog_id'])) {
                    $catalog = Catalog::find($filters['catalog_id']);
                    $catalogName = $catalog ? $catalog->name : 'Selected Catalog';
                    $filterSummary[] = [
                        'label' => 'Catalog',
                        'value' => $catalogName,
                    ];
                }

                if ($exportType === 'excel') {
                    $headers = [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                        'Content-Disposition' => 'attachment; filename="detailed_visit_log_'.date('Y_m_d_His').'.csv"',
                    ];

                    $callback = function () use ($items) {
                        $file = fopen('php://output', 'w');
                        fwrite($file, "\xEF\xBB\xBF");

                        fputcsv($file, [
                            'Code',
                            'Date',
                            'Shop Name',
                            'Customer Code',
                            'Salesman',
                            'Branch',
                        ]);

                        foreach ($items as $visit) {
                            fputcsv($file, [
                                $visit['code'] ?? '',
                                $visit['visit_date'] ?? '',
                                $visit['shop_name'] ?? $visit['customer'] ?? '',
                                $visit['customer_code'] ?? '',
                                $visit['salesman'] ?? '',
                                $visit['branch'] ?? '',
                            ]);
                        }

                        fclose($file);
                    };

                    return response()->stream(
                        $callback,
                        200,
                        $headers
                    );
                }

                if ($exportType === 'pdf') {
                    $pdfData = [
                        'appName' => config('app.name', 'Al Madina Group'),
                        'generatedAt' => now()->format('d M Y'),
                        'totalCount' => $totalCount,
                        'filterSummary' => $filterSummary,
                        'kpis' => $this->visitDispatchReportService->summary($filters)['kpis'],
                        'items' => $items,
                        'dateFrom' => $filters['date_from'],
                        'dateTo' => $filters['date_to'],
                    ];

                    $pdf = Pdf::loadView(
                        'reports.pdf.visit-dispatch',
                        $pdfData
                    );

                    return $pdf->download(
                        'detailed_visit_log_'.date('Y_m_d_His').'.pdf'
                    );
                }
            }

            if ($reportType === 'dispatches') {
                $exportFilters = array_merge($filters, [
                    'per_page' => 100000,
                    'page' => 1,
                ]);

                $paginator = $this->visitDispatchReportService
                    ->dispatchDetails($exportFilters);

                $items = $paginator->items();
                $totalCount = $paginator->total();

                $branchName = 'All branches';
                if ($filters['branch_id']) {
                    $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
                }

                $salesmanName = 'All salesmen';
                if ($filters['salesman_id']) {
                    $salesmanName = Salesman::with('user')->find($filters['salesman_id'])?->user?->name ?? 'All salesmen';
                }

                $filterSummary = [
                    [
                        'label' => 'Period',
                        'value' => $filters['date_from'].' to '.$filters['date_to'],
                    ],
                    [
                        'label' => 'Branch',
                        'value' => $branchName,
                    ],
                    [
                        'label' => 'Salesman',
                        'value' => $salesmanName,
                    ],
                ];

                if (! empty($filters['customer_id'])) {
                    $customer = Customer::find($filters['customer_id']);
                    $customerName = $customer ? ($customer->shop_name ?? $customer->name) : 'Selected Customer';
                    $filterSummary[] = [
                        'label' => 'Customer',
                        'value' => $customerName,
                    ];
                }

                if (! empty($filters['catalog_id'])) {
                    $catalog = Catalog::find($filters['catalog_id']);
                    $catalogName = $catalog ? $catalog->name : 'Selected Catalog';
                    $filterSummary[] = [
                        'label' => 'Catalog',
                        'value' => $catalogName,
                    ];
                }

                if ($filters['visit_type'] && $filters['visit_type'] !== 'all') {
                    $filterSummary[] = [
                        'label' => 'Visit Type',
                        'value' => ucwords(str_replace('_', ' ', $filters['visit_type'])),
                    ];
                }

                if ($exportType === 'excel') {
                    $headers = [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                        'Content-Disposition' => 'attachment; filename="detailed_dispatch_log_'.date('Y_m_d_His').'.csv"',
                    ];

                    $callback = function () use ($items) {
                        $file = fopen('php://output', 'w');
                        fwrite($file, "\xEF\xBB\xBF");

                        fputcsv($file, [
                            'Code',
                            'Date',
                            'Catalog',
                            'Catalog Code',
                            'Batch Number',
                            'Shop Name',
                            'Customer Code',
                            'Salesman',
                            'Branch',
                            'Quantity',
                            'Notes',
                        ]);

                        foreach ($items as $dispatch) {
                            $code = ! empty($dispatch['code'])
                                ? $dispatch['code']
                                : ('D'.str_pad((string) ($dispatch['id'] ?? 0), 5, '0', STR_PAD_LEFT));

                            fputcsv($file, [
                                $code,
                                $dispatch['dispatched_at'] ?? '',
                                $dispatch['catalog'] ?? '',
                                $dispatch['catalog_code'] ?? '',
                                $dispatch['batch_number'] ?? '',
                                $dispatch['shop_name'] ?? $dispatch['customer'] ?? '',
                                $dispatch['customer_code'] ?? '',
                                $dispatch['salesman'] ?? '',
                                $dispatch['branch'] ?? '',
                                $dispatch['quantity'] ?? 0,
                                $dispatch['notes'] ?? '',
                            ]);
                        }

                        fclose($file);
                    };

                    return response()->stream(
                        $callback,
                        200,
                        $headers
                    );
                }

                if ($exportType === 'pdf') {
                    $totalQuantity = collect($items)->sum(
                        fn ($item) => (int) ($item['quantity'] ?? 0)
                    );

                    $totalCustomers = collect($items)
                        ->pluck('customer_code')
                        ->filter()
                        ->unique()
                        ->count();

                    $totalCatalogs = collect($items)
                        ->pluck('catalog_code')
                        ->filter()
                        ->unique()
                        ->count();

                    $pdfData = [
                        'appName' => config('app.name', 'Al Madina Group'),
                        'generatedAt' => now()->format('d M Y'),
                        'totalCount' => $totalCount,
                        'totalDispatches' => $totalCount,
                        'totalQuantity' => $totalQuantity,
                        'totalCustomers' => $totalCustomers,
                        'totalCatalogs' => $totalCatalogs,
                        'kpis' => $this->visitDispatchReportService->summary($filters)['kpis'],
                        'filterSummary' => $filterSummary,
                        'items' => $items,
                        'dateFrom' => $filters['date_from'],
                        'dateTo' => $filters['date_to'],
                    ];

                    $pdf = Pdf::loadView(
                        'reports.pdf.visit-dispatch-details',
                        $pdfData
                    );

                    return $pdf->download(
                        'detailed_dispatch_log_'.date('Y_m_d_His').'.pdf'
                    );
                }
            }
        }

        $branches = BranchAccess::options(activeOnly: true);

        $salesmen = $this->scopedActiveSalesmen();
        $customers = Customer::query()
            ->where('status', 'active')
            ->orderByRaw('COALESCE(NULLIF(shop_name, ""), name) ASC')
            ->get(['id', 'name', 'shop_name', 'code']);
        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('reports.visit-dispatch', compact('branches', 'salesmen', 'customers', 'catalogs'));
    }

    public function visitDispatchData(Request $request): JsonResponse
    {
        $filters = $this->visitDispatchFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->visitDispatchReportService->summary($filters),
        ]);
    }

    public function visitDispatchDetails(Request $request): JsonResponse
    {
        $filters = $this->visitDispatchFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->visitDispatchReportService->details($filters)->toArray());
    }

    public function visitDispatchDispatchDetails(Request $request): JsonResponse
    {
        $filters = $this->visitDispatchFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->visitDispatchReportService->dispatchDetails($filters)->toArray());
    }

    private function visitDispatchFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $visitType = $request->string('visit_type', 'all')->toString();
        if ($visitType === 'visit') {
            $visitType = 'follow_up';
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $request->integer('branch_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'customer_id' => $request->integer('customer_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'visit_type' => $visitType,
        ];
    }

    public function customerPerformance(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $filters = $this->customerPerformanceFilters($request);
            $summary = $this->customerPerformanceReportService->summary($filters);

            $exportFilters = array_merge($filters, ['per_page' => 100000, 'page' => 1]);
            $detailsPaginator = $this->customerPerformanceReportService->details($exportFilters);
            $items = $detailsPaginator->items();
            $totalCount = $detailsPaginator->total();

            $branchName = 'All branches';
            if ($filters['branch_id']) {
                $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
            }
            $salesmanName = 'All salesmen';
            if ($filters['salesman_id']) {
                $salesmanName = Salesman::with('user')->find($filters['salesman_id'])?->user?->name ?? 'All salesmen';
            }
            $customerName = 'All shops';
            if ($filters['customer_id']) {
                $customer = Customer::find($filters['customer_id']);
                $customerName = $customer ? ($customer->shop_name ?? $customer->name) : 'All shops';
            }

            $filterSummary = [
                ['label' => 'Period', 'value' => $filters['date_from'].' to '.$filters['date_to']],
                ['label' => 'Branch', 'value' => $branchName],
                ['label' => 'Shop Name', 'value' => $customerName],
                ['label' => 'Salesman', 'value' => $salesmanName],
                ['label' => 'Status', 'value' => ucwords($filters['status'])],
            ];

            $exportType = strtolower($request->string('export')->toString());

            if ($exportType === 'excel') {
                $headers = [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="customer_performance_report_'.date('Y_m_d_His').'.csv"',
                ];

                $callback = function () use ($items) {
                    $file = fopen('php://output', 'w');
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, ['Customer Code', 'Shop Name', 'Branch', 'Group', 'Salesman', 'Status', 'Visits Count', 'Last Visit Date', 'Dispatched Quantity', 'Customer Returns', 'Damaged', 'Lost']);

                    foreach ($items as $customer) {
                        fputcsv($file, [
                            $customer['code'] ?? '',
                            $customer['shop_name'] ?? $customer['name'] ?? '',
                            $customer['branch'] ?? '',
                            $customer['group'] ?? '',
                            $customer['salesman'] ?? '',
                            ucwords((string) ($customer['status'] ?? '')),
                            $customer['visits_count'] ?? 0,
                            $customer['last_visit_date'] ?? 'Never',
                            $customer['dispatched_quantity'] ?? 0,
                            $customer['customer_returned_quantity'] ?? 0,
                            $customer['damaged_quantity'] ?? 0,
                            $customer['lost_quantity'] ?? 0,
                        ]);
                    }
                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            if ($exportType === 'pdf') {
                $pdfData = [
                    'appName' => config('app.name', 'Al Madina Group'),
                    'generatedAt' => now()->format('d M Y, g:i A'),
                    'totalCount' => $totalCount,
                    'filterSummary' => $filterSummary,
                    'kpis' => $summary['kpis'],
                    'items' => $items,
                    'dateFrom' => $filters['date_from'],
                    'dateTo' => $filters['date_to'],
                ];

                $pdf = Pdf::loadView('reports.pdf.customer-performance', $pdfData);

                return $pdf->download('customer_performance_report_'.date('Y_m_d_His').'.pdf');
            }
        }

        $branches = BranchAccess::options(activeOnly: true);

        $customers = Customer::query()
            ->where('status', 'active')
            ->orderByRaw('COALESCE(NULLIF(shop_name, ""), name) ASC')
            ->get(['id', 'name', 'shop_name', 'code']);

        $customerGroups = CustomerGroup::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $salesmen = $this->scopedActiveSalesmen();

        return view('reports.customer-performance', compact(
            'branches',
            'customers',
            'catalogs',
            'salesmen',
            'customerGroups'
        ));
    }

    public function customerPerformanceData(Request $request): JsonResponse
    {
        $filters = $this->customerPerformanceFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->customerPerformanceReportService->summary($filters),
        ]);
    }

    public function customerPerformanceDetails(Request $request): JsonResponse
    {
        $filters = $this->customerPerformanceFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->customerPerformanceReportService->details($filters)->toArray());
    }

    private function customerPerformanceFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $request->integer('branch_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'customer_id' => $request->integer('customer_id') ?: null,
            'customer_group_id' => $request->integer('customer_group_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'status' => $request->string('status', 'all')->toString(),
        ];
    }

    public function salesmanPerformance(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $filters = $this->salesmanPerformanceFilters($request);
            $summary = $this->salesmanPerformanceReportService->summary($filters);

            $exportFilters = array_merge($filters, ['per_page' => 100000, 'page' => 1]);
            $detailsPaginator = $this->salesmanPerformanceReportService->details($exportFilters);
            $items = $detailsPaginator->items();
            $totalCount = $detailsPaginator->total();

            $branchName = 'All branches';
            if ($filters['branch_id']) {
                $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
            }

            $filterSummary = [
                ['label' => 'Period', 'value' => $filters['date_from'].' to '.$filters['date_to']],
                ['label' => 'Branch', 'value' => $branchName],
                ['label' => 'Status', 'value' => ucwords($filters['status'])],
            ];

            if ($filters['salesman_id']) {
                $salesmanName = Salesman::with('user')->find($filters['salesman_id'])?->user?->name ?? 'All salesmen';
                $filterSummary[] = ['label' => 'Salesman', 'value' => $salesmanName];
            }

            if ($filters['catalog_id']) {
                $catalogName = Catalog::find($filters['catalog_id'])?->name ?? 'All catalogs';
                $filterSummary[] = ['label' => 'Catalog', 'value' => $catalogName];
            }

            $exportType = strtolower($request->string('export')->toString());

            if ($exportType === 'excel') {
                $headers = [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="salesman_performance_report_'.date('Y_m_d_His').'.csv"',
                ];

                $callback = function () use ($items) {
                    $file = fopen('php://output', 'w');
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, ['Employee Code',
                        'Salesman',
                        'Branch',
                        'Status',
                        //  'Visits',
                        'Target Visits',
                        'Catalogs Distributed',
                        'Customer Returns',
                        'Godown Returns',
                        'Damaged',
                        'Lost',
                        //    'Target Catalogs',
                        //    'Catalog Achievement %',
                        'Customers']);

                    foreach ($items as $salesman) {
                        fputcsv($file, [
                            $salesman['employee_code'] ?? '',
                            $salesman['name'] ?? '',
                            $salesman['branch'] ?? '',
                            ($salesman['is_active'] ?? false) ? 'Active' : 'Inactive',
                            $salesman['visits_count'] ?? 0,
                            // $salesman['target_visits'] ?? 0,

                            $salesman['dispatched_quantity'] ?? 0,
                            $salesman['customer_returned_quantity'] ?? 0,
                            $salesman['godown_returned_quantity'] ?? 0,
                            $salesman['damaged_quantity'] ?? 0,
                            $salesman['lost_quantity'] ?? 0,
                            // $salesman['target_catalogs'] ?? 0,
                            // $salesman['catalog_achievement_pct'] ?? '',
                            $salesman['customers_count'] ?? 0,
                        ]);
                    }
                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            if ($exportType === 'pdf') {
                $pdfData = [
                    'appName' => config('app.name', 'Al Madina Group'),
                    'generatedAt' => now()->format('d M Y, g:i A'),
                    'totalCount' => $totalCount,
                    'filterSummary' => $filterSummary,
                    'kpis' => $summary['kpis'],
                    'items' => $items,
                    'dateFrom' => $filters['date_from'],
                    'dateTo' => $filters['date_to'],
                ];

                $pdf = Pdf::loadView('reports.pdf.salesman-performance', $pdfData);

                return $pdf->download('salesman_performance_report_'.date('Y_m_d_His').'.pdf');
            }
        }

        $branches = BranchAccess::options(activeOnly: true);
        $salesmen = $this->scopedActiveSalesmen();
        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view(
            'reports.salesman-performance',
            compact('branches', 'salesmen', 'catalogs')
        );
    }

    public function salesmanPerformanceData(Request $request): JsonResponse
    {
        $filters = $this->salesmanPerformanceFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->salesmanPerformanceReportService->summary($filters),
        ]);
    }

    public function salesmanPerformanceDetails(Request $request): JsonResponse
    {
        $filters = $this->salesmanPerformanceFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->salesmanPerformanceReportService->details($filters)->toArray());
    }

    private function salesmanPerformanceFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $request->integer('branch_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'status' => $request->string('status', 'all')->toString(),
        ];
    }

    public function catalogPerformance(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $filters = $this->catalogPerformanceFilters($request);
            $summary = $this->catalogPerformanceReportService->summary($filters);

            $exportFilters = array_merge($filters, ['per_page' => 100000, 'page' => 1]);
            $detailsPaginator = $this->catalogPerformanceReportService->details($exportFilters);
            $items = $detailsPaginator->items();
            $totalCount = $detailsPaginator->total();

            $branchName = 'All branches';
            if ($filters['branch_id']) {
                $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
            }
            $categoryName = 'All categories';
            if ($filters['catalog_category_id']) {
                $categoryName = CatalogCategory::find($filters['catalog_category_id'])?->name ?? 'All categories';
            }

            $filterSummary = [
                ['label' => 'Period', 'value' => $filters['date_from'].' to '.$filters['date_to']],
                ['label' => 'Branch', 'value' => $branchName],
                ['label' => 'Category', 'value' => $categoryName],
                ['label' => 'Status', 'value' => ucwords($filters['status'])],
            ];

            $exportType = strtolower($request->string('export')->toString());

            if ($exportType === 'excel') {
                $headers = [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="catalog_performance_report_'.date('Y_m_d_His').'.csv"',
                ];

                $callback = function () use ($items) {
                    $file = fopen('php://output', 'w');
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, ['Catalog Code', 'Catalog Name', 'Category', 'Available Stock', 'Allocated Quantity', 'Dispatched Quantity', 'Customer Returns', 'Godown Returns', 'Damaged', 'Lost', 'Consumption %', 'Status']);

                    foreach ($items as $catalog) {
                        fputcsv($file, [
                            $catalog['code'] ?? '',
                            $catalog['name'] ?? '',
                            $catalog['category'] ?? '',
                            $catalog['available_stock'] ?? 0,
                            $catalog['allocated_stock'] ?? $catalog['allocated_quantity'] ?? 0,
                            $catalog['dispatched_quantity'] ?? 0,
                            $catalog['customer_returned_quantity'] ?? 0,
                            $catalog['godown_returned_quantity'] ?? 0,
                            $catalog['damaged_quantity'] ?? 0,
                            $catalog['lost_quantity'] ?? 0,
                            $catalog['consumption_pct'] ?? '',
                            $catalog['status'] === 'active' ? 'Active' : 'Inactive',
                        ]);
                    }
                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            if ($exportType === 'pdf') {
                $pdfData = [
                    'appName' => config('app.name', 'Al Madina Group'),
                    'generatedAt' => now()->format('d M Y, g:i A'),
                    'totalCount' => $totalCount,
                    'filterSummary' => $filterSummary,
                    'kpis' => $summary['kpis'],
                    'items' => $items,
                    'dateFrom' => $filters['date_from'],
                    'dateTo' => $filters['date_to'],
                ];

                $pdf = Pdf::loadView('reports.pdf.catalog-performance', $pdfData);

                return $pdf->download('catalog_performance_report_'.date('Y_m_d_His').'.pdf');
            }
        }

        $branches = BranchAccess::options(activeOnly: true);

        $catalogs = Catalog::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $catalogCategories = CatalogCategory::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('reports.catalog-performance', compact(
            'branches',
            'catalogs',
            'catalogCategories'
        ));
    }

    public function catalogPerformanceData(Request $request): JsonResponse
    {
        $filters = $this->catalogPerformanceFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->catalogPerformanceReportService->summary($filters),
        ]);
    }

    public function catalogPerformanceDetails(Request $request): JsonResponse
    {
        $filters = $this->catalogPerformanceFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->catalogPerformanceReportService->details($filters)->toArray());
    }

    private function catalogPerformanceFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $request->integer('branch_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'catalog_category_id' => $request->integer('catalog_category_id') ?: null,
            'status' => $request->string('status', 'all')->toString(),
        ];
    }

    /**
     * @return Collection<int, array{id: int, name: string|null, employee_code: string|null, branch_id: int|null}>
     */
    private function scopedActiveSalesmen()
    {
        $query = Salesman::query()
            ->with('user:id,name')
            ->where('is_active', true);
        BranchAccess::constrain($query);

        return $query
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'employee_code', 'branch_id'])
            ->map(fn (Salesman $salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name,
                'employee_code' => $salesman->employee_code,
                'branch_id' => $salesman->branch_id,
            ])
            ->values();
    }

    public function stockTransfer(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $filters = $this->stockTransferFilters($request);
            $summary = $this->stockTransferReportService->summary($filters);

            $exportFilters = array_merge($filters, ['per_page' => 100000, 'page' => 1]);
            $detailsPaginator = $this->stockTransferReportService->details($exportFilters);
            $items = $detailsPaginator->items();
            $totalCount = $detailsPaginator->total();

            $fromBranchName = 'All branches';
            if ($filters['from_branch_id']) {
                $fromBranchName = Branch::find($filters['from_branch_id'])?->name ?? 'All branches';
            }
            $toBranchName = 'All branches';
            if ($filters['to_branch_id']) {
                $toBranchName = Branch::find($filters['to_branch_id'])?->name ?? 'All branches';
            }
            $catalogName = 'All catalogs';
            if ($filters['catalog_id']) {
                $catalogName = Catalog::find($filters['catalog_id'])?->name ?? 'All catalogs';
            }

            $filterSummary = [
                ['label' => 'Period', 'value' => $filters['date_from'].' to '.$filters['date_to']],
                ['label' => 'From Branch', 'value' => $fromBranchName],
                ['label' => 'To Branch', 'value' => $toBranchName],
                ['label' => 'Catalog', 'value' => $catalogName],
            ];

            $exportType = strtolower($request->string('export')->toString());

            if ($exportType === 'excel') {
                $headers = [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="stock_transfer_report_'.date('Y_m_d_His').'.csv"',
                ];

                $callback = function () use ($items) {
                    $file = fopen('php://output', 'w');
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, ['Date', 'Transfer Number', 'From Branch', 'To Branch', 'Catalog', 'Catalog Code', 'Quantity', 'Destination Batch', 'Created By']);

                    foreach ($items as $item) {
                        fputcsv($file, [
                            $item['transfer_date'] ?? '',
                            $item['transfer_number'] ?? '',
                            $item['from_branch'] ?? '',
                            $item['to_branch'] ?? '',
                            $item['catalog'] ?? '',
                            $item['catalog_code'] ?? '',
                            $item['quantity'] ?? 0,
                            $item['destination_batch_number'] ?? '',
                            $item['created_by'] ?? '',
                        ]);
                    }
                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            if ($exportType === 'pdf') {
                $pdfData = [
                    'appName' => config('app.name', 'Al Madina Group'),
                    'generatedAt' => now()->format('d M Y'),
                    'totalCount' => $totalCount,
                    'filterSummary' => $filterSummary,
                    'kpis' => $summary['kpis'],
                    'items' => $items,
                    'dateFrom' => $filters['date_from'],
                    'dateTo' => $filters['date_to'],
                ];

                $pdf = Pdf::loadView('reports.pdf.stock-transfer', $pdfData);

                return $pdf->download('stock_transfer_report_'.date('Y_m_d_His').'.pdf');
            }
        }

        $branches = BranchAccess::options(activeOnly: true);
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);

        return view('reports.stock-transfer', compact('branches', 'catalogs'));
    }

    public function stockTransferData(Request $request): JsonResponse
    {
        $filters = $this->stockTransferFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->stockTransferReportService->summary($filters),
        ]);
    }

    public function stockTransferDetails(Request $request): JsonResponse
    {
        $filters = $this->stockTransferFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->stockTransferReportService->details($filters)->toArray());
    }

    private function stockTransferFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'from_branch_id' => $request->integer('from_branch_id') ?: null,
            'to_branch_id' => $request->integer('to_branch_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'status' => $request->string('status', 'received')->toString(),
        ];
    }

    public function catalogStock(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $filters = $this->catalogStockFilters($request);
            $summary = $this->catalogStockReportService->summary($filters);

            $exportFilters = array_merge($filters, ['per_page' => 100000, 'page' => 1]);
            $detailsPaginator = $this->catalogStockReportService->details($exportFilters);
            $items = $detailsPaginator->items();
            $totalCount = $detailsPaginator->total();

            $branchName = 'All branches';
            if ($filters['branch_id']) {
                $branchName = Branch::find($filters['branch_id'])?->name ?? 'All branches';
            }
            $catalogName = 'All catalogs';
            if ($filters['catalog_id']) {
                $catalogName = Catalog::find($filters['catalog_id'])?->name ?? 'All catalogs';
            }
            $categoryName = 'All categories';
            if ($filters['catalog_category_id']) {
                $categoryName = CatalogCategory::find($filters['catalog_category_id'])?->name ?? 'All categories';
            }

            $healthLabel = match ($filters['health']) {
                'healthy' => 'Healthy',
                'low' => 'Low',
                'critical' => 'Critical',
                'out' => 'Out of stock',
                'fully_allocated' => 'Fully allocated',
                default => 'All health levels',
            };

            $filterSummary = [
                ['label' => 'Period', 'value' => $filters['date_from'].' to '.$filters['date_to']],
                ['label' => 'Branch', 'value' => $branchName],
                ['label' => 'Catalog', 'value' => $catalogName],
                ['label' => 'Category', 'value' => $categoryName],
                ['label' => 'Health', 'value' => $healthLabel],
            ];

            $exportType = strtolower($request->string('export')->toString());

            if ($exportType === 'excel') {
                $headers = [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="catalog_stock_report_'.date('Y_m_d_His').'.csv"',
                ];

                $callback = function () use ($items) {
                    $file = fopen('php://output', 'w');
                    fwrite($file, "\xEF\xBB\xBF");
                    fputcsv($file, ['Catalog Code', 'Catalog Name', 'Category', 'Branch', 'Batch', 'Receipt Date', 'Current Stock', 'Allocated', 'Utilization (%)']);

                    foreach ($items as $item) {
                        fputcsv($file, [
                            $item['catalog_code'] ?? '',
                            $item['catalog'] ?? '',
                            $item['category'] ?? '',
                            $item['branch'] ?? '',
                            $item['batch_number'] ?? '',
                            $item['distribution_date'] ?? '',
                            $item['current_stock'] ?? $item['available_stock'] ?? 0,
                            $item['allocated_stock'] ?? 0,
                            // $item['on_hand'] ?? 0,
                            $item['utilization_pct'] ?? '',
                            // $item['age_days'] ?? '',
                            // $item['health_label'] ?? '',
                        ]);
                    }
                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            if ($exportType === 'pdf') {
                $pdfData = [
                    'appName' => config('app.name', 'Al Madina Group'),
                    'generatedAt' => now()->format('d M Y'),
                    'totalCount' => $totalCount,
                    'filterSummary' => $filterSummary,
                    'kpis' => $summary['kpis'],
                    'items' => $items,
                    'dateFrom' => $filters['date_from'],
                    'dateTo' => $filters['date_to'],
                ];

                $pdf = Pdf::loadView('reports.pdf.catalog-stock', $pdfData)->setPaper('a4', 'landscape');

                return $pdf->download('catalog_stock_report_'.date('Y_m_d_His').'.pdf');
            }
        }

        $branches = BranchAccess::options(activeOnly: true);
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);
        $catalogCategories = CatalogCategory::query()->orderBy('name')->get(['id', 'name']);

        return view('reports.catalog-stock', compact('branches', 'catalogs', 'catalogCategories'));
    }

    public function catalogStockData(Request $request): JsonResponse
    {
        $filters = $this->catalogStockFilters($request);

        return response()->json([
            'filters' => $filters,
            ...$this->catalogStockReportService->summary($filters),
        ]);
    }

    public function catalogStockDetails(Request $request): JsonResponse
    {
        $filters = $this->catalogStockFilters($request);
        $filters['page'] = $request->integer('page', 1);
        $filters['per_page'] = $request->integer('per_page', 10);

        return response()->json($this->catalogStockReportService->details($filters)->toArray());
    }

    private function catalogStockFilters(Request $request): array
    {
        $dateTo = $request->string('date_to')->toString() ?: now()->toDateString();
        $dateFrom = $request->string('date_from')->toString() ?: now()->startOfMonth()->toDateString();

        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $health = $request->string('health', 'all')->toString();
        $allowedHealth = ['all', 'healthy', 'low', 'critical', 'out', 'fully_allocated'];

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'branch_id' => $request->integer('branch_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'catalog_category_id' => $request->integer('catalog_category_id') ?: null,
            'health' => in_array($health, $allowedHealth, true) ? $health : 'all',
        ];
    }

    public function beatPlanner(): View
    {
        $salesmen = $this->beatPlannerService->salesmen();

        return view('reports.beat-planner', compact('salesmen'));
    }

    public function beatPlannerData(Request $request): JsonResponse
    {
        $salesmen = $this->beatPlannerService->salesmen();

        $salesmanId = $request->integer('salesman_id') ?: (int) ($salesmen->first()['id'] ?? 0);
        $date = $request->string('date')->toString() ?: now()->toDateString();

        if (! $salesmanId) {
            return response()->json([
                'salesman' => null,
                'date' => $date,
                'stats' => [
                    'total_stops' => 0,
                    'mapped_stops' => 0,
                    'unmapped_stops' => 0,
                    'first_stop_time' => null,
                    'last_stop_time' => null,
                    'route_distance_km' => 0.0,
                ],
                'stops' => [],
            ]);
        }

        return response()->json($this->beatPlannerService->planFor($salesmanId, $date));
    }
}
