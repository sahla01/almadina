<?php

namespace App\Services;

use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogDispatch;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DirectorStockService
{
    /**
     * Fetch Current Stock listing and summary for Director.
     * Current Stock = Godown Stock + Salesman Remaining.
     *
     * @return array<string, mixed>
     */
    public function currentStock(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();

        $search = ltrim(trim((string) $request->query('search', $request->query('catalog_code', $request->query('item_code', $request->query('code', ''))))), '#');
        $branchId = $this->parseBranchId($request);
        $perPageParam = $request->query('per_page', 15);
        $page = max(1, (int) $request->query('page', 1));

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $dispatchSums = CatalogDispatch::query()
            ->whereHas('batch', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->selectRaw('catalog_id, SUM(quantity) as total_dispatched')
            ->groupBy('catalog_id')
            ->pluck('total_dispatched', 'catalog_id');

        $returnSums = CustomerCatalogReturn::query()
            ->whereHas('batch', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->selectRaw('catalog_id, SUM(quantity) as total_returned')
            ->groupBy('catalog_id')
            ->pluck('total_returned', 'catalog_id');

        $damageSums = CustomerCatalogDamage::query()
            ->whereNotNull('customer_id')
            ->whereHas('batch', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->selectRaw('catalog_id, SUM(quantity) as total_damaged')
            ->groupBy('catalog_id')
            ->pluck('total_damaged', 'catalog_id');

        $salesmanReturnSums = SalesmanCatalogReturn::query()
            ->whereHas('batch', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->selectRaw('catalog_id, SUM(quantity) as total_returned')
            ->groupBy('catalog_id')
            ->pluck('total_returned', 'catalog_id');

        $query = Catalog::query()
            ->whereHas('batches', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->with([
                'batches' => function ($q) use ($branchId, $user) {
                    BranchAccess::constrain($q->getQuery(), 'branch_id', $branchId, $user);
                },
            ]);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $catalogs = $query->orderBy('name')->get();

        $allocationRows = CatalogAllocation::query()
            ->whereHas('batch', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->get([
                'catalog_id',
                'salesman_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ]);

        $salesmenRemainingByCatalog = $allocationRows
            ->groupBy('catalog_id')
            ->map(fn (Collection $catalogAllocations): int => (int) $catalogAllocations
                ->groupBy('salesman_id')
                ->sum(fn (Collection $salesmanAllocations): int => max(
                    0,
                    (int) $salesmanAllocations->sum('quantity')
                        - (int) $salesmanAllocations->sum('consumed_quantity')
                        - (int) $salesmanAllocations->sum('returned_quantity')
                        - (int) $salesmanAllocations->sum('damaged_quantity')
                )));

        $items = $catalogs->map(function (Catalog $catalog) use ($salesmenRemainingByCatalog, $dispatchSums, $returnSums, $damageSums) {
            $totalStock = (int) $catalog->batches->sum('available_stock');
            $allocatedStock = (int) $catalog->batches->sum('allocated_stock');
            $godownStock = max(0, $totalStock - $allocatedStock);
            $salesmenRemaining = (int) ($salesmenRemainingByCatalog[$catalog->id] ?? 0);
            $currentStock = $godownStock + $salesmenRemaining;
            $dispatchedStock = max(
                0,
                (int) ($dispatchSums[$catalog->id] ?? 0)
                    - (int) ($returnSums[$catalog->id] ?? 0)
                    - (int) ($damageSums[$catalog->id] ?? 0)
            );
            $percentage = $totalStock > 0 ? round(($currentStock / $totalStock) * 100, 1) : 0.0;

            return [
                'catalog_id' => $catalog->id,
                'catalog_code' => $catalog->code,
                'item_code' => $catalog->code,
                'catalog_name' => $catalog->name,
                'image_url' => $catalog->image_url,
                'current_stock' => $currentStock,
                'stock' => $currentStock,
                'total_stock' => $totalStock,
                'dispatched_stock' => $dispatchedStock,
                'percentage' => $percentage,
                'formatted_stock' => number_format($currentStock).' Catalogs',
            ];
        });

        $totalCurrentStock = (int) $items->sum('current_stock');
        $paginated = $this->paginateCollection($items, $page, $perPageParam);

        return [
            'status' => true,
            'message' => 'Current stock fetched successfully.',
            'result' => [
                'title' => 'Current Stock',
                'subtitle' => number_format($totalCurrentStock).' Catalogs',
                'total_current_stock' => $totalCurrentStock,
                'total_stock' => $totalCurrentStock,
                'formatted_total_stock' => number_format($totalCurrentStock).' Catalogs',
                'current_page' => $paginated['current_page'],
                'last_page' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'from' => $paginated['from'],
                'to' => $paginated['to'],
                'items' => $paginated['data'],
            ],
        ];
    }

    /**
     * Fetch Godown Stock listing and summary for Director.
     * Godown Stock = Total Stock - Allocated Stock.
     *
     * @return array<string, mixed>
     */
    public function godownStock(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();

        $search = ltrim(trim((string) $request->query('search', $request->query('catalog_code', $request->query('item_code', $request->query('code', ''))))), '#');
        $branchId = $this->parseBranchId($request);
        $perPageParam = $request->query('per_page', 15);
        $page = max(1, (int) $request->query('page', 1));

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $query = Catalog::query()
            ->whereHas('batches', function ($q) use ($branchId, $user) {
                BranchAccess::constrain($q, 'branch_id', $branchId, $user);
            })
            ->with([
                'batches' => function ($q) use ($branchId, $user) {
                    BranchAccess::constrain($q->getQuery(), 'branch_id', $branchId, $user);
                },
            ]);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $catalogs = $query->orderBy('name')->get();

        $items = $catalogs->map(function (Catalog $catalog) {
            $totalStock = (int) $catalog->batches->sum('available_stock');
            $allocatedStock = (int) $catalog->batches->sum('allocated_stock');
            $godownStock = max(0, $totalStock - $allocatedStock);
            $percentage = $totalStock > 0 ? round(($godownStock / $totalStock) * 100, 1) : 0.0;

            return [
                'catalog_id' => $catalog->id,
                'catalog_code' => $catalog->code,
                'item_code' => $catalog->code,
                'catalog_name' => $catalog->name,
                'image_url' => $catalog->image_url,
                'godown_stock' => $godownStock,
                'stock' => $godownStock,
                'total_stock' => $totalStock,
                'allocated_stock' => $allocatedStock,
                'percentage' => $percentage,
                'formatted_stock' => number_format($godownStock).' Catalogs',
            ];
        });

        $totalGodownStock = (int) $items->sum('godown_stock');
        $paginated = $this->paginateCollection($items, $page, $perPageParam);

        return [
            'status' => true,
            'message' => 'Godown stock fetched successfully.',
            'result' => [
                'title' => 'Godown Stock',
                'subtitle' => number_format($totalGodownStock).' Catalogs',
                'total_godown_stock' => $totalGodownStock,
                'total_stock' => $totalGodownStock,
                'formatted_total_stock' => number_format($totalGodownStock).' Catalogs',
                'current_page' => $paginated['current_page'],
                'last_page' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'from' => $paginated['from'],
                'to' => $paginated['to'],
                'items' => $paginated['data'],
                'data' => $paginated['data'],
            ],
        ];
    }

    /**
     * Slice collection for pagination.
     *
     * @param  Collection<int, mixed>  $items
     * @return array{current_page: int, last_page: int, per_page: int|string, total: int, from: int|null, to: int|null, data: list<mixed>}
     */
    protected function paginateCollection(Collection $items, int $page, mixed $perPageParam): array
    {
        $total = $items->count();

        if ($perPageParam === 'all' || (is_numeric($perPageParam) && (int) $perPageParam <= 0)) {
            return [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 'all',
                'total' => $total,
                'from' => $total > 0 ? 1 : null,
                'to' => $total > 0 ? $total : null,
                'data' => $items->values()->all(),
            ];
        }

        $perPage = max(1, min((int) $perPageParam, 100));
        $lastPage = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page = min($page, $lastPage);

        $slice = $items->forPage($page, $perPage)->values()->all();
        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : null;
        $to = $total > 0 ? min($page * $perPage, $total) : null;

        return [
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
            'from' => $from,
            'to' => $to,
            'data' => $slice,
        ];
    }

    public function todayDispatches(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $branchId = $this->parseBranchId($request);
        $search = trim((string) $request->query('search', ''));
        $perPageParam = $request->query('per_page', 15);
        $page = max(1, (int) $request->query('page', 1));

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $totalCatalogs = $this->todayNetCatalogs(
            $branchId,
            $user
        );

        $allowed = BranchAccess::ids($user);

        $dispatchesQuery = CatalogDispatch::query()
            ->whereDate('dispatched_at', Carbon::today());
        $this->applyBranchScope($dispatchesQuery, $branchId, $allowed);
        $dispatchesList = $dispatchesQuery->get(['id', 'salesman_id', 'customer_id']);

        $returnsQuery = CustomerCatalogReturn::query()
            ->whereDate('returned_at', Carbon::today())
            ->with('customer:id,salesman_id,last_entry_salesman_id');
        $this->applyBranchScope($returnsQuery, $branchId, $allowed);
        $returnsList = $returnsQuery->get(['id', 'salesman_id', 'customer_id']);

        $damagesQuery = CustomerCatalogDamage::query()
            ->whereDate('reported_at', Carbon::today())
            ->with('customer:id,salesman_id,last_entry_salesman_id');
        $this->applyBranchScope($damagesQuery, $branchId, $allowed);
        $damagesList = $damagesQuery->get(['id', 'salesman_id', 'customer_id']);

        $openingsQuery = OpeningStock::query()
            ->where(function ($query) {
                $query->whereDate('added_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('added_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            })
            
            ->with('customer:id,salesman_id,last_entry_salesman_id');
        $this->applyOpeningStockBranchScope($openingsQuery, $branchId, $allowed);
        $openingsList = $openingsQuery->get(['id', 'customer_id', 'added_by']);

        $openingUserIds = $openingsList->pluck('added_by')->filter()->unique()->all();
        $userSalesmanMap = ! empty($openingUserIds)
            ? Salesman::query()->whereIn('user_id', $openingUserIds)->pluck('id', 'user_id')->all()
            : [];

        $salesmanCustomerMap = [];
        $totalCustomerIds = [];

        foreach ($dispatchesList as $d) {
            if ($d->salesman_id) {
                $salesmanCustomerMap[$d->salesman_id][$d->customer_id] = true;
            }
            if ($d->customer_id) {
                $totalCustomerIds[$d->customer_id] = true;
            }
        }

        foreach ($openingsList as $o) {
            $sid = $o->customer?->salesman_id
                ?: $o->customer?->last_entry_salesman_id
                ?: ($userSalesmanMap[$o->added_by] ?? null);
            if ($sid) {
                $salesmanCustomerMap[$sid][$o->customer_id] = true;
            }
            if ($o->customer_id) {
                $totalCustomerIds[$o->customer_id] = true;
            }
        }

        foreach ($returnsList as $r) {
            $sid = $r->salesman_id ?: $r->customer?->salesman_id ?: $r->customer?->last_entry_salesman_id;
            if ($sid) {
                $salesmanCustomerMap[$sid][$r->customer_id] = true;
            }
            if ($r->customer_id) {
                $totalCustomerIds[$r->customer_id] = true;
            }
        }

        foreach ($damagesList as $dmg) {
            $sid = $dmg->salesman_id ?: $dmg->customer?->salesman_id ?: $dmg->customer?->last_entry_salesman_id;
            if ($sid) {
                $salesmanCustomerMap[$sid][$dmg->customer_id] = true;
            }
            if ($dmg->customer_id) {
                $totalCustomerIds[$dmg->customer_id] = true;
            }
        }

        $activeSalesmanIds = array_keys($salesmanCustomerMap);
        $totalSalesmen = count($activeSalesmanIds);
        $totalOrders = count($totalCustomerIds);

        $salesmen = collect();

        if (! empty($activeSalesmanIds)) {
            $salesmenQuery = Salesman::query()
                ->whereIn('id', $activeSalesmanIds)
                ->with([
                    'user:id,name,avatar_path',
                    'branch:id,name,country_id',
                    'branch.country:id,name,code',
                    'country:id,name,code',
                ]);

            if (! empty($search)) {
                $salesmenQuery->where(function ($q) use ($search) {
                    $q->where('employee_code', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($uq) use ($search) {
                            $uq->where('name', 'like', "%{$search}%");
                        });
                });
            }

            $salesmenList = $salesmenQuery->get();

            $salesmen = $salesmenList->map(function (Salesman $salesman) use ($salesmanCustomerMap, $branchId, $user) {
                $name = $salesman->user?->name ?? 'Salesman';
                $country = $salesman->branch?->country?->name
                    ?? $salesman->country?->name
                    ?? $salesman->branch?->country?->code
                    ?? '';
                $customerCount = count($salesmanCustomerMap[$salesman->id] ?? []);
                $catalogs = $this->todayNetCatalogs($branchId, $user, (int) $salesman->id);

                return [
                    'salesman_id' => $salesman->id,
                    'name' => $name,
                    'initials' => $this->getInitials($name),
                    'avatar_url' => $salesman->user?->avatar_url,
                    'country' => $country,
                    'branch' => $salesman->branch?->name,
                    'customer_count' => $customerCount,
                    'total_catalogs' => $catalogs,
                ];
            })->sortByDesc('customer_count')->values();
        }

        $paginated = $this->paginateCollection($salesmen, $page, $perPageParam);

        return [
            'status' => true,
            'message' => 'Today dispatches loaded successfully.',
            'result' => [
                'summary' => [
                    'title' => 'Dispatched',
                    'subtitle' => 'Today',
                    'orders_dispatched_today' => $totalOrders,
                    'total_salesmen' => $totalSalesmen,
                    'total_catalogs' => $totalCatalogs,
                ],
                'current_page' => $paginated['current_page'],
                'last_page' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'from' => $paginated['from'],
                'to' => $paginated['to'],
                'salesmen' => $paginated['data'],
            ],
        ];
    }

    public function todaySalesmanDispatches(Request $request, int $salesmanId): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $branchId = $this->parseBranchId($request);
        $search = trim((string) $request->query('search', ''));
        $perPageParam = $request->query('per_page', 15);
        $page = max(1, (int) $request->query('page', 1));

        $salesman = Salesman::query()
            ->with([
                'user:id,name,avatar_path',
                'branch:id,name,country_id',
                'branch.country:id,name,code',
                'country:id,name,code',
            ])
            ->findOrFail($salesmanId);

        if (! BranchAccess::allows((int) $salesman->branch_id, $user)) {
            abort(403, 'You do not have access to this salesman.');
        }

        if ($branchId !== null && (int) $salesman->branch_id !== $branchId) {
            abort(403, 'Salesman does not belong to the selected branch.');
        }

        $name = $salesman->user?->name ?? 'Salesman';
        $country = $salesman->branch?->country?->name
            ?? $salesman->country?->name
            ?? $salesman->branch?->country?->code
            ?? '';

        $totalCatalogs = $this->todayNetCatalogs(
            $branchId,
            $user,
            $salesman->id
        );

        $salesmanUserId = $salesman->user_id;

        $dispatchEntries = CatalogDispatch::query()
            ->where('salesman_id', $salesman->id)
            ->whereDate('dispatched_at', Carbon::today())
            ->with([
                'customer:id,name,shop_name,code',
                'catalog:id,name,code',
                'visit:id,code',
            ])
            ->latest('dispatched_at')
            ->get();

        $openingEntries = OpeningStock::query()
            ->where(function ($query) {
                $query->whereDate('added_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('added_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            })
            ->where(function ($q) use ($salesman, $salesmanUserId) {
                $q->whereHas('customer', function ($cq) use ($salesman) {
                    $cq->where('salesman_id', $salesman->id)
                        ->orWhere('last_entry_salesman_id', $salesman->id);
                });
                if ($salesmanUserId) {
                    $q->orWhere('added_by', $salesmanUserId);
                }
            })
            ->with([
                'customer:id,name,shop_name,code',
                'catalog:id,name,code',
            ])
            ->latest('added_at')
            ->get();

        $returnEntries = CustomerCatalogReturn::query()
            ->where(function ($query) {
                $query->whereDate('returned_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('returned_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            })
            ->where(function ($q) use ($salesman, $salesmanUserId) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('salesman_id', $salesman->id)
                            ->orWhere('last_entry_salesman_id', $salesman->id);
                    });
                if ($salesmanUserId) {
                    $q->orWhere('created_by', $salesmanUserId);
                }
            })
            ->with([
                'customer:id,name,shop_name,code',
                'catalog:id,name,code',
            ])
            ->latest('returned_at')
            ->get();

        $damageEntries = CustomerCatalogDamage::query()
            ->where(function ($query) {
                $query->whereDate('reported_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('reported_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            })
            ->where(function ($q) use ($salesman, $salesmanUserId) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('salesman_id', $salesman->id)
                            ->orWhere('last_entry_salesman_id', $salesman->id);
                    });
                if ($salesmanUserId) {
                    $q->orWhere('created_by', $salesmanUserId)
                        ->orWhere('handed_over_to', $salesmanUserId);
                }
            })
            ->with([
                'customer:id,name,shop_name,code',
                'catalog:id,name,code',
            ])
            ->latest('reported_at')
            ->get();

        $items = collect();

        foreach ($dispatchEntries as $dispatch) {
            $shopName = $dispatch->customer?->shop_name ?: ($dispatch->customer?->name ?: 'Customer');
            $time = $dispatch->dispatched_at ? $dispatch->dispatched_at->timezone(config('app.timezone'))->format('g:i A') : '';
            $dispatchCode = $dispatch->visit?->code ?? sprintf('D%05d', $dispatch->id);

            $items->push([
                'id' => $dispatch->id,
                'dispatch_code' => $dispatchCode,
                'customer_id' => $dispatch->customer_id,
                'shop_name' => $shopName,
                'customer_name' => $dispatch->customer?->name,
                'customer_code' => $dispatch->customer?->code,
                'catalog_name' => $dispatch->catalog?->name,
                'time' => $time,
                'date' => $dispatch->dispatched_at ? $dispatch->dispatched_at->format('d M Y') : '',
                'status' => 'Dispatched',
                'catalogs' => (int) $dispatch->quantity,
                'subtitle' => "{$dispatchCode} · {$time}",
                '_timestamp' => $dispatch->dispatched_at?->timestamp ?? 0,
            ]);
        }

        foreach ($openingEntries as $opening) {
            $shopName = $opening->customer?->shop_name ?: ($opening->customer?->name ?: 'Customer');
            $at = $opening->added_at ?? $opening->created_at;
            $time = $at ? $at->timezone(config('app.timezone'))->format('g:i A') : '';
            $code = $opening->code ?? sprintf('OS%05d', $opening->id);

            $items->push([
                'id' => $opening->id,
                'dispatch_code' => $code,
                'customer_id' => $opening->customer_id,
                'shop_name' => $shopName,
                'customer_name' => $opening->customer?->name,
                'customer_code' => $opening->customer?->code,
                'catalog_name' => $opening->catalog?->name,
                'time' => $time,
                'date' => $at ? $at->format('d M Y') : '',
                'status' => 'Opening Stock',
                'catalogs' => (int) $opening->quantity,
                'subtitle' => "{$code} · {$time}",
                '_timestamp' => $at?->timestamp ?? 0,
            ]);
        }

        foreach ($returnEntries as $return) {
            $shopName = $return->customer?->shop_name ?: ($return->customer?->name ?: 'Customer');
            $at = $return->returned_at ?? $return->created_at;
            $time = $at ? $at->timezone(config('app.timezone'))->format('g:i A') : '';
            $code = $return->code ?? sprintf('RET%05d', $return->id);

            $items->push([
                'id' => $return->id,
                'dispatch_code' => $code,
                'customer_id' => $return->customer_id,
                'shop_name' => $shopName,
                'customer_name' => $return->customer?->name,
                'customer_code' => $return->customer?->code,
                'catalog_name' => $return->catalog?->name,
                'time' => $time,
                'date' => $at ? $at->format('d M Y') : '',
                'status' => 'Returned',
                'catalogs' => (int) $return->quantity,
                'subtitle' => "{$code} · {$time}",
                '_timestamp' => $at?->timestamp ?? 0,
            ]);
        }

        foreach ($damageEntries as $damage) {
            $shopName = $damage->customer?->shop_name ?: ($damage->customer?->name ?: 'Customer');
            $at = $damage->reported_at ?? $damage->created_at;
            $time = $at ? $at->timezone(config('app.timezone'))->format('g:i A') : '';
            $code = $damage->code ?? sprintf('DMG%05d', $damage->id);
            $status = $damage->type === 'lost' ? 'Lost' : 'Damaged';

            $items->push([
                'id' => $damage->id,
                'dispatch_code' => $code,
                'customer_id' => $damage->customer_id,
                'shop_name' => $shopName,
                'customer_name' => $damage->customer?->name,
                'customer_code' => $damage->customer?->code,
                'catalog_name' => $damage->catalog?->name,
                'time' => $time,
                'date' => $at ? $at->format('d M Y') : '',
                'status' => $status,
                'catalogs' => (int) $damage->quantity,
                'subtitle' => "{$code} · {$time}",
                '_timestamp' => $at?->timestamp ?? 0,
            ]);
        }

        $customerCount = $items->pluck('customer_id')->filter()->unique()->count();

        if (! empty($search)) {
            $items = $items->filter(function ($item) use ($search) {
                return str_contains(mb_strtolower($item['customer_name'] ?? ''), mb_strtolower($search))
                    || str_contains(mb_strtolower($item['shop_name'] ?? ''), mb_strtolower($search))
                    || str_contains(mb_strtolower($item['customer_code'] ?? ''), mb_strtolower($search))
                    || str_contains(mb_strtolower($item['catalog_name'] ?? ''), mb_strtolower($search))
                    || str_contains(mb_strtolower($item['dispatch_code'] ?? ''), mb_strtolower($search));
            });
        }

        $sortedItems = $items->sortByDesc('_timestamp')->values()->map(function ($item) {
            unset($item['_timestamp']);

            return $item;
        });

        $paginated = $this->paginateCollection($sortedItems, $page, $perPageParam);

        return [
            'status' => true,
            'message' => 'Salesman dispatches loaded successfully.',
            'result' => [
                'salesman' => [
                    'salesman_id' => $salesman->id,
                    'name' => $name,
                    'initials' => $this->getInitials($name),
                    'avatar_url' => $salesman->user?->avatar_url,
                    'country' => $country,
                    'branch' => $salesman->branch?->name,
                    'subtitle' => $country ? "{$country} · Today" : 'Today',
                    'customer_count' => $customerCount,
                    'formatted_customer_count' => $customerCount.' Customer',
                    'total_catalogs' => $totalCatalogs,
                ],
                'current_page' => $paginated['current_page'],
                'last_page' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'from' => $paginated['from'],
                'to' => $paginated['to'],
                'dispatches' => $paginated['data'],
            ],
        ];
    }

    private function todayNetCatalogs(
        ?int $branchId = null,
        ?User $user = null,
        ?int $salesmanId = null
    ): int {
        $allowed = BranchAccess::ids($user);

        // 1. Today's Dispatch
        $dispatchQuery = CatalogDispatch::query()
            ->whereDate('dispatched_at', Carbon::today());

        $this->applyBranchScope($dispatchQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $dispatchQuery->where('salesman_id', $salesmanId);
        }

        $dispatched = (int) $dispatchQuery->sum('quantity');

        // 2. Today's Customer Returns
        $returnQuery = CustomerCatalogReturn::query()
            ->where(function ($query) {
                $query->whereDate('returned_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('returned_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            });

        $this->applyBranchScope($returnQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()->whereKey($salesmanId)->value('user_id');
            $returnQuery->where(function ($q) use ($salesmanId, $salesmanUser) {
                $q->where('salesman_id', $salesmanId)
                    ->orWhereHas('customer', function ($cq) use ($salesmanId) {
                        $cq->where('salesman_id', $salesmanId)
                            ->orWhere('last_entry_salesman_id', $salesmanId);
                    });
                if ($salesmanUser) {
                    $q->orWhere('created_by', $salesmanUser);
                }
            });
        }

        $returned = (int) $returnQuery->sum('quantity');

        // 3. Today's Opening Stock
        $openingQuery = OpeningStock::query()
            ->where(function ($query) {
                $query->whereDate('added_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('added_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            });

        $this->applyOpeningStockBranchScope($openingQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()->whereKey($salesmanId)->value('user_id');
            $openingQuery->where(function ($q) use ($salesmanId, $salesmanUser) {
                $q->whereHas('customer', function ($cq) use ($salesmanId) {
                    $cq->where('salesman_id', $salesmanId)
                        ->orWhere('last_entry_salesman_id', $salesmanId);
                });
                if ($salesmanUser) {
                    $q->orWhere('added_by', $salesmanUser);
                }
            });
        }

        $openingStock = (int) $openingQuery->sum('quantity');

        // 4. Today's Customer Damage / Loss
        $damageQuery = CustomerCatalogDamage::query()
            ->where(function ($query) {
                $query->whereDate('reported_at', Carbon::today())
                    ->orWhere(function ($query) {
                        $query->whereNull('reported_at')
                            ->whereDate('created_at', Carbon::today());
                    });
            });

        $this->applyBranchScope($damageQuery, $branchId, $allowed);

        if ($salesmanId !== null) {
            $salesmanUser = Salesman::query()->whereKey($salesmanId)->value('user_id');
            $damageQuery->where(function ($q) use ($salesmanId, $salesmanUser) {
                $q->where('salesman_id', $salesmanId)
                    ->orWhereHas('customer', function ($cq) use ($salesmanId) {
                        $cq->where('salesman_id', $salesmanId)
                            ->orWhere('last_entry_salesman_id', $salesmanId);
                    });
                if ($salesmanUser) {
                    $q->orWhere('created_by', $salesmanUser)
                        ->orWhere('handed_over_to', $salesmanUser);
                }
            });
        }

        $damaged = (int) $damageQuery->sum('quantity');

        // 5. Final Total Catalogs
        return max(
            0,
            $dispatched + $openingStock - $returned - $damaged
        );
    }

    protected function applyBranchScope($query, ?int $branchId, ?array $allowed): void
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

    protected function applyOpeningStockBranchScope($query, ?int $branchId, ?array $allowed): void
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

    protected function parseBranchId(Request $request): ?int
    {
        $raw = $request->query('branch_id');

        return (is_numeric($raw) && (int) $raw > 0) ? (int) $raw : null;
    }

    protected function getInitials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name));
        $initials = '';
        foreach (array_slice((array) $words, 0, 2) as $w) {
            if ($w !== '') {
                $initials .= mb_strtoupper(mb_substr($w, 0, 1));
            }
        }

        return $initials ?: 'U';
    }
}
