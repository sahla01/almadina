<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogAllocation\StoreCatalogAllocationRequest;
use App\Http\Requests\CatalogAllocation\StoreSalesmanCatalogAllocationRequest;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Services\CatalogAllocationService;
use App\Support\BranchAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class CatalogAllocationController extends Controller
{
    public function __construct(
        private CatalogAllocationService $catalogAllocationService,
    ) {}

    public function index(): View
    {
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);
        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);

        return view('catalog-allocations.index', compact('catalogs', 'branches'));
    }

    public function allocate(CatalogBatch $catalogBatch): View
    {
        $batch = $this->catalogAllocationService->findBatch($catalogBatch);
        $salesmen = $this->activeSalesmen($catalogBatch->branch_id);

        return view('catalog-allocations.allocate', [
            'batch' => $batch,
            'salesmen' => $salesmen,
        ]);
    }

    public function assign(Request $request): View
    {
        return view('catalog-allocations.assign', [
            'salesmen' => $this->activeSalesmen(),
            'preselectedSalesmanId' => $request->integer('salesman_id') ?: null,
        ]);
    }

    public function availableBatches(Request $request): JsonResponse
    {
        $salesman = Salesman::query()->find($request->integer('salesman_id'));

        if (! $salesman instanceof Salesman || ($salesman->branch_id && ! BranchAccess::allows((int) $salesman->branch_id))) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => $this->catalogAllocationService->availableBatchesForSalesman($salesman),
        ]);
    }

    public function salesmanAllocations(Salesman $salesman): JsonResponse
    {
        if ($salesman->branch_id && ! BranchAccess::allows((int) $salesman->branch_id)) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => $this->catalogAllocationService->allocationsForSalesman($salesman),
        ]);
    }

    private function activeSalesmen(?int $branchId = null): Collection
    {
        $query = Salesman::query()
            ->with(['user:id,name', 'branch:id,name,code'])
            ->where('is_active', true);
        BranchAccess::constrain($query, 'branch_id', $branchId);

        return $query
            ->get(['id', 'user_id', 'employee_code', 'branch_id'])
            ->map(fn (Salesman $salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name,
                'employee_code' => $salesman->employee_code,
                'branch_id' => $salesman->branch_id,
                'branch' => $salesman->branch?->name,
                'branch_code' => $salesman->branch?->code,
            ])
            ->values();
    }

    public function data(Request $request): JsonResponse
    {
        try {
            $paginator = $this->catalogAllocationService->paginateBatches([
                'search' => $request->string('search')->toString(),
                'catalog_id' => $request->integer('catalog_id') ?: null,
                'branch_id' => $request->integer('branch_id') ?: null,
                'date_from' => $request->string('date_from')->toString() ?: null,
                'date_to' => $request->string('date_to')->toString() ?: null,
                'available_min' => $request->filled('available_min') ? $request->integer('available_min') : null,
                'available_max' => $request->filled('available_max') ? $request->integer('available_max') : null,
                'allocated_min' => $request->filled('allocated_min') ? $request->integer('allocated_min') : null,
                'allocated_max' => $request->filled('allocated_max') ? $request->integer('allocated_max') : null,
                'availability' => $request->string('availability', 'all')->toString(),
                'sort_by' => $request->string('sort_by', 'created_at')->toString(),
                'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
                'page' => $request->integer('page', 1),
                'per_page' => $request->integer('per_page', 10),
            ]);
            $payload = $paginator->toArray();
            $payload['stats'] = $this->catalogAllocationService->stats();
        } catch (QueryException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to load catalog allocation data. Please try again.',
            ], 500);
        }

        return response()->json($payload);
    }

    public function show(CatalogBatch $catalogBatch): JsonResponse
    {
        return response()->json([
            'data' => $this->catalogAllocationService->findBatch($catalogBatch),
        ]);
    }

    public function allocations(CatalogBatch $catalogBatch): JsonResponse
    {
        return response()->json([
            'data' => $this->catalogAllocationService->allocationsForBatch($catalogBatch),
        ]);
    }

    public function store(StoreCatalogAllocationRequest $request): JsonResponse
    {
        $catalogBatch = CatalogBatch::query()->findOrFail($request->integer('catalog_batch_id'));

        $created = $this->catalogAllocationService->allocate($catalogBatch, $request->input('allocations'));

        return response()->json([
            'message' => count($created) > 1
                ? count($created).' allocations were created successfully.'
                : 'Allocation was created successfully.',
            'data' => $created,
            'batch' => $catalogBatch->fresh(),
        ], 201);
    }

    public function storeForSalesman(StoreSalesmanCatalogAllocationRequest $request): JsonResponse
    {
        $salesman = Salesman::query()->with('user:id,name')->findOrFail($request->integer('salesman_id'));

        $created = $this->catalogAllocationService->allocateToSalesman(
            $salesman,
            $request->input('allocations'),
        );

        $name = $salesman->user?->name ?? 'the salesman';

        return response()->json([
            'message' => count($created) > 1
                ? count($created).' catalogs were allocated to '.$name.'.'
                : 'Catalog was allocated to '.$name.'.',
            'data' => $created,
        ], 201);
    }

    public function destroy(CatalogAllocation $catalogAllocation): JsonResponse
    {
        $this->catalogAllocationService->cancel($catalogAllocation);

        return response()->json(['message' => 'Allocation was cancelled and the stock was returned to the batch.']);
    }
}
