<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogRepositoryInterface;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\SalesmanCatalogReturn;
use App\Support\BranchAccess;
use App\Support\StockBalance;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CatalogRepository implements CatalogRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['code', 'name', 'version', 'created_at'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $paginator = Catalog::query()
            ->with([
                'category',
                'colours:id,catalog_id,colour_code',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(code) LIKE ?', ["%{$search}%"]);
                });
            })
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['catalog_category_id']), fn ($query) => $query->where('catalog_category_id', $filters['catalog_category_id']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']))
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (Catalog $catalog) => [
            'id' => $catalog->id,
            'code' => $catalog->code,
            'name' => $catalog->name,
            'catalog_category_id' => $catalog->catalog_category_id,
            'category' => $catalog->category?->name,
            'description' => $catalog->description,
            'version' => $catalog->version,
            'status' => $catalog->status,
            'total_colour_count' => $catalog->total_colour_count,
            'colour_code_type' => $catalog->colour_code_type ?? 'numeric',
            'colour_codes' => $catalog->colour_code_type === 'alphanumeric'
                ? $catalog->colours->pluck('colour_code')->all()
                : [],
            'priority' => (int) $catalog->priority,
            'image_url' => $catalog->image_url,
            'is_pdf' => $catalog->is_pdf,
            'created_at' => $catalog->created_at?->toIso8601String(),
        ]);

        return $paginator;
    }

    public function generateCode(): string
    {
        $last = Catalog::query()
            ->where('code', 'like', 'CAT-%')
            ->orderByRaw('LENGTH(code) DESC, code DESC')
            ->value('code');

        $number = 1;
        if ($last) {
            $digits = preg_replace('/[^0-9]/', '', $last);
            if ($digits !== '') {
                $number = (int) $digits + 1;
            }
        }

        do {
            $code = 'CAT-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $number++;
        } while (Catalog::query()->where('code', $code)->exists());

        return $code;
    }

    public function stats(): array
    {
        return [
            'total' => Catalog::query()->count(),
            'active' => Catalog::query()->where('status', 'active')->count(),
            'inactive' => Catalog::query()->where('status', '!=', 'active')->count(),
            'categories' => Catalog::query()->distinct()->count('catalog_category_id'),
        ];
    }

    public function detail(Catalog $catalog, ?int $branchId = null): array
    {
        $timezone = $this->resolveTimezone();

        $batchesQuery = CatalogBatch::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'branch:id,name,code',
                'stockMovements:id,catalog_batch_id,movement_type,quantity,created_at',
            ]);
        BranchAccess::constrain($batchesQuery, 'branch_id', $branchId);

        /** @var Collection<int, CatalogBatch> $batches */
        $batches = $batchesQuery
            ->orderByDesc('distribution_date')
            ->orderByDesc('id')
            ->get();

        //        $totalStock = (int) $batches->sum(
        //     fn (CatalogBatch $batch) => StockBalance::available($batch)
        // );
        //         $totalAllocated = (int) $batches->sum('allocated_stock');
        //         $unallocated = max(0, $totalStock - $totalAllocated);

        // Total stock = sum of actual batch stock.
        // Allocation does NOT reduce current stock.
        $totalStock = (int) $batches->sum('available_stock');

        $totalAllocated = (int) $batches->sum('allocated_stock');

        $godownStock = max(0, $totalStock - $totalAllocated);

        $allocationsQuery = CatalogAllocation::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'batch:id,batch_number,branch_id',
                'batch.branch:id,name,code',
                'salesman:id,user_id,employee_code,branch_id,is_active',
                'salesman.user:id,name',
                'salesman.branch:id,name',
                'allocator:id,name',
            ])
            ->orderByDesc('allocated_at')
            ->orderByDesc('id');
        if ($branchId) {
            $allocationsQuery->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($b) => BranchAccess::constrain($b, 'branch_id', $branchId))
                    ->orWhereHas('salesman', fn ($s) => BranchAccess::constrain($s, 'branch_id', $branchId));
            });
        } else {
            BranchAccess::constrainRelation($allocationsQuery, 'batch');
        }

        /** @var Collection<int, CatalogAllocation> $allocations */
        $allocations = $allocationsQuery->get();

        $salesmen = $allocations
            ->groupBy('salesman_id')
            ->map(function (Collection $rows) {
                /** @var CatalogAllocation $first */
                $first = $rows->first();
                $salesman = $first->salesman;

                $allocated = (int) $rows->sum('quantity');
                $consumed = (int) $rows->sum('consumed_quantity');
                $returned = (int) $rows->sum('returned_quantity');
                $damaged = (int) $rows->sum('damaged_quantity');
                $remaining = max(0, $allocated - $consumed - $returned - $damaged);
                $activeAllocations = $rows->where('status', 'active')->count();

                return [
                    'salesman_id' => $first->salesman_id,
                    'name' => $salesman?->user?->name ?? '—',
                    'employee_code' => $salesman?->employee_code ?? '—',
                    'branch' => $salesman?->branch?->name,
                    'is_active' => (bool) ($salesman?->is_active ?? false),
                    'allocated' => $allocated,
                    'consumed' => $consumed,
                    'returned' => $returned,
                    'damaged' => $damaged,
                    'remaining' => $remaining,
                    'allocations_count' => $rows->count(),
                    'active_allocations' => $activeAllocations,
                    'usage_pct' => $allocated > 0
                        ? round(($consumed / $allocated) * 100, 1)
                        : 0.0,
                ];
            })
            ->sortByDesc('remaining')
            ->values()
            ->all();

        $allocationList = $allocations->map(function (CatalogAllocation $allocation) {
            $quantity = (int) $allocation->quantity;
            $consumed = (int) $allocation->consumed_quantity;
            $returned = (int) $allocation->returned_quantity;
            $damaged = (int) $allocation->damaged_quantity;
            $remaining = max(0, $quantity - $consumed - $returned - $damaged);

            return [
                'id' => $allocation->id,
                'code' => $allocation->code,
                'salesman_id' => $allocation->salesman_id,
                'salesman' => $allocation->salesman?->user?->name ?? '—',
                'employee_code' => $allocation->salesman?->employee_code ?? '—',
                'branch' => $allocation->salesman?->branch?->name,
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

        $dispatchQuery = CatalogDispatch::query()->where('catalog_id', $catalog->id);
        if ($branchId) {
            $dispatchQuery->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($b) => BranchAccess::constrain($b, 'branch_id', $branchId))
                    ->orWhereHas('salesman', fn ($s) => BranchAccess::constrain($s, 'branch_id', $branchId))
                    ->orWhereHas('customer', fn ($c) => BranchAccess::constrain($c, 'branch_id', $branchId));
            });
        } else {
            BranchAccess::constrainRelation($dispatchQuery, 'batch');
        }
        $dispatched = (int) $dispatchQuery->sum('quantity');

        $salesmenWithRemaining = collect($salesmen)->where('remaining', '>', 0)->count();
        $salesmenRemainingTotal = (int) collect($salesmen)->sum('remaining');
        $allocationsQuantityTotal = (int) $allocations->sum('quantity');
        $activeAllocationsCount = $allocations->where('status', 'active')->count();

        $batchPayload = $batches->map(function (CatalogBatch $batch) {
            $availableStock = (int) $batch->available_stock;

            $remaining = max(
                0,
                $availableStock - (int) $batch->allocated_stock
            );

            return [
                'id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'branch' => $batch->branch?->name,
                'branch_code' => $batch->branch?->code,
                'distribution_date' => optional($batch->distribution_date)->format('Y-m-d'),
                'available_stock' => $availableStock,
                'allocated_stock' => (int) $batch->allocated_stock,
                'unallocated' => $remaining,
            ];
        })->all();

        // Customer Catalog Summary
        $dispatchQuery = CatalogDispatch::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'customer:id,code,name,shop_name,salesman_id',
                'customer.salesman.user:id,name',
                'batch:id,batch_number',
                'salesman.user:id,name',
            ]);

        if ($branchId) {
            $dispatchQuery->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($b) => BranchAccess::constrain($b, 'branch_id', $branchId))
                    ->orWhereHas('salesman', fn ($s) => BranchAccess::constrain($s, 'branch_id', $branchId))
                    ->orWhereHas('customer', fn ($c) => BranchAccess::constrain($c, 'branch_id', $branchId));
            });
        } else {
            BranchAccess::constrainRelation($dispatchQuery, 'batch');
        }

        /** @var Collection<int, CatalogDispatch> $dispatches */
        $dispatches = $dispatchQuery
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->get();

        $dispatchHistory = $dispatches->map(function (CatalogDispatch $dispatch) use ($timezone) {
            $dispatchedAt = $dispatch->dispatched_at ?? $dispatch->created_at;

            return [
                'id' => $dispatch->id,
                'customer_id' => $dispatch->customer_id,
                'customer_name' => $dispatch->customer?->shop_name ?? ($dispatch->customer?->name ?? '—'),
                'salesman_id' => $dispatch->salesman_id,
                'salesman_name' => $dispatch->salesman?->user?->name ?? '—',
                'quantity' => (int) $dispatch->quantity,
                'batch_id' => $dispatch->catalog_batch_id,
                'batch_number' => $dispatch->batch?->batch_number ?? '—',
                'dispatched_at' => $dispatchedAt
                       ? $dispatchedAt
                           ->timezone($timezone)
                           ->format('d M Y, h:i A')
                       : '—',
                'dispatched_at_iso' => $dispatchedAt?->toJSON(),
            ];
        })->values()->all();

        $openingStockQuery = OpeningStock::query()
            ->where('catalog_id', $catalog->id)
            ->with([
                'customer:id,code,name,shop_name,salesman_id',
                'customer.salesman.user:id,name',
            ]);
        BranchAccess::constrainRelation($openingStockQuery, 'customer', 'branch_id', $branchId);
        $openingStocks = $openingStockQuery->get();

        // Customer Catalog Summary
        $customerIds = $dispatches->pluck('customer_id')
            ->merge($openingStocks->pluck('customer_id'))
            ->unique()
            ->values();
        $returnedQuantities = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalog->id)
            ->whereIn('customer_id', $customerIds)
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');
        $damagedQuantities = CustomerCatalogDamage::query()
            ->where('catalog_id', $catalog->id)
            ->whereIn('customer_id', $customerIds)
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $customerCatalogSummary = $dispatches
            ->groupBy('customer_id')
            ->map(function (Collection $rows) use ($openingStocks, $returnedQuantities, $damagedQuantities) {
                /** @var CatalogDispatch $first */
                $first = $rows->first();
                $assignedSalesman = $first->customer?->salesman?->user?->name;
                $dispatchSalesmen = $rows->pluck('salesman.user.name')->filter()->unique()->values()->all();
                $salesmanNames = array_unique(array_filter(array_merge(
                    $assignedSalesman ? [$assignedSalesman] : [],
                    $dispatchSalesmen
                )));
                $salesmanName = ! empty($salesmanNames) ? implode(', ', $salesmanNames) : '—';

                $openingQuantity = (int) $openingStocks
                    ->where('customer_id', $first->customer_id)
                    ->sum('quantity');
                $dispatchQuantity = (int) $rows->sum('quantity');
                $returnedQuantity = (int) ($returnedQuantities->get($first->customer_id)?->quantity ?? 0);
                $damagedQuantity = (int) ($damagedQuantities->get($first->customer_id)?->quantity ?? 0);

                return [
                    'customer_id' => $first->customer_id,
                    'shop_name' => $first->customer?->shop_name ?? ($first->customer?->name ?? '—'),
                    'customer_name' => $first->customer?->name ?? '—',
                    'customer_code' => $first->customer?->code ?? '—',
                    'salesman_name' => $salesmanName,
                    'dispatch_quantity' => $dispatchQuantity + $openingQuantity,
                    'opening_stock_quantity' => $openingQuantity,
                    'count' => max(0, $dispatchQuantity + $openingQuantity - $returnedQuantity - $damagedQuantity),
                ];
            });

        $openingStocks
            ->groupBy('customer_id')
            ->each(function (Collection $rows, $customerId) use (&$customerCatalogSummary, $returnedQuantities, $damagedQuantities) {
                if ($customerCatalogSummary->has($customerId)) {
                    return;
                }

                $first = $rows->first();
                $salesmanName = $first->customer?->salesman?->user?->name ?? '—';
                $openingQuantity = (int) $rows->sum('quantity');
                $returnedQuantity = (int) ($returnedQuantities->get($customerId)?->quantity ?? 0);
                $damagedQuantity = (int) ($damagedQuantities->get($customerId)?->quantity ?? 0);
                $customerCatalogSummary->put($customerId, [
                    'customer_id' => $customerId,
                    'shop_name' => $first->customer?->shop_name ?? ($first->customer?->name ?? '—'),
                    'customer_name' => $first->customer?->name ?? '—',
                    'customer_code' => $first->customer?->code ?? '—',
                    'salesman_name' => $salesmanName,
                    'dispatch_quantity' => $openingQuantity,
                    'opening_stock_quantity' => $openingQuantity,
                    'count' => max(0, $openingQuantity - $returnedQuantity - $damagedQuantity),
                ]);
            });

        $customerCatalogSummary = $customerCatalogSummary
            ->sortByDesc('count')
            ->values()
            ->all();

        $dispatched = (int) $dispatches->sum('quantity') + (int) $openingStocks->sum('quantity');

        $holdingCustomerIds = collect($customerCatalogSummary)
            ->filter(fn (array $row) => ((int) ($row['count'] ?? 0)) > 0)
            ->pluck('customer_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $nonHoldingCustomerQuery = Customer::query()
            ->where('status', 'active')
            ->whereNotIn('id', $holdingCustomerIds);

        if ($branchId !== null || BranchAccess::ids() !== null) {
            BranchAccess::constrain($nonHoldingCustomerQuery, 'branch_id', $branchId);
        }

        $customersWithoutCatalog = $nonHoldingCustomerQuery
            ->with(['salesman.user:id,name'])
            ->orderBy('shop_name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'shop_name', 'phone', 'salesman_id'])
            ->map(fn (Customer $c) => [
                'customer_id' => $c->id,
                'shop_name' => $c->shop_name ?: ($c->name ?: '—'),
                'customer_name' => $c->name ?: '—',
                'customer_code' => $c->code ?: '—',
                'phone' => $c->phone ?: '—',
                'salesman_name' => $c->salesman?->user?->name ?? '—',
            ])
            ->values()
            ->all();

        $salesmanReturnQuery = SalesmanCatalogReturn::query()
            ->where('catalog_id', $catalog->id);
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $salesmanReturnQuery->where(function ($query) use ($branchId) {
                $query->whereHas('batch', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhereHas('salesman', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId));
            });
        }
        $salesmanReturned = (int) (clone $salesmanReturnQuery)->sum('quantity');

        $customerReturnsByAllocationQuery = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalog->id)
            ->whereNotNull('catalog_allocation_id')
            ->whereHas('allocation', fn ($query) => $query->where('source_type', '!=', 'opening_return'));
        if ($branchId !== null || BranchAccess::ids() !== null) {
            BranchAccess::constrainRelation($customerReturnsByAllocationQuery, 'batch', 'branch_id', $branchId);
        }

        $customerReturnsByAllocation = $customerReturnsByAllocationQuery
            ->selectRaw('catalog_allocation_id, SUM(quantity) AS quantity')
            ->groupBy('catalog_allocation_id')
            ->pluck('quantity', 'catalog_allocation_id');

        $currentStock = max(
            0,
            $godownStock + $salesmenRemainingTotal
        );
        $unallocated = $godownStock;

        $damageQuery = CustomerCatalogDamage::query()->where('catalog_id', $catalog->id);
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $damageQuery->where(function ($query) use ($branchId) {
                $query->whereHas('customer', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhereHas('batch', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhere(function ($q) use ($branchId) {
                        $q->whereNull('customer_id');
                        BranchAccess::constrainRelation($q, 'salesman', 'branch_id', $branchId);
                    });
            });
        }
        $damageTotals = (clone $damageQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'damaged' THEN quantity ELSE 0 END), 0) AS damaged_quantity,
                COALESCE(SUM(CASE WHEN type = 'lost' THEN quantity ELSE 0 END), 0) AS lost_quantity,
                COALESCE(SUM(quantity), 0) AS total_quantity
            ")
            ->first();
        $damagedTotal = (int) ($damageTotals->total_quantity ?? 0);
        $damagedOnly = (int) ($damageTotals->damaged_quantity ?? 0);
        $lostOnly = (int) ($damageTotals->lost_quantity ?? 0);

        $customerReturnQuery = CustomerCatalogReturn::query()->where('catalog_id', $catalog->id);
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $customerReturnQuery->where(function ($query) use ($branchId) {
                $query->whereHas('customer', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhereHas('batch', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhere(function ($q) use ($branchId) {
                        $q->whereNull('customer_id');
                        BranchAccess::constrainRelation($q, 'salesman', 'branch_id', $branchId);
                    });
            });
        }
        $customerReturned = (int) $customerReturnQuery->sum('quantity');

        $totalReturned = $customerReturned + $salesmanReturned;

        $customerReturns = (clone $customerReturnQuery)
            ->with([
                'customer:id,name,shop_name',
                'salesman.user:id,name',
                'batch:id,batch_number',
            ])
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($ret) use ($timezone) {
                return [
                    'id' => $ret->id,
                    'code' => $ret->code,
                    'type' => 'return',
                    'type_label' => 'Customer Return',
                    'tone' => 'violet',
                    'party' => $ret->customer?->shop_name ?? ($ret->customer?->name ?? '—'),
                    'party_type' => 'Customer',
                    'salesman' => $ret->salesman?->user?->name ?? '—',
                    'batch_number' => $ret->batch?->batch_number ?? '—',
                    'quantity' => (int) $ret->quantity,
                    'date' => ($ret->returned_at ?? $ret->created_at)
                        ? ($ret->returned_at ?? $ret->created_at)->timezone($timezone)->format('d M Y, h:i A')
                        : '—',
                    'raw_date' => ($ret->returned_at ?? $ret->created_at)?->timestamp ?? 0,
                    'notes' => $ret->notes,
                    'status' => 'Returned',
                    'image_url' => null,
                ];
            });

        $salesmanReturns = (clone $salesmanReturnQuery)
            ->with([
                'salesman.user:id,name',
                'batch:id,batch_number',
            ])
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($ret) use ($timezone) {
                return [
                    'id' => $ret->id,
                    'code' => $ret->code,
                    'type' => 'godown-return',
                    'type_label' => 'Godown Return',
                    'tone' => 'indigo',
                    'party' => 'Godown',
                    'party_type' => 'Destination',
                    'salesman' => $ret->salesman?->user?->name ?? '—',
                    'batch_number' => $ret->batch?->batch_number ?? '—',
                    'quantity' => (int) $ret->quantity,
                    'date' => ($ret->returned_at ?? $ret->created_at)
                        ? ($ret->returned_at ?? $ret->created_at)->timezone($timezone)->format('d M Y, h:i A')
                        : '—',
                    'raw_date' => ($ret->returned_at ?? $ret->created_at)?->timestamp ?? 0,
                    'notes' => $ret->notes,
                    'status' => 'Returned to Godown',
                    'image_url' => null,
                ];
            });

        $damagesList = (clone $damageQuery)
            ->with([
                'customer:id,name,shop_name',
                'salesman.user:id,name',
                'batch:id,batch_number',
            ])
            ->orderByDesc('reported_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($dmg) use ($timezone) {
                $isLost = $dmg->type === 'lost';

                return [
                    'id' => $dmg->id,
                    'code' => $dmg->code,
                    'type' => $dmg->type,
                    'type_label' => $isLost ? 'Lost' : 'Damaged',
                    'tone' => $isLost ? 'rose' : 'amber',
                    'party' => $dmg->customer ? ($dmg->customer->shop_name ?? $dmg->customer->name) : 'Salesman Stock',
                    'party_type' => $dmg->customer ? 'Customer' : 'Salesman Stock',
                    'salesman' => $dmg->salesman?->user?->name ?? '—',
                    'batch_number' => $dmg->batch?->batch_number ?? '—',
                    'quantity' => (int) $dmg->quantity,
                    'date' => ($dmg->reported_at ?? $dmg->created_at)
                        ? ($dmg->reported_at ?? $dmg->created_at)->timezone($timezone)->format('d M Y, h:i A')
                        : '—',
                    'raw_date' => ($dmg->reported_at ?? $dmg->created_at)?->timestamp ?? 0,
                    'notes' => $dmg->notes,
                    'status' => $dmg->status === 'handed_over' ? 'Handed over' : 'Reported',
                    'image_url' => $dmg->image_url,
                ];
            });

        $damageReturnHistory = $customerReturns
            ->concat($salesmanReturns)
            ->concat($damagesList)
            ->sortByDesc('raw_date')
            ->values()
            ->all();

        return [
            'stats' => [
                'total_stock' => $totalStock,
                'current_stock' => $currentStock,
                'allocated' => $totalAllocated,
                'unallocated' => $unallocated,
                'dispatched' => $dispatched,
                'godown_stock' => $godownStock,
                'returned' => $totalReturned,
                'customer_returned' => $customerReturned,
                'salesman_returned' => $salesmanReturned,
                'damaged' => $damagedTotal,
                'damaged_only' => $damagedOnly,
                'lost_only' => $lostOnly,
                'salesmen_count' => count($salesmen),
                'salesmen_with_remaining' => $salesmenWithRemaining,
                'salesmen_remaining_total' => $salesmenRemainingTotal,
                'batches_count' => $batches->count(),
                'allocations_count' => count($allocationList),
                'active_allocations_count' => $activeAllocationsCount,
                'allocations_quantity_total' => $allocationsQuantityTotal,
                'allocation_pct' => $totalStock > 0
                    ? round(($totalAllocated / $totalStock) * 100, 1)
                    : 0.0,
            ],
            'batches' => $batchPayload,
            'salesmen' => $salesmen,
            'allocations' => $allocationList,
            'customerCatalogSummary' => $customerCatalogSummary,
            'customersWithoutCatalog' => $customersWithoutCatalog,
            'dispatchHistory' => $dispatchHistory,
            'damageReturnHistory' => $damageReturnHistory,
        ];
    }

    public function create(array $attributes): Catalog
    {
        return Catalog::query()->create($attributes);
    }

    public function update(Catalog $catalog, array $attributes): Catalog
    {
        $catalog->update($attributes);

        return $catalog->fresh();
    }

    public function delete(Catalog $catalog): void
    {
        $catalog->delete();
    }

    private function resolveTimezone(): string
    {
        $user = auth()->user();

        $tz = $user?->branch?->country?->settings['timezone']
            ?? $user?->country?->settings['timezone']
            ?? null;

        if ($tz) {
            return $tz;
        }

        return config('app.display_timezone', 'Asia/Kolkata');
    }
}
