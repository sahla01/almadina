<?php

namespace App\Http\Controllers;

use App\Http\Requests\Area\StoreAreaRequest;
use App\Http\Requests\Area\UpdateAreaRequest;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Country;
use App\Models\Salesman;
use App\Services\AreaService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AreaController extends Controller
{
    public function __construct(
        private AreaService $areaService,
    ) {}

    public function index(): View
    {
        $countries = Country::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $branches = BranchAccess::options(['id', 'name', 'country_id'], activeOnly: true);

        $nextCode = $this->areaService->nextCode();

        return view('areas.index', compact(
            'countries',
            'branches',
            'nextCode'
        ));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->areaService->paginate(
            $request->string('search')->toString(),
            $request->string('status', 'all')->toString(),
            $request->integer('country_id') ?: null,
            $request->integer('branch_id') ?: null,
            $request->integer('page', 1),
            $request->integer('per_page', 15),
        );

        $payload = $paginator->toArray();
        $payload['data'] = collect($paginator->items())->map(fn (Area $area) => $this->transformArea($area));
        $payload['stats'] = $this->areaService->stats();

        return response()->json($payload);
    }

    public function store(StoreAreaRequest $request): JsonResponse
    {
        $area = $this->areaService->create($request->validated());

        return response()->json(['data' => $this->transformArea($area->load(['country:id,name', 'branch:id,name']))], 201);
    }

    public function update(UpdateAreaRequest $request, Area $area): JsonResponse
    {
        $area = $this->areaService->update($area, $request->validated());

        return response()->json(['data' => $this->transformArea($area)]);
    }

    public function toggle(Area $area): JsonResponse
    {
        $area = $this->areaService->toggleActive($area);

        return response()->json(['data' => $this->transformArea($area)]);
    }

    public function destroy(Area $area): JsonResponse
    {
        $this->areaService->delete($area);

        return response()->json(['message' => 'Area deleted successfully.']);
    }

    public function byBranch(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user() ?? $request->user();
        $salesman = null;

        if ($request->filled('salesman_id')) {
            $salesman = Salesman::query()
                ->where('id', $request->input('salesman_id'))
                ->orWhere('user_id', $request->input('salesman_id'))
                ->first();
        }

        if (! $salesman) {
            $salesman = $user?->salesman;
        }

        $branchId = $request->integer('branch_id') ?: ($salesman?->branch_id);

        $branchQuery = Branch::query()
            ->where('is_active', true);

        BranchAccess::constrain($branchQuery, 'id', null, $user);

        if ($branchId) {
            $branchQuery->where('id', $branchId);
        }

        $branchIds = $branchQuery->pluck('id');

        $areasQuery = Area::query()
            ->where('is_active', true);

        if ($salesman) {
            $assignedAreaIds = $salesman->areas()
                ->where('is_active', true)
                ->pluck('areas.id')
                ->all();

            if (! empty($assignedAreaIds)) {
                $areasQuery->whereIn('id', $assignedAreaIds);
                if ($branchId) {
                    $areasQuery->where('branch_id', $branchId);
                }
            } else {
                $areasQuery->whereIn('branch_id', $branchIds);
            }
        } else {
            $areasQuery->whereIn('branch_id', $branchIds);
        }

        $areas = $areasQuery
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'branch_id',
            ]);

        return response()->json([
            'status' => true,
            'data' => $areas,
        ]);
    }

    private function transformArea(Area $area): array
    {
        return [
            'id' => $area->id,
            'code' => $area->code,
            'name' => $area->name,
            'country_id' => $area->country_id,
            'country' => $area->country?->name,
            'branch_id' => $area->branch_id,
            'branch' => $area->branch?->name,
            'is_active' => $area->is_active,
            'created_at' => $area->created_at,
        ];
    }
}
