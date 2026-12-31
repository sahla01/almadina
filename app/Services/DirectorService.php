<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\CatalogStockTransfer;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\DailyStockOutUpdate;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DirectorService
{
    public function dashboard(?Request $request = null): array
    {
        try {
            $user = $request?->user('api') ?? auth('api')->user();
            $rawBranch = $request?->input('branch_id');
            $branchId = (is_numeric($rawBranch) && (int) $rawBranch > 0) ? (int) $rawBranch : null;

            if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
                abort(403, 'You do not have access to this branch.');
            }

            $rawSalesmanId = $request?->input('salesman_id');
            $salesmanId = (is_numeric($rawSalesmanId) && (int) $rawSalesmanId > 0) ? (int) $rawSalesmanId : null;

            $salesmanParam = $request?->filled('salesman') ? trim((string) $request->input('salesman')) : null;
            if ($salesmanId === null && $salesmanParam !== null && is_numeric($salesmanParam) && (int) $salesmanParam > 0) {
                $salesmanId = (int) $salesmanParam;
            }

            $search = $request?->filled('search') ? trim((string) $request->input('search')) : null;

            $now = Carbon::now();

            $monthStart = $now->copy()->startOfMonth();
            $weekStart = $now->copy()->startOfWeek();

            $snapshot = $this->businessSnapshot($branchId, $user);

            return [

                'status' => true,

                'message' => 'Dashboard loaded successfully.',

                'result' => [

                    'business_snapshot' => $snapshot,

                    'stock_overview' => [
                        'current_stock' => (int) $snapshot['current_stock'],
                        'godown_stock' => (int) $snapshot['godown_stock'],
                    ],

                    'today_activity' => $this->todayActivity($branchId, $user, $now),

                    'analytics' => $this->analytics($monthStart, $now, $branchId, $user),

                    'sales_overview' => $this->salesOverview(
                        $monthStart,
                        $weekStart,
                        $now,
                        $branchId,
                        $user
                    ),

                    'country_performance' => $this->countryPerformance(),

                    'top_salesmen' => $this->topSalesmen($branchId, $user, $monthStart, $now),

                    'customer_locations' => $this->customerLocations($branchId, $user, $salesmanId, $salesmanParam, $search),

                    'recent_history' => $this->recentHistory($branchId, $user),

                ],

            ];

        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {

            return [

                'status' => false,

                'message' => $e->getMessage(),

                'result' => [],

            ];

        }
    }

    private function customerLocations(
        ?int $branchId = null,
        ?User $user = null,
        ?int $salesmanId = null,
        ?string $salesmanParam = null,
        ?string $search = null
    ): array {
        $query = Customer::query();
        BranchAccess::constrain($query, 'branch_id', $branchId, $user);

        if ($salesmanId !== null) {
            $salesman = Salesman::with('areas:id')->find($salesmanId);
            if ($salesman) {
                $query->accessibleBySalesman($salesman);
            } else {
                $query->where('salesman_id', $salesmanId);
            }
        }

        $searchTerm = $search ?: ((! is_numeric($salesmanParam)) ? $salesmanParam : null);
        if ($searchTerm !== null && $searchTerm !== '') {
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'like', "%{$searchTerm}%")
                    ->orWhere('code', 'like', "%{$searchTerm}%")
                    ->orWhere('shop_name', 'like', "%{$searchTerm}%")
                    ->orWhere('contact_person', 'like', "%{$searchTerm}%")
                    ->orWhere('phone', 'like', "%{$searchTerm}%")
                    ->orWhere('city', 'like', "%{$searchTerm}%")
                    ->orWhereHas('salesman.user', fn ($sq) => $sq->where('name', 'like', "%{$searchTerm}%"))
                    ->orWhereHas('salesman', fn ($sq) => $sq->where('employee_code', 'like', "%{$searchTerm}%"))
                    ->orWhereHas('area.salesmen.user', fn ($sq) => $sq->where('name', 'like', "%{$searchTerm}%"))
                    ->orWhereHas('area.salesmen', fn ($sq) => $sq->where('employee_code', 'like', "%{$searchTerm}%"))
                    ->orWhereHas('area', fn ($aq) => $aq->where('name', 'like', "%{$searchTerm}%"));
            });
        }

        return $query
            ->with([
                'salesman.user:id,name',
                'salesman:id,user_id,employee_code',
                'area:id,name',
                'area.salesmen.user:id,name',
                'area.salesmen:id,user_id,employee_code',
                'customerGroup:id,name',
                'route:id,name',
                'visits' => fn ($query) => $query
                    ->select('id', 'customer_id', 'latitude', 'longitude')
                    ->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->orderByDesc('visit_date')
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->where(function ($query) {
                $query->where(function ($customerQuery) {
                    $customerQuery->whereNotNull('latitude')
                        ->whereNotNull('longitude');
                })->orWhereHas('visits', function ($visitQuery) {
                    $visitQuery->whereNotNull('latitude')
                        ->whereNotNull('longitude');
                });
            })
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function ($customer) use ($salesmanId) {
                $coveringSalesmen = collect();

                if ($customer->salesman) {
                    $coveringSalesmen->push($customer->salesman);
                }

                if ($customer->area && $customer->area->salesmen) {
                    foreach ($customer->area->salesmen as $areaSalesman) {
                        if (! $coveringSalesmen->contains('id', $areaSalesman->id)) {
                            $coveringSalesmen->push($areaSalesman);
                        }
                    }
                }

                $salesmanNames = $coveringSalesmen
                    ->map(fn ($s) => $s->user?->name)
                    ->filter()
                    ->unique()
                    ->values();

                $salesmanIds = $coveringSalesmen
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $primarySalesman = null;
                if ($salesmanId !== null && in_array($salesmanId, $salesmanIds, true)) {
                    $primarySalesman = $coveringSalesmen->firstWhere('id', $salesmanId);
                }
                $primarySalesman ??= ($customer->salesman ?? $coveringSalesmen->first());

                $salesmanDisplay = $salesmanNames->isNotEmpty()
                    ? $salesmanNames->implode(', ')
                    : optional($customer->salesman?->user)->name;

                $customerHasCoordinates = $customer->latitude !== null
                    && $customer->longitude !== null;
                $locationVisit = $customerHasCoordinates
                    ? null
                    : $customer->visits->first();

                return [
                    'customer_id' => $customer->id,
                    'customer_code' => $customer->code,
                    'customer_name' => $customer->name,
                    'customer_type' => $customer->customer_type ?? 'shop',
                    'shop_name' => $customer->shop_name,
                    'contact_person' => $customer->contact_person,
                    'phone' => $customer->phone,
                    'customer_group' => optional($customer->customerGroup)->name,
                    'route' => optional($customer->route)->name,
                    'salesman' => $salesmanDisplay,
                    'salesman_id' => $primarySalesman?->id,
                    'salesman_name' => $primarySalesman?->user?->name,
                    'salesman_employee_code' => $primarySalesman?->employee_code,
                    'salesman_ids' => $salesmanIds,
                    'salesmen' => $coveringSalesmen->map(fn ($s) => [
                        'id' => $s->id,
                        'name' => $s->user?->name,
                        'employee_code' => $s->employee_code,
                    ])->values()->all(),
                    'area_id' => $customer->area_id,
                    'area' => optional($customer->area)->name,
                    'area_name' => optional($customer->area)->name,
                    'city' => $customer->city,
                    'address' => $customer->address,
                    'status' => ucfirst($customer->status),
                    'latitude' => (float) ($customerHasCoordinates ? $customer->latitude : $locationVisit->latitude),
                    'longitude' => (float) ($customerHasCoordinates ? $customer->longitude : $locationVisit->longitude),
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * ------------------------------------------------------------------
     * Today's Activity
     * ------------------------------------------------------------------
     */
    private function todayActivity(?int $branchId = null, ?User $user = null, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $dispatchedCatalogs = $this->catalogDispatchTotal(
            $now->copy()->startOfDay(),
            $now,
            $branchId,
            $user
        );

        // Total number of catalog dispatch records today.
        $dispatchQuery = CatalogDispatch::query();

        BranchAccess::constrainRelation(
            $dispatchQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        $dispatchCount = (int) $dispatchQuery
            ->whereBetween('created_at', [
                $now->copy()->startOfDay(),
                $now,
            ])
            ->count();

        $visitsQuery = Visit::query();
        BranchAccess::constrainRelation($visitsQuery, 'salesman', 'branch_id', $branchId, $user);
        $visitedCustomerPairs = $visitsQuery
            ->whereDate('visit_date', Carbon::today())
            ->get(['id', 'salesman_id', 'customer_id']);

        $dispatchesQuery = CatalogDispatch::query();
        BranchAccess::constrainRelation($dispatchesQuery, 'salesman', 'branch_id', $branchId, $user);

        $dispatchedCustomerPairs = $dispatchesQuery
            ->whereDate('dispatched_at', Carbon::today())
            ->get(['id', 'salesman_id', 'customer_id']);

        $customerVisits = $visitedCustomerPairs
            ->concat($dispatchedCustomerPairs)
            ->filter(fn ($activity) => $activity->salesman_id !== null && $activity->customer_id !== null)
            ->map(fn ($activity) => $activity->salesman_id.':'.$activity->customer_id)
            ->unique()
            ->count();

        return [
            'dispatched_catalogs' => $dispatchedCatalogs,
            'customer_visits' => $customerVisits,
            'dispatch_count' => $dispatchCount,
        ];
    }

    /**
     * ------------------------------------------------------------------
     * Monthly Analytics
     * ------------------------------------------------------------------
     */
    private function analytics(Carbon $monthStart, Carbon $now, ?int $branchId = null, ?User $user = null): array
    {
        $visitQuery = Visit::query();
        BranchAccess::constrainRelation($visitQuery, 'salesman', 'branch_id', $branchId, $user);
        $monthlyVisits = (clone $visitQuery)->whereBetween('visit_date', [$monthStart, $now]);
        $dispatchedQuantity = $this->catalogDispatchTotal($monthStart, $now, $branchId, $user);

        $totalVisitsCount = (clone $monthlyVisits)->count();

        return [
            'catalog_dispatch' => [
                'sent' => $dispatchedQuantity,
            ],
            'customer_visits' => [
                'sent' => $totalVisitsCount,
            ],
        ];
    }

    private function catalogDispatchTotal(
        Carbon $from,
        Carbon $to,
        ?int $branchId = null,
        ?User $user = null
    ): int {

        // 1. Total Dispatched Quantity
        $dispatchQuery = CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$from, $to]);

        BranchAccess::constrainRelation(
            $dispatchQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        $dispatchedQuantity = (int) $dispatchQuery->sum('quantity');

        // 2. Opening Stock Quantity
        // Keep existing opening stock date and branch logic unchanged.
        $openingStockQuery = OpeningStock::query()
            ->where(function ($query) use ($from, $to): void {
                $query->whereBetween('added_at', [$from, $to])
                    ->orWhere(function ($query) use ($from, $to): void {
                        $query->whereNull('added_at')
                            ->whereBetween('created_at', [$from, $to]);
                    });
            });

        BranchAccess::constrainRelation(
            $openingStockQuery,
            'customer',
            'branch_id',
            $branchId,
            $user
        );

        $openingStockQuantity = (int) $openingStockQuery->sum('quantity');

        // 3. Final Dispatch Count
        // Returns and Damage/Loss should NOT reduce dispatch count.
        return max(
            0,
            $dispatchedQuantity + $openingStockQuantity
        );
    }

    /**
     * ------------------------------------------------------------------
     * Recent History
     * ------------------------------------------------------------------
     */
    private function recentHistory(?int $branchId = null, ?User $user = null, int $limit = 5): array
    {
        $events = collect();

        // 1. Catalog Dispatches
        $dispatchQuery = CatalogDispatch::query()
            ->with([
                'customer:id,name,shop_name,branch_id,country_id',
                'customer.branch.country:id,name,code',
                'customer.country:id,name,code',
                'salesman.user:id,name',
                'salesman.branch.country:id,name,code',
            ]);
        BranchAccess::constrainRelation($dispatchQuery, 'salesman', 'branch_id', $branchId, $user);
        $recentDispatches = $dispatchQuery
            ->latest('dispatched_at')
            ->take($limit)
            ->get();

        foreach ($recentDispatches as $dispatch) {
            $customerName = $dispatch->customer?->shop_name ?: $dispatch->customer?->name ?: 'Customer';
            $salesmanName = $dispatch->salesman?->user?->name ?: 'Salesman';
            $country = $dispatch->customer?->branch?->country?->code
                ?: $dispatch->customer?->branch?->country?->name
                ?: $dispatch->customer?->country?->code
                ?: $dispatch->customer?->country?->name
                ?: $dispatch->salesman?->branch?->country?->code
                ?: $dispatch->salesman?->branch?->country?->name
                ?: '';

            $qtyText = $dispatch->quantity.' catalogs';
            $subtitle = implode(' · ', array_filter([$qtyText, $salesmanName, $country]));

            $time = $dispatch->dispatched_at?->format('g:i A') ?? '';
            $date = $dispatch->dispatched_at?->format('d M Y') ?? '';

            $events->push([
                'id' => $dispatch->id,
                'type' => 'dispatch',
                'title' => 'Dispatched to '.$customerName,
                'subtitle' => $subtitle,
                'time' => $time,
                'date' => $date,
                'created_at' => $dispatch->dispatched_at?->toISOString() ?? $dispatch->created_at?->toISOString(),
                '_timestamp' => $dispatch->dispatched_at ?? $dispatch->created_at,
            ]);
        }

        // 2. Customer Visits
        $visitQuery = Visit::query()
            ->with([
                'customer:id,name,shop_name,city,state,area_id,route_id,branch_id,country_id',
                'customer.area:id,name',
                'customer.route:id,name',
                'customer.branch.country:id,name,code',
                'customer.country:id,name,code',
                'salesman.user:id,name',
                'salesman.branch.country:id,name,code',
            ]);
        BranchAccess::constrainRelation($visitQuery, 'salesman', 'branch_id', $branchId, $user);
        $recentVisits = $visitQuery
            ->latest('visit_date')
            ->take($limit)
            ->get();

        foreach ($recentVisits as $visit) {
            $customerName = $visit->customer?->shop_name ?: $visit->customer?->name ?: 'Customer';
            $salesmanName = $visit->salesman?->user?->name ?: 'Salesman';
            $location = $visit->customer?->city
                ?: $visit->customer?->area?->name
                ?: $visit->customer?->route?->name
                ?: $visit->customer?->state
                ?: '';
            $country = $visit->customer?->branch?->country?->name
                ?: $visit->customer?->country?->name
                ?: $visit->salesman?->branch?->country?->name
                ?: '';

            $subtitle = implode(' · ', array_filter([$salesmanName, $location, $country]));
            $time = $visit->visit_date?->format('g:i A') ?? '';
            $date = $visit->visit_date?->format('d M Y') ?? '';

            $events->push([
                'id' => $visit->id,
                'type' => 'visit',
                'title' => 'Visited '.$customerName,
                'subtitle' => $subtitle,
                'time' => $time,
                'date' => $date,
                'created_at' => $visit->visit_date?->toISOString() ?? $visit->created_at?->toISOString(),
                '_timestamp' => $visit->visit_date ?? $visit->created_at,
            ]);
        }

        // 3. Godown Transfers
        $transferQuery = CatalogStockTransfer::query()
            ->with([
                'creator:id,name',
                'items',
                'toBranch.country:id,name,code',
                'fromBranch.country:id,name,code',
            ]);

        $allowedBranches = BranchAccess::ids($user);
        if ($branchId !== null) {
            $transferQuery->where(function ($q) use ($branchId) {
                $q->where('from_branch_id', $branchId)->orWhere('to_branch_id', $branchId);
            });
        } elseif ($allowedBranches !== null) {
            if ($allowedBranches === []) {
                $transferQuery->whereRaw('0 = 1');
            } else {
                $transferQuery->where(function ($q) use ($allowedBranches) {
                    $q->whereIn('from_branch_id', $allowedBranches)->orWhereIn('to_branch_id', $allowedBranches);
                });
            }
        }

        $recentTransfers = $transferQuery
            ->latest('created_at')
            ->take($limit)
            ->get();

        foreach ($recentTransfers as $transfer) {
            $totalQty = (int) $transfer->items->sum('quantity');
            $creatorName = $transfer->creator?->name ?: 'User';
            $country = $transfer->toBranch?->country?->code
                ?: $transfer->toBranch?->country?->name
                ?: $transfer->fromBranch?->country?->code
                ?: $transfer->fromBranch?->country?->name
                ?: '';

            $qtyText = $totalQty.' Cats';
            $subtitle = implode(' · ', array_filter([$qtyText, $creatorName, $country]));

            $transferDate = $transfer->created_at ?? ($transfer->transfer_date ? Carbon::parse($transfer->transfer_date) : null);
            $time = $transferDate?->format('g:i A') ?? '';
            $date = $transferDate?->format('d M Y') ?? '';

            $events->push([
                'id' => $transfer->id,
                'type' => 'transfer',
                'title' => 'Godown transfer',
                'subtitle' => $subtitle,
                'time' => $time,
                'date' => $date,
                'created_at' => $transferDate?->toISOString(),
                '_timestamp' => $transferDate,
            ]);
        }

        return $events
            ->filter(fn ($item) => $item['_timestamp'] !== null)
            ->sortByDesc(fn ($item) => $item['_timestamp']->timestamp ?? 0)
            ->take($limit)
            ->map(function ($item) {
                unset($item['_timestamp']);

                return $item;
            })
            ->values()
            ->toArray();
    }

    /**
     * ------------------------------------------------------------------
     * Business Snapshot
     * ------------------------------------------------------------------
     */
    private function businessSnapshot(?int $branchId = null, ?User $user = null): array
    {
        /*
        |--------------------------------------------------------------------------
        | Total Stock & Allocated Stock
        |--------------------------------------------------------------------------
        |
        | Same as Web side (Catalog Details, Branch Stock, & Godown Stock Report):
        | Total Stock = sum of actual batch available_stock.
        | Allocated Stock = sum of actual batch allocated_stock.
        | Godown Stock = Total Stock - Allocated Stock.
        |
        | When a salesman returns to godown, allocated_stock decreases, so godown stock increases.
        | When damage / loss occurs, both available_stock and allocated_stock decrease equally,
        | so godown stock remains unchanged.
        |
        */

        $batchQuery = CatalogBatch::query();
        BranchAccess::constrain($batchQuery, 'branch_id', $branchId, $user);

        $totalStock = (int) (clone $batchQuery)->sum('available_stock');

        $catalogStockRows = (clone $batchQuery)
            ->selectRaw('catalog_id, SUM(available_stock) as total_stock, SUM(allocated_stock) as allocated_stock')
            ->groupBy('catalog_id')
            ->get();

        $godownStock = (int) $catalogStockRows->sum(
            fn ($row): int => max(0, (int) $row->total_stock - (int) $row->allocated_stock)
        );

        $allocationRows = CatalogAllocation::query()
            ->whereHas('batch', function ($query) use ($branchId, $user) {
                BranchAccess::constrain($query, 'branch_id', $branchId, $user);
            })
            ->get([
                'catalog_id',
                'salesman_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ]);

        $salesmenRemaining = (int) $allocationRows
            ->groupBy('catalog_id')
            ->sum(fn (Collection $catalogAllocations): int => (int) $catalogAllocations
                ->groupBy('salesman_id')
                ->sum(fn (Collection $salesmanAllocations): int => max(
                    0,
                    (int) $salesmanAllocations->sum('quantity')
                        - (int) $salesmanAllocations->sum('consumed_quantity')
                        - (int) $salesmanAllocations->sum('returned_quantity')
                        - (int) $salesmanAllocations->sum('damaged_quantity')
                )));

        /*
        |--------------------------------------------------------------------------
        | Distributed
        |--------------------------------------------------------------------------
        */

        $distributedQuery = CatalogDispatch::query();
        BranchAccess::constrainRelation($distributedQuery, 'salesman', 'branch_id', $branchId, $user);
        $distributed = (int) $distributedQuery->sum('quantity');

        $returnedQuery = CustomerCatalogReturn::query();
        BranchAccess::constrainRelation($returnedQuery, 'salesman', 'branch_id', $branchId, $user);
        $returned = (int) $returnedQuery->sum('quantity');

        $damagedQuery = CustomerCatalogDamage::query()->whereNotNull('customer_id');
        BranchAccess::constrainRelation($damagedQuery, 'salesman', 'branch_id', $branchId, $user);
        $damaged = (int) $damagedQuery->sum('quantity');

        $distributed = max(0, $distributed - $returned - $damaged);

        /*
        |--------------------------------------------------------------------------
        | Remaining
        |--------------------------------------------------------------------------
        */

        $remaining = $godownStock + $salesmenRemaining;

        /*
        |--------------------------------------------------------------------------
        | Customers
        |--------------------------------------------------------------------------
        */

        $customerQuery = Customer::query();
        BranchAccess::constrain($customerQuery, 'branch_id', $branchId, $user);

        $customers = $customerQuery->count();

        /*
        |--------------------------------------------------------------------------
        | Branches
        |--------------------------------------------------------------------------
        */

        $branchQuery = Branch::query();
        BranchAccess::constrain($branchQuery, 'id', $branchId, $user);

        $branches = $branchQuery->count();

        /*
        |--------------------------------------------------------------------------
        | Salesmen
        |--------------------------------------------------------------------------
        */

        $salesmanQuery = Salesman::query();
        BranchAccess::constrain($salesmanQuery, 'branch_id', $branchId, $user);

        $salesmen = $salesmanQuery->count();

        return [
            'tested_stock' => (int) $totalStock,
            'distributed' => (int) $distributed,
            'remaining' => (int) $remaining,
            'current_stock' => (int) $remaining,

            'godown_stock' => (int) $godownStock,

            'customers' => (int) $customers,
            'total_branches' => (int) $branches,
            'total_salesmen' => (int) $salesmen,
        ];
    }

    /**
     * ------------------------------------------------------------------
     * Sales Overview
     * ------------------------------------------------------------------
     */
    private function salesOverview(
        Carbon $monthStart,
        Carbon $weekStart,
        Carbon $now,
        ?int $branchId = null,
        ?User $user = null
    ): array {

        /*
        |--------------------------------------------------------------------------
        | Total Distribution
        |--------------------------------------------------------------------------
        */

        $distribution = $this->catalogDispatchTotal($monthStart, $now, $branchId, $user);

        $distribution = $this->catalogDispatchTotal(
            $monthStart,
            $now,
            $branchId,
            $user
        );

        /*
        |--------------------------------------------------------------------------
        | Customer Growth
        |--------------------------------------------------------------------------
        */

        $customerGrowthQuery = Customer::query();
        BranchAccess::constrain($customerGrowthQuery, 'branch_id', $branchId, $user);
        $customerGrowth = $customerGrowthQuery

            ->whereBetween(
                'created_at',
                [$monthStart, $now]
            )

            ->count();

        /*
        |--------------------------------------------------------------------------
        | Active Salesmen
        |--------------------------------------------------------------------------
        */

        $activeSalesmenQuery = Salesman::query();
        BranchAccess::constrain($activeSalesmenQuery, 'branch_id', $branchId, $user);
        $activeSalesmen = $activeSalesmenQuery

            ->where('is_active', true)

            ->count();

        /*
        |--------------------------------------------------------------------------
        | Visits Today
        |--------------------------------------------------------------------------
        */

        $visitsTodayQuery = Visit::query();
        BranchAccess::constrainRelation($visitsTodayQuery, 'salesman', 'branch_id', $branchId, $user);
        $visitsToday = $visitsTodayQuery

            ->whereDate(
                'visit_date',
                today()
            )

            ->count();

        /*
        |--------------------------------------------------------------------------
        | Pending Dispatch
        |--------------------------------------------------------------------------
        */

        $pendingDispatchQuery = CatalogAllocation::query()
            ->where('status', 'active');
        BranchAccess::constrainRelation($pendingDispatchQuery, 'batch', 'branch_id', $branchId, $user);
        $pendingDispatch = $pendingDispatchQuery
            ->whereRaw(
                '(CAST(quantity AS SIGNED) - CAST(consumed_quantity AS SIGNED) - CAST(returned_quantity AS SIGNED)) > 0'
            )
            ->count();

        return [

            'distribution' => (int) $distribution,

            'customer_growth' => (int) $customerGrowth,

            'active_salesmen' => (int) $activeSalesmen,

            'visits_today' => (int) $visitsToday,

            'pending_dispatch' => (int) $pendingDispatch,

        ];
    }

    /**
     * ------------------------------------------------------------------
     * Country Performance
     * ------------------------------------------------------------------
     */
    private function countryPerformance(): array
    {
        $countries = Country::query()
            ->where('is_active', true)
            ->whereHas('branches', function ($q) {
                BranchAccess::constrain($q, 'id');
            })
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
            ]);

        $result = [];

        foreach ($countries as $country) {

            /*
            |--------------------------------------------------------------------------
            | Target Visits
            |--------------------------------------------------------------------------
            */

            $targetQuery = Salesman::query();
            BranchAccess::constrain($targetQuery);
            $target = $targetQuery
                ->whereHas('branch.country', function ($q) use ($country) {
                    $q->where('id', $country->id);
                })
                ->sum('target_visits');

            /*
            |--------------------------------------------------------------------------
            | Completed Visits
            |--------------------------------------------------------------------------
            */

            $completedQuery = Visit::query();
            BranchAccess::constrainRelation($completedQuery, 'salesman');
            $completed = $completedQuery
                ->whereMonth(
                    'visit_date',
                    now()->month
                )
                ->whereYear(
                    'visit_date',
                    now()->year
                )
                ->whereHas('salesman.branch.country', function ($q) use ($country) {
                    $q->where('id', $country->id);
                })
                ->count();

            /*
            |--------------------------------------------------------------------------
            | Percentage
            |--------------------------------------------------------------------------
            */

            $percentage = $target > 0
                ? round(
                    ($completed / $target) * 100,
                    1
                )
                : 0;

            /*
            |--------------------------------------------------------------------------
            | Result
            |--------------------------------------------------------------------------
            */

            $result[] = [

                'country_id' => (int) $country->id,

                'country' => $country->name,

                'ISO_code' => $country->code,

                'completed' => (int) $completed,

                'target' => (int) $target,

                'percentage' => $percentage,

            ];
        }

        return $result;
    }

    private function topSalesmen(
        ?int $branchId = null,
        ?User $user = null,
        ?Carbon $start = null,
        ?Carbon $end = null
    ): array {
        $start = $start ?? Carbon::now()->startOfMonth();
        $end = $end ?? Carbon::now();

        $query = Salesman::query()->with('user:id,name,avatar_path');
        BranchAccess::constrain($query, 'salesmen.branch_id', $branchId, $user);

        $salesmen = $query->get();

        if ($salesmen->isEmpty()) {
            return [];
        }

        $salesmanIds = $salesmen->pluck('id')->map(fn ($id) => (int) $id)->all();
        $userSalesmanMap = $salesmen->pluck('id', 'user_id')->all();
        $salesmanUserIds = array_keys($userSalesmanMap);

        // 1. Dispatches by salesman in current period
        $dispatches = CatalogDispatch::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('dispatched_at', [$start, $end])
            ->selectRaw('salesman_id, SUM(quantity) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id')
            ->all();

        // 2. Openings by salesman in current period
        $openingQuery = OpeningStock::query()
            ->where(function ($q) use ($start, $end): void {
                $q->whereBetween('added_at', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end): void {
                        $q2->whereNull('added_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->where(function ($q) use ($salesmanIds, $salesmanUserIds): void {
                $q->whereHas('customer', function ($cq) use ($salesmanIds): void {
                    $cq->whereIn('last_entry_salesman_id', $salesmanIds)
                        ->orWhere(function ($sq) use ($salesmanIds): void {
                            $sq->whereNull('last_entry_salesman_id')
                                ->whereIn('salesman_id', $salesmanIds);
                        });
                });
                if (! empty($salesmanUserIds)) {
                    $q->orWhereIn('added_by', $salesmanUserIds);
                }
            })
            ->with('customer:id,salesman_id,last_entry_salesman_id');

        $openings = [];
        foreach ($openingQuery->get(['id', 'customer_id', 'added_by', 'quantity']) as $o) {
            $sid = ($o->added_by && isset($userSalesmanMap[$o->added_by]))
                ? $userSalesmanMap[$o->added_by]
                : ($o->customer?->last_entry_salesman_id ?? $o->customer?->salesman_id);

            if ($sid && in_array((int) $sid, $salesmanIds, true)) {
                $openings[(int) $sid] = ($openings[(int) $sid] ?? 0) + (int) $o->quantity;
            }
        }

        return $salesmen->map(function (Salesman $salesman) use ($dispatches, $openings): array {
            $sid = (int) $salesman->id;
            $catalogs = ((int) ($dispatches[$sid] ?? 0)) + ((int) ($openings[$sid] ?? 0));

            return [
                'salesman_id' => $salesman->id,
                'name' => $salesman->user?->name ?? 'Salesman',
                'image' => $salesman->user?->avatar_path,
                'catalogs' => $catalogs,
            ];
        })
            ->sortByDesc('catalogs')
            ->values()
            ->toArray();
    }

    public function directorsCustomerList($request): array
    {
        $search = trim($request->input('search', ''));

        $branchId = $request->filled('branch_id')
            ? (int) $request->branch_id
            : null;

        /*
        |--------------------------------------------------------------------------
        | Period Filter
        |--------------------------------------------------------------------------
        */

        $period = strtolower(trim($request->input('period', 'today')));

        $period = match ($period) {
            'this_month', 'this month' => 'month',
            'this_year', 'this year' => 'year',
            'total', 'all' => 'all',
            default => $period,
        };

        /*
    |--------------------------------------------------------------------------
    | Customer Query
    |--------------------------------------------------------------------------
    */

        $query = Customer::query()
            ->with([
                'branch:id,name,country_id',
                'branch.country:id,name,code',

                'salesman.user:id,name',
                'area.salesmen.user:id,name',
                'area.salesmen:id,user_id,employee_code',

                'visits' => function ($q) {
                    $q->latest('visit_date');
                },

                'dispatches' => function ($q) {
                    $q->latest('dispatched_at');
                },
            ]);

        BranchAccess::constrain($query);

        /*
        |--------------------------------------------------------------------------
        | Branch Filter
        |--------------------------------------------------------------------------
        */

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($request->filled('customer_type')) {
            $query->where('customer_type', $request->input('customer_type'));
        }

        /*
        |--------------------------------------------------------------------------
        | Search Filter
        |--------------------------------------------------------------------------
        */

        if ($search !== '') {

            $query->where(function ($q) use ($search) {

                // Customer Search
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('customer_type', 'like', "%{$search}%")

                    // Salesman Name Search
                    ->orWhereHas('salesman.user', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    })

                    // Salesman Employee Code Search
                    ->orWhereHas('salesman', function ($sq) use ($search) {
                        $sq->where('employee_code', 'like', "%{$search}%");
                    })

                    // Area Salesman Name Search
                    ->orWhereHas('area.salesmen.user', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    })

                    // Area Salesman Employee Code Search
                    ->orWhereHas('area.salesmen', function ($sq) use ($search) {
                        $sq->where('employee_code', 'like', "%{$search}%");
                    });

            });
        }

        /*
        |--------------------------------------------------------------------------
        | Date Filter
        |--------------------------------------------------------------------------
        */

        if ($period === 'today') {

            $query->whereDate('created_at', today());
        } elseif ($period === 'month') {

            $query->whereBetween('created_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ]);
        } elseif ($period === 'year') {

            $query->whereBetween('created_at', [
                now()->startOfYear(),
                now()->endOfYear(),
            ]);
        } elseif ($period === 'all') {

            // No date filter

        } else {

            abort(422, 'Invalid period filter.');
        }

        /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

        $customers = $query
            ->latest()
            ->paginate($request->input('per_page', 10));

        /*
    |--------------------------------------------------------------------------
    | Customer List
    |--------------------------------------------------------------------------
    */

        $customers->getCollection()->transform(function ($customer) {

            $lastVisit = $customer->visits->first();

            $lastDispatch = $customer->dispatches->first();

            $primarySalesman = $customer->salesman ?? $customer->area?->salesmen?->first();

            $latitude = $customer->latitude !== null && is_numeric($customer->latitude)
                ? (float) $customer->latitude
                : ($lastVisit?->latitude !== null && is_numeric($lastVisit->latitude) ? (float) $lastVisit->latitude : null);

            $longitude = $customer->longitude !== null && is_numeric($customer->longitude)
                ? (float) $customer->longitude
                : ($lastVisit?->longitude !== null && is_numeric($lastVisit->longitude) ? (float) $lastVisit->longitude : null);

            return [

                'customer_id' => $customer->id,

                'customer_code' => $customer->code,

                'customer_name' => $customer->name,

                'customer_type' => $customer->customer_type ?? 'shop',

                'shop_name' => strtoupper($customer->shop_name ?? ''),

                'phone' => $customer->phone,

                'vat_number' => $customer->vat_number,

                'address' => $customer->address,

                'latitude' => $latitude,

                'longitude' => $longitude,

                'image_url' => $customer->image_url,

                'status' => ucfirst($customer->status),

                /*
            |--------------------------------------------------------------------------
            | Branch
            |--------------------------------------------------------------------------
            */

                'branch' => [

                    'id' => optional($customer->branch)->id,

                    'name' => optional($customer->branch)->name,

                    'country_id' => optional(
                        $customer->branch?->country
                    )->id,

                    'country' => optional(
                        $customer->branch?->country
                    )->name,

                    'code' => optional(
                        $customer->branch?->country
                    )->code,

                ],

                /*
            |--------------------------------------------------------------------------
            | Salesman
            |--------------------------------------------------------------------------
            */

                'salesman' => [

                    'id' => $primarySalesman?->id,

                    'name' => $primarySalesman?->user?->name,

                    'employee_code' => $primarySalesman?->employee_code,

                ],

                /*
            |--------------------------------------------------------------------------
            | Last Visit
            |--------------------------------------------------------------------------
            */

                'last_visit' => $lastVisit
                    ? Carbon::parse($lastVisit->visit_date)->diffForHumans()
                    : null,

                /*
            |--------------------------------------------------------------------------
            | Last Dispatch
            |--------------------------------------------------------------------------
            */

                'last_dispatch' => $lastDispatch
                    ? Carbon::parse($lastDispatch->dispatched_at)->diffForHumans()
                    : null,

            ];
        });

        /*
    |--------------------------------------------------------------------------
    | Summary
    |--------------------------------------------------------------------------
    */

        $summaryQuery = Customer::query();

        BranchAccess::constrain($summaryQuery);

        if ($branchId !== null) {
            $summaryQuery->where('branch_id', $branchId);
        }

        if ($request->filled('customer_type')) {
            $summaryQuery->where('customer_type', $request->input('customer_type'));
        }

        $summary = [

            'total_customers' => (clone $summaryQuery)
                ->count(),

            'today' => (clone $summaryQuery)
                ->whereDate('created_at', today())
                ->count(),

            'this_month' => (clone $summaryQuery)
                ->whereBetween('created_at', [
                    now()->startOfMonth(),
                    now()->endOfMonth(),
                ])
                ->count(),

            'this_year' => (clone $summaryQuery)
                ->whereBetween('created_at', [
                    now()->startOfYear(),
                    now()->endOfYear(),
                ])
                ->count(),

        ];

        /*
    |--------------------------------------------------------------------------
    | Branch Filter List
    |--------------------------------------------------------------------------
    */

        $branches = Branch::query()
            ->with('country:id,name,code')
            ->select(
                'id',
                'name',
                'country_id'
            )
            ->where('is_active', 1)
            ->tap(fn ($branchQuery) => BranchAccess::constrain($branchQuery, 'id'))
            ->orderBy('name')
            ->get()
            ->map(function ($branch) {

                return [

                    'id' => $branch->id,

                    'name' => $branch->name,

                    'country_id' => optional($branch->country)->id,

                    'country' => optional($branch->country)->name,

                    'ISO_code' => optional($branch->country)->code,

                ];
            })
            ->values();

        /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

        return [

            'status' => true,

            'message' => 'Customer list fetched successfully.',

            'result' => [

                'summary' => $summary,

                'branches' => $branches,

                'selected_branch_id' => $branchId,

                'current_page' => $customers->currentPage(),

                'last_page' => $customers->lastPage(),

                'per_page' => $customers->perPage(),

                'total' => $customers->total(),

                'customers' => $customers->items(),

            ],

        ];
    }

    public function directorsCustomerDetails($customerId): array
    {
        $customerQuery = Customer::query();

        BranchAccess::constrain($customerQuery);

        $customer = $customerQuery->with([
            'country:id,name',
            'branch:id,name',
            'area:id,name',
            'route:id,name',
            'customerGroup:id,name',

            'visits' => function ($q) {
                $q->with('salesman.user')
                    ->latest('visit_date');
            },

            'dispatches' => function ($q) {
                $q->with([
                    'salesman.user',
                    'catalog',
                ])->latest('dispatched_at');
            },

        ])->findOrFail($customerId);

        $lastVisit = $customer->visits->first();

        $lastDispatch = $customer->dispatches->first();

        $latitude = $customer->latitude !== null && is_numeric($customer->latitude)
            ? (float) $customer->latitude
            : ($lastVisit?->latitude !== null && is_numeric($lastVisit->latitude) ? (float) $lastVisit->latitude : null);

        $longitude = $customer->longitude !== null && is_numeric($customer->longitude)
            ? (float) $customer->longitude
            : ($lastVisit?->longitude !== null && is_numeric($lastVisit->longitude) ? (float) $lastVisit->longitude : null);

        /*
        |--------------------------------------------------------------------------
        | Opening Stocks
        |--------------------------------------------------------------------------
        | Director can view all opening stock records of this customer.
        |--------------------------------------------------------------------------
        */

        $openingStocks = OpeningStock::with([
            'catalog',
        ])
            ->where('customer_id', $customer->id)
            ->get();

        $openingCatalogIds = $openingStocks->pluck('catalog_id')->unique()->values();
        $openingReturnedQuantities = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->whereIn('catalog_id', $openingCatalogIds)
            ->where(function ($query) {
                $query->whereNull('catalog_allocation_id')
                    ->orWhereHas('allocation', fn ($allocationQuery) => $allocationQuery->where('source_type', 'opening_return'));
            })
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $openingDamagedQuantities = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->whereIn('catalog_id', $openingCatalogIds)
            ->whereNull('catalog_allocation_id')
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $openingStockDetails = $openingStocks
            ->groupBy('catalog_id')
            ->map(function (Collection $stocks, int|string $catalogId) use ($openingReturnedQuantities, $openingDamagedQuantities): array {
                $stock = $stocks->first();
                $openingQuantity = (int) $stocks->sum('quantity');
                $returnedQuantity = (int) ($openingReturnedQuantities[$catalogId] ?? 0);
                $damagedQuantity = (int) ($openingDamagedQuantities[$catalogId] ?? 0);

                return [
                    'catalog_name' => $stock->catalog?->name,
                    'catalog_code' => $stock->catalog?->code,
                    'image' => $stock->catalog?->image_url
                        ? asset('storage/'.$stock->catalog->image)
                        : null,
                    'catalog_id' => (int) $catalogId,
                    'quantity' => max(0, $openingQuantity - $returnedQuantity - $damagedQuantity),
                    'opening_stock_quantity' => $openingQuantity,
                    'returned_quantity' => $returnedQuantity,
                    'damaged_quantity' => $damagedQuantity,
                ];
            })
            ->values()
            ->all();

        /*
        |--------------------------------------------------------------------------
        | Activity History (Latest 4)
        |--------------------------------------------------------------------------
        */

        $activities = collect();

        foreach ($customer->visits as $visit) {

            $activities->push([

                'type' => 'visit',

                'title' => 'Visit',

                'salesman' => optional($visit->salesman->user)->name,

                'code' => $visit->code,

                'date' => optional($visit->visit_date)->format('d M Y'),

                'time' => optional($visit->visit_date)->format('h:i A'),

                'datetime' => $visit->visit_date,

            ]);
        }

        foreach ($customer->dispatches as $dispatch) {

            $activities->push([

                'type' => 'dispatch',

                'title' => 'Catalog Dispatched',

                'salesman' => optional($dispatch->salesman->user)->name,

                'catalog' => optional($dispatch->catalog)->name,

                'quantity' => $dispatch->quantity,

                'date' => optional($dispatch->dispatched_at)->format('d M Y'),

                'time' => optional($dispatch->dispatched_at)->format('h:i A'),

                'datetime' => $dispatch->dispatched_at,

            ]);
        }

        $activityHistory = $activities
            ->sortByDesc('datetime')
            ->values()
            ->take(4);

        return [

            'status' => true,

            'message' => 'Customer details fetched successfully.',

            'result' => [

                /*
                |--------------------------------------------------------------------------
                | Customer Summary
                |--------------------------------------------------------------------------
                */

                'customer' => [

                    'customer_id' => $customer->id,

                    'customer_code' => $customer->code,

                    'customer_name' => $customer->name,

                    'shop_name' => strtoupper($customer->shop_name ?? ''),

                    'customer_type' => $customer->customer_type ?? 'shop',

                    'latitude' => $latitude,

                    'longitude' => $longitude,

                    'image_url' => $customer->image_url,

                    'vat_number' => $customer->vat_number,

                    'status' => ucfirst($customer->status),

                    'last_visit' => optional(
                        $lastVisit?->visit_date
                    )->diffForHumans(),

                    'last_dispatch' => optional(
                        $lastDispatch?->dispatched_at
                    )->diffForHumans(),

                    'total_visits' => Visit::where(
                        'customer_id',
                        $customer->id
                    )->count(),

                    'total_catalogues' => max(
                        0,
                        (int) $customer->openingStocks()->sum('quantity')
                            + (int) $customer->dispatches()->sum('quantity')
                            - (int) CustomerCatalogReturn::where('customer_id', $customer->id)->sum('quantity')
                            - (int) CustomerCatalogDamage::where('customer_id', $customer->id)->sum('quantity')
                    ),

                    /*
                    |--------------------------------------------------------------------------
                    | Opening Stocks
                    |--------------------------------------------------------------------------
                    */

                    'opening_stocks' => $openingStockDetails,
                ],

                /*
            |--------------------------------------------------------------------------
            | Activity History
            |--------------------------------------------------------------------------
            */

                'activity_history' => $activityHistory,

                /*
            |--------------------------------------------------------------------------
            | Shop Information
            |--------------------------------------------------------------------------
            */

                'shop_information' => [

                    'shop_name' => $customer->shop_name,

                    'customer_id' => $customer->code,

                    'branch' => optional(
                        $customer->branch
                    )->name,

                    'area' => optional(
                        $customer->area
                    )->name,

                    'route' => optional(
                        $customer->route
                    )->name,

                    'latitude' => $latitude,

                    'longitude' => $longitude,

                    'customer_group' => optional(
                        $customer->customerGroup
                    )->name,

                    'joined_date' => optional(
                        $customer->created_at
                    )->format('d M Y'),

                ],

                /*
            |--------------------------------------------------------------------------
            | Contact Information
            |--------------------------------------------------------------------------
            */

                'contact_information' => [

                    'contact_person' => $customer->contact_person,

                    'phone' => $customer->phone,

                    'vat_number' => $customer->vat_number,

                    'alternative_phone' => $customer->alternative_phone,

                    'email' => $customer->email,

                    'address' => $customer->address,

                ],

                /*
            |--------------------------------------------------------------------------
            | Territory
            |--------------------------------------------------------------------------
            */

                'territory' => [

                    'country_id' => optional(
                        $customer->country
                    )->id,

                    'country' => optional(
                        $customer->country
                    )->name,

                    'region' => $customer->state,

                    'route' => optional(
                        $customer->route
                    )->name,

                ],

            ],

        ];
    }

    public function directorsCustomerHistory(Customer $customer, Request $request): array
    {
        $filter = $request->get('type', 'all');

        $activities = collect();

        if ($filter == 'all' || $filter == 'visit') {

            $visits = Visit::with('salesman.user')
                ->where('customer_id', $customer->id)
                ->latest('visit_date')
                ->get();

            foreach ($visits as $visit) {

                $activities->push([

                    'id' => $visit->id,

                    'type' => 'visit',

                    'title' => 'Visit Completed',

                    'salesman' => optional($visit->salesman->user)->name,

                    'code' => $visit->code,

                    'remarks' => $visit->notes,

                    'quantity' => null,

                    'date' => optional($visit->visit_date)->format('d M Y'),

                    'time' => optional($visit->visit_date)->format('h:i A'),

                    'datetime' => $visit->visit_date,

                ]);
            }
        }

        if ($filter == 'all' || $filter == 'dispatch') {

            $dispatches = CatalogDispatch::with([
                'salesman.user',
                'catalog',
            ])
                ->where('customer_id', $customer->id)
                ->latest('dispatched_at')
                ->get();

            foreach ($dispatches as $dispatch) {

                $activities->push([

                    'id' => $dispatch->id,

                    'type' => 'dispatch',

                    'title' => 'Catalog Dispatched',

                    'salesman' => optional($dispatch->salesman->user)->name,

                    'catalog' => optional($dispatch->catalog)->name,

                    'remarks' => $dispatch->notes,

                    'quantity' => $dispatch->quantity,

                    'date' => optional($dispatch->dispatched_at)->format('d M Y'),

                    'time' => optional($dispatch->dispatched_at)->format('h:i A'),

                    'datetime' => $dispatch->dispatched_at,

                ]);
            }
        }

        $activities = $activities
            ->sortByDesc('datetime')
            ->values();

        return [

            'status' => true,

            'message' => 'Customer history fetched successfully.',

            'result' => [

                'customer' => [

                    'id' => $customer->id,

                    'code' => $customer->code,

                    'name' => $customer->name,

                    'status' => ucfirst($customer->status),

                ],

                'history' => $activities,

            ],

        ];
    }

    public function customerVisits(Request $request): array
    {
        if ($request->has('branch_id') && in_array($request->query('branch_id'), ['null', 'all', '', '0', 0], true)) {
            $request->merge(['branch_id' => null]);
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user('api') ?? auth('api')->user();
        $branchId = ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $date = $validated['date'] ?? now()->toDateString();
        $search = trim($validated['search'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 10);
        $page = (int) ($validated['page'] ?? 1);

        $query = Visit::query()
            ->with(['salesman.user', 'dispatches'])
            ->whereDate('visit_date', $date);

        BranchAccess::constrainRelation($query, 'salesman', 'branch_id', $branchId, $user);

        if ($search !== '') {
            $query->whereHas('salesman.user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
            });
        }

        $visits = $query->orderBy('visit_date')->get();

        $directDispatchQuery = CatalogDispatch::query()
            ->with('salesman.user')
            ->whereNull('visit_id')
            ->whereDate('dispatched_at', $date);

        BranchAccess::constrainRelation($directDispatchQuery, 'salesman', 'branch_id', $branchId, $user);

        if ($search !== '') {
            $directDispatchQuery->whereHas('salesman.user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
            });
        }

        $directDispatchesBySalesman = $directDispatchQuery
            ->get()
            ->groupBy('salesman_id');

        $salesmen = $visits
            ->groupBy('salesman_id')
            ->map(function ($items) use ($directDispatchesBySalesman) {
                $firstVisit = $items->sortBy('visit_date')->first();
                $salesman = $firstVisit?->salesman;
                $directDispatches = $directDispatchesBySalesman->get($salesman?->id, collect());

                return [
                    'salesman_id' => $salesman?->id,
                    'salesman_name' => $salesman?->user?->name ?? 'Unknown',
                    'customer_visits' => $items
                        ->pluck('customer_id')
                        ->merge($directDispatches->pluck('customer_id'))
                        ->filter()
                        ->unique()
                        ->count(),
                    'first_visit' => $firstVisit?->visit_date
                        ? Carbon::parse($firstVisit->visit_date)
                            ->timezone(config('app.timezone'))
                            ->format('h:i A')
                        : null,
                    'orders_count' => (int) $items->sum(
                        fn ($visit) => $visit->dispatches->count()
                    ) + $directDispatches->count(),
                ];
            });

        $directDispatchesBySalesman
            ->reject(fn (Collection $dispatches, int $salesmanId) => $salesmen->has($salesmanId))
            ->each(function (Collection $dispatches) use ($salesmen) {
                $salesman = $dispatches->first()?->salesman;

                $salesmen->put($salesman?->id, [
                    'salesman_id' => $salesman?->id,
                    'salesman_name' => $salesman?->user?->name ?? 'Unknown',
                    'customer_visits' => $dispatches
                        ->pluck('customer_id')
                        ->filter()
                        ->unique()
                        ->count(),
                    'first_visit' => null,
                    'orders_count' => $dispatches->count(),
                ]);
            });

        $salesmen = $salesmen->values();

        $totalSalesmen = $salesmen->count();
        $totalVisits = (int) $salesmen->sum('customer_visits');

        $paginatedSalesmen = $salesmen
            ->forPage($page, $perPage)
            ->values();

        $lastVisit = $visits->sortByDesc('visit_date')->first();

        return [
            'status' => true,
            'message' => 'Customer visits fetched successfully.',
            'result' => [
                'date' => $date,
                'total_visits' => $totalVisits,

                'salesmen_in_field' => $salesmen->count(),

                'last_check_in' => $lastVisit?->visit_date
                    ? Carbon::parse($lastVisit->visit_date)
                        ->timezone(config('app.timezone'))
                        ->format('h:i A')
                    : null,

                'salesmen' => $paginatedSalesmen,

                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $totalSalesmen,
                    'last_page' => (int) ceil($totalSalesmen / $perPage),
                    'has_more_pages' => $page < (int) ceil($totalSalesmen / $perPage),
                ],
            ],
        ];
    }

    /**
     * Catalog Dispatch Dashboard
     */
    public function catalogDispatchDashboard(
        string $period = 'month',
        ?int $branchId = null,
        ?int $salesmanId = null
    ): array {
        try {
            $now = Carbon::now();
            $user = auth('api')->user() ?? auth()->user();

            if ($salesmanId !== null) {
                $this->validateSalesmanAccess($salesmanId, $branchId, $user);
            }

            /*
            |--------------------------------------------------------------------------
            | Date range
            |--------------------------------------------------------------------------
            */

            switch ($period) {
                case 'today':
                    $from = $now->copy()->startOfDay();
                    $to = $now->copy()->endOfDay();

                    $previousFrom = $from->copy()->subDay();
                    $previousTo = $to->copy()->subDay();
                    break;

                case 'week':
                    $from = $now->copy()->startOfWeek();
                    $to = $now->copy()->endOfWeek();

                    $previousFrom = $from->copy()->subWeek();
                    $previousTo = $to->copy()->subWeek();
                    break;

                case 'year':
                    $from = $now->copy()->startOfYear();
                    $to = $now->copy()->endOfYear();

                    $previousFrom = $from->copy()->subYear();
                    $previousTo = $to->copy()->subYear();
                    break;

                case 'month':
                default:
                    $period = 'month';

                    $from = $now->copy()->startOfMonth();
                    $to = $now->copy()->endOfMonth();

                    $previousFrom = $from->copy()->subMonth();
                    $previousTo = $to->copy()->subMonth();
                    break;
            }

            /*
            |--------------------------------------------------------------------------
            | Base dispatch query
            |--------------------------------------------------------------------------
            |
            | Restrict dispatch records to the Director's accessible branches.
            | BranchAccess uses the existing project access rules.
            |
            */

            $baseDispatchQuery = function (
                Carbon $start,
                Carbon $end
            ) use ($branchId, $salesmanId, $user) {
                $query = CatalogDispatch::query()
                    ->whereBetween(
                        'dispatched_at',
                        [$start, $end]
                    );

                BranchAccess::constrainRelation(
                    $query,
                    'salesman',
                    'branch_id',
                    $branchId,
                    $user
                );

                if ($salesmanId !== null) {
                    $query->where('salesman_id', $salesmanId);
                }

                return $query;
            };

            /*
            |--------------------------------------------------------------------------
            | Current and previous summary
            |--------------------------------------------------------------------------
            */

            $getSummary = function (
                Carbon $start,
                Carbon $end
            ) use ($branchId, $salesmanId, $user): array {
                $allowed = BranchAccess::ids($user);

                $dispatchQuery = CatalogDispatch::query()
                    ->whereBetween('dispatched_at', [$start, $end]);
                $this->applyDispatchBranchScope($dispatchQuery, $branchId, $allowed);
                if ($salesmanId !== null) {
                    $dispatchQuery->where('salesman_id', $salesmanId);
                }

                $openingQuery = OpeningStock::query()
                    ->where(function ($query) use ($start, $end) {
                        $query->whereBetween('added_at', [$start, $end])
                            ->orWhere(function ($query) use ($start, $end) {
                                $query->whereNull('added_at')
                                    ->whereBetween('created_at', [$start, $end]);
                            });
                    });
                $this->applyOpeningBranchScope($openingQuery, $branchId, $allowed);
                if ($salesmanId !== null) {
                    $salesmanUser = Salesman::query()->whereKey($salesmanId)->value('user_id');
                    $openingQuery->where(function ($q) use ($salesmanId, $salesmanUser) {
                        if ($salesmanUser) {
                            $q->where('added_by', $salesmanUser);
                        }
                        $q->orWhere(function ($fallback) use ($salesmanId) {
                            $fallback->whereNull('added_by')
                                ->whereHas('customer', function ($cq) use ($salesmanId) {
                                    $cq->where('salesman_id', $salesmanId)
                                        ->orWhere('last_entry_salesman_id', $salesmanId);
                                });
                        });
                    });
                }

                $dispatchCustomerIds = (clone $dispatchQuery)->whereNotNull('customer_id')->pluck('customer_id');
                $openingCustomerIds = (clone $openingQuery)->whereNotNull('customer_id')->pluck('customer_id');
                $customersReached = $dispatchCustomerIds->merge($openingCustomerIds)->unique()->count();

                $totalDispatches = (clone $dispatchQuery)->count() + (clone $openingQuery)->count();

                return [
                    // Dispatch + Opening Stock - Return - Damage/Loss
                    'catalogs_sent' => $this->periodNetCatalogs(
                        $start,
                        $end,
                        $branchId,
                        $salesmanId,
                        $user
                    ),

                    'total_dispatches' => $totalDispatches,

                    'customers_reached' => $customersReached,
                ];
            };

            $current = $getSummary($from, $to);

            $previous = $getSummary(
                $previousFrom,
                $previousTo
            );

            /*
            |--------------------------------------------------------------------------
            | Growth percentage
            |--------------------------------------------------------------------------
            */

            $growth = function (
                int $currentValue,
                int $previousValue
            ): ?float {
                if ($previousValue === 0) {
                    return $currentValue > 0
                        ? 100.0
                        : null;
                }

                return round(
                    (
                        ($currentValue - $previousValue)
                        / $previousValue
                    ) * 100,
                    1
                );
            };

            /*
            |--------------------------------------------------------------------------
            | Conversion rate - existing project logic
            |--------------------------------------------------------------------------
            */

            $baseVisitQuery = function (
                Carbon $start,
                Carbon $end
            ) use ($branchId, $salesmanId, $user) {

                $query = Visit::query()
                    ->whereBetween(
                        'visit_date',
                        [$start, $end]
                    );

                BranchAccess::constrainRelation(
                    $query,
                    'salesman',
                    'branch_id',
                    $branchId,
                    $user
                );

                if ($salesmanId !== null) {
                    $query->where('salesman_id', $salesmanId);
                }

                return $query;
            };

            $totalVisits = $baseVisitQuery(
                $from,
                $to
            )->count();

            $visitsWithDispatch = $baseVisitQuery(
                $from,
                $to
            )
                ->whereHas('dispatches')
                ->count();

            $conversionRate = $totalVisits > 0
                ? round(
                    ($visitsWithDispatch / $totalVisits) * 100,
                    1
                )
                : 0.0;

            /*
            |--------------------------------------------------------------------------
            | Top 5 catalogs (Net Catalogs: Dispatches + Opening Stock - Returns - Damages)
            |--------------------------------------------------------------------------
            */

            $topCatalogs = $this->topCatalogsForPeriod($from, $to, $branchId, $salesmanId, $user);

            /*
            |--------------------------------------------------------------------------
            | Top 3 salesmen (Net Catalogs: Dispatches + Opening Stock - Returns - Damages)
            |--------------------------------------------------------------------------
            */

            $topSalesmen = $this->topSalesmenForPeriod($from, $to, $branchId, $salesmanId, $user);

            /*
            |--------------------------------------------------------------------------
            | Salesmen filter list (scoped by branch & director access)
            |--------------------------------------------------------------------------
            */

            $salesmanListQuery = Salesman::query()
                ->with(['user:id,name', 'branch:id,name'])
                ->where('is_active', true);

            if ($branchId !== null) {
                $salesmanListQuery->where('branch_id', $branchId);
            }

            BranchAccess::constrain($salesmanListQuery, 'branch_id', $branchId, $user);

            $salesmen = $salesmanListQuery
                ->get()
                ->map(fn ($s) => [
                    'id' => (int) $s->id,
                    'salesman_id' => (int) $s->id,
                    'name' => $s->user?->name ?? '—',
                    'employee_code' => $s->employee_code,
                    'branch_id' => (int) $s->branch_id,
                    'branch_name' => $s->branch?->name,
                ])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();

            /*
            |--------------------------------------------------------------------------
            | Response
            |--------------------------------------------------------------------------
            */

            return [
                'status' => true,

                'message' => 'Catalog dispatch dashboard loaded successfully.',

                'result' => [
                    'period' => $period,

                    'date_from' => $from->toDateString(),

                    'date_to' => $to->toDateString(),

                    'selected_branch_id' => $branchId,

                    'selected_salesman_id' => $salesmanId,

                    'salesmen' => $salesmen,

                    'summary' => [
                        'catalogs_sent' => $current['catalogs_sent'],

                        'total_dispatches' => $current['total_dispatches'],

                        'customers_reached' => $current['customers_reached'],

                        'conversion_rate' => $conversionRate,

                        'catalogs_sent_growth' => $growth(
                            $current['catalogs_sent'],
                            $previous['catalogs_sent']
                        ),

                        'customers_reached_growth' => $growth(
                            $current['customers_reached'],
                            $previous['customers_reached']
                        ),
                    ],

                    'top_catalogs' => $topCatalogs,

                    'top_salesmen' => $topSalesmen,
                ],
            ];
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return [
                'status' => false,

                'message' => 'Unable to load catalog dispatch dashboard.',

                'result' => [],
            ];
        }
    }

    // public function stockoutCatalogs(
    //     ?int $branchId = null,
    //     ?User $user = null
    // ): array {
    //     /*
    //     |--------------------------------------------------------------------------
    //     | Get branches allocated to the logged-in director
    //     |--------------------------------------------------------------------------
    //     */
    //     $branchQuery = Branch::query()
    //         ->select('id', 'name')
    //         ->where('is_active', 1);

    //     BranchAccess::constrain($branchQuery, 'id', null, $user);

    //     $branches = $branchQuery
    //         ->orderBy('name')
    //         ->get()
    //         ->map(fn($branch) => [
    //             'branch_id' => (int) $branch->id,
    //             'branch_name' => $branch->name,
    //         ])
    //         ->values();

    //     /*
    //     |--------------------------------------------------------------------------
    //     | No branch selected: return allocated branches for the selector
    //     |--------------------------------------------------------------------------
    //     */
    //     if ($branchId === null) {
    //         return [
    //             'status' => true,
    //             'message' => 'Allocated branches retrieved successfully.',
    //             'result' => [
    //                 'branches' => $branches,
    //                 'selected_branch_id' => null,
    //                 'total_catalogs' => 0,
    //                 'catalogs' => [],
    //             ],
    //         ];
    //     }

    //     /*
    //     |--------------------------------------------------------------------------
    //     | Verify that the selected branch is allocated to this director
    //     |--------------------------------------------------------------------------
    //     */
    //     if (! $branches->contains(
    //         fn($branch) => $branch['branch_id'] === $branchId
    //     )) {
    //         abort(403, 'You do not have access to this branch.');
    //     }

    //     /*
    //     |--------------------------------------------------------------------------
    //     | Get the latest stock-out update for each catalog in this branch
    //     |--------------------------------------------------------------------------
    //     */
    //     $updates = DailyStockOutUpdate::query()
    //         ->where('branch_id', $branchId)
    //         ->orderByDesc('update_date')
    //         ->orderByDesc('updated_at')
    //         ->get()
    //         ->unique('catalog_id')
    //         ->keyBy('catalog_id');

    //     /*
    //     |--------------------------------------------------------------------------
    //     | Get active catalogs with stock-out updates
    //     |--------------------------------------------------------------------------
    //     */
    //     $catalogIds = $updates->keys()->all();

    //     $catalogs = Catalog::query()
    //         ->whereIn('id', $catalogIds)
    //         ->where('status', 'active')
    //         ->orderBy('name')
    //         ->get()
    //         ->map(function ($catalog) use ($updates, $branchId) {
    //             $update = $updates->get($catalog->id);

    //             $totalColourCount = (int) (
    //                 $catalog->total_colour_count ?? 0
    //             );

    //             $allColourCodes = $totalColourCount > 0
    //                 ? range(1, $totalColourCount)
    //                 : [];

    //             /*
    //             |--------------------------------------------------------------------------
    //             | Out-of-stock and available colour codes
    //             |--------------------------------------------------------------------------
    //             */
    //             $codes = $update?->out_of_stock_codes ?? [];

    //             if (is_string($codes)) {
    //                 $codes = json_decode($codes, true) ?? [];
    //             }

    //             $outOfStockCodes = collect($codes)
    //                 ->map(fn($code) => (int) $code)
    //                 ->filter(
    //                     fn($code) => in_array(
    //                         $code,
    //                         $allColourCodes,
    //                         true
    //                     )
    //                 )
    //                 ->unique()
    //                 ->sort()
    //                 ->values()
    //                 ->all();

    //             $availableCodes = array_values(
    //                 array_diff($allColourCodes, $outOfStockCodes)
    //             );

    //             /*
    //             |--------------------------------------------------------------------------
    //             | Incoming containers containing this catalog
    //             |--------------------------------------------------------------------------
    //             */
    //             $incomingItems = DB::table('container_items')
    //                 ->join(
    //                     'containers',
    //                     'containers.id',
    //                     '=',
    //                     'container_items.container_id'
    //                 )
    //                 ->where('container_items.catalog_id', $catalog->id)
    //                 ->whereIn('containers.status', [
    //                     'ordered',
    //                     'loading',
    //                     'at_sea',
    //                     'at_port',
    //                 ])
    //                 ->select(
    //                     'containers.id as container_id',
    //                     'containers.container_no',
    //                     'containers.ETC_date',
    //                     'containers.status',
    //                     'container_items.colour_codes',
    //                     'container_items.rolls'
    //                 )
    //                 ->orderBy('containers.ETC_date')
    //                 ->get();

    //             $containerColours = [];

    //             foreach ($incomingItems as $item) {
    //                 $containerCodes = is_array($item->colour_codes)
    //                     ? $item->colour_codes
    //                     : json_decode(
    //                         $item->colour_codes ?? '[]',
    //                         true
    //                     );

    //                 foreach ($containerCodes ?: [] as $code) {
    //                     $containerColours[] = [
    //                         'colour_code' => (int) $code,
    //                         'container_id' => (int) $item->container_id,
    //                         'container_no' => $item->container_no,
    //                         'ETC_date' => $item->ETC_date,
    //                         'container_status' => $item->status,
    //                         'rolls' => (int) $item->rolls,
    //                     ];
    //                 }
    //             }

    //             /*
    //             |--------------------------------------------------------------------------
    //             | Return complete catalog stock information
    //             |--------------------------------------------------------------------------
    //             */
    //             return [
    //                 'catalog_id' => (int) $catalog->id,
    //                 'catalog_name' => $catalog->name,
    //                 'branch_id' => $branchId,

    //                 'total_colour_count' => $totalColourCount,

    //                 'out_of_stock_colour_codes' => $outOfStockCodes,
    //                 'out_of_stock_count' => count($outOfStockCodes),

    //                 'available_colour_codes' => $availableCodes,
    //                 'available_count' => count($availableCodes),

    //                 'update_date' => $update?->update_date?->format('Y-m-d'),
    //                 'updated_date' => $update?->update_date?->format('Y-m-d'),
    //                 // 'updated_at' => $update?->updated_at,
    //                 'updated_at' => $update?->updated_at
    //                     ?->copy()
    //                     ->timezone('Asia/Kolkata')
    //                     ->format('Y-m-d H:i:s'),

    //                 'incoming_container_colours' => $containerColours,
    //             ];
    //         })
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Preserve the existing concept:
    //         | Return only catalogs currently out of stock
    //         |--------------------------------------------------------------------------
    //         */
    //         ->filter(
    //             fn($catalog) => $catalog['out_of_stock_count'] > 0
    //         )
    //         ->values();

    //     /*
    //     |--------------------------------------------------------------------------
    //     | Final API response
    //     |--------------------------------------------------------------------------
    //     */
    //     return [
    //         'status' => true,
    //         'message' => $catalogs->isEmpty()
    //             ? 'No catalogs are currently out of stock in this branch.'
    //             : 'Stock-out catalogs retrieved successfully.',
    //         'result' => [
    //             'branches' => $branches,
    //             'selected_branch_id' => $branchId,
    //             'total_catalogs' => $catalogs->count(),
    //             'catalogs' => $catalogs,
    //         ],
    //     ];
    // }

    public function stockoutCatalogs(
        ?int $branchId = null,
        ?User $user = null
    ): array {
        /*
        |--------------------------------------------------------------------------
        | Get branches allocated to the logged-in director
        |--------------------------------------------------------------------------
        */
        $branchQuery = Branch::query()
            ->select('id', 'name')
            ->where('is_active', 1);

        BranchAccess::constrain($branchQuery, 'id', null, $user);

        $branches = $branchQuery
            ->orderBy('name')
            ->get()
            ->map(fn ($branch) => [
                'branch_id' => (int) $branch->id,
                'branch_name' => $branch->name,
            ])
            ->values();

        /*
        |--------------------------------------------------------------------------
        | No branch selected: return allocated branches for the selector
        |--------------------------------------------------------------------------
        */
        if ($branchId === null) {
            return [
                'status' => true,
                'message' => 'Allocated branches retrieved successfully.',
                'result' => [
                    'branches' => $branches,
                    'selected_branch_id' => null,
                    'total_catalogs' => 0,
                    'catalogs' => [],
                ],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Verify that the selected branch is allocated to this director
        |--------------------------------------------------------------------------
        */
        if (! $branches->contains(
            fn ($branch) => $branch['branch_id'] === $branchId
        )) {
            abort(403, 'You do not have access to this branch.');
        }

        /*
        |--------------------------------------------------------------------------
        | Get the latest stock-out update for each catalog in this branch
        |--------------------------------------------------------------------------
        */
        $updates = DailyStockOutUpdate::query()
            ->where('branch_id', $branchId)
            ->orderByDesc('update_date')
            ->orderByDesc('updated_at')
            ->get()
            ->unique('catalog_id')
            ->keyBy('catalog_id');

        /*
        |--------------------------------------------------------------------------
        | Get active catalogs with stock-out updates
        |--------------------------------------------------------------------------
        */
        $catalogIds = $updates->keys()->all();

        $catalogs = Catalog::query()
            ->with('colours:id,catalog_id,colour_code')
            ->whereIn('id', $catalogIds)
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function ($catalog) use ($updates, $branchId) {
                $update = $updates->get($catalog->id);

                $allColourCodes = $catalog->colourCodes();
                $isNumericCatalog = $catalog->colour_code_type !== 'alphanumeric';

                /*
                |--------------------------------------------------------------------------
                | Out-of-stock and available colour codes
                |--------------------------------------------------------------------------
                */
                $codes = $update?->out_of_stock_codes ?? [];

                if (is_string($codes)) {
                    $codes = json_decode($codes, true) ?? [];
                }

                $outOfStockCodes = collect($codes)
                    ->map(fn ($code): int|string => $isNumericCatalog
                        ? (int) $code
                        : strtoupper(trim((string) $code)))
                    ->filter(
                        fn ($code) => in_array(
                            $code,
                            $allColourCodes,
                            true
                        )
                    )
                    ->unique()
                    ->sort(fn (int|string $left, int|string $right): int => $isNumericCatalog
                        ? $left <=> $right
                        : strcasecmp($left, $right))
                    ->values()
                    ->all();

                $availableCodes = array_values(
                    array_diff($allColourCodes, $outOfStockCodes)
                );

                /*
                |--------------------------------------------------------------------------
                | Incoming containers containing this catalog
                |--------------------------------------------------------------------------
                */
                $incomingItems = DB::table('container_items')
                    ->join(
                        'containers',
                        'containers.id',
                        '=',
                        'container_items.container_id'
                    )
                    ->where('container_items.catalog_id', $catalog->id)
                    ->whereIn('containers.status', [
                        'ordered',
                        'loading',
                        'at_sea',
                        'at_port',
                    ])
                    ->select(
                        'containers.id as container_id',
                        'containers.container_no',
                        'containers.ETC_date',
                        'containers.status',
                        'container_items.colour_codes',
                        'container_items.rolls'
                    )
                    ->orderBy('containers.ETC_date')
                    ->get();

                $containerColours = [];

                foreach ($incomingItems as $item) {
                    $containerCodes = is_array($item->colour_codes)
                        ? $item->colour_codes
                        : json_decode(
                            $item->colour_codes ?? '[]',
                            true
                        );

                    foreach ($containerCodes ?: [] as $code) {
                        $containerColours[] = [
                            'colour_code' => $isNumericCatalog
                                ? (int) $code
                                : strtoupper(trim((string) $code)),
                            'container_id' => (int) $item->container_id,
                            'container_no' => $item->container_no,
                            'ETC_date' => $item->ETC_date,
                            'container_status' => $item->status,
                            'rolls' => (int) $item->rolls,
                        ];
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Return complete catalog stock information
                |--------------------------------------------------------------------------
                */
                return [
                    'catalog_id' => (int) $catalog->id,
                    'catalog_name' => $catalog->name,
                    'branch_id' => $branchId,
                    'colour_code_type' => $catalog->colour_code_type ?? 'numeric',
                    'total_colour_count' => count($allColourCodes),

                    'out_of_stock_colour_codes' => $outOfStockCodes,
                    'out_of_stock_count' => count($outOfStockCodes),

                    'available_colour_codes' => $availableCodes,
                    'available_count' => count($availableCodes),

                    'update_date' => $update?->update_date?->format('Y-m-d'),
                    'updated_date' => $update?->update_date?->format('Y-m-d'),
                    // 'updated_at' => $update?->updated_at,
                    'updated_at' => $update?->updated_at
                        ?->copy()
                        ->timezone('Asia/Kolkata')
                        ->format('Y-m-d H:i:s'),

                    'incoming_container_colours' => $containerColours,
                ];
            })
            /*
            |--------------------------------------------------------------------------
            | Preserve the existing concept:
            | Return only catalogs currently out of stock
            |--------------------------------------------------------------------------
            */
            ->filter(
                fn ($catalog) => $catalog['out_of_stock_count'] > 0
            )
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Final API response
        |--------------------------------------------------------------------------
        */
        return [
            'status' => true,
            'message' => $catalogs->isEmpty()
                ? 'No catalogs are currently out of stock in this branch.'
                : 'Stock-out catalogs retrieved successfully.',
            'result' => [
                'branches' => $branches,
                'selected_branch_id' => $branchId,
                'total_catalogs' => $catalogs->count(),
                'catalogs' => $catalogs,
            ],
        ];
    }

    /**
     * Get today's stock-outs branch-wise for the director.
     */
    public function todayStockOuts($user, ?int $branchId = null): array
    {
        $today = Carbon::today()->toDateString();

        /*
        |--------------------------------------------------------------------------
        | 1. Get branches accessible to the director
        |--------------------------------------------------------------------------
        */
        $branchesQuery = Branch::query();

        BranchAccess::constrain($branchesQuery, 'id', null, $user);

        // Apply optional branch filter
        if ($branchId) {
            $branchesQuery->where('id', $branchId);
        }

        $branches = $branchesQuery->get();

        if ($branches->isEmpty()) {
            return [
                'total_branches' => 0,
                'total_active_catalogs' => 0,
                'total_catalogs_with_stockouts' => 0,
                'data' => [],
            ];
        }

        $branchIds = $branches->pluck('id');

        /*
        |--------------------------------------------------------------------------
        | 2. Get all active catalogs
        |--------------------------------------------------------------------------
        */
        $catalogs = Catalog::query()
            ->with('colours:id,catalog_id,colour_code')
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 3. Get latest updates for accessible branches
        |--------------------------------------------------------------------------
        */
        $latestUpdates = DailyStockOutUpdate::query()
            ->whereIn('branch_id', $branchIds)
            ->whereDate('update_date', '<=', $today)
            ->orderByDesc('update_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('branch_id')
            ->map(function ($branchUpdates) {
                return $branchUpdates
                    ->groupBy('catalog_id')
                    ->map(fn ($updates) => $updates->first());
            });

        /*
        |--------------------------------------------------------------------------
        | 4. Prepare stock-outs branch-wise
        |--------------------------------------------------------------------------
        */
        $branchResults = $branches->map(function ($branch) use (
            $catalogs,
            $latestUpdates,
            $today
        ) {
            $branchCatalogUpdates = $latestUpdates->get(
                $branch->id,
                collect()
            );

            $catalogResults = $catalogs->map(function ($catalog) use (
                $branchCatalogUpdates,
                $branch,
                $today
            ) {
                $update = $branchCatalogUpdates->get($catalog->id);

                $codes = $update?->out_of_stock_codes ?? [];

                if (is_string($codes)) {
                    $decoded = json_decode($codes, true);
                    $codes = is_array($decoded) ? $decoded : [];
                }

                if (! is_array($codes)) {
                    $codes = [];
                }

                $codes = array_values(array_unique(array_map(
                    'strval',
                    $codes
                )));

                $updateDate = $update?->update_date;

                $updateDate = $updateDate
                    ? Carbon::parse($updateDate)->toDateString()
                    : null;

                return [
                    'catalog_id' => $catalog->id,
                    'catalog_name' => $catalog->name,
                    'colour_code_type' => $catalog->colour_code_type ?? 'numeric',
                    'total_colour_count' => count($catalog->colourCodes()),
                    'out_of_stock_codes' => $codes,
                    'out_of_stock_count' => count($codes),
                    'update_date' => $updateDate,
                    'updated_today' => $updateDate === $today,
                    'branch_id' => $branch->id,
                    'notes' => $update?->notes,
                    'published_at' => $update?->published_at?->toISOString(),
                ];
            });

            $stockOuts = $catalogResults
                ->filter(
                    fn ($catalog) => $catalog['out_of_stock_count'] > 0
                )
                ->values();

            return [
                'branch_id' => $branch->id,
                'branch_name' => $branch->branch_name
                    ?? $branch->name
                    ?? '-',

                'summary' => [
                    'total_active_catalogs' => $catalogs->count(),

                    'catalogs_with_stockouts' => $stockOuts->count(),

                    'catalogs_updated_today' => $catalogResults
                        ->where('updated_today', true)
                        ->count(),

                    'catalogs_using_previous_updates' => $catalogResults
                        ->filter(
                            fn ($catalog) => $catalog['update_date'] !== null
                                && ! $catalog['updated_today']
                        )
                        ->count(),
                ],

                'stockouts' => $stockOuts,
            ];
        });

        return [
            'total_branches' => $branchResults->count(),

            'total_active_catalogs' => $catalogs->count(),

            'total_catalogs_with_stockouts' => $branchResults->sum(
                fn ($branch) => $branch['summary']['catalogs_with_stockouts']
            ),

            'data' => $branchResults->values(),
        ];
    }

    // public function todayStockOuts($user, ?int $branchId = null): array
    // {
    //     $today = Carbon::today()->toDateString();

    //     /*
    //     |--------------------------------------------------------------------------
    //     | 1. Get branches accessible to the director
    //     |--------------------------------------------------------------------------
    //     */
    //     $branchesQuery = Branch::query();

    //     BranchAccess::constrain($branchesQuery, 'id', null, $user);

    //     // Apply optional branch filter
    //     if ($branchId) {
    //         $branchesQuery->where('id', $branchId);
    //     }

    //     $branches = $branchesQuery->get();

    //     if ($branches->isEmpty()) {
    //         return [
    //             'total_branches' => 0,
    //             'total_active_catalogs' => 0,
    //             'total_catalogs_with_stockouts' => 0,
    //             'data' => [],
    //         ];
    //     }

    //     $branchIds = $branches->pluck('id');

    //     /*
    //     |--------------------------------------------------------------------------
    //     | 2. Get all active catalogs
    //     |--------------------------------------------------------------------------
    //     */
    //     $catalogs = Catalog::query()
    //         ->where('status', 'active')
    //         ->orderBy('name')
    //         ->get();

    //     /*
    //     |--------------------------------------------------------------------------
    //     | 3. Get latest updates for accessible branches
    //     |--------------------------------------------------------------------------
    //     */
    //     $latestUpdates = DailyStockOutUpdate::query()
    //         ->whereIn('branch_id', $branchIds)
    //         ->whereDate('update_date', '<=', $today)
    //         ->orderByDesc('update_date')
    //         ->orderByDesc('updated_at')
    //         ->orderByDesc('id')
    //         ->get()
    //         ->groupBy('branch_id')
    //         ->map(function ($branchUpdates) {
    //             return $branchUpdates
    //                 ->groupBy('catalog_id')
    //                 ->map(fn($updates) => $updates->first());
    //         });

    //     /*
    //     |--------------------------------------------------------------------------
    //     | 4. Prepare stock-outs branch-wise
    //     |--------------------------------------------------------------------------
    //     */
    //     $branchResults = $branches->map(function ($branch) use (
    //         $catalogs,
    //         $latestUpdates,
    //         $today
    //     ) {
    //         $branchCatalogUpdates = $latestUpdates->get(
    //             $branch->id,
    //             collect()
    //         );

    //         $catalogResults = $catalogs->map(function ($catalog) use (
    //             $branchCatalogUpdates,
    //             $branch,
    //             $today
    //         ) {
    //             $update = $branchCatalogUpdates->get($catalog->id);

    //             $codes = $update?->out_of_stock_codes ?? [];

    //             if (is_string($codes)) {
    //                 $decoded = json_decode($codes, true);
    //                 $codes = is_array($decoded) ? $decoded : [];
    //             }

    //             if (! is_array($codes)) {
    //                 $codes = [];
    //             }

    //             $codes = array_values(array_unique(array_map(
    //                 'strval',
    //                 $codes
    //             )));

    //             $updateDate = $update?->update_date;

    //             $updateDate = $updateDate
    //                 ? Carbon::parse($updateDate)->toDateString()
    //                 : null;

    //             return [
    //                 'catalog_id' => $catalog->id,
    //                 'catalog_name' => $catalog->name,
    //                 'total_colour_count' => (int) (
    //                     $catalog->total_colour_count ?? 0
    //                 ),
    //                 'out_of_stock_codes' => $codes,
    //                 'out_of_stock_count' => count($codes),
    //                 'update_date' => $updateDate,
    //                 'updated_today' => $updateDate === $today,
    //                 'branch_id' => $branch->id,
    //                 'notes' => $update?->notes,
    //                 'published_at' => $update?->published_at
    //                     ? Carbon::parse($update->published_at)
    //                     ->toDateTimeString()
    //                     : null,
    //             ];
    //         });

    //         $stockOuts = $catalogResults
    //             ->filter(
    //                 fn($catalog) => $catalog['out_of_stock_count'] > 0
    //             )
    //             ->values();

    //         return [
    //             'branch_id' => $branch->id,
    //             'branch_name' => $branch->branch_name
    //                 ?? $branch->name
    //                 ?? '-',

    //             'summary' => [
    //                 'total_active_catalogs' => $catalogs->count(),

    //                 'catalogs_with_stockouts' => $stockOuts->count(),

    //                 'catalogs_updated_today' => $catalogResults
    //                     ->where('updated_today', true)
    //                     ->count(),

    //                 'catalogs_using_previous_updates' => $catalogResults
    //                     ->filter(
    //                         fn($catalog) => $catalog['update_date'] !== null
    //                             && ! $catalog['updated_today']
    //                     )
    //                     ->count(),
    //             ],

    //             'stockouts' => $stockOuts,
    //         ];
    //     });

    //     return [
    //         'total_branches' => $branchResults->count(),

    //         'total_active_catalogs' => $catalogs->count(),

    //         'total_catalogs_with_stockouts' => $branchResults->sum(
    //             fn($branch) => $branch['summary']['catalogs_with_stockouts']
    //         ),

    //         'data' => $branchResults->values(),
    //     ];
    // }

    private function periodNetCatalogs(
        Carbon $start,
        Carbon $end,
        ?int $branchId = null,
        ?int $salesmanId = null,
        ?User $user = null
    ): int {

        $allowed = BranchAccess::ids($user);

        // 1. Actual Dispatch
        $dispatchQuery = CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$start, $end]);

        $this->applyDispatchBranchScope(
            $dispatchQuery,
            $branchId,
            $allowed
        );

        if ($salesmanId !== null) {
            $dispatchQuery->where('salesman_id', $salesmanId);
        }

        $dispatched = (int) $dispatchQuery->sum('quantity');

        // 2. Opening Stock
        $openingQuery = OpeningStock::query()
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('added_at', [$start, $end])
                    ->orWhere(function ($query) use ($start, $end) {
                        $query->whereNull('added_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });

        $this->applyOpeningBranchScope(
            $openingQuery,
            $branchId,
            $allowed
        );

        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()
                ->whereKey($salesmanId)
                ->value('user_id');

            $openingQuery->where(function ($q) use ($salesmanId, $salesmanUser) {

                if ($salesmanUser) {
                    $q->where('added_by', $salesmanUser);
                }

                $q->orWhere(function ($fallback) use ($salesmanId) {
                    $fallback->whereNull('added_by')
                        ->whereHas('customer', function ($cq) use ($salesmanId) {
                            $cq->where('salesman_id', $salesmanId)
                                ->orWhere('last_entry_salesman_id', $salesmanId);
                        });
                });
            });
        }

        $openingStock = (int) $openingQuery->sum('quantity');

        // 3. Final Catalog Count
        // Do not subtract Customer Returns or Damage/Loss.
        return $dispatched + $openingStock;
    }

    protected function topCatalogsForPeriod(
        Carbon $start,
        Carbon $end,
        ?int $branchId,
        ?int $salesmanId,
        $user
    ): array {
        $allowed = BranchAccess::ids($user);

        // 1. Dispatches by catalog
        $dispatchQuery = CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$start, $end]);

        $this->applyDispatchBranchScope($dispatchQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $dispatchQuery->where('salesman_id', $salesmanId);
        }

        $dispatches = $dispatchQuery
            ->selectRaw('catalog_id, SUM(quantity) as total_qty')
            ->groupBy('catalog_id')
            ->pluck('total_qty', 'catalog_id');

        // 2. Opening Stock by catalog
        $openingQuery = OpeningStock::query()
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('added_at', [$start, $end])
                    ->orWhere(function ($query) use ($start, $end) {
                        $query->whereNull('added_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });

        $this->applyOpeningBranchScope($openingQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()
                ->whereKey($salesmanId)
                ->value('user_id');

            $openingQuery->where(function ($q) use ($salesmanId, $salesmanUser) {

                if ($salesmanUser) {
                    $q->where('added_by', $salesmanUser);
                }

                $q->orWhere(function ($fallback) use ($salesmanId) {
                    $fallback->whereNull('added_by')
                        ->whereHas('customer', function ($cq) use ($salesmanId) {
                            $cq->where('salesman_id', $salesmanId)
                                ->orWhere('last_entry_salesman_id', $salesmanId);
                        });
                });
            });
        }

        $openings = $openingQuery
            ->selectRaw('catalog_id, SUM(quantity) as total_qty')
            ->groupBy('catalog_id')
            ->pluck('total_qty', 'catalog_id');

        // 3. Combine Dispatch + Opening Stock
        // Returns and Damage/Loss are NOT deducted.

        $allCatalogIds = $dispatches->keys()
            ->merge($openings->keys())
            ->unique()
            ->values();

        $catalogQuantities = [];

        foreach ($allCatalogIds as $cid) {

            $quantity = (int) ($dispatches[$cid] ?? 0)
                + (int) ($openings[$cid] ?? 0);

            // Do not display zero quantity catalogs
            if ($quantity > 0) {
                $catalogQuantities[$cid] = $quantity;
            }
        }

        // 4. Sort by quantity descending
        arsort($catalogQuantities);

        if (empty($catalogQuantities)) {
            return [];
        }

        // 5. Get catalog details
        $catalogs = Catalog::query()
            ->whereIn('id', array_keys($catalogQuantities))
            ->get()
            ->keyBy('id');

        // 6. Prepare response
        $result = [];

        foreach ($catalogQuantities as $cid => $quantity) {

            $catalog = $catalogs->get($cid);

            if (! $catalog) {
                continue;
            }

            $result[] = [
                'catalog_id' => (int) $cid,
                'catalog_code' => $catalog->code,
                'catalog_name' => $catalog->name,
                'sent_quantity' => (int) $quantity,
            ];
        }

        return $result;
    }

    protected function topSalesmenForPeriod(
        Carbon $start,
        Carbon $end,
        ?int $branchId,
        ?int $salesmanId,
        $user
    ): array {
        $allowed = BranchAccess::ids($user);

        // 1. Dispatches by salesman
        $dispatchQuery = CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$start, $end]);
        $this->applyDispatchBranchScope($dispatchQuery, $branchId, $allowed);
        if ($salesmanId !== null) {
            $dispatchQuery->where('salesman_id', $salesmanId);
        }
        $dispatches = $dispatchQuery
            ->selectRaw('salesman_id, SUM(quantity) as total_qty')
            ->groupBy('salesman_id')
            ->pluck('total_qty', 'salesman_id');

        // 2. Openings by salesman
        $openingQuery = OpeningStock::query()
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('added_at', [$start, $end])
                    ->orWhere(function ($query) use ($start, $end) {
                        $query->whereNull('added_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->with('customer:id,salesman_id,last_entry_salesman_id');
        $this->applyOpeningBranchScope($openingQuery, $branchId, $allowed);
        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()->whereKey($salesmanId)->value('user_id');
            $openingQuery->where(function ($q) use ($salesmanId, $salesmanUser) {
                if ($salesmanUser) {
                    $q->where('added_by', $salesmanUser);
                }
                $q->orWhere(function ($fallback) use ($salesmanId) {
                    $fallback->whereNull('added_by')
                        ->whereHas('customer', function ($cq) use ($salesmanId) {
                            $cq->where('salesman_id', $salesmanId)
                                ->orWhere('last_entry_salesman_id', $salesmanId);
                        });
                });
            });
        }
        $openingsList = $openingQuery->get(['id', 'customer_id', 'added_by', 'quantity']);
        $openUserIds = $openingsList->pluck('added_by')->filter()->unique()->all();
        $userSalesmanMap = ! empty($openUserIds)
            ? Salesman::query()->whereIn('user_id', $openUserIds)->pluck('id', 'user_id')->all()
            : [];

        $openings = [];
        foreach ($openingsList as $o) {
            $sid = ($o->added_by && isset($userSalesmanMap[$o->added_by]))
                ? $userSalesmanMap[$o->added_by]
                : ($o->customer?->last_entry_salesman_id ?: $o->customer?->salesman_id);
            if ($sid) {
                $openings[$sid] = ($openings[$sid] ?? 0) + (int) $o->quantity;
            }
        }

        $allSalesmanIds = collect()
            ->merge(array_keys($dispatches->all()))
            ->merge(array_keys($openings))
            ->unique()
            ->values();

        $salesmanQuantities = [];
        foreach ($allSalesmanIds as $sid) {
            $quantity = ((int) ($dispatches[$sid] ?? 0)) + ((int) ($openings[$sid] ?? 0));
            if ($quantity > 0) {
                $salesmanQuantities[$sid] = $quantity;
            }
        }

        arsort($salesmanQuantities);
        $topIds = array_slice(array_keys($salesmanQuantities), 0, 3);

        if (empty($topIds)) {
            return [];
        }

        $salesmen = Salesman::query()->whereIn('id', $topIds)->with('user:id,name')->get()->keyBy('id');

        $result = [];
        $rank = 1;
        foreach ($topIds as $sid) {
            $salesman = $salesmen->get($sid);
            $result[] = [
                'rank' => $rank++,
                'salesman_id' => (int) $sid,
                'salesman_name' => $salesman?->user?->name,
                'catalogs_sent' => (int) $salesmanQuantities[$sid],
            ];
        }

        return $result;
    }

    protected function applyDispatchBranchScope($query, ?int $branchId, ?array $allowed): void
    {
        if ($branchId !== null) {
            if ($allowed !== null && ! in_array($branchId, $allowed, true)) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($branchId) {
                    $q->whereHas('salesman', fn ($sq) => $sq->where('branch_id', $branchId))
                        ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                        ->orWhereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId));
                });
            }
        } elseif ($allowed !== null) {
            if ($allowed === []) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($allowed) {
                    $q->whereHas('salesman', fn ($sq) => $sq->whereIn('branch_id', $allowed))
                        ->orWhereHas('customer', fn ($cq) => $cq->whereIn('branch_id', $allowed))
                        ->orWhereHas('batch', fn ($bq) => $bq->whereIn('branch_id', $allowed));
                });
            }
        }
    }

    protected function applyOpeningBranchScope($query, ?int $branchId, ?array $allowed): void
    {
        if ($branchId !== null) {
            if ($allowed !== null && ! in_array($branchId, $allowed, true)) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($branchId) {
                    $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                        ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId))
                        ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->where('branch_id', $branchId));
                });
            }
        } elseif ($allowed !== null) {
            if ($allowed === []) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($allowed) {
                    $q->whereHas('customer', fn ($cq) => $cq->whereIn('branch_id', $allowed))
                        ->orWhereHas('addedBy', fn ($uq) => $uq->whereIn('branch_id', $allowed))
                        ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->whereIn('branch_id', $allowed));
                });
            }
        }
    }

    public function validateSalesmanAccess(?int $salesmanId, ?int $branchId, $user): void
    {
        if ($salesmanId === null) {
            return;
        }

        $salesman = Salesman::query()
            ->with(['branch.country', 'country'])
            ->find($salesmanId);

        if (! $salesman) {
            abort(403, 'You do not have access to this salesman.');
        }

        $user ??= auth('api')->user() ?? auth()->user();

        if (! $user instanceof User || ! $user->isBranchRestricted()) {
            return;
        }

        $allowedBranchIds = BranchAccess::ids($user);

        if ($allowedBranchIds === null) {
            return;
        }

        if ($allowedBranchIds !== []) {
            if ($salesman->branch_id && in_array((int) $salesman->branch_id, $allowedBranchIds, true)) {
                return;
            }

            if (
                Customer::query()->where('salesman_id', $salesmanId)->whereIn('branch_id', $allowedBranchIds)->exists()
                || CatalogDispatch::query()->where('salesman_id', $salesmanId)->whereHas('batch', fn ($q) => $q->whereIn('branch_id', $allowedBranchIds))->exists()
            ) {
                return;
            }

            abort(403, 'You do not have access to this salesman.');
        }

        if ($user->isDirector() && $user->country_id) {
            $directorCountryId = (int) $user->country_id;
            $salesmanCountryId = (int) ($salesman->country_id ?: $salesman->branch?->country_id);
            if ($salesmanCountryId && $salesmanCountryId === $directorCountryId) {
                return;
            }
        }

        abort(403, 'You do not have access to this salesman.');
    }

    public function customerCatalogStock($customerId): array
    {
        // Branch access validation
        $customerQuery = Customer::query();

        BranchAccess::constrain($customerQuery);

        $customer = $customerQuery->find($customerId);

        if (! $customer) {
            return [
                'status' => false,
                'message' => 'Customer not found.',
                'result' => [],
            ];
        }

        // Opening Stock grouped by catalog
        $openingStocks = OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        // Dispatched Stock grouped by catalog
        $dispatchedStocks = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        // Returned Stock grouped by catalog
        $returnedStocks = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        // Damaged Stock grouped by catalog
        $damagedStocks = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        // Collect all catalog IDs
        $catalogIds = collect()
            ->merge($openingStocks->keys())
            ->merge($dispatchedStocks->keys())
            ->merge($returnedStocks->keys())
            ->merge($damagedStocks->keys())
            ->unique()
            ->values();

        $catalogs = Catalog::query()
            ->whereIn('id', $catalogIds)
            ->get()
            ->map(function ($catalog) use (
                $openingStocks,
                $dispatchedStocks,
                $returnedStocks,
                $damagedStocks
            ) {
                $openingQuantity = (int) ($openingStocks[$catalog->id] ?? 0);
                $dispatchedQuantity = (int) ($dispatchedStocks[$catalog->id] ?? 0);
                $returnedQuantity = (int) ($returnedStocks[$catalog->id] ?? 0);
                $damagedQuantity = (int) ($damagedStocks[$catalog->id] ?? 0);

                $currentStock = max(
                    0,
                    $openingQuantity
                        + $dispatchedQuantity
                        - $returnedQuantity
                        - $damagedQuantity
                );

                return [
                    'catalog_id' => $catalog->id,
                    'catalog_name' => $catalog->name,
                    'catalog_code' => $catalog->code,

                    'image' => $catalog->image_url
                        ? asset('storage/'.$catalog->image)
                        : null,

                    'opening_stock' => $openingQuantity,
                    'dispatched_stock' => $dispatchedQuantity,
                    'returned_stock' => $returnedQuantity,
                    'damaged_stock' => $damagedQuantity,

                    'current_stock' => $currentStock,
                ];
            })
            ->filter(fn ($catalog) => $catalog['current_stock'] > 0)
            ->values();

        return [
            'status' => true,
            'message' => 'Customer catalog stock fetched successfully.',
            'result' => [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,

                'total_catalogs' => (int) $catalogs->sum('current_stock'),
                'total_catalog_types' => $catalogs->count(),

                'catalogs' => $catalogs,
            ],
        ];
    }

    // public function customerCatalogSummaryold(
    //     ?int $branchId,
    //     $user,
    //     string $search = ''
    // ): array {

    //     $searchTerm = mb_strtolower(trim($search));

    //     $catalogs = Catalog::query()->get();

    //     $data = $catalogs->map(function ($catalog) use (
    //         $branchId,
    //         $searchTerm
    //     ) {

    //         $customers = $this->getCatalogCustomerSummary(
    //             $catalog,
    //             $branchId
    //         );

    //         // Apply search filter
    //         if ($searchTerm !== '') {

    //             $customers = $customers->filter(
    //                 function (array $customer) use ($searchTerm) {

    //                     $searchableFields = [
    //                         $customer['customer_name'] ?? '',
    //                         $customer['customer_code'] ?? '',
    //                         $customer['shop_name'] ?? '',
    //                         $customer['phone'] ?? '',
    //                         $customer['salesman_name'] ?? '',
    //                         $customer['salesman_employee_code'] ?? '',
    //                     ];

    //                     foreach ($searchableFields as $value) {

    //                         if (
    //                             $value !== '' &&
    //                             str_contains(
    //                                 mb_strtolower((string) $value),
    //                                 $searchTerm
    //                             )
    //                         ) {
    //                             return true;
    //                         }
    //                     }

    //                     return false;
    //                 }
    //             )->values();
    //         }

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'total_customers' => $customers->count(),
    //             'total_quantity' => $customers->sum('count'),
    //             'customers' => $customers->values()->all(),
    //         ];
    //     });

    //     return [
    //         'success' => true,
    //         'data' => $data->values()->all(),
    //     ];
    // }

    public function customerCatalogSummary(
        ?int $branchId,
        $user,
        string $search = ''
    ): array {

        $searchTerm = mb_strtolower(trim($search));

        // Get branches allocated to this director.
        $branchesQuery = Branch::query();

        BranchAccess::constrain($branchesQuery, 'id', null, $user);

        $allowedBranchIds = $branchesQuery->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();

        // Validate requested branch.
        if (
            $branchId !== null &&
            ! $allowedBranchIds->contains($branchId)
        ) {
            return [
                'success' => false,
                'message' => 'You do not have access to this branch.',
                'data' => [],
            ];
        }

        // No branches allocated to this director.
        if ($allowedBranchIds->isEmpty()) {
            return [
                'success' => true,
                'data' => [],
            ];
        }

        $catalogs = Catalog::query()->get();

        $data = $catalogs->map(function ($catalog) use (
            $branchId,
            $searchTerm,
            $allowedBranchIds
        ) {

            // Get customers only from allocated branches.
            $customers = $this->getCatalogCustomerSummary(
                $catalog,
                $branchId,
                $allowedBranchIds->all()
            );

            // Exclude customers whose current stock quantity is zero.
            $customers = $customers->filter(
                fn (array $customer) => (int) ($customer['count'] ?? 0) > 0
            );

            // Apply search filter.
            if ($searchTerm !== '') {
                $customers = $customers->filter(
                    function (array $customer) use ($searchTerm) {

                        $searchableFields = [
                            $customer['customer_name'] ?? '',
                            $customer['customer_code'] ?? '',
                            $customer['shop_name'] ?? '',
                            $customer['phone'] ?? '',
                            $customer['salesman_name'] ?? '',
                            $customer['salesman_employee_code'] ?? '',
                        ];

                        foreach ($searchableFields as $value) {
                            if (
                                $value !== '' &&
                                str_contains(
                                    mb_strtolower((string) $value),
                                    $searchTerm
                                )
                            ) {
                                return true;
                            }
                        }

                        return false;
                    }
                );
            }

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'total_customers' => $customers->count(),
                'total_quantity' => $customers->sum('count'),
                'customers' => $customers->values()->all(),
            ];
        });

        return [
            'success' => true,
            'data' => $data->values()->all(),
        ];
    }

    //     public function customerCatalogSummarynew(
    //     ?int $branchId,
    //     $user,
    //     string $search = ''
    // ): array {

    //     $searchTerm = mb_strtolower(trim($search));

    //     // Get branches allocated to this director.
    //     $branchesQuery = Branch::query();

    //     BranchAccess::constrain($branchesQuery, 'id', null, $user);

    //     $branches = $branchesQuery->get();

    //     $allowedBranchIds = $branches->pluck('id')
    //         ->map(fn ($id) => (int) $id)
    //         ->values();

    //     // Validate requested branch.
    //     if (
    //         $branchId !== null &&
    //         ! $allowedBranchIds->contains($branchId)
    //     ) {
    //         return [
    //             'success' => false,
    //             'message' => 'You do not have access to this branch.',
    //             'branches' => [],
    //             'selected_branch' => null,
    //             'data' => [],
    //         ];
    //     }

    //     // No branches allocated to this director.
    //     if ($allowedBranchIds->isEmpty()) {
    //         return [
    //             'success' => true,
    //             'branches' => [],
    //             'selected_branch' => null,
    //             'data' => [],
    //         ];
    //     }

    //     // If a branch is selected, fetch only that branch.
    //     // Otherwise, fetch data from all allocated branches.
    //     $branchIds = $branchId !== null
    //         ? [$branchId]
    //         : $allowedBranchIds->all();

    //     $selectedBranch = $branchId !== null
    //         ? $branches->firstWhere('id', $branchId)
    //         : null;

    //     // Fetch catalogs.
    //     $catalogs = Catalog::query()->get();

    //     $data = $catalogs->map(function ($catalog) use (
    //         $branchIds,
    //         $searchTerm
    //     ) {

    //         // Get customers only from the permitted branches.
    //         $customers = $this->getCatalogCustomerSummary(
    //             $catalog,
    //             $branchIds
    //         );

    //         // Apply search filter.
    //         if ($searchTerm !== '') {
    //             $customers = $customers->filter(
    //                 function (array $customer) use ($searchTerm) {

    //                     $searchableFields = [
    //                         $customer['customer_name'] ?? '',
    //                         $customer['customer_code'] ?? '',
    //                         $customer['shop_name'] ?? '',
    //                         $customer['phone'] ?? '',
    //                         $customer['salesman_name'] ?? '',
    //                         $customer['salesman_employee_code'] ?? '',
    //                     ];

    //                     foreach ($searchableFields as $value) {
    //                         if (
    //                             $value !== '' &&
    //                             str_contains(
    //                                 mb_strtolower((string) $value),
    //                                 $searchTerm
    //                             )
    //                         ) {
    //                             return true;
    //                         }
    //                     }

    //                     return false;
    //                 }
    //             );
    //         }

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'total_customers' => $customers->count(),
    //             'total_quantity' => $customers->sum('count'),
    //             'customers' => $customers->values()->all(),
    //         ];
    //     });

    //     return [
    //         'success' => true,

    //         // All branches allocated to the director.
    //         'branches' => $branches->values()->all(),

    //         // Selected branch details, or null when all branches are selected.
    //         'selected_branch' => $selectedBranch,

    //         'data' => $data->values()->all(),
    //     ];
    // }

    // public function customerWithoutCatalog(
    //     ?int $branchId,
    //     $user,
    //     string $search = ''
    // ): array {

    //     $searchTerm = trim($search);

    //     $catalogs = Catalog::query()->get();

    //     $data = $catalogs->map(function ($catalog) use (
    //         $branchId,
    //         $searchTerm
    //     ) {

    //         // Get customers holding this catalog
    //         $summary = $this->getCatalogCustomerSummary(
    //             $catalog,
    //             $branchId
    //         );

    //         $holdingCustomerIds = $summary
    //             ->filter(fn ($row) => (int) $row['count'] > 0)
    //             ->pluck('customer_id')
    //             ->unique()
    //             ->values()
    //             ->all();

    //         // Get active customers without this catalog
    //         $customerQuery = Customer::query()
    //             ->where('status', 'active')
    //             ->whereNotIn('id', $holdingCustomerIds);

    //         // Apply branch filter
    //         if ($branchId !== null || BranchAccess::ids() !== null) {
    //             BranchAccess::constrain(
    //                 $customerQuery,
    //                 'branch_id',
    //                 $branchId
    //             );
    //         }

    //         $customerQuery->with([
    //             'salesman.user:id,name',
    //         ])
    //             ->orderBy('shop_name')
    //             ->orderBy('name');

    //         // Apply search filter
    //         if ($searchTerm !== '') {

    //             $customerQuery->where(function ($q) use ($searchTerm) {

    //                 // Customer Search
    //                 $q->where('name', 'like', "%{$searchTerm}%")
    //                     ->orWhere('code', 'like', "%{$searchTerm}%")
    //                     ->orWhere('shop_name', 'like', "%{$searchTerm}%")
    //                     ->orWhere('phone', 'like', "%{$searchTerm}%")

    //                     // Salesman Name Search
    //                     ->orWhereHas('salesman.user', function ($sq) use ($searchTerm) {
    //                         $sq->where('name', 'like', "%{$searchTerm}%");
    //                     })

    //                     // Salesman Employee Code Search
    //                     ->orWhereHas('salesman', function ($sq) use ($searchTerm) {
    //                         $sq->where('employee_code', 'like', "%{$searchTerm}%");
    //                     });
    //             });
    //         }

    //         $customers = $customerQuery
    //             ->get([
    //                 'id',
    //                 'code',
    //                 'name',
    //                 'shop_name',
    //                 'phone',
    //                 'salesman_id',
    //             ])
    //             ->map(function (Customer $customer) {

    //                 return [
    //                     'customer_id' => $customer->id,
    //                     'shop_name' => $customer->shop_name
    //                         ?: ($customer->name ?: '—'),
    //                     'customer_name' => $customer->name ?: '—',
    //                     'customer_code' => $customer->code ?: '—',
    //                     'phone' => $customer->phone ?: '—',
    //                     'salesman_name' => $customer->salesman?->user?->name ?? '—',
    //                     'salesman_employee_code' => $customer->salesman?->employee_code ?? '—',
    //                 ];
    //             });

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'total_customers' => $customers->count(),
    //             'customers' => $customers->values()->all(),
    //         ];
    //     });

    //     return [
    //         'success' => true,
    //         'data' => $data->values()->all(),
    //     ];
    // }

    public function customerWithoutCatalog(
        ?int $branchId,
        $user,
        string $search = ''
    ): array {

        $searchTerm = trim($search);

        // Get only branches allocated to this director.
        $branchesQuery = Branch::query();

        BranchAccess::constrain($branchesQuery, 'id', null, $user);

        $allowedBranchIds = $branchesQuery->pluck('id');

        // Validate requested branch access.
        if ($branchId !== null && ! $allowedBranchIds->contains($branchId)) {
            return [
                'success' => false,
                'message' => 'You do not have access to this branch.',
                'data' => [],
            ];
        }

        // No allocated branches.
        if ($allowedBranchIds->isEmpty()) {
            return [
                'success' => true,
                'data' => [],
            ];
        }

        $catalogs = Catalog::query()->get();

        $data = $catalogs->map(function ($catalog) use (
            $branchId,
            $searchTerm,
            $allowedBranchIds
        ) {

            // Get customers holding this catalog.
            $summary = $this->getCatalogCustomerSummary(
                $catalog,
                $branchId
            );

            $holdingCustomerIds = $summary
                ->filter(fn ($row) => (int) $row['count'] > 0)
                ->pluck('customer_id')
                ->unique()
                ->values()
                ->all();

            // Get active customers without this catalog.
            $customerQuery = Customer::query()
                ->where('status', 'active')
                ->whereNotIn('id', $holdingCustomerIds);

            // Restrict customers to allocated branches.
            if ($branchId !== null) {
                $customerQuery->where('branch_id', $branchId);
            } else {
                $customerQuery->whereIn('branch_id', $allowedBranchIds);
            }

            $customerQuery->with([
                'salesman.user:id,name',
            ])
                ->orderBy('shop_name')
                ->orderBy('name');

            // Apply search filter.
            if ($searchTerm !== '') {
                $customerQuery->where(function ($q) use ($searchTerm) {

                    $q->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('code', 'like', "%{$searchTerm}%")
                        ->orWhere('shop_name', 'like', "%{$searchTerm}%")
                        ->orWhere('phone', 'like', "%{$searchTerm}%")

                        ->orWhereHas('salesman.user', function ($sq) use ($searchTerm) {
                            $sq->where('name', 'like', "%{$searchTerm}%");
                        })

                        ->orWhereHas('salesman', function ($sq) use ($searchTerm) {
                            $sq->where('employee_code', 'like', "%{$searchTerm}%");
                        });
                });
            }

            $customers = $customerQuery
                ->get([
                    'id',
                    'code',
                    'name',
                    'shop_name',
                    'phone',
                    'salesman_id',
                    'branch_id',
                ])
                ->map(function (Customer $customer) {

                    return [
                        'customer_id' => $customer->id,
                        'shop_name' => $customer->shop_name
                            ?: ($customer->name ?: '—'),
                        'customer_name' => $customer->name ?: '—',
                        'customer_code' => $customer->code ?: '—',
                        'phone' => $customer->phone ?: '—',
                        'salesman_name' => $customer->salesman?->user?->name ?? '—',
                        'salesman_employee_code' => $customer->salesman?->employee_code ?? '—',
                    ];
                });

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'total_customers' => $customers->count(),
                'customers' => $customers->values()->all(),
            ];
        });

        return [
            'success' => true,
            'data' => $data->values()->all(),
        ];
    }

    private function getCatalogCustomerSummary(
        Catalog $catalog,
        ?int $branchId = null
    ): Collection {

        // Get catalog dispatches
        $dispatchQuery = CatalogDispatch::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'customer:id,code,name,shop_name,phone,salesman_id',
                'customer.salesman',
                'customer.salesman.user:id,name',
                'salesman.user:id,name',
            ]);

        // Apply branch filter
        if ($branchId !== null) {

            $dispatchQuery->where(function ($q) use ($branchId) {

                $q->whereHas(
                    'batch',
                    fn ($b) => BranchAccess::constrain(
                        $b,
                        'branch_id',
                        $branchId
                    )
                )
                    ->orWhereHas(
                        'salesman',
                        fn ($s) => BranchAccess::constrain(
                            $s,
                            'branch_id',
                            $branchId
                        )
                    )
                    ->orWhereHas(
                        'customer',
                        fn ($c) => BranchAccess::constrain(
                            $c,
                            'branch_id',
                            $branchId
                        )
                    );
            });
        } else {

            BranchAccess::constrainRelation(
                $dispatchQuery,
                'batch'
            );
        }

        $dispatches = $dispatchQuery
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->get();

        // Get opening stock
        $openingStockQuery = OpeningStock::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'customer:id,code,name,shop_name,phone,salesman_id',
                'customer.salesman',
                'customer.salesman.user:id,name',
            ]);

        BranchAccess::constrainRelation(
            $openingStockQuery,
            'customer',
            'branch_id',
            $branchId
        );

        $openingStocks = $openingStockQuery->get();

        // Collect customer IDs
        $customerIds = $dispatches->pluck('customer_id')
            ->merge($openingStocks->pluck('customer_id'))
            ->filter()
            ->unique()
            ->values();

        if ($customerIds->isEmpty()) {
            return collect();
        }

        // Get returned quantities
        $returnedQuery = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalog->id)
            ->whereIn('customer_id', $customerIds);

        if ($branchId !== null || BranchAccess::ids() !== null) {

            $returnedQuery->where(function ($q) use ($branchId) {

                $q->whereHas(
                    'customer',
                    fn ($c) => BranchAccess::constrain(
                        $c,
                        'branch_id',
                        $branchId
                    )
                )
                    ->orWhereHas(
                        'batch',
                        fn ($b) => BranchAccess::constrain(
                            $b,
                            'branch_id',
                            $branchId
                        )
                    );
            });
        }

        $returnedQuantities = $returnedQuery
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Get damaged quantities
        $damagedQuery = CustomerCatalogDamage::query()
            ->where('catalog_id', $catalog->id)
            ->whereIn('customer_id', $customerIds);

        if ($branchId !== null || BranchAccess::ids() !== null) {

            $damagedQuery->where(function ($q) use ($branchId) {

                $q->whereHas(
                    'customer',
                    fn ($c) => BranchAccess::constrain(
                        $c,
                        'branch_id',
                        $branchId
                    )
                )
                    ->orWhereHas(
                        'batch',
                        fn ($b) => BranchAccess::constrain(
                            $b,
                            'branch_id',
                            $branchId
                        )
                    );
            });
        }

        $damagedQuantities = $damagedQuery
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Prepare dispatch customer summary
        $summary = $dispatches
            ->groupBy('customer_id')
            ->map(function (Collection $rows) use (
                $openingStocks,
                $returnedQuantities,
                $damagedQuantities
            ) {

                $first = $rows->first();
                $customerId = $first->customer_id;

                $openingQuantity = (int) $openingStocks
                    ->where('customer_id', $customerId)
                    ->sum('quantity');

                $dispatchQuantity = (int) $rows->sum('quantity');

                $returnedQuantity = (int) (
                    $returnedQuantities->get($customerId)?->quantity ?? 0
                );

                $damagedQuantity = (int) (
                    $damagedQuantities->get($customerId)?->quantity ?? 0
                );

                $salesmanNames = collect([
                    $first->customer?->salesman?->user?->name,
                ])
                    ->merge($rows->pluck('salesman.user.name'))
                    ->filter()
                    ->unique()
                    ->values();

                return [
                    'customer_id' => $customerId,
                    'shop_name' => $first->customer?->shop_name
                        ?? ($first->customer?->name ?? '—'),
                    'customer_name' => $first->customer?->name ?? '—',
                    'customer_code' => $first->customer?->code ?? '—',
                    'phone' => $first->customer?->phone ?? '—',

                    'salesman_name' => $salesmanNames->implode(', ') ?: '—',

                    'salesman_employee_code' => $first->customer?->salesman?->employee_code ?? '—',

                    'dispatch_quantity' => $dispatchQuantity + $openingQuantity,
                    'opening_stock_quantity' => $openingQuantity,

                    'count' => max(
                        0,
                        $dispatchQuantity + $openingQuantity
                            - $returnedQuantity
                            - $damagedQuantity
                    ),
                ];
            });

        // Add opening-stock-only customers
        $openingStocks->groupBy('customer_id')
            ->each(function (Collection $rows, $customerId) use (
                &$summary,
                $returnedQuantities,
                $damagedQuantities
            ) {

                if ($summary->has($customerId)) {
                    return;
                }

                $first = $rows->first();

                $openingQuantity = (int) $rows->sum('quantity');

                $returnedQuantity = (int) (
                    $returnedQuantities->get($customerId)?->quantity ?? 0
                );

                $damagedQuantity = (int) (
                    $damagedQuantities->get($customerId)?->quantity ?? 0
                );

                $summary->put($customerId, [

                    'customer_id' => $customerId,

                    'shop_name' => $first->customer?->shop_name
                        ?? ($first->customer?->name ?? '—'),

                    'customer_name' => $first->customer?->name ?? '—',

                    'customer_code' => $first->customer?->code ?? '—',

                    'phone' => $first->customer?->phone ?? '—',

                    'salesman_name' => $first->customer?->salesman?->user?->name ?? '—',

                    'salesman_employee_code' => $first->customer?->salesman?->employee_code ?? '—',

                    'dispatch_quantity' => $openingQuantity,

                    'opening_stock_quantity' => $openingQuantity,

                    'count' => max(
                        0,
                        $openingQuantity
                            - $returnedQuantity
                            - $damagedQuantity
                    ),
                ]);
            });

        return $summary
            ->sortByDesc('count')
            ->values();
    }

    //     private function getCatalogCustomerSummarynew(
    //     Catalog $catalog,
    //     array $branchIds
    // ): Collection {

    //     if (empty($branchIds)) {
    //         return collect();
    //     }

    //     // Get catalog dispatches only from allocated branches.
    //     $dispatchQuery = CatalogDispatch::query()
    //         ->where('catalog_id', $catalog->id)
    //         ->where(function ($q) use ($branchIds) {

    //             $q->whereHas('batch', function ($b) use ($branchIds) {
    //                 $b->whereIn('branch_id', $branchIds);
    //             })
    //             ->orWhereHas('salesman', function ($s) use ($branchIds) {
    //                 $s->whereIn('branch_id', $branchIds);
    //             })
    //             ->orWhereHas('customer', function ($c) use ($branchIds) {
    //                 $c->whereIn('branch_id', $branchIds);
    //             });
    //         })
    //         ->with([
    //             'customer:id,code,name,shop_name,phone,salesman_id',
    //             'customer.salesman',
    //             'customer.salesman.user:id,name',
    //             'salesman.user:id,name',
    //         ]);

    //     $dispatches = $dispatchQuery
    //         ->orderByDesc('dispatched_at')
    //         ->orderByDesc('id')
    //         ->get();

    //     // Get opening stock only from allocated branches.
    //     $openingStocks = OpeningStock::query()
    //         ->where('catalog_id', $catalog->id)
    //         ->whereHas('customer', function ($c) use ($branchIds) {
    //             $c->whereIn('branch_id', $branchIds);
    //         })
    //         ->with([
    //             'customer:id,code,name,shop_name,phone,salesman_id',
    //             'customer.salesman',
    //             'customer.salesman.user:id,name',
    //         ])
    //         ->get();

    //     // Collect customer IDs.
    //     $customerIds = $dispatches->pluck('customer_id')
    //         ->merge($openingStocks->pluck('customer_id'))
    //         ->filter()
    //         ->unique()
    //         ->values();

    //     if ($customerIds->isEmpty()) {
    //         return collect();
    //     }

    //     // Get returned quantities only from allocated branches.
    //     $returnedQuantities = CustomerCatalogReturn::query()
    //         ->where('catalog_id', $catalog->id)
    //         ->whereIn('customer_id', $customerIds)
    //         ->where(function ($q) use ($branchIds) {
    //             $q->whereHas('customer', function ($c) use ($branchIds) {
    //                 $c->whereIn('branch_id', $branchIds);
    //             })
    //             ->orWhereHas('batch', function ($b) use ($branchIds) {
    //                 $b->whereIn('branch_id', $branchIds);
    //             });
    //         })
    //         ->selectRaw('customer_id, SUM(quantity) as quantity')
    //         ->groupBy('customer_id')
    //         ->get()
    //         ->keyBy('customer_id');

    //     // Get damaged quantities only from allocated branches.
    //     $damagedQuantities = CustomerCatalogDamage::query()
    //         ->where('catalog_id', $catalog->id)
    //         ->whereIn('customer_id', $customerIds)
    //         ->where(function ($q) use ($branchIds) {
    //             $q->whereHas('customer', function ($c) use ($branchIds) {
    //                 $c->whereIn('branch_id', $branchIds);
    //             })
    //             ->orWhereHas('batch', function ($b) use ($branchIds) {
    //                 $b->whereIn('branch_id', $branchIds);
    //             });
    //         })
    //         ->selectRaw('customer_id, SUM(quantity) as quantity')
    //         ->groupBy('customer_id')
    //         ->get()
    //         ->keyBy('customer_id');

    //     // Prepare dispatch customer summary.
    //     $summary = $dispatches
    //         ->groupBy('customer_id')
    //         ->map(function (Collection $rows) use (
    //             $openingStocks,
    //             $returnedQuantities,
    //             $damagedQuantities
    //         ) {

    //             $first = $rows->first();
    //             $customerId = $first->customer_id;

    //             $openingQuantity = (int) $openingStocks
    //                 ->where('customer_id', $customerId)
    //                 ->sum('quantity');

    //             $dispatchQuantity = (int) $rows->sum('quantity');

    //             $returnedQuantity = (int) (
    //                 $returnedQuantities->get($customerId)?->quantity ?? 0
    //             );

    //             $damagedQuantity = (int) (
    //                 $damagedQuantities->get($customerId)?->quantity ?? 0
    //             );

    //             $salesmanNames = collect([
    //                 $first->customer?->salesman?->user?->name,
    //             ])
    //                 ->merge($rows->pluck('salesman.user.name'))
    //                 ->filter()
    //                 ->unique()
    //                 ->values();

    //             return [
    //                 'customer_id' => $customerId,
    //                 'shop_name' => $first->customer?->shop_name
    //                     ?? ($first->customer?->name ?? '—'),
    //                 'customer_name' => $first->customer?->name ?? '—',
    //                 'customer_code' => $first->customer?->code ?? '—',
    //                 'phone' => $first->customer?->phone ?? '—',

    //                 'salesman_name' => $salesmanNames->implode(', ') ?: '—',

    //                 'salesman_employee_code' =>
    //                     $first->customer?->salesman?->employee_code ?? '—',

    //                 'dispatch_quantity' => $dispatchQuantity + $openingQuantity,
    //                 'opening_stock_quantity' => $openingQuantity,

    //                 'count' => max(
    //                     0,
    //                     $dispatchQuantity + $openingQuantity
    //                         - $returnedQuantity
    //                         - $damagedQuantity
    //                 ),
    //             ];
    //         });

    //     // Add opening-stock-only customers.
    //     $openingStocks->groupBy('customer_id')
    //         ->each(function (Collection $rows, $customerId) use (
    //             &$summary,
    //             $returnedQuantities,
    //             $damagedQuantities
    //         ) {

    //             if ($summary->has($customerId)) {
    //                 return;
    //             }

    //             $first = $rows->first();

    //             $openingQuantity = (int) $rows->sum('quantity');

    //             $returnedQuantity = (int) (
    //                 $returnedQuantities->get($customerId)?->quantity ?? 0
    //             );

    //             $damagedQuantity = (int) (
    //                 $damagedQuantities->get($customerId)?->quantity ?? 0
    //             );

    //             $summary->put($customerId, [
    //                 'customer_id' => $customerId,

    //                 'shop_name' => $first->customer?->shop_name
    //                     ?? ($first->customer?->name ?? '—'),

    //                 'customer_name' => $first->customer?->name ?? '—',

    //                 'customer_code' => $first->customer?->code ?? '—',

    //                 'phone' => $first->customer?->phone ?? '—',

    //                 'salesman_name' =>
    //                     $first->customer?->salesman?->user?->name ?? '—',

    //                 'salesman_employee_code' =>
    //                     $first->customer?->salesman?->employee_code ?? '—',

    //                 'dispatch_quantity' => $openingQuantity,

    //                 'opening_stock_quantity' => $openingQuantity,

    //                 'count' => max(
    //                     0,
    //                     $openingQuantity
    //                         - $returnedQuantity
    //                         - $damagedQuantity
    //                 ),
    //             ]);
    //         });

    //     return $summary
    //         ->sortByDesc('count')
    //         ->values();
    // }
}
