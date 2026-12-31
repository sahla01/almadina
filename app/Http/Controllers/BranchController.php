<?php

namespace App\Http\Controllers;

use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Country;
use App\Models\Salesman;
use App\Services\BranchService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(
        private BranchService $branchService,
    ) {}

    public function index(): View
    {
        $countries = Country::query()->orderBy('name')->get(['id', 'name']);

        return view('branches.index', compact('countries'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->branchService->paginate(
            $request->string('search')->toString(),
            $request->string('status', 'all')->toString(),
            $request->integer('page', 1),
            $request->integer('per_page', 10),
        );

        $payload = $paginator->toArray();
        $payload['stats'] = $this->branchService->stats();

        return response()->json($payload);
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        $branch = $this->branchService->create($request->validated());

        return response()->json(['data' => $branch], 201);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        $branch = $this->branchService->update($branch, $request->validated());

        return response()->json(['data' => $branch]);
    }

    public function toggle(Branch $branch): JsonResponse
    {
        $branch = $this->branchService->toggleActive($branch);

        return response()->json(['data' => $branch]);
    }

    public function destroy(Branch $branch): JsonResponse
    {
        $this->branchService->delete($branch);

        return response()->json(['message' => 'Branch deleted successfully.']);
    }

    public function branchStockDetail($branchId)
    {
        abort_unless(BranchAccess::allows((int) $branchId), 404);

        return response()->json(
            $this->branchService->branchStockDetail($branchId)
        );
    }

    public function getBranches(Request $request): JsonResponse
    {
        $branchQuery = Branch::query();
        BranchAccess::constrain($branchQuery, 'id');

        $branches = $branchQuery
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'country_id']);

        return response()->json([
            'status' => true,
            'data' => $branches,
        ]);
    }

    public function branchStockViewAll(Request $request, Branch $branch): JsonResponse
    {
        abort_unless(BranchAccess::allows((int) $branch->id), 404);

        return response()->json(
            $this->branchService->branchStockViewAll(
                $branch->id,
                $request
            )
        );
    }

    public function branchCatalogStockDetail(Request $request, Branch $branch, ?Catalog $catalog = null): JsonResponse
    {
        abort_unless(BranchAccess::allows((int) $branch->id), 404);

        $catalogId = $catalog?->id ?? (int) $request->input('catalog_id');
        abort_unless($catalogId > 0, 400, 'Catalog ID is required.');

        return response()->json(
            $this->branchService->branchCatalogStockDetail($branch->id, $catalogId, $request)
        );
    }

    public function salesmanCatalogCustomers(Request $request,Branch $branch,Catalog $catalog,Salesman $salesman
      ): JsonResponse {
          abort_unless(BranchAccess::allows((int) $branch->id), 404);
      
          return response()->json(
              $this->branchService->salesmanCatalogCustomers(
                  $branch->id,
                  $catalog->id,
                  $salesman->id
              )
          );
      }
}
