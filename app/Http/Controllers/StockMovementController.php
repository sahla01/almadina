<?php

namespace App\Http\Controllers;

use App\Models\Catalog;
use App\Models\Salesman;
use App\Services\StockMovementService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    public function __construct(
        private StockMovementService $stockMovementService,
    ) {}

    public function index(): View
    {
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);
        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);
        $salesmenQuery = Salesman::query()
            ->with('user:id,name')
            ->where('is_active', true);
        BranchAccess::constrain($salesmenQuery);
        $salesmen = $salesmenQuery
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'employee_code'])
            ->map(fn (Salesman $salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name,
                'employee_code' => $salesman->employee_code,
            ])
            ->values();

        return view('stock-movements.index', compact('catalogs', 'branches', 'salesmen'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->stockMovementService->paginate([
            'search' => $request->string('search')->toString(),
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'movement_type' => $request->string('movement_type')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'quantity_min' => $request->filled('quantity_min') ? $request->integer('quantity_min') : null,
            'quantity_max' => $request->filled('quantity_max') ? $request->integer('quantity_max') : null,
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->stockMovementService->stats();

        return response()->json($payload);
    }

    public function stockSummary()
    {
        return response()->json(
            $this->stockMovementService->stockSummary()
        );
    }
}
