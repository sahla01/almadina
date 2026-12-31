<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSalesmanRequest;
use App\Http\Requests\TransferSalesmanCustomersRequest;
use App\Http\Requests\UpdateSalesmanRequest;
use App\Http\Requests\UpdateSalesmanWeeklyRoutesRequest;
use App\Models\Area;
use App\Models\CatalogAllocation;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\Route;
use App\Models\Salesman;
use App\Models\SalesmanWeeklyRoute;
use App\Models\Visit;
use App\Services\CustomerService;
use App\Services\SalesmanService;
use App\Support\BranchAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class SalesmanController extends Controller
{
    private const DATE_FILTER_TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private SalesmanService $salesmanService,
        private CustomerService $customerService,
    ) {}

    public function index(): View
    {
        $countries = Country::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $branches = BranchAccess::options(['id', 'name', 'country_id']);
        $areasQuery = Area::query()->where('is_active', true);
        BranchAccess::constrain($areasQuery);
        $areas = $areasQuery
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id', 'is_active']);
        $routesQuery = Route::query()->where('is_active', true);
        BranchAccess::constrain($routesQuery);
        $routes = $routesQuery
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id', 'is_active'])
            ->map(fn(Route $route) => [
                'id' => $route->id,
                'name' => $route->name,
                'branch_id' => $route->branch_id,
                'is_active' => $route->is_active,
                'code' => 'RT-' . str_pad((string) $route->id, 3, '0', STR_PAD_LEFT),
            ]);

        return view('salesmen.index', compact('countries', 'branches', 'routes', 'areas'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->salesmanService->list([
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'country_id' => $request->filled('country_id') ? $request->integer('country_id') : null,
            'branch_id' => $request->filled('branch_id') ? $request->integer('branch_id') : null,
            'area_id' => $request->filled('area_id') ? $request->integer('area_id') : null,
            'hire_date_from' => $request->string('hire_date_from')->toString() ?: null,
            'hire_date_to' => $request->string('hire_date_to')->toString() ?: null,
            'sort_by' => $request->string('sort_by', 'id')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['data'] = collect($payload['data'])->map(function (array $salesman) {
            $salesman['weekly_route_map'] = $this->weeklyRouteMapFromRelation($salesman['weekly_routes'] ?? []);
            $salesman['area_ids'] = collect($salesman['areas'] ?? [])->pluck('id')->all();

            return $salesman;
        })->all();
        $payload['stats'] = $this->salesmanService->stats();

        return response()->json($payload);
    }

    public function store(StoreSalesmanRequest $request): JsonResponse
    {
        $salesman = $this->salesmanService->create($request->validated());

        return response()->json(['data' => $salesman], 201);
    }

    public function update(UpdateSalesmanRequest $request, Salesman $salesman): JsonResponse
    {
        $salesman = $this->salesmanService->update($salesman, $request->validated());

        return response()->json(['data' => $salesman]);
    }

    public function toggle(Salesman $salesman): JsonResponse
    {
        $salesman = $this->salesmanService->toggleActive($salesman);

        return response()->json(['data' => $salesman]);
    }

    public function destroy(Salesman $salesman): JsonResponse
    {
        try {
            $this->salesmanService->delete($salesman);

            return response()->json([
                'message' => 'Salesman deleted successfully.',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function show(Salesman $salesman): View
    {
        $salesman->load([
            'user',
            'country',
            'branch',
            'areas',
            'weeklyRoutes.route',
        ])->loadCount('customers');

        $visitTypeCounts = $salesman->visits()
            ->selectRaw('visit_type, count(*) as total')
            ->groupBy('visit_type')
            ->orderByDesc('total')
            ->pluck('total', 'visit_type');

        $totalVisits = $visitTypeCounts->sum();
        $lastVisitDate = $salesman->visits()->max('visit_date');
        $returnedQuantity = (int) CustomerCatalogReturn::query()->where('salesman_id', $salesman->id)->sum('quantity');
        $damagedQuantity = (int) CustomerCatalogDamage::query()->where('salesman_id', $salesman->id)->whereNotNull('customer_id')->sum('quantity');
        $catalogsDispatched = max(0, (int) $salesman->dispatches()->sum('quantity') - $returnedQuantity - $damagedQuantity);

        $topVisitTypes = $visitTypeCounts->take(4);
        $otherVisitTypeTotal = $visitTypeCounts->skip(4)->sum();
        if ($otherVisitTypeTotal > 0) {
            $topVisitTypes['other'] = $otherVisitTypeTotal;
        }

        $allocations = $this->allocationsPayload($salesman);

        $allocatedQtyTotal = (int) collect($allocations)->sum('quantity');
        $remainingQtyTotal = (int) collect($allocations)->sum('remaining');
        $activeAllocationsCount = collect($allocations)->where('status', 'active')->count();

        $stats = [
            // Every recorded visit represents a completed field visit (visits table has no status column).
            'total_visits' => $totalVisits,
            'completed_visits' => $totalVisits,
            'last_visit_date' => $lastVisitDate,
            'visit_types' => $topVisitTypes,
            'customers_count' => (int) $salesman->customers_count,
            'catalogs_dispatched' => $catalogsDispatched,
            'allocations_count' => count($allocations),
            'active_allocations_count' => $activeAllocationsCount,
            'allocated_qty_total' => $allocatedQtyTotal,
            'remaining_qty_total' => $remainingQtyTotal,
        ];

        $transferSalesmenQuery = Salesman::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->where('is_active', true)
            ->whereKeyNot($salesman->id);
        BranchAccess::constrain($transferSalesmenQuery);

        $transferSalesmen = $transferSalesmenQuery
            ->get()
            ->sortBy(fn(Salesman $candidate) => mb_strtolower($candidate->user?->name ?? ''))
            ->values()
            ->map(fn(Salesman $candidate) => [
                'id' => $candidate->id,
                'name' => $candidate->user?->name ?? '—',
                'employee_code' => $candidate->employee_code,
                'branch_id' => $candidate->branch_id,
                'branch_name' => $candidate->branch?->name,
            ]);

        $transferBranches = $transferSalesmen
            ->filter(fn(array $candidate) => $candidate['branch_id'] !== null)
            ->unique('branch_id')
            ->sortBy(fn(array $candidate) => mb_strtolower($candidate['branch_name'] ?? ''))
            ->values()
            ->map(fn(array $candidate) => [
                'id' => $candidate['branch_id'],
                'name' => $candidate['branch_name'] ?? '—',
            ]);

        return view('salesmen.show', compact(
            'salesman',
            'stats',
            'transferSalesmen',
            'transferBranches',
            'allocations',
        ));
    }

    /**
     * Catalog stock currently (or previously) allocated to this salesman.
     *
     * @return list<array<string, mixed>>
     */
    private function allocationsPayload(Salesman $salesman): array
    {
        $query = CatalogAllocation::query()
            ->where('salesman_id', $salesman->id)
            ->with([
                'catalog:id,name,code,image_path,status',
                'batch:id,batch_number,branch_id',
                'batch.branch:id,name,code',
                'allocator:id,name',
            ])
            ->orderByDesc('allocated_at')
            ->orderByDesc('id');

        BranchAccess::constrainRelation($query, 'batch');

        return $query->get()->map(function (CatalogAllocation $allocation) {
            $quantity = (int) $allocation->quantity;
            $consumed = (int) $allocation->consumed_quantity;
            $returned = (int) $allocation->returned_quantity;
            $damaged = (int) $allocation->damaged_quantity;
            $remaining = max(0, $quantity - $consumed - $returned - $damaged);

            return [
                'id' => $allocation->id,
                'code' => $allocation->code,
                'catalog_id' => $allocation->catalog_id,
                'catalog_name' => $allocation->catalog?->name ?? '—',
                'catalog_code' => $allocation->catalog?->code ?? '—',
                'catalog_image_url' => $allocation->catalog?->image_url,
                'catalog_show_url' => $allocation->catalog
                    ? route('catalogs.show', $allocation->catalog)
                    : null,
                'batch_id' => $allocation->catalog_batch_id,
                'batch_number' => $allocation->batch?->batch_number ?? '—',
                'batch_branch' => $allocation->batch?->branch?->name,
                'quantity' => $quantity,
                'consumed_quantity' => $consumed,
                'returned_quantity' => $returned,
                'damaged_quantity' => $damaged,
                'remaining' => $remaining,
                'status' => $allocation->status,
                'notes' => $allocation->notes,
                'allocated_by' => $allocation->allocator?->name,
                'allocated_at' => optional($allocation->allocated_at)->toDateString(),
            ];
        })->values()->all();
    }

    public function transferCustomers(TransferSalesmanCustomersRequest $request, Salesman $salesman): JsonResponse
    {
        $target = Salesman::query()
            ->with('user:id,name')
            ->findOrFail($request->integer('target_salesman_id'));

        $transferred = $this->customerService->transferToSalesman(
            $salesman,
            $target,
            $request->validated('customer_ids'),
        );

        return response()->json([
            'message' => $transferred === 1
                ? '1 customer transferred successfully.'
                : "{$transferred} customers transferred successfully.",
            'transferred' => $transferred,
            'target_salesman' => [
                'id' => $target->id,
                'name' => $target->user?->name,
                'employee_code' => $target->employee_code,
            ],
        ]);
    }

    public function updateWeeklyRoutes(UpdateSalesmanWeeklyRoutesRequest $request, Salesman $salesman): JsonResponse
    {
        $salesman = $this->salesmanService->syncWeeklyRoutes(
            $salesman,
            $request->validated('weekly_routes')
        );

        $map = [];
        foreach (array_keys(SalesmanWeeklyRoute::DAY_LABELS) as $day) {
            $map[$day] = null;
        }
        foreach ($salesman->weeklyRoutes as $assignment) {
            $map[$assignment->day_of_week] = $assignment->route_id;
        }

        return response()->json([
            'data' => [
                'weekly_routes' => $salesman->weeklyRoutes,
                'weekly_route_map' => $map,
            ],
            'message' => 'Weekly route assignment saved.',
        ]);
    }

    public function visitsData(Request $request, Salesman $salesman): JsonResponse
    {
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = $this->visitsQuery($request, $salesman);

        $visits = $query
            ->latest('visit_date')
            ->paginate($request->integer('per_page', 5));

        $payload = $visits->toArray();

        $payload['data'] = $visits->getCollection()->map(function ($visit) {
            return [
                'id' => $visit->id,
                'code' => $visit->code,
                'visit_date' => $visit->visit_date,
                'visit_type' => $visit->visit_type,
                'notes' => $visit->notes,
                'customer_name' => $visit->customer?->name,
                'shop_name' => $visit->customer?->shop_name,
                'customer_code' => $visit->customer?->code,
                'dispatches' => $visit->dispatches->map(fn($d) => [
                    'id' => $d->id,
                    'catalog_name' => $d->catalog?->name,
                    'catalog_code' => $d->catalog?->code,
                    'catalog_image_url' => $d->catalog?->image_url,
                    'quantity' => $d->quantity,
                    'notes' => $d->notes,
                ]),
            ];
        });

        return response()->json($payload);
    }

    public function visitsPdf(Request $request, Salesman $salesman): Response
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $visits = $this->visitsQuery($request, $salesman)
            ->latest('visit_date')
            ->get();

        $salesman->loadMissing(['user', 'branch']);

        return Pdf::loadView('salesmen.pdf.visits', [
            'salesman' => $salesman,
            'visits' => $visits,
            'search' => trim($request->string('search')->toString()),
            'startDate' => $request->input('start_date'),
            'endDate' => $request->input('end_date'),
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->download('salesman_visit_history_' . $salesman->id . '_' . now()->format('Ymd_His') . '.pdf');
    }

    public function historyPdf(Request $request, Salesman $salesman): Response
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $history = [];
        $displayTimezone = config('app.display_timezone', self::DATE_FILTER_TIMEZONE);
        $addActivity = static function (
            ?string $shopName,
            ?Carbon $activityDate,
        ) use (&$history, $displayTimezone): void {
            $shopName = preg_replace('/\s+/', ' ', trim($shopName ?? '')) ?: 'Unknown shop';
            $key = strtolower($shopName);
            $activityDate = $activityDate?->copy()->timezone($displayTimezone);

            if (! isset($history[$key])) {
                $history[$key] = [
                    'shopName' => $shopName,
                    'firstDate' => $activityDate,
                ];

                return;
            }

            if (
                $activityDate
                && (! $history[$key]['firstDate'] || $activityDate->lt($history[$key]['firstDate']))
            ) {
                $history[$key]['firstDate'] = $activityDate;
            }
        };

        $visits = $this->visitsQuery($request, $salesman)
            ->oldest('visit_date')
            ->get();

        foreach ($visits as $visit) {
            $addActivity(
                $visit->customer?->shop_name ?: $visit->customer?->name,
                $visit->visit_date,
            );
        }

        $dispatches = $this->dispatchesQuery($request, $salesman)
            ->oldest('dispatched_at')
            ->get();

        foreach ($dispatches as $dispatch) {
            $addActivity($dispatch->customer?->shop_name, $dispatch->dispatched_at);
        }

        $history = collect($history)
            ->sortBy(
                fn(array $activity) => $activity['firstDate']?->getTimestamp() ?? PHP_INT_MAX,
            )
            ->values();

        $salesman->loadMissing(['user', 'branch']);
        $generatedAt = now()->timezone($displayTimezone);
        $salesmanFileName = trim(
            preg_replace('/[^\pL\pN_-]+/u', '_', trim($salesman->user->name)) ?? '',
            '_-',
        ) ?: 'Salesman';
        $filename = sprintf(
            '%s_%d_%s.pdf',
            $salesmanFileName,
            $history->count(),
            $generatedAt->format('Y-m-d'),
        );

        return Pdf::loadView('salesmen.pdf.history', [
            'salesman' => $salesman,
            'history' => $history,
            'startDate' => $request->input('start_date'),
            'endDate' => $request->input('end_date'),
            'generatedAt' => $generatedAt,
        ])
            ->setPaper('a4', 'portrait')
            ->download($filename);
    }

    private function visitsQuery(Request $request, Salesman $salesman): HasMany
    {
        $query = $salesman->visits()->with(['customer', 'dispatches.catalog']);

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());

            $query->where(function (Builder $query) use ($search) {
                $query->where('code', 'like', "%{$search}%")
                    ->orWhere('visit_type', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($search) {
                        $customerQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        $this->applyDateRange($query, $request, 'visit_date');

        return $query;
    }

    private function applyDateRange(Builder|HasMany $query, Request $request, string $column): void
    {
        if ($request->filled('start_date')) {
            $start = Carbon::parse(
                $request->input('start_date'),
                self::DATE_FILTER_TIMEZONE,
            )->startOfDay()->utc();

            $query->where($column, '>=', $start);
        }

        if ($request->filled('end_date')) {
            $end = Carbon::parse(
                $request->input('end_date'),
                self::DATE_FILTER_TIMEZONE,
            )->addDay()->startOfDay()->utc();

            $query->where($column, '<', $end);
        }
    }

    public function customersData(Request $request, Salesman $salesman): JsonResponse
    {
        $query = $salesman->customers()
            ->where('status', 'active')
            ->with([
                'customerGroup:id,name',
                'route:id,name',
                'branch:id,name',
                'area:id,name',
            ]);

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $customers = $query
            ->orderBy('name')
            ->paginate($request->integer('per_page', 5));

        $payload = $customers->toArray();

        $payload['data'] = $customers->getCollection()->map(function ($customer) {
            return [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'shop_name' => $customer->shop_name,
                'contact_person' => $customer->contact_person,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'city' => $customer->city,
                'status' => $customer->status,
                'group' => $customer->customerGroup?->name,
                'area_name' => $customer->area?->name,
                'route_name' => $customer->route?->name,
                'branch_name' => $customer->branch?->name,
                'has_location' => $customer->latitude !== null && $customer->longitude !== null,
                'show_url' => route('customers.show', $customer),
            ];
        });

        return response()->json($payload);
    }

    /**
     * @param  list<array<string, mixed>>  $weeklyRoutes
     * @return array<int, int|null>
     */
    private function weeklyRouteMapFromRelation(array $weeklyRoutes): array
    {
        $map = [];

        foreach (array_keys(SalesmanWeeklyRoute::DAY_LABELS) as $day) {
            $map[$day] = null;
        }

        foreach ($weeklyRoutes as $row) {
            $day = (int) ($row['day_of_week'] ?? 0);
            if ($day >= 1 && $day <= 7) {
                $map[$day] = isset($row['route_id']) ? (int) $row['route_id'] : null;
            }
        }

        return $map;
    }

    public function dashboard(Request $request)
    {
        return response()->json(
            $this->salesmanService->dashboard(auth('api')->user())
        );
    }

    public function profile()
    {
        return response()->json(
            $this->salesmanService->profile()
        );
    }

    public function changePassword(Request $request)
    {
        return response()->json(
            $this->salesmanService->changePassword($request)
        );
    }

    public function topSalesmen(Request $request)
    {
        return response()->json(
            $this->salesmanService->topSalesmen($request)
        );
    }

    public function salesmanList(Request $request)
    {
        return response()->json(
            $this->salesmanService->salesmanList($request)
        );
    }

    public function salesmanDetails(Request $request, $id)
    {
        return response()->json(
            $this->salesmanService->salesmanDetails($request, $id)
        );
    }

    public function salesmanCustomers(Request $request, $salesmanId): JsonResponse
    {
        return response()->json(
            $this->salesmanService->salesmanCustomers($request, $salesmanId)
        );
    }

    public function recentActivities()
    {
        $user = auth('api')->user();

        return response()->json(
            $this->salesmanService->recentActivities($user)
        );
    }

    public function dispatchesData(Request $request, Salesman $salesman): JsonResponse
    {
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = $this->dispatchesQuery($request, $salesman);

        $paginator = $query
            ->paginate($request->integer('per_page', 5))
            ->withQueryString();

        $paginator->getCollection()->transform(function (CatalogDispatch $dispatch) use ($salesman): CatalogDispatch {
            $dispatch->setAttribute('dispatch_code', $dispatch->visit?->code ?? sprintf('D%05d', $dispatch->id));
            $dispatch->setAttribute('dispatch_date', $dispatch->dispatched_at?->toDateString());
            $dispatch->setAttribute('salesman_name', $salesman->user?->name);
            $dispatch->setAttribute('branch_name', $salesman->branch?->name);

            return $dispatch;
        });

        $visitsPaginator = $this->visitsQuery($request, $salesman)
            ->latest('visit_date')
            ->paginate($request->integer('per_page', 5))
            ->withQueryString();

        $visitsPaginator->getCollection()->transform(function (Visit $visit): array {
            return [
                'id' => $visit->id,
                'code' => $visit->code,
                'visit_date' => $visit->visit_date,
                'visit_type' => $visit->visit_type,
                'notes' => $visit->notes,
                'customer_name' => $visit->customer?->name,
                'shop_name' => $visit->customer?->shop_name,
                'customer_code' => $visit->customer?->code,
            ];
        });

        return response()->json([
            'dispatches' => $paginator,
            'visits' => $visitsPaginator,
        ]);
    }

    private function dispatchesQuery(Request $request, Salesman $salesman): Builder
    {
        $query = CatalogDispatch::query()
            ->where('salesman_id', $salesman->id)
            ->with([
                'visit:id,code',
                'customer:id,code,name,shop_name',
                'catalog:id,code,name',
            ])
            ->latest('dispatched_at');

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());

            $query->where(function (Builder $query) use ($search): void {
                $query->where('id', 'like', "%{$search}%")
                    ->orWhere(function (Builder $dispatchQuery) use ($search): void {
                        if (preg_match('/^D(\d+)$/i', $search, $matches)) {
                            $dispatchQuery->where('id', (int) $matches[1]);
                        }
                    })
                    ->orWhere('quantity', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($search): void {
                        $customerQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('catalog', function (Builder $catalogQuery) use ($search): void {
                        $catalogQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    })
                    ->orWhereHas('visit', function (Builder $visitQuery) use ($search): void {
                        $visitQuery->where('code', 'like', "%{$search}%");
                    });
            });
        }

        $this->applyDateRange($query, $request, 'dispatched_at');

        return $query;
    }

    public function stockDetails()
    {
        $user = auth('api')->user();

        return response()->json(
            $this->salesmanService->stockDetails($user)
        );
    }

    public function salesmanRemainingStock(int $salesmanId): JsonResponse
    {
        return response()->json(
            $this->salesmanService->salesmanRemainingStock($salesmanId)
        );
    }

    public function salesmanTodayStockOuts($salesmanId)
    {
        $result = $this->salesmanService->salesmanTodayStockOuts(
            (int) $salesmanId
        );

        return response()->json(
            $result['response'],
            $result['status']
        );
    }

    public function salesmanDispatchReport(Request $request): JsonResponse
    {
        return response()->json(
            $this->salesmanService->salesmanDispatchReport($request)
        );
    }

    public function salesmanCustomerDispatchCatalogs(
        Request $request,
        mixed $customer = null
    ): JsonResponse {
        $customerId = $customer instanceof Customer
            ? (int) $customer->id
            : (int) (
                $customer
                ?? $request->query('customer_id')
                ?? $request->query('customer')
                ?? 0
            );

        return response()->json(
            $this->salesmanService->salesmanCustomerDispatchCatalogs(
                $request,
                $customerId
            )
        );
    }
}
