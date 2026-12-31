<?php

namespace App\Http\Controllers;

use App\Models\Catalog;
use App\Models\Customer;
use App\Models\Salesman;
use App\Services\CatalogDispatchService;
use App\Services\VisitService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VisitController extends Controller
{
    public function __construct(
        private VisitService $visitService,
        private CatalogDispatchService $dispatchService,
    ) {}

    public function index(): View
    {
        $customersQuery = Customer::query();
        BranchAccess::constrain($customersQuery);
        $customers = $customersQuery->orderBy('name')->get(['id', 'name', 'code', 'shop_name']);

        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);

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

        return view('visits.index', compact('customers', 'catalogs', 'salesmen'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->visitService->paginate([
            'search' => $request->string('search')->toString(),
            'visit_type' => $request->string('visit_type', 'all')->toString(),
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'customer_id' => $request->integer('customer_id') ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'sort_by' => $request->string('sort_by', 'visit_date')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->visitService->stats();

        return response()->json($payload);
    }

    public function dispatchesData(Request $request): JsonResponse
    {
        $paginator = $this->dispatchService->paginate([
            'search' => $request->string('search')->toString(),
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'quantity_min' => $request->filled('quantity_min') ? $request->integer('quantity_min') : null,
            'quantity_max' => $request->filled('quantity_max') ? $request->integer('quantity_max') : null,
            'sort_by' => $request->string('sort_by', 'dispatched_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->dispatchService->stats();

        return response()->json($payload);
    }

    public function overview(): JsonResponse
    {
        $visitStats = $this->visitService->stats();
        $dispatchStats = $this->dispatchService->stats();

        return response()->json([
            'total_visits' => $visitStats['total'],
            'total_dispatches' => $dispatchStats['total'],
            'dispatched_quantity' => $dispatchStats['quantity'],
            'customers_reached' => $visitStats['customers'],
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'visit_type' => 'nullable|max:200',
            'remarks' => 'nullable|max:200',
            'latitude' => 'required',
            'longitude' => 'required',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        return response()->json(
            $this->visitService->storeVisit($request)
        );
    }

    public function customerVisitTimeline(Request $request, $salesmanId)
    {
        if ($request->has('branch_id') && in_array($request->query('branch_id'), ['null', 'all', '', '0', 0], true)) {
            $request->merge(['branch_id' => null]);
        }

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'salesman_id' => ['nullable', 'exists:salesmen,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $user = $request->user('api') ?? auth('api')->user();

        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $result = $this->visitService->customerVisitTimeline(
            $request,
            (int) $salesmanId,
            $branchId
        );

        return response()->json($result);
    }

    public function salesmanVisitReport(Request $request): JsonResponse
    {
        return response()->json(
            $this->visitService->salesmanVisitReport($request)
        );
    }
}
