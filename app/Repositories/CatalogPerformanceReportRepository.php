<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogPerformanceReportRepositoryInterface;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogCategory;
use App\Models\CatalogDispatch;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\SalesmanCatalogReturn;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CatalogPerformanceReportRepository implements CatalogPerformanceReportRepositoryInterface
{
    private const WEEKLY_BUCKET_THRESHOLD_DAYS = 60;

    private const LEADERBOARD_LIMIT = 8;

    private const LOW_STOCK_RATIO = 0.2;

    private const CRITICAL_STOCK_RATIO = 0.1;

    public function summary(array $filters): array
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        $periodSeconds = $dateFrom->diffInSeconds($dateTo);
        $previousTo = $dateFrom->copy()->subSecond();
        $previousFrom = $previousTo->copy()->subSeconds($periodSeconds);

        $performance = $this->performanceRows($filters, $dateFrom, $dateTo);

        return [
            'kpis' => $this->kpis($filters, $dateFrom, $dateTo, $previousFrom, $previousTo),
            'trend' => $this->trend($filters, $dateFrom, $dateTo),
            'branches' => $this->branchBreakdown($filters, $dateFrom, $dateTo),
            'categories' => $this->categoryBreakdown($filters, $dateFrom, $dateTo),
            'top_dispatched' => $performance->sortByDesc('dispatched')->take(self::LEADERBOARD_LIMIT)->values()->all(),
            'needs_attention' => $performance->sortBy('consumption_pct')->take(self::LEADERBOARD_LIMIT)->values()->all(),
            'stock_alerts' => $this->stockAlerts($filters, $dateTo),
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $allowedBranchIds = BranchAccess::ids();
        $scopeBranch = function (Builder $q) use ($branchId, $dateTo): void {
            $q->when($dateTo, fn (Builder $qb) => $qb->where('distribution_date', '<=', $dateTo));
            BranchAccess::constrain($q, 'branch_id', $branchId);
        };
        $scopeBatchRelation = function (Builder $q) use ($branchId): void {
            BranchAccess::constrainRelation($q, 'batch', 'branch_id', $branchId);
        };

        $paginator = $this->baseCatalogQuery($filters, $dateTo)
            ->with('category:id,name')
            ->with(['batches' => function ($q) use ($branchId, $dateTo): void {
                $q->when($dateTo, fn (Builder $qb) => $qb->where('distribution_date', '<=', $dateTo));
                BranchAccess::constrain($q->getQuery(), 'branch_id', $branchId);   // ← $q->getQuery() add cheythu
                $q->with('stockMovements:id,catalog_batch_id,movement_type,quantity,created_at');
            }])
            ->withSum(['batches as available_stock' => $scopeBranch], 'available_stock')
            ->withSum(['batches as allocated_stock' => $scopeBranch], 'allocated_stock')
            ->withSum(['dispatches as dispatched_quantity' => fn (Builder $q) => $q
                ->whereBetween('dispatched_at', [$dateFrom, $dateTo])
                ->tap($scopeBatchRelation)], 'quantity')
            ->withSum(['allocations as allocated_quantity' => fn (Builder $q) => $q
                ->whereBetween('allocated_at', [$dateFrom, $dateTo])
                ->tap($scopeBatchRelation)], 'quantity')
            ->orderByDesc('dispatched_quantity')
            ->paginate($perPage, ['*'], 'page', $page);

        $ids = $paginator->getCollection()->pluck('id');

        $openingSums = $this->baseOpeningStockQuery($filters, $dateFrom, $dateTo)
            ->whereIn('catalog_id', $ids)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $salesmanReturnSums = SalesmanCatalogReturn::query()
            ->whereIn('catalog_id', $ids)
            ->whereBetween('returned_at', [$dateFrom, $dateTo])
            ->tap($scopeBatchRelation)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $customerReturnSums = $this->baseReturnQuery($filters, $dateFrom, $dateTo)
            ->whereIn('catalog_id', $ids)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $damageSums = $this->baseDamageQuery($filters, $dateFrom, $dateTo)
            ->whereIn('catalog_id', $ids)
            ->selectRaw("catalog_id, SUM(CASE WHEN type = 'damaged' THEN quantity ELSE 0 END) as damaged_quantity, SUM(CASE WHEN type = 'lost' THEN quantity ELSE 0 END) as lost_quantity")
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        $paginator->getCollection()->transform(function (Catalog $catalog) use ($salesmanReturnSums, $customerReturnSums, $damageSums, $openingSums) {
            $allocatedStock = (int) ($catalog->allocated_stock ?? 0);
            $rawDispatched = (int) ($catalog->dispatched_quantity ?? 0);
            $salesmanReturned = (int) ($salesmanReturnSums[$catalog->id] ?? 0);
            $damage = $damageSums->get($catalog->id);
            $dispatchedQuantity = $rawDispatched + (int) ($openingSums[$catalog->id] ?? 0);
            $currentStock = max(0, (int) ($catalog->available_stock ?? 0) - $rawDispatched + $salesmanReturned);

            return [
                'id' => $catalog->id,
                'code' => $catalog->code,
                'name' => $catalog->name,
                'category' => $catalog->category?->name,
                'status' => $catalog->status,
                'available_stock' => $currentStock,
                'allocated_stock' => $allocatedStock,
                'allocated_quantity' => $allocatedStock,
                'dispatched_quantity' => $dispatchedQuantity,
                'customer_returned_quantity' => (int) ($customerReturnSums[$catalog->id] ?? 0),
                'godown_returned_quantity' => $salesmanReturned,
                'damaged_quantity' => (int) ($damage?->damaged_quantity ?? 0),
                'lost_quantity' => (int) ($damage?->lost_quantity ?? 0),
                'consumption_pct' => $allocatedStock > 0 ? round(($dispatchedQuantity / $allocatedStock) * 100, 1) : null,
            ];
        });

        return $paginator;
    }

    private function baseCatalogQuery(array $filters, ?Carbon $asOf = null): Builder
    {
        $allowed = BranchAccess::ids();
        $filterBranchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        return Catalog::query()
            ->when($asOf, fn (Builder $q) => $q->where('created_at', '<=', $asOf))
            ->when($filterBranchId || $allowed !== null, function (Builder $q) use ($filterBranchId): void {
                $q->whereHas('batches', function (Builder $qb) use ($filterBranchId): void {
                    BranchAccess::constrain($qb, 'branch_id', $filterBranchId);
                });
            })
            ->tap(fn (Builder $q) => $this->applyCatalogFilters($q, $filters));
    }

    private function applyCatalogFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                ! empty($filters['catalog_id']),
                fn (Builder $q) => $q->where(
                    'id',
                    (int) $filters['catalog_id']
                )
            )
            ->when(
                ! empty($filters['catalog_category_id']),
                fn (Builder $q) => $q->where(
                    'catalog_category_id',
                    (int) $filters['catalog_category_id']
                )
            )
            ->when(
                ! empty($filters['status']) && $filters['status'] !== 'all',
                fn (Builder $q) => $q->where(
                    'status',
                    $filters['status']
                )
            );
    }

    private function baseBatchQuery(array $filters, ?Carbon $asOf = null): Builder
    {
        $query = CatalogBatch::query()
            ->when($asOf, fn (Builder $q) => $q->where('distribution_date', '<=', $asOf))
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseDispatchQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$from, $to])
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        BranchAccess::constrainRelation(
            $query,
            'batch',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseAllocationQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = CatalogAllocation::query()
            ->whereBetween('allocated_at', [$from, $to])
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        BranchAccess::constrainRelation(
            $query,
            'batch',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseOpeningStockQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = OpeningStock::query()
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', (int) $filters['catalog_id']))
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        if ($branchId !== null || BranchAccess::ids() !== null) {
            $query->where(function (Builder $sub) use ($branchId): void {
                $sub->whereHas('customer', fn (Builder $cq) => BranchAccess::constrain($cq, 'branch_id', $branchId))
                    ->orWhereHas('addedBy.salesman', fn (Builder $sq) => BranchAccess::constrain($sq, 'branch_id', $branchId));
            });
        }

        return $query;
    }

    private function baseReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = CustomerCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        BranchAccess::constrainRelation(
            $query,
            'batch',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseAllocatedReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return $this->baseReturnQuery($filters, $from, $to)
            ->whereNotNull('catalog_allocation_id');
    }

    private function baseDamageQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = CustomerCatalogDamage::query()
            ->whereBetween('reported_at', [$from, $to])
            ->whereNotNull('customer_id')
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        if ($branchId !== null || BranchAccess::ids() !== null) {
            $query->where(function (Builder $query) use ($branchId): void {
                $query->whereHas('customer', fn (Builder $customerQuery) => BranchAccess::constrain(
                    $customerQuery,
                    'branch_id',
                    $branchId
                ))
                    ->orWhereHas('batch', fn (Builder $batchQuery) => BranchAccess::constrain(
                        $batchQuery,
                        'branch_id',
                        $branchId
                    ))
                    ->orWhere(function (Builder $salesmanQuery) use ($branchId): void {
                        $salesmanQuery->whereNull('customer_id');
                        BranchAccess::constrainRelation(
                            $salesmanQuery,
                            'salesman',
                            'branch_id',
                            $branchId
                        );
                    });
            });
        }

        return $query;
    }

    private function baseSalesmanReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = SalesmanCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->whereHas('catalog', fn (Builder $q) => $this->applyCatalogFilters($q, $filters));

        BranchAccess::constrainRelation(
            $query,
            'batch',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function kpis(array $filters, Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = $this->kpiValues($filters, $from, $to);
        $previous = $this->kpiValues($filters, $prevFrom, $prevTo);

        return [
            'total_catalogs' => $this->metric($current['total_catalogs'], $previous['total_catalogs']),
            'dispatched_quantity' => $this->metric($current['dispatched_quantity'], $previous['dispatched_quantity']),
            'customer_returned_quantity' => $this->metric($current['customer_returned_quantity'], $previous['customer_returned_quantity']),
            'godown_returned_quantity' => $this->metric($current['godown_returned_quantity'], $previous['godown_returned_quantity']),
            'damaged_quantity' => $this->metric($current['damaged_quantity'], $previous['damaged_quantity']),
            'lost_quantity' => $this->metric($current['lost_quantity'], $previous['lost_quantity']),
            'allocated_quantity' => $this->metric($current['allocated_quantity'], $previous['allocated_quantity']),
            'allocated_stock' => $this->metric($current['allocated_stock'], $previous['allocated_stock']),
            'consumption_pct' => $this->metric($current['consumption_pct'], $previous['consumption_pct']),
            // 'available_stock' => $this->metric($current['available_stock'], $previous['available_stock']),
            'low_stock_batches' => $this->metric($current['low_stock_batches'], $previous['low_stock_batches'], invert: true),
            'current_stock' => $this->metric($current['current_stock'], $previous['current_stock']),
        ];
    }

    private function kpiValues(array $filters, Carbon $from, Carbon $to): array
    {
        $totalCatalogs = $this->baseCatalogQuery($filters, $to)->count();

        $grossDispatchedQuantity = (int) $this->baseDispatchQuery(
            $filters,
            $from,
            $to
        )->sum('quantity');

        $dispatchedQuantity = $grossDispatchedQuantity
            + (int) $this->baseOpeningStockQuery($filters, $from, $to)->sum('quantity');

        $salesmanReturnedQuantity = (int) $this->baseSalesmanReturnQuery(
            $filters,
            $from,
            $to
        )->sum('quantity');
        $customerReturnedQuantity = (int) $this->baseReturnQuery($filters, $from, $to)->sum('quantity');
        $damagedQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'damaged')
            ->sum('quantity');
        $lostQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'lost')
            ->sum('quantity');

        $allocatedStock = (int) $this->baseBatchQuery(
            $filters,
            $to
        )->sum('allocated_stock');

        /*
         * Same stock calculation as Catalog Details:
         *
         * Current Stock excludes every catalog dispatched to a customer. Customer
         * returns reduce the dispatched metric, but remain in salesman custody and
         * therefore do not raise Current Stock. A return to the godown does.
         */
        $totalStock = (int) $this->baseBatchQuery(
            $filters,
            $to
        )->sum('available_stock');

        $currentStock = max(
            0,
            $totalStock - $grossDispatchedQuantity + $salesmanReturnedQuantity
        );

        return [
            'total_catalogs' => $totalCatalogs,

            'dispatched_quantity' => $dispatchedQuantity,
            'customer_returned_quantity' => $customerReturnedQuantity,
            'godown_returned_quantity' => $salesmanReturnedQuantity,
            'damaged_quantity' => $damagedQuantity,
            'lost_quantity' => $lostQuantity,

            'allocated_quantity' => $allocatedStock,
            'allocated_stock' => $allocatedStock,

            'consumption_pct' => $allocatedStock > 0
                ? round(
                    ($dispatchedQuantity / $allocatedStock) * 100,
                    1
                )
                : 0.0,

            'current_stock' => $currentStock,

            'low_stock_batches' => $this->lowStockBatchQuery(
                $filters,
                $to
            )->count(),
        ];
    }

    private function lowStockBatchQuery(array $filters, Carbon $asOf): Builder
    {
        return $this->baseBatchQuery($filters, $asOf)
            ->whereRaw('(available_stock + allocated_stock) > 0')
            ->whereRaw('available_stock <= ? * (available_stock + allocated_stock)', [self::LOW_STOCK_RATIO]);
    }

    private function metric(float $current, float $previous, bool $invert = false): array
    {
        $delta = null;

        if ($previous > 0) {
            $delta = round((($current - $previous) / $previous) * 100, 1);
        } elseif ($current > 0) {
            $delta = 100.0;
        }

        $up = $delta === null || $delta >= 0;

        return [
            'value' => $current,
            'delta_pct' => $delta,
            'up' => $invert && $delta !== null ? ! $up : $up,
        ];
    }

    private function trend(array $filters, Carbon $from, Carbon $to): array
    {
        $weekly = $from->diffInDays($to) > self::WEEKLY_BUCKET_THRESHOLD_DAYS;

        $labels = [];
        $buckets = [];

        if ($weekly) {
            $cursor = $from->copy()->startOfWeek();
            $end = $to->copy()->startOfWeek();

            while ($cursor->lte($end)) {
                $key = (int) sprintf('%d%02d', $cursor->isoWeekYear, $cursor->isoWeek);
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['dispatched' => 0, 'allocated' => 0];
                $cursor->addWeek();
            }

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(dispatched_at, 3) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(added_at, 3) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $allocationRows = $this->baseAllocationQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(allocated_at, 3) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        } else {
            $cursor = $from->copy()->startOfDay();
            $end = $to->copy()->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['dispatched' => 0, 'allocated' => 0];
                $cursor->addDay();
            }

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('DATE(dispatched_at) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('DATE(added_at) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $allocationRows = $this->baseAllocationQuery($filters, $from, $to)
                ->selectRaw('DATE(allocated_at) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        }

        foreach ($buckets as $key => &$bucket) {
            $bucket['dispatched'] = (int) ($dispatchRows[$key] ?? 0) + (int) ($openingRows[$key] ?? 0);
            $bucket['allocated'] = (int) ($allocationRows[$key] ?? 0);
        }
        unset($bucket);

        return [
            'labels' => $labels,
            'dispatched_quantity' => array_values(array_column($buckets, 'dispatched')),
            'allocated_quantity' => array_values(array_column($buckets, 'allocated')),
        ];
    }

    private function branchBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $batchRows = $this->baseBatchQuery($filters, $to)
            ->with('stockMovements:id,catalog_batch_id,movement_type,quantity,created_at')
            ->get(['id', 'branch_id', 'available_stock', 'allocated_stock'])
            ->groupBy('branch_id');

        $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
            ->join('catalog_batches', 'catalog_batches.id', '=', 'catalog_dispatches.catalog_batch_id')
            ->selectRaw('catalog_batches.branch_id as branch_id, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('catalog_batches.branch_id')
            ->pluck('quantity', 'branch_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->leftJoin('customers', 'customers.id', '=', 'opening_stocks.customer_id')
            ->leftJoin('users', 'users.id', '=', 'opening_stocks.added_by')
            ->leftJoin('salesmen', 'salesmen.user_id', '=', 'users.id')
            ->selectRaw('COALESCE(customers.branch_id, salesmen.branch_id) as branch_id, SUM(opening_stocks.quantity) as quantity')
            ->groupByRaw('COALESCE(customers.branch_id, salesmen.branch_id)')
            ->pluck('quantity', 'branch_id');

        $salesmanReturnRows = $this->baseSalesmanReturnQuery($filters, $from, $to)
            ->join('catalog_batches', 'catalog_batches.id', '=', 'salesman_catalog_returns.catalog_batch_id')
            ->selectRaw('catalog_batches.branch_id as branch_id, SUM(salesman_catalog_returns.quantity) as quantity')
            ->groupBy('catalog_batches.branch_id')
            ->pluck('quantity', 'branch_id');

        $branchIds = collect($batchRows->keys())
            ->merge($dispatchRows->keys())
            ->merge($openingRows->keys())
            ->unique();
        $names = Branch::query()->whereIn('id', $branchIds)->pluck('name', 'id');

        return $branchIds
            ->map(function ($branchId) use ($names, $batchRows, $dispatchRows, $openingRows, $salesmanReturnRows) {
                $rows = $batchRows[$branchId] ?? collect();
                $allocatedStock = (int) $rows->sum('allocated_stock');
                $dispatchedQuantity = (int) ($dispatchRows[$branchId] ?? 0)
                    + (int) ($openingRows[$branchId] ?? 0);
                $currentStock = max(0, (int) $rows->sum('available_stock') - (int) ($dispatchRows[$branchId] ?? 0) + (int) ($salesmanReturnRows[$branchId] ?? 0));

                return [
                    'branch_id' => $branchId,
                    'branch' => $names[$branchId] ?? 'Unknown branch',
                    'batches' => $rows->count(),
                    'available_stock' => $currentStock,
                    'allocated_stock' => $allocatedStock,
                    'dispatched_quantity' => $dispatchedQuantity,
                    'turnover_pct' => $allocatedStock > 0 ? round(($dispatchedQuantity / $allocatedStock) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('dispatched_quantity')
            ->values()
            ->all();
    }

    private function categoryBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $catalogCounts = $this->baseCatalogQuery($filters, $to)
            ->selectRaw('catalog_category_id, COUNT(*) as total')
            ->groupBy('catalog_category_id')
            ->pluck('total', 'catalog_category_id');

        $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
            ->join('catalogs', 'catalogs.id', '=', 'catalog_dispatches.catalog_id')
            ->selectRaw('catalogs.catalog_category_id as category_id, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('catalogs.catalog_category_id')
            ->pluck('quantity', 'category_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->join('catalogs', 'catalogs.id', '=', 'opening_stocks.catalog_id')
            ->selectRaw('catalogs.catalog_category_id as category_id, SUM(opening_stocks.quantity) as quantity')
            ->groupBy('catalogs.catalog_category_id')
            ->pluck('quantity', 'category_id');

        $allocationRows = $this->baseAllocationQuery($filters, $from, $to)
            ->join('catalogs', 'catalogs.id', '=', 'catalog_allocations.catalog_id')
            ->selectRaw('catalogs.catalog_category_id as category_id, SUM(catalog_allocations.quantity) as quantity')
            ->groupBy('catalogs.catalog_category_id')
            ->pluck('quantity', 'category_id');

        $categoryIds = collect($catalogCounts->keys())
            ->merge($dispatchRows->keys())
            ->merge($openingRows->keys())
            ->unique();
        $validIds = $categoryIds->filter(fn ($id) => $id !== null && $id !== '');
        $names = CatalogCategory::query()->whereIn('id', $validIds)->pluck('name', 'id');

        return $categoryIds
            ->map(function ($categoryId) use ($names, $catalogCounts, $dispatchRows, $openingRows, $allocationRows) {
                $dispatchedQuantity = (int) ($dispatchRows[$categoryId] ?? 0)
                    + (int) ($openingRows[$categoryId] ?? 0);
                $allocatedQuantity = (int) ($allocationRows[$categoryId] ?? 0);

                return [
                    'category_id' => $categoryId !== '' ? $categoryId : null,
                    'category' => ! empty($categoryId) ? ($names[$categoryId] ?? 'Uncategorized') : 'Uncategorized',
                    'catalogs' => (int) ($catalogCounts[$categoryId] ?? 0),
                    'dispatched_quantity' => $dispatchedQuantity,
                    'allocated_quantity' => $allocatedQuantity,
                    'consumption_pct' => $allocatedQuantity > 0 ? round(($dispatchedQuantity / $allocatedQuantity) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('dispatched_quantity')
            ->values()
            ->all();
    }

    private function performanceRows(array $filters, Carbon $from, Carbon $to): Collection
    {
        $allocatedSums = $this->baseAllocationQuery($filters, $from, $to)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        if ($allocatedSums->isEmpty()) {
            return collect();
        }

        $catalogs = $this->baseCatalogQuery($filters, $to)
            ->whereIn('id', $allocatedSums->keys())
            ->with('category:id,name')
            ->get();

        if ($catalogs->isEmpty()) {
            return collect();
        }

        $dispatchSums = $this->baseDispatchQuery($filters, $from, $to)
            ->whereIn('catalog_id', $catalogs->pluck('id'))
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $openingSums = $this->baseOpeningStockQuery($filters, $from, $to)
            ->whereIn('catalog_id', $catalogs->pluck('id'))
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        return $catalogs
            ->map(function (Catalog $catalog) use ($allocatedSums, $dispatchSums, $openingSums) {
                $allocated = (int) ($allocatedSums[$catalog->id] ?? 0);
                $dispatched = (int) ($dispatchSums[$catalog->id] ?? 0)
                    + (int) ($openingSums[$catalog->id] ?? 0);

                return [
                    'catalog_id' => $catalog->id,
                    'name' => $catalog->name,
                    'code' => $catalog->code,
                    'category' => $catalog->category?->name,
                    'dispatched' => $dispatched,
                    'allocated' => $allocated,
                    'consumption_pct' => $allocated > 0 ? round(($dispatched / $allocated) * 100, 1) : 0.0,
                ];
            })
            ->values();
    }

    private function stockAlerts(array $filters, Carbon $asOf): array
    {
        $batches = $this->lowStockBatchQuery($filters, $asOf)
            ->with(['catalog:id,name,code', 'branch:id,name'])
            ->get();

        return $batches
            ->map(function (CatalogBatch $batch) {
                $total = $batch->available_stock + $batch->allocated_stock;
                $remainingPct = $total > 0 ? round(($batch->available_stock / $total) * 100, 1) : 0.0;

                return [
                    'batch_id' => $batch->id,
                    'catalog' => $batch->catalog?->name,
                    'catalog_code' => $batch->catalog?->code,
                    'branch' => $batch->branch?->name,
                    'available_stock' => (int) $batch->available_stock,
                    'allocated_stock' => (int) $batch->allocated_stock,
                    'remaining_pct' => $remainingPct,
                    'level' => $remainingPct <= (self::CRITICAL_STOCK_RATIO * 100) ? 'Critical' : 'Low',
                ];
            })
            ->sortBy('remaining_pct')
            ->take(self::LEADERBOARD_LIMIT)
            ->values()
            ->all();
    }
}
