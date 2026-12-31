<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\DispatchCatalogRequest;
use App\Http\Requests\Catalog\StoreCatalogRequest;
use App\Http\Requests\Catalog\UpdateCatalogRequest;
use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Services\CatalogService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogController extends Controller
{
    public function __construct(
        private CatalogService $catalogService,
    ) {}

    public function index(): View
    {
        $categories = CatalogCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('catalogs.index', compact('categories'));
    }

    public function show(Catalog $catalog, Request $request): View
    {
        $catalog->load('category');

        $branchId = $request->integer('branch_id') ?: null;
        $detail = $this->catalogService->detail($catalog, $branchId);
        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);

        return view('catalogs.show', [
            'catalog' => $catalog,
            'stats' => $detail['stats'],
            'batches' => $detail['batches'],
            'salesmen' => $detail['salesmen'],
            'allocations' => $detail['allocations'],
            'customerCatalogSummary' => $detail['customerCatalogSummary'],
            'customersWithoutCatalog' => $detail['customersWithoutCatalog'] ?? [],
            'dispatchHistory' => $detail['dispatchHistory'],
            'damageReturnHistory' => $detail['damageReturnHistory'] ?? [],
            'branches' => $branches,
            'selectedBranchId' => $branchId,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->catalogService->paginate([
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'catalog_category_id' => $request->integer('catalog_category_id') ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->catalogService->stats();

        return response()->json($payload);
    }

    public function nextCode(): JsonResponse
    {
        return response()->json(['code' => $this->catalogService->nextCode()]);
    }

    public function store(StoreCatalogRequest $request): JsonResponse
    {
        $catalog = $this->catalogService->create($request->validated());

        return response()->json(['data' => $catalog], 201);
    }

    public function update(UpdateCatalogRequest $request, Catalog $catalog): JsonResponse
    {
        $catalog = $this->catalogService->update($catalog, $request->validated());

        return response()->json(['data' => $catalog]);
    }

    public function toggle(Catalog $catalog): JsonResponse
    {
        $catalog = $this->catalogService->toggleStatus($catalog);

        return response()->json(['data' => $catalog]);
    }

    public function destroy(Catalog $catalog): JsonResponse
    {
        $this->catalogService->delete($catalog);

        return response()->json(['message' => 'Catalog deleted successfully.']);
    }

    public function catalogBatches(Request $request): JsonResponse
    {
        return response()->json(
            $this->catalogService->catalogBatches($request)
        );
    }

    public function dispatchCatalog(DispatchCatalogRequest $request): JsonResponse
    {
        return response()->json(
            $this->catalogService->dispatchCatalog($request)
        );
    }

   public function catalogList(Request $request): JsonResponse
   {
    $validated = $request->validate([
        'search' => ['nullable', 'string', 'max:100'],
        'q' => ['nullable', 'string', 'max:100'],
    ]);

    $search = trim($validated['search'] ?? '');

    if ($search === '') {
        $search = trim($validated['q'] ?? '');
    }

    $catalogs = Catalog::query()
        ->where('status', 'active')
        ->when($search !== '', function ($query) use ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        })
        ->orderBy('name')
        ->get([
            'id',
            'name',
            'code',
            'image_path',
            'status',
        ])
        ->map(fn (Catalog $catalog) => [
            'id' => $catalog->id,
            'name' => $catalog->name,
            'code' => $catalog->code,
            'image_url' => $catalog->image_url,
            'status' => $catalog->status,
        ]);

    return response()->json([
        'status' => true,
        'message' => 'Catalogs fetched successfully.',
        'data' => $catalogs,
    ]);
}

    public function exportCustomerSummary(Catalog $catalog, Request $request): StreamedResponse
    {
        $branchId = $request->integer('branch_id') ?: null;
        $detail = $this->catalogService->detail($catalog, $branchId);
        $items = $detail['customerCatalogSummary'] ?? [];

        $filename = Str::slug($catalog->code ?: $catalog->name).'_customer_catalog_summary_'.date('Y_m_d_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($items): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'Customer Code',
                'Shop Name',
                'Customer Name',
                'Salesman',
                'Dispatched Quantity',
                // 'Opening Stock Quantity',
                // 'Total Holding Quantity',
            ]);

            foreach ($items as $item) {
                fputcsv($file, [
                    $item['customer_code'] ?? '—',
                    $item['shop_name'] ?? '—',
                    $item['customer_name'] ?? '—',
                    $item['salesman_name'] ?? '—',
                    $item['dispatch_quantity'] ?? 0,
                    // $item['opening_stock_quantity'] ?? 0,
                    // $item['count'] ?? 0,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportCustomersWithoutCatalog(Catalog $catalog, Request $request): StreamedResponse
    {
        $branchId = $request->integer('branch_id') ?: null;
        $detail = $this->catalogService->detail($catalog, $branchId);
        $items = $detail['customersWithoutCatalog'] ?? [];

        $filename = Str::slug($catalog->code ?: $catalog->name).'_customers_without_catalog_'.date('Y_m_d_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($items): void {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'Customer Code',
                'Shop Name',
                'Customer Name',
                'Phone',
                'Assigned Salesman',
            ]);

            foreach ($items as $item) {
                fputcsv($file, [
                    $item['customer_code'] ?? '—',
                    $item['shop_name'] ?? '—',
                    $item['customer_name'] ?? '—',
                    $item['phone'] ?? '—',
                    $item['salesman_name'] ?? '—',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
