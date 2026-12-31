<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogStock\StoreCatalogStockRequest;
use App\Http\Requests\CatalogStock\UpdateCatalogStockRequest;
use App\Models\Catalog;
use App\Models\CatalogStock;
use App\Services\CatalogStockService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogStockController extends Controller
{
    public function __construct(
        private CatalogStockService $catalogStockService,
    ) {}

    public function index(): View
{
    $catalogs = Catalog::query()
        ->where('status', 'active')
        ->orderBy('name')
        ->get(['id', 'name', 'code']);

    $branches = BranchAccess::options(
        ['id', 'name', 'code', 'country_id'],
        activeOnly: true
    )
        ->loadMissing('country')
        ->map(fn ($branch) => [
            'id' => $branch->id,
            'name' => $branch->name,
            'code' => $branch->code,
            'country_name' => $branch->country?->name,
        ]);

    return view('catalog-stocks.index', compact('catalogs', 'branches'));
}
    public function data(Request $request): JsonResponse
    {
        $paginator = $this->catalogStockService->paginate([
            'search' => $request->string('search')->toString(),
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'stock_min' => $request->filled('stock_min') ? $request->integer('stock_min') : null,
            'stock_max' => $request->filled('stock_max') ? $request->integer('stock_max') : null,
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->catalogStockService->stats();

        return response()->json($payload);
    }

    public function store(StoreCatalogStockRequest $request): JsonResponse
    {
        $stock = $this->catalogStockService->create($request->validated());

        return response()->json([
            'message' => 'Catalog stock '.$stock->stock_number.' was created successfully.',
            'data' => $this->catalogStockService->find($stock),
        ], 201);
    }

    public function update(UpdateCatalogStockRequest $request, CatalogStock $catalogStock): JsonResponse
    {
        $stock = $this->catalogStockService->update($catalogStock, $request->validated());

        return response()->json([
            'message' => 'Catalog stock '.$stock->stock_number.' was updated successfully.',
            'data' => $this->catalogStockService->find($stock),
        ]);
    }

    public function destroy(CatalogStock $catalogStock): JsonResponse
    {
        $stockNumber = $catalogStock->stock_number;
        $this->catalogStockService->delete($catalogStock);

        return response()->json(['message' => "Catalog stock {$stockNumber} was deleted successfully."]);
    }
}
