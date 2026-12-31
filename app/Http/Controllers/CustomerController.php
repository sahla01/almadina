<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerListRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Area;
use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Route;
use App\Models\Salesman;
use App\Models\Visit;
use App\Services\CustomerService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private CustomerService $customerService,
    ) {}

    public function index(): View
    {
        $countries = Country::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
        $branches = BranchAccess::options(['id', 'name', 'country_id']);
        $areasQuery = Area::query()->where('is_active', true);
        BranchAccess::constrain($areasQuery);
        $areas = $areasQuery->orderBy('name')->get(['id', 'name', 'branch_id']);
        $salesmenQuery = Salesman::query()
            ->with(['user', 'areas:id,name,branch_id'])
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            });

        BranchAccess::constrain($salesmenQuery);

        $salesmen = $salesmenQuery->get()->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->user?->name ?? '—',
            'branch_id' => $s->branch_id,
            'area_ids' => $s->areas->pluck('id')->values()->all(),
        ]);
        $customerGroups = CustomerGroup::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $routesQuery = Route::query()->where('is_active', true);
        BranchAccess::constrain($routesQuery);
        $routes = $routesQuery->orderBy('name')->get(['id', 'name', 'branch_id', 'is_active']);

        return view('customers.index', compact('countries', 'branches', 'areas', 'salesmen', 'customerGroups', 'routes'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->customerService->list([
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'customer_type' => $request->string('customer_type', 'all')->toString(),
            'country_id' => $request->integer('country_id') ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'salesman_id' => $request->integer('salesman_id') ?: null,
            'customer_group_id' => $request->integer('customer_group_id') ?: null,
            'route_id' => $request->integer('route_id') ?: null,
            'area_id' => $request->integer('area_id') ?: null,
            'city' => $request->string('city')->toString(),
            'sort_by' => $request->string('sort_by', 'id')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'per_page' => $request->integer('per_page', 15),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->customerService->stats();

        return response()->json($payload);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = $this->customerService->create(
            $request->validated(),
            $request->user()->id,
        );

        return response()->json(['data' => $customer], 201);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer = $this->customerService->update($customer, $request->validated());

        return response()->json(['data' => $customer]);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->customerService->delete($customer);

        return response()->json(['message' => 'Customer deleted successfully.']);
    }

    public function show(Customer $customer): View
    {
        $customer->load([
            'country',
            'branch',
            'area',
            'salesman.user',
            'customerGroup',
            'route',
            'registeredBy',
        ]);

        $visitTypeCounts = $customer->visits()
            ->selectRaw('visit_type, count(*) as total')
            ->groupBy('visit_type')
            ->orderByDesc('total')
            ->pluck('total', 'visit_type');

        $totalVisits = $visitTypeCounts->sum();
        $lastVisitDate = $customer->visits()->max('visit_date');

        $topVisitTypes = $visitTypeCounts->take(4);
        $otherVisitTypeTotal = $visitTypeCounts->skip(4)->sum();

        if ($otherVisitTypeTotal > 0) {
            $topVisitTypes['other'] = $otherVisitTypeTotal;
        }

        /*
|--------------------------------------------------------------------------
| Customer Catalog Summary
|--------------------------------------------------------------------------
*/

        $dispatchSummary = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->with('catalog:id,name,code')
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        $openingStockSummary = OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        $returnedSummary = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        $damageSummary = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        $catalogIds = $dispatchSummary
            ->keys()
            ->merge($openingStockSummary->keys())
            ->unique()
            ->values();

        $customerCatalogSummary = $catalogIds->map(function ($catalogId) use (
            $dispatchSummary,
            $openingStockSummary,
            $returnedSummary,
            $damageSummary
        ) {
            $dispatch = $dispatchSummary->get($catalogId);
            $opening = $openingStockSummary->get($catalogId);

            $catalog = $dispatch?->catalog;

            if (! $catalog) {
                $catalog = Catalog::find($catalogId);
            }

            return [
                'catalog_id' => $catalogId,
                'catalog_name' => $catalog?->name ?? '—',
                'catalog_code' => $catalog?->code ?? '—',

                'count' => max(
                    0,
                    (int) ($dispatch?->quantity ?? 0)
                        + (int) ($opening?->quantity ?? 0)
                        - (int) ($returnedSummary->get($catalogId)?->quantity ?? 0)
                        - (int) ($damageSummary->get($catalogId)?->quantity ?? 0)
                ),
            ];
        });

        $stats = [
            'total_visits' => $totalVisits,
            'completed_visits' => $totalVisits,
            'last_visit_date' => $lastVisitDate,
            'visit_types' => $topVisitTypes,
        ];

        return view('customers.show', compact(
            'customer',
            'stats',
            'customerCatalogSummary'
        ));
    }

    public function updateLocation(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $customer->update([
            'latitude' => $customer->customer_type === 'individual' ? null : ($validated['latitude'] ?? null),
            'longitude' => $customer->customer_type === 'individual' ? null : ($validated['longitude'] ?? null),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Location updated successfully.',
            'latitude' => $customer->latitude,
            'longitude' => $customer->longitude,
        ]);
    }

    public function visitsData(Request $request, Customer $customer): JsonResponse
    {
        $query = $customer->visits()
            ->with(['salesman.user', 'dispatches.catalog']);

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();

            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhere('visit_type', 'like', "%{$search}%")
                    ->orWhereHas('salesman.user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // Start date
        if ($request->filled('start_date')) {
            $query->whereDate('visit_date', '>=', $request->start_date);
        }

        // End date
        if ($request->filled('end_date')) {
            $query->whereDate('visit_date', '<=', $request->end_date);
        }

        $visits = $query
            ->latest('visit_date')
            ->paginate($request->integer('per_page', 15));

        $data = $visits->getCollection()->map(fn ($v) => [
            'id' => $v->id,
            'code' => $v->code,
            'visit_date' => $v->visit_date,
            'visit_type' => $v->visit_type,
            'notes' => $v->notes,
            'salesman_name' => $v->salesman?->user?->name,
            'dispatches' => $v->dispatches->map(fn ($d) => [
                'id' => $d->id,
                'catalog_name' => $d->catalog?->name,
                'catalog_code' => $d->catalog?->code,
                'catalog_image_url' => $d->catalog?->image_url,
                'catalog_allocation_id' => $d->catalog_allocation_id,
                'quantity' => $d->quantity,
                'notes' => $d->notes,
            ]),
        ]);

        $payload = $visits->toArray();
        $payload['data'] = $data;

        return response()->json($payload);
    }

    public function customerStore(Request $request)
    {
        return response()->json(
            $this->customerService->customerStore($request)
        );
    }

    public function customerList(CustomerListRequest $request): JsonResponse
    {
        return response()->json(
            $this->customerService->customerList($request)
        );
    }

    public function customerAreas(Request $request): JsonResponse
    {
        return response()->json(
            $this->customerService->customerAreas($request)
        );
    }

    public function customerDetails($id)
    {
        return response()->json(
            $this->customerService->customerDetails($id)
        );
    }

    public function customerUpdate(Request $request, $id)
    {
        return response()->json(
            $this->customerService->customerUpdate($request, $id)
        );
    }

    public function customerHistory(Customer $customer)
    {
        return response()->json(
            $this->customerService->customerHistory($customer)
        );
    }

    public function historyDetails($type, $id)
    {
        return response()->json(
            $this->customerService->historyDetails($type, $id)
        );
    }

    public function getSalesmenByBranch(Request $request): JsonResponse
    {
        $branchId = $request->integer('branch_id');

        if (! $branchId) {
            return response()->json([
                'status' => true,
                'data' => [],
            ]);
        }

        $salesmenQuery = Salesman::query()
            ->with(['user', 'areas:id,name,branch_id'])
            ->where('branch_id', $branchId)
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            });

        BranchAccess::constrain($salesmenQuery);

        $salesmen = $salesmenQuery
            ->get()
            ->map(fn ($salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name ?? '—',
                'branch_id' => $salesman->branch_id,
                'area_ids' => $salesman->areas->pluck('id')->values()->all(),
            ])
            ->values();

        return response()->json([
            'status' => true,
            'data' => $salesmen,
        ]);
    }

    public function dispatchesData(Request $request, Customer $customer): JsonResponse
    {
        $query = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->with([
                'visit:id,code',
                'salesman.user',
                'catalog',
                'images',
            ]);

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());

            $query->where(function ($q) use ($search) {

                // Dispatch ID
                $q->where('id', 'like', "%{$search}%")

                    // Generated dispatch code: D00008
                    ->orWhere(function ($dispatchQuery) use ($search) {
                        if (preg_match('/^D(\d+)$/i', $search, $matches)) {
                            $dispatchId = (int) $matches[1];

                            $dispatchQuery->where('id', $dispatchId);
                        }
                    })

                    // Catalog name / code
                    ->orWhereHas('catalog', function ($catalogQuery) use ($search) {
                        $catalogQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })

                    // Notes
                    ->orWhere('notes', 'like', "%{$search}%")

                    // Visit code
                    ->orWhereHas('visit', function ($visitQuery) use ($search) {
                        $visitQuery->where('code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('salesman.user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });

            });
        }
        if ($request->filled('start_date')) {
            $query->whereDate('dispatched_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('dispatched_at', '<=', $request->end_date);
        }

        $dispatches = $query
            ->latest('dispatched_at')
            ->paginate($request->integer('per_page', 15));

        $data = $dispatches->getCollection()->map(function ($dispatch) use ($customer) {
            return [
                'id' => $dispatch->id,
                'code' => $dispatch->visit?->code ?? sprintf('D%05d', $dispatch->id),
                'catalog' => $dispatch->catalog?->name,
                'customer' => $customer->name,
                'salesman' => $dispatch->salesman?->user?->name,
                'branch' => $customer->branch?->name,
                'quantity' => (int) $dispatch->quantity,
                'date' => $dispatch->dispatched_at?->toDateString(),
                'dispatch_date' => $dispatch->dispatched_at,
                'salesman_name' => $dispatch->salesman?->user?->name,
                'catalog_name' => $dispatch->catalog?->name,
                'catalog_code' => $dispatch->catalog?->code,
                'quantity' => $dispatch->quantity,
                'notes' => $dispatch->notes,
                'latitude' => $dispatch->latitude,
                'longitude' => $dispatch->longitude,
                'image_count' => $dispatch->images->count(),
            ];
        });

        $payload = $dispatches->toArray();
        $payload['data'] = $data;

        return response()->json($payload);
    }

    public function dashboardCustomerList(Request $request): JsonResponse
    {
        $search = trim($request->input('search', ''));

        if ($search === '') {
            return response()->json([
                'status' => true,
                'message' => 'Customers fetched successfully.',
                'result' => [],
            ]);
        }

        $customersQuery = Customer::query()
            ->with([
                'area',
                'customerGroup',
            ])
            ->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('area', function ($areaQuery) use ($search) {
                        $areaQuery->where('name', 'like', "%{$search}%");
                    });
            });

        /*
        |--------------------------------------------------------------------------
        | Branch Access
        |--------------------------------------------------------------------------

        */
        BranchAccess::constrain($customersQuery);

        $customers = $customersQuery
            ->orderBy('name')
            ->limit(20)
            ->get([
                'id',
                'code',
                'customer_type',
                'name',
                'shop_name',
                'phone',
                'vat_number',
                'branch_id',
                'area_id',
                'customer_group_id',
                'latitude',
                'longitude',
            ]);

        return response()->json([
            'status' => true,
            'message' => 'Customers fetched successfully.',
            'result' => $customers->map(function ($customer) {
                return [
                    'customer_id' => $customer->id,

                    'customer_code' => $customer->code,

                    'customer_type' => $customer->customer_type,

                    'customer_name' => $customer->name,

                    'shop_name' => strtoupper($customer->shop_name ?? ''),

                    'phone' => $customer->phone,
                    'vat_number' => $customer->vat_number,
                    'area' => optional($customer->area)->name,

                    'customer_group' => optional($customer->customerGroup)->name,

                    'latitude' => $customer->latitude,

                    'longitude' => $customer->longitude,
                ];
            })->values(),
        ]);
    }

    public function customerCatalogStock(Customer $customer): JsonResponse
    {
        return response()->json(
            $this->customerService->customerCatalogStock($customer)
        );
    }
}
