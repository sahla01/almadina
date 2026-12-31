<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerCatalogDamageRequest;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CustomerCatalogDamage;
use App\Services\CustomerCatalogDamageService;
use App\Support\BranchAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerCatalogDamageController extends Controller
{
    public function __construct(
        private CustomerCatalogDamageService $service,
    ) {}

    public function store(CustomerCatalogDamageRequest $request): JsonResponse
    {
        $damage = $this->service->report($request->validated());

        return response()->json([
            'status' => true,
            'message' => 'Customer catalog damage/loss recorded successfully.',
            'result' => $damage->load([
                'customer',
                'salesman.user',
                'catalog',
                'batch',
                'allocation',
                'creator',
            ]),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->service->paginateForManagement($request));
    }

    public function reportPage(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            return $this->export($request, $request->string('kind', 'damage')->toString());
        }

        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);

        return view('reports.customer-catalog-activity', [
            'reportKind' => 'damage',
            'branches' => $branches,
            'catalogs' => $catalogs,
        ]);
    }

    public function returnsReportPage(Request $request): View|Response|StreamedResponse
    {
        if ($request->has('export')) {
            return $this->export($request, $request->string('kind', 'return')->toString());
        }

        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);

        return view('reports.customer-catalog-activity', [
            'reportKind' => 'return',
            'branches' => $branches,
            'catalogs' => $catalogs,
        ]);
    }

    public function reportData(Request $request): JsonResponse|Response|StreamedResponse
    {
        if ($request->has('export')) {
            $kind = $request->string('kind', 'damage')->toString();

            return $this->export($request, $kind);
        }

        $kind = $request->validate([
            'kind' => ['required', 'in:damage,return,godown-return'],
        ])['kind'];

        $report = match ($kind) {
            'damage' => $this->service->paginateForManagement($request),
            'return' => $this->service->paginateReturnsForManagement($request),
            'godown-return' => $this->service->paginateSalesmanReturnsForManagement($request),
        };

        return response()->json($report);
    }

    public function reportHandover(Request $request, CustomerCatalogDamage $damage): JsonResponse
    {
        $damage = $this->service->handover($damage, (int) $request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Damage record handover confirmed.',
            'result' => $damage,
        ]);
    }

    public function handover(Request $request, CustomerCatalogDamage $damage): JsonResponse
    {
        $damage = $this->service->handover($damage, (int) $request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Customer catalog damage record handed over successfully.',
            'result' => $damage,
        ]);
    }

    private function export(Request $request, string $kind): Response|StreamedResponse
    {
        $exportType = strtolower($request->string('export')->toString());
        if (! in_array($exportType, ['excel', 'pdf'], true)) {
            abort(400, 'Invalid export format requested.');
        }

        $filters = [
            'search' => $request->string('search')->trim()->toString() ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'date_from' => $request->string('date_from')->trim()->toString() ?: null,
            'date_to' => $request->string('date_to')->trim()->toString() ?: null,
            'type' => $request->string('type')->trim()->toString() ?: null,
            'status' => $request->string('status')->trim()->toString() ?: null,
        ];

        $timezone = $this->resolveTimezone();

        if ($kind === 'damage') {
            $items = $this->service->getDamagesForExport($filters);

            if ($exportType === 'excel') {
                return $this->exportDamageExcel($items, $timezone);
            }

            return $this->exportDamagePdf($items, $filters, $timezone);
        }

        $isGodown = $kind === 'godown-return';
        $items = $isGodown
            ? $this->service->getSalesmanReturnsForExport($filters)
            : $this->service->getReturnsForExport($filters);

        if ($exportType === 'excel') {
            return $this->exportReturnsExcel($items, $kind, $timezone);
        }

        return $this->exportReturnsPdf($items, $kind, $filters, $timezone);
    }

    private function resolveTimezone(): string
    {
        $user = auth()->user();

        $tz = $user?->branch?->country?->settings['timezone']
            ?? $user?->country?->settings['timezone']
            ?? null;

        if ($tz) {
            return $tz;
        }

        return config('app.display_timezone', 'Asia/Kolkata');
    }

    /**
     * @param  Collection<int, CustomerCatalogDamage>  $items
     */
    private function exportDamageExcel(Collection $items, string $timezone): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="catalog_damage_loss_report_'.date('Y_m_d_His').'.csv"',
        ];

        $callback = function () use ($items, $timezone): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'Code',
                'Date',
                'Customer / Source',
                'Salesman',
                'Catalog Name',
                'Catalog Code',
                'Batch Number',
                'Issue Type',
                'Quantity',
                'Status',
                'Handed Over To',
                'Handed Over At',
                'Notes',
            ]);

            foreach ($items as $damage) {
                $customerName = $damage->customer?->shop_name
                    ?: ($damage->customer?->name ?: ($damage->customer_id ? '—' : 'Salesman Stock'));

                fputcsv($file, [
                    $damage->code,
                    $damage->reported_at ? $damage->reported_at->timezone($timezone)->format('d M Y, h:i A') : '—',
                    $customerName,
                    $damage->salesman?->user?->name ?? '—',
                    $damage->catalog?->name ?? '—',
                    $damage->catalog?->code ?? '—',
                    $damage->batch?->batch_number ?? '—',
                    ucfirst((string) $damage->type),
                    $damage->quantity,
                    $damage->status === 'handed_over' ? 'Handed over' : 'Reported',
                    $damage->recipient?->name ?? '—',
                    $damage->handed_over_at ? $damage->handed_over_at->timezone($timezone)->format('d M Y, h:i A') : '—',
                    $damage->notes ?? '—',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * @param  Collection<int, mixed>  $items
     */
    private function exportReturnsExcel(Collection $items, string $kind, string $timezone): StreamedResponse
    {
        $isGodown = $kind === 'godown-return';
        $filenamePrefix = $isGodown ? 'godown_returns_report_' : 'customer_catalog_returns_report_';
        $targetHeader = $isGodown ? 'Destination' : 'Customer';
        $flowDefault = $isGodown ? 'Salesman -> Godown' : 'Customer -> Salesman';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filenamePrefix.date('Y_m_d_His').'.csv"',
        ];

        $callback = function () use ($items, $isGodown, $timezone, $targetHeader, $flowDefault): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'Code',
                'Date',
                $targetHeader,
                'Salesman',
                'Catalog Name',
                'Catalog Code',
                'Batch Number',
                'Return Flow',
                'Quantity',
                'Notes',
            ]);

            foreach ($items as $return) {
                $target = $isGodown
                    ? 'Godown'
                    : ($return->customer?->shop_name ?: ($return->customer?->name ?: '—'));

                fputcsv($file, [
                    $return->code,
                    $return->returned_at ? $return->returned_at->timezone($timezone)->format('d M Y, h:i A') : '—',
                    $target,
                    $return->salesman?->user?->name ?? '—',
                    $return->catalog?->name ?? '—',
                    $return->catalog?->code ?? '—',
                    $return->batch?->batch_number ?? '—',
                    $flowDefault,
                    $return->quantity,
                    $return->notes ?? '—',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * @param  Collection<int, CustomerCatalogDamage>  $items
     * @param  array<string, mixed>  $filters
     */
    private function exportDamagePdf(Collection $items, array $filters, string $timezone): Response
    {
        $filterSummary = [];
        $filterSummary[] = [
            'label' => 'Date From',
            'value' => $filters['date_from'] ?: 'All time',
        ];
        $filterSummary[] = [
            'label' => 'Date To',
            'value' => $filters['date_to'] ?: 'All time',
        ];
        if (! empty($filters['branch_id'])) {
            $branch = Branch::find($filters['branch_id']);
            $filterSummary[] = [
                'label' => 'Branch',
                'value' => $branch ? $branch->name : 'Branch #'.$filters['branch_id'],
            ];
        }
        if (! empty($filters['catalog_id'])) {
            $catalog = Catalog::find($filters['catalog_id']);
            $filterSummary[] = [
                'label' => 'Catalog',
                'value' => $catalog ? $catalog->name : 'Catalog #'.$filters['catalog_id'],
            ];
        }
        if (! empty($filters['search'])) {
            $filterSummary[] = [
                'label' => 'Search',
                'value' => $filters['search'],
            ];
        }
        if (! empty($filters['type'])) {
            $filterSummary[] = [
                'label' => 'Issue Type',
                'value' => ucfirst((string) $filters['type']),
            ];
        }
        if (! empty($filters['status'])) {
            $filterSummary[] = [
                'label' => 'Status',
                'value' => $filters['status'] === 'handed_over' ? 'Handed Over' : 'Reported',
            ];
        }

        $totalCount = $items->count();
        $totalQuantity = (int) $items->sum('quantity');
        $damagedQuantity = (int) $items->where('type', 'damaged')->sum('quantity');
        $lostQuantity = (int) $items->where('type', 'lost')->sum('quantity');
        $handedOverCount = (int) $items->where('status', 'handed_over')->count();

        $pdfData = [
            'appName' => config('app.name', 'Al Madina Group'),
            'generatedAt' => now()->timezone($timezone)->format('d M Y, h:i A'),
            'totalCount' => $totalCount,
            'filterSummary' => $filterSummary,
            'kpis' => [
                'total_records' => $totalCount,
                'total_quantity' => $totalQuantity,
                'damaged_quantity' => $damagedQuantity,
                'lost_quantity' => $lostQuantity,
                'handed_over_count' => $handedOverCount,
            ],
            'items' => $items,
            'timezone' => $timezone,
            'dateFrom' => $filters['date_from'] ?: 'All time',
            'dateTo' => $filters['date_to'] ?: 'All time',
        ];

        $pdf = Pdf::loadView('reports.pdf.catalog-damage', $pdfData)
            ->setPaper('a4', 'landscape');

        return $pdf->download('catalog_damage_loss_report_'.date('Y_m_d_His').'.pdf');
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @param  array<string, mixed>  $filters
     */
    private function exportReturnsPdf(Collection $items, string $kind, array $filters, string $timezone): Response
    {
        $isGodown = $kind === 'godown-return';
        $reportTitle = $isGodown ? 'Salesman Godown Returns Report' : 'Customer Catalog Returns Report';
        $reportSubtitle = $isGodown ? 'Catalogs returned from salesmen to godown' : 'Catalogs returned from customers to salesmen';
        $filenamePrefix = $isGodown ? 'godown_returns_report_' : 'customer_catalog_returns_report_';

        $filterSummary = [];
        $filterSummary[] = [
            'label' => 'Date From',
            'value' => $filters['date_from'] ?: 'All time',
        ];
        $filterSummary[] = [
            'label' => 'Date To',
            'value' => $filters['date_to'] ?: 'All time',
        ];
        if (! empty($filters['branch_id'])) {
            $branch = Branch::find($filters['branch_id']);
            $filterSummary[] = [
                'label' => 'Branch',
                'value' => $branch ? $branch->name : 'Branch #'.$filters['branch_id'],
            ];
        }
        if (! empty($filters['catalog_id'])) {
            $catalog = Catalog::find($filters['catalog_id']);
            $filterSummary[] = [
                'label' => 'Catalog',
                'value' => $catalog ? $catalog->name : 'Catalog #'.$filters['catalog_id'],
            ];
        }
        if (! empty($filters['search'])) {
            $filterSummary[] = [
                'label' => 'Search',
                'value' => $filters['search'],
            ];
        }
        $filterSummary[] = [
            'label' => 'Return Flow',
            'value' => $isGodown ? 'Salesman -> Godown' : 'Customer -> Salesman',
        ];

        $totalCount = $items->count();
        $totalQuantity = (int) $items->sum('quantity');
        $uniqueCatalogs = $items->pluck('catalog_id')->unique()->count();
        $uniqueSalesmen = $items->pluck('salesman_id')->unique()->count();

        $pdfData = [
            'appName' => config('app.name', 'Al Madina Group'),
            'generatedAt' => now()->timezone($timezone)->format('d M Y, h:i A'),
            'reportTitle' => $reportTitle,
            'reportSubtitle' => $reportSubtitle,
            'kind' => $kind,
            'isGodown' => $isGodown,
            'totalCount' => $totalCount,
            'filterSummary' => $filterSummary,
            'kpis' => [
                'total_records' => $totalCount,
                'total_quantity' => $totalQuantity,
                'unique_catalogs' => $uniqueCatalogs,
                'unique_salesmen' => $uniqueSalesmen,
            ],
            'items' => $items,
            'timezone' => $timezone,
            'dateFrom' => $filters['date_from'] ?: 'All time',
            'dateTo' => $filters['date_to'] ?: 'All time',
        ];

        $pdf = Pdf::loadView('reports.pdf.catalog-returns', $pdfData)
            ->setPaper('a4', 'landscape');

        return $pdf->download($filenamePrefix.date('Y_m_d_His').'.pdf');
    }
}
