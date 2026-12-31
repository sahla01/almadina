<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogStockReportRepositoryInterface;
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
use App\Models\StockMovement;
use App\Support\BranchAccess;
use App\Support\StockBalance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CatalogStockReportRepository implements CatalogStockReportRepositoryInterface
{
    private const WEEKLY_BUCKET_THRESHOLD_DAYS = 60;

    private const LEADERBOARD_LIMIT = 8;

    private const ALERT_LIMIT = 12;

    private const LOW_STOCK_RATIO = 0.2;

    private const CRITICAL_STOCK_RATIO = 0.1;

    private const AGING_THRESHOLD_DAYS = 90;

    private const STOCK_IN_TYPES = ['incoming', 'return'];

    private const STOCK_OUT_TYPES = ['outgoing', 'damage'];

    public function summary(array $filters): array
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        $batches = $this->positionRows($filters, $dateTo);

        return [
            'kpis' => $this->kpis($batches, $filters),
            'trend' => $this->trend($filters, $dateFrom, $dateTo),
            'movements' => $this->movementTotals($filters, $dateFrom, $dateTo),
            'branches' => $this->branchBreakdown(
                $batches,
                $filters,
                $dateFrom,
                $dateTo
            ),
            'categories' => $this->categoryBreakdown($batches),
            'aging' => $this->agingBreakdown($batches),
            'top_catalogs' => $this->topCatalogs($batches),
            'stock_alerts' => $this->stockAlerts($batches),
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $paginator = $this->baseBatchQuery($filters)
            ->with([
                'catalog:id,name,code,catalog_category_id',
                'catalog.category:id,name',
                'branch:id,name,code',
                'stock:id,stock_number',
                'stockMovements:id,catalog_batch_id,movement_type,quantity,created_at',
                'allocations:id,catalog_batch_id,quantity,consumed_quantity,returned_quantity,damaged_quantity',
            ])
            ->orderByRaw('CASE WHEN (available_stock + allocated_stock) = 0 THEN 0 ELSE (available_stock * 1.0 / (available_stock + allocated_stock)) END')
            ->orderBy('distribution_date')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (CatalogBatch $batch) => $this->transformLine($batch, $dateTo));

        return $paginator;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function positionRows(array $filters, Carbon $asOf): Collection
    {
        $batches = $this->baseBatchQuery($filters)
            ->with([
                'catalog:id,name,code,catalog_category_id',
                'catalog.category:id,name',
                'branch:id,name,code',
                'stockMovements:id,catalog_batch_id,movement_type,quantity,created_at',
                'allocations:id,catalog_batch_id,quantity,consumed_quantity,returned_quantity,damaged_quantity',
            ])
            ->get([
                'id',
                'catalog_id',
                'branch_id',
                'batch_number',
                'available_stock',
                'allocated_stock',
                'distribution_date',
            ]);

        return $batches->map(function (CatalogBatch $batch) use ($asOf) {
            $isOpeningReturn = str_starts_with((string) $batch->batch_number, 'OPENING-RETURN-')
                || $batch->notes === 'Customer opening stock return';
            $available = StockBalance::available($batch);
            $allocated = (int) $batch->allocated_stock;
            $godownStock = max(0, (int) $batch->available_stock - $allocated);
            $salesmenRemaining = $this->salesmenRemaining($batch);
            $currentStock = $godownStock + $salesmenRemaining;
            $onHand = $isOpeningReturn ? $currentStock : ($available + $allocated);
            $health = $this->classifyHealth($available, $allocated);
            $ageDays = $this->ageDays($batch->distribution_date, $asOf);
            $remainingPct = $onHand > 0 ? round(($available / $onHand) * 100, 1) : 0.0;

            return [
                'batch_id' => $batch->id,
                'catalog_id' => $batch->catalog_id,
                'catalog' => $batch->catalog?->name,
                'catalog_code' => $batch->catalog?->code,
                'category_id' => $batch->catalog?->catalog_category_id,
                'category' => $batch->catalog?->category?->name,
                'branch_id' => $batch->branch_id,
                'branch' => $batch->branch?->name,
                'batch_number' => $batch->batch_number,
                'current_stock' => $godownStock + $salesmenRemaining,
                'salesman_remaining' => $salesmenRemaining,
                'available_stock' => $available,
                'allocated_stock' => $allocated,
                'on_hand' => $onHand,
                'utilization_pct' => $onHand > 0 ? round(($allocated / $onHand) * 100, 1) : 0.0,
                'remaining_pct' => $remainingPct,
                'age_days' => $ageDays,
                'aging_bucket' => $this->agingBucket($ageDays),
                'health' => $health,
                'health_label' => $this->healthLabel($health),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return array<string, array{value: int|float}>
     */
    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return array<string, array{value: int|float}>
     */
    private function kpis(Collection $batches, array $filters): array
    {
        $onHand = (int) $batches->sum('on_hand');
        $available = (int) $batches->sum('available_stock');
        $allocated = (int) $batches->sum('allocated_stock');

        /*
         * Same formula as Catalog Details:
         *
         * Total stock = sum of actual batch available_stock
         * Godown stock = total stock - total allocated
         */
        $totalStock = (int) $this->baseBatchQuery($filters)
            ->sum('available_stock');

        $totalAllocated = (int) $this->baseBatchQuery($filters)
            ->sum('allocated_stock');

        $godownStock = max(
            0,
            $totalStock - $totalAllocated
        );

        /*
         * Same formula as Catalog Details:
         *
         * Salesman remaining =
         * allocated - consumed - returned
         *
         * Group by salesman first, exactly like Catalog Details.
         */
        $batchIds = $this->baseBatchQuery($filters)->select('id');

        $salesmenRemaining = CatalogAllocation::query()
            ->whereIn('catalog_batch_id', $batchIds)
            ->get([
                'salesman_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ])
            ->groupBy('salesman_id')
            ->sum(function (Collection $rows): int {
                $allocated = (int) $rows->sum('quantity');
                $consumed = (int) $rows->sum('consumed_quantity');
                $returned = (int) $rows->sum('returned_quantity');
                $damaged = (int) $rows->sum('damaged_quantity');

                return max(0, $allocated - $consumed - $returned - $damaged);
            });

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $damageQuery = CustomerCatalogDamage::query();
        if (! empty($filters['catalog_id'])) {
            $damageQuery->where('catalog_id', $filters['catalog_id']);
        } elseif (! empty($filters['catalog_category_id'])) {
            $damageQuery->whereIn('catalog_id', Catalog::query()
                ->where('catalog_category_id', $filters['catalog_category_id'])
                ->select('id'));
        }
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
        if (! empty($filters['date_from']) && ! empty($filters['date_to'])) {
            $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
            $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
            $damageQuery->whereBetween('reported_at', [$dateFrom, $dateTo]);
        }
        $damagedQuantity = (int) $damageQuery->sum('quantity');

        $customerReturnQuery = CustomerCatalogReturn::query();
        if (! empty($filters['catalog_id'])) {
            $customerReturnQuery->where('catalog_id', $filters['catalog_id']);
        } elseif (! empty($filters['catalog_category_id'])) {
            $customerReturnQuery->whereIn('catalog_id', Catalog::query()
                ->where('catalog_category_id', $filters['catalog_category_id'])
                ->select('id'));
        }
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
        if (! empty($filters['date_from']) && ! empty($filters['date_to'])) {
            $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
            $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
            $customerReturnQuery->whereBetween('returned_at', [$dateFrom, $dateTo]);
        }
        $customerReturned = (int) $customerReturnQuery->sum('quantity');

        $salesmanReturnQuery = SalesmanCatalogReturn::query();
        if (! empty($filters['catalog_id'])) {
            $salesmanReturnQuery->where('catalog_id', $filters['catalog_id']);
        } elseif (! empty($filters['catalog_category_id'])) {
            $salesmanReturnQuery->whereIn('catalog_id', Catalog::query()
                ->where('catalog_category_id', $filters['catalog_category_id'])
                ->select('id'));
        }
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $salesmanReturnQuery->where(function ($query) use ($branchId) {
                $query->whereHas('batch', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhereHas('salesman', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId));
            });
        }
        if (! empty($filters['date_from']) && ! empty($filters['date_to'])) {
            $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
            $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
            $salesmanReturnQuery->whereBetween('returned_at', [$dateFrom, $dateTo]);
        }
        $salesmanReturned = (int) $salesmanReturnQuery->sum('quantity');

        $currentStock = $godownStock + (int) $salesmenRemaining;
        $totalReturned = $customerReturned + $salesmanReturned;
        $dispatched = $this->calculateDispatched($filters);

        $movFrom = ! empty($filters['date_from']) ? Carbon::parse($filters['date_from'])->startOfDay() : now()->startOfMonth();
        $movTo = ! empty($filters['date_to']) ? Carbon::parse($filters['date_to'])->endOfDay() : now()->endOfDay();
        $movementRows = $this->baseMovementQuery($filters, $movFrom, $movTo)
            ->selectRaw('movement_type, SUM(quantity) as total')
            ->groupBy('movement_type')
            ->pluck('total', 'movement_type');
        $transferred = (int) ($movementRows['transfer'] ?? 0);

        return [
            'on_hand' => ['value' => $onHand],
            'available_stock' => ['value' => $available + $salesmanReturned],
            'current_stock' => ['value' => $currentStock],
            'allocated_stock' => ['value' => $allocated],
            'godown_stock' => ['value' => $godownStock],
            'salesman_remaining' => ['value' => (int) $salesmenRemaining],
            'returned' => ['value' => $totalReturned],
            'customer_returned' => ['value' => $customerReturned],
            'salesman_returned' => ['value' => $salesmanReturned],
            'damaged' => ['value' => $damagedQuantity],
            'dispatched' => ['value' => $dispatched],
            'transferred' => ['value' => $transferred],
            'utilization_pct' => [
                'value' => $onHand > 0
                    ? round(($allocated / $onHand) * 100, 1)
                    : 0.0,
            ],
            'catalogs_tracked' => [
                'value' => $batches->pluck('catalog_id')->filter()->unique()->count(),
            ],
            'out_of_stock' => [
                'value' => $batches->where('health', 'out')->count(),
            ],
            'low_stock_lines' => [
                'value' => $batches->whereIn('health', ['low', 'critical'])->count(),
            ],
            'aging_stock' => [
                'value' => (int) $batches->where('aging_bucket', '90+')->sum('on_hand'),
            ],
        ];
    }

    private function calculateDispatched(array $filters): int
    {
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $catalogId = ! empty($filters['catalog_id']) ? (int) $filters['catalog_id'] : null;
        $catalogCategoryId = ! empty($filters['catalog_category_id']) ? (int) $filters['catalog_category_id'] : null;

        $dispatchQuery = CatalogDispatch::query();
        if ($catalogId) {
            $dispatchQuery->where('catalog_id', $catalogId);
        } elseif ($catalogCategoryId) {
            $dispatchQuery->whereIn('catalog_id', Catalog::query()->where('catalog_category_id', $catalogCategoryId)->select('id'));
        }
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $dispatchQuery->where(function ($query) use ($branchId) {
                $query->whereHas('batch', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId))
                    ->orWhereHas('customer', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId));
            });
        }
        $dispatches = $dispatchQuery
            ->selectRaw('customer_id, catalog_id, SUM(quantity) as quantity')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        $openingQuery = OpeningStock::query();
        if ($catalogId) {
            $openingQuery->where('catalog_id', $catalogId);
        } elseif ($catalogCategoryId) {
            $openingQuery->whereIn('catalog_id', Catalog::query()->where('catalog_category_id', $catalogCategoryId)->select('id'));
        }
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $openingQuery->whereHas('customer', fn ($q) => BranchAccess::constrain($q, 'branch_id', $branchId));
        }
        $openingStocks = $openingQuery
            ->selectRaw('customer_id, catalog_id, SUM(quantity) as quantity')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        $pairs = [];
        foreach ($dispatches as $d) {
            $key = "{$d->customer_id}_{$d->catalog_id}";
            $pairs[$key] = [
                'dispatch' => (int) $d->quantity,
                'opening' => 0,
            ];
        }
        foreach ($openingStocks as $o) {
            $key = "{$o->customer_id}_{$o->catalog_id}";
            if (! isset($pairs[$key])) {
                $pairs[$key] = ['dispatch' => 0, 'opening' => (int) $o->quantity];
            } else {
                $pairs[$key]['opening'] = (int) $o->quantity;
            }
        }

        $totalDispatched = 0;
        foreach ($pairs as $key => $data) {
            $totalDispatched += ($data['dispatch'] + $data['opening']);
        }

        return $totalDispatched;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return list<array<string, mixed>>
     */
    private function branchBreakdown(
        Collection $batches,
        array $filters,
        Carbon $dateFrom,
        Carbon $dateTo
    ): array {
        $names = Branch::query()
            ->whereIn(
                'id',
                $batches->pluck('branch_id')->filter()->unique()
            )
            ->pluck('name', 'id');

        $dispatchedByBranch = StockMovement::query()
            ->join(
                'catalog_batches',
                'catalog_batches.id',
                '=',
                'stock_movements.catalog_batch_id'
            )
            ->whereBetween('stock_movements.created_at', [$dateFrom, $dateTo])
            ->where('stock_movements.movement_type', 'outgoing')
            ->whereIn(
                'stock_movements.catalog_batch_id',
                $this->baseBatchQuery($filters)->select('id')
            )
            ->selectRaw('
            catalog_batches.branch_id,
            SUM(stock_movements.quantity) as dispatched_quantity
        ')
            ->groupBy('catalog_batches.branch_id')
            ->pluck('dispatched_quantity', 'branch_id');

        /*
         * Same calculation as Catalog Details.
         * Use the actual CatalogBatch available_stock and allocated_stock.
         */
        $godownByBranch = $this->baseBatchQuery($filters)
            ->selectRaw('
            branch_id,
            SUM(available_stock) as total_stock,
            SUM(allocated_stock) as total_allocated
        ')
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        return $batches
            ->groupBy('branch_id')
            ->map(function (Collection $group, $branchId) use (
                $names,
                $dispatchedByBranch,
                $godownByBranch
            ) {
                $onHand = (int) $group->sum('on_hand');
                $availableStock = (int) $group->sum('available_stock');
                $allocatedStock = (int) $group->sum('allocated_stock');

                /*
                 * EXACT Catalog Details formula:
                 *
                 * Godown Stock = Total Stock - Total Allocated
                 */
                $stock = $godownByBranch[$branchId] ?? null;

                $totalStock = (int) ($stock?->total_stock ?? 0);
                $totalAllocated = (int) ($stock?->total_allocated ?? 0);

                $godownStock = max(
                    0,
                    $totalStock - $totalAllocated
                );

                $salesmanRemaining = (int) $group->sum('salesman_remaining');
                $currentStock = (int) $group->sum('current_stock');

                $dispatchedQuantity = (int) (
                    $dispatchedByBranch[$branchId] ?? 0
                );

                $currentStockForUtilization = $availableStock + $dispatchedQuantity;

                $utilization = $currentStockForUtilization > 0
                    ? round(
                        ($dispatchedQuantity / $currentStockForUtilization) * 100,
                        1
                    )
                    : 0.0;

                return [
                    'branch_id' => $branchId,

                    'branch' => $names[$branchId]
                        ?? ($group->first()['branch'] ?? 'Unknown branch'),

                    'lines' => $group->count(),

                    'current_stock' => $currentStock,

                    'available_stock' => $availableStock,

                    'godown_stock' => $godownStock,

                    'salesman_remaining' => $salesmanRemaining,

                    'allocated_stock' => $allocatedStock,

                    'on_hand' => $onHand,

                    'dispatched_quantity' => $dispatchedQuantity,

                    'utilization_pct' => $utilization,

                    'out_of_stock' => $group
                        ->where('health', 'out')
                        ->count(),

                    'low_stock' => $group
                        ->whereIn('health', ['low', 'critical'])
                        ->count(),
                ];
            })
            ->sortByDesc('on_hand')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return list<array<string, mixed>>
     */
    private function categoryBreakdown(Collection $batches): array
    {
        $names = CatalogCategory::query()
            ->whereIn('id', $batches->pluck('category_id')->filter()->unique())
            ->pluck('name', 'id');

        return $batches
            ->groupBy(fn (array $row) => $row['category_id'] ?? 0)
            ->map(function (Collection $group, $categoryId) use ($names) {
                $categoryId = $categoryId ?: null;
                $currentStock = (int) $group->sum('current_stock');

                return [
                    'category_id' => $categoryId,
                    'category' => $categoryId !== null ? ($names[$categoryId] ?? 'Uncategorized') : 'Uncategorized',
                    'catalogs' => $group->pluck('catalog_id')->unique()->count(),
                    'available_stock' => (int) $group->sum('available_stock'),
                    'allocated_stock' => (int) $group->sum('allocated_stock'),
                    'current_stock' => $currentStock,
                    'on_hand' => $currentStock,
                ];
            })
            ->sortByDesc('on_hand')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return list<array{bucket: string, label: string, lines: int, quantity: int}>
     */
    private function agingBreakdown(Collection $batches): array
    {
        $order = ['0-30', '31-60', '61-90', '90+', 'undated'];
        $labels = [
            '0-30' => '0–30 days',
            '31-60' => '31–60 days',
            '61-90' => '61–90 days',
            '90+' => '90+ days',
            'undated' => 'No receipt date',
        ];

        return collect($order)
            ->map(function (string $bucket) use ($batches, $labels) {
                $group = $batches->where('aging_bucket', $bucket);

                return [
                    'bucket' => $bucket,
                    'label' => $labels[$bucket],
                    'lines' => $group->count(),
                    'quantity' => (int) $group->sum('on_hand'),
                ];
            })
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return list<array<string, mixed>>
     */
    private function topCatalogs(Collection $batches): array
    {
        return $batches
            ->groupBy('catalog_id')
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'catalog_id' => $first['catalog_id'],
                    'name' => $first['catalog'],
                    'code' => $first['catalog_code'],
                    'category' => $first['category'],
                    'available_stock' => (int) $group->sum('available_stock'),
                    'allocated_stock' => (int) $group->sum('allocated_stock'),
                    'on_hand' => (int) $group->sum('on_hand'),
                    'lines' => $group->count(),
                ];
            })
            ->sortByDesc('on_hand')
            ->take(self::LEADERBOARD_LIMIT)
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @return list<array<string, mixed>>
     */
    private function stockAlerts(Collection $batches): array
    {
        return $batches
            ->filter(function (array $row): bool {
                return in_array($row['health'], ['out', 'critical', 'low', 'fully_allocated'], true)
                    || (($row['age_days'] ?? null) !== null && $row['age_days'] >= self::AGING_THRESHOLD_DAYS && $row['on_hand'] > 0);
            })
            ->sortBy([
                fn (array $row) => match ($row['health']) {
                    'out' => 0,
                    'critical' => 1,
                    'low' => 2,
                    'fully_allocated' => 3,
                    default => 4,
                },
                fn (array $row) => $row['remaining_pct'],
                fn (array $row) => -1 * (int) ($row['age_days'] ?? 0),
            ])
            ->take(self::ALERT_LIMIT)
            ->map(fn (array $row) => [
                'batch_id' => $row['batch_id'],
                'catalog' => $row['catalog'],
                'catalog_code' => $row['catalog_code'],
                'branch' => $row['branch'],
                'batch_number' => $row['batch_number'],
                'available_stock' => $row['available_stock'],
                'allocated_stock' => $row['allocated_stock'],
                'on_hand' => $row['on_hand'],
                'remaining_pct' => $row['remaining_pct'],
                'age_days' => $row['age_days'],
                'level' => $row['health_label'],
                'health' => $row['health'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{incoming: int, outgoing: int, transferred: int, damaged: int, returned: int}
     */
    private function movementTotals(array $filters, Carbon $from, Carbon $to): array
    {
        $rows = $this->baseMovementQuery($filters, $from, $to)
            ->selectRaw('movement_type, SUM(quantity) as total')
            ->groupBy('movement_type')
            ->pluck('total', 'movement_type');

        return [
            'incoming' => (int) ($rows['incoming'] ?? 0),
            'outgoing' => $this->calculateDispatched($filters),
            'transferred' => (int) ($rows['transfer'] ?? 0),
            'damaged' => (int) ($rows['damage'] ?? 0),
            'returned' => (int) ($rows['return'] ?? 0),
        ];
    }

    /**
     * @return array{labels: list<string>, incoming: list<int>, outgoing: list<int>}
     */
    private function trend(array $filters, Carbon $from, Carbon $to): array
    {
        $weekly = $from->diffInDays($to) > self::WEEKLY_BUCKET_THRESHOLD_DAYS;
        $labels = [];
        $buckets = [];

        if ($weekly) {
            $cursor = $from->copy()->startOfWeek();
            $end = $to->copy()->startOfWeek();

            while ($cursor->lte($end)) {
                $key = $cursor->format('o-\WW');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['incoming' => 0, 'outgoing' => 0];
                $cursor->addWeek();
            }
        } else {
            $cursor = $from->copy()->startOfDay();
            $end = $to->copy()->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['incoming' => 0, 'outgoing' => 0];
                $cursor->addDay();
            }
        }

        $movements = $this->baseMovementQuery($filters, $from, $to)
            ->get(['movement_type', 'quantity', 'created_at']);

        foreach ($movements as $movement) {
            $occurred = $movement->created_at?->copy();

            if (! $occurred) {
                continue;
            }

            $key = $weekly ? $occurred->startOfWeek()->format('o-\WW') : $occurred->format('Y-m-d');

            if (! isset($buckets[$key])) {
                continue;
            }

            if (in_array($movement->movement_type, self::STOCK_IN_TYPES, true)) {
                $buckets[$key]['incoming'] += (int) $movement->quantity;
            }

            if (in_array($movement->movement_type, self::STOCK_OUT_TYPES, true)) {
                $buckets[$key]['outgoing'] += (int) $movement->quantity;
            }
        }

        return [
            'labels' => $labels,
            'incoming' => array_values(array_column($buckets, 'incoming')),
            'outgoing' => array_values(array_column($buckets, 'outgoing')),
        ];
    }

    /**
     * @return Builder<CatalogBatch>
     */
    private function baseBatchQuery(array $filters): Builder
    {
        $query = CatalogBatch::query()
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->when(! empty($filters['catalog_category_id']), function (Builder $q) use ($filters): void {
                $q->whereIn('catalog_id', Catalog::query()
                    ->where('catalog_category_id', $filters['catalog_category_id'])
                    ->select('id'));
            });

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        $this->applyHealthFilter($query, $filters);

        return $query;
    }

    /**
     * @return Builder<StockMovement>
     */
    private function baseMovementQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $batchIds = $this->baseBatchQuery($filters)->select('id');

        return StockMovement::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('catalog_batch_id', $batchIds)
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']));
    }

    /**
     * @param  Builder<CatalogBatch>  $query
     */
    private function applyHealthFilter(Builder $query, array $filters): void
    {
        $health = $filters['health'] ?? 'all';

        match ($health) {
            'out' => $query->where('available_stock', 0)->where('allocated_stock', 0),
            'fully_allocated' => $query->where('available_stock', 0)->where('allocated_stock', '>', 0),
            'critical' => $query
                ->where('available_stock', '>', 0)
                ->whereRaw('(available_stock + allocated_stock) > 0')
                ->whereRaw('available_stock <= ? * (available_stock + allocated_stock)', [self::CRITICAL_STOCK_RATIO]),
            'low' => $query
                ->whereRaw('(available_stock + allocated_stock) > 0')
                ->whereRaw('available_stock <= ? * (available_stock + allocated_stock)', [self::LOW_STOCK_RATIO])
                ->whereRaw('available_stock > ? * (available_stock + allocated_stock)', [self::CRITICAL_STOCK_RATIO]),
            'healthy' => $query->whereRaw('available_stock > ? * (available_stock + allocated_stock)', [self::LOW_STOCK_RATIO]),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function transformLine(CatalogBatch $batch, Carbon $asOf): array
    {
        $isOpeningReturn = str_starts_with((string) $batch->batch_number, 'OPENING-RETURN-')
            || $batch->notes === 'Customer opening stock return';
        $available = StockBalance::available($batch);
        $allocated = (int) $batch->allocated_stock;
        $health = $this->classifyHealth($available, $allocated);
        $ageDays = $this->ageDays($batch->distribution_date, $asOf);

        $godownStock = max(0, (int) $batch->available_stock - (int) $batch->allocated_stock);
        $salesmenRemaining = $this->salesmenRemaining($batch);

        $currentStock = $godownStock + $salesmenRemaining;
        $onHand = $isOpeningReturn ? $currentStock : ($available + $allocated);

        return [
            'id' => $batch->id,
            'catalog' => $batch->catalog?->name,
            'catalog_code' => $batch->catalog?->code,
            'category' => $batch->catalog?->category?->name,
            'branch' => $batch->branch?->name,
            'branch_code' => $batch->branch?->code,
            'batch_number' => $batch->batch_number,
            'stock_number' => $batch->stock?->stock_number,
            'distribution_date' => optional($batch->distribution_date)->format('Y-m-d'),
            'current_stock' => $currentStock,
            'available_stock' => $available,
            'godown_stock' => $godownStock,
            'allocated_stock' => $allocated,
            'on_hand' => $onHand,
            'utilization_pct' => $onHand > 0 ? round(($allocated / $onHand) * 100, 1) : null,
            'age_days' => $ageDays,
            'health' => $health,
            'health_label' => $this->healthLabel($health),
        ];
    }

    private function salesmenRemaining(CatalogBatch $batch): int
    {
        $allocations = $batch->relationLoaded('allocations')
            ? $batch->allocations
            : $batch->allocations()->get([
                'id',
                'catalog_batch_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ]);

        return (int) $allocations->sum(function ($allocation): int {
            return max(
                0,
                (int) $allocation->quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->returned_quantity
                    - (int) $allocation->damaged_quantity
            );
        });
    }

    private function classifyHealth(int $available, int $allocated): string
    {
        $onHand = $available + $allocated;

        if ($available === 0 && $allocated === 0) {
            return 'out';
        }

        if ($available === 0) {
            return 'fully_allocated';
        }

        $remaining = $onHand > 0 ? $available / $onHand : 0;

        if ($remaining <= self::CRITICAL_STOCK_RATIO) {
            return 'critical';
        }

        if ($remaining <= self::LOW_STOCK_RATIO) {
            return 'low';
        }

        return 'healthy';
    }

    private function healthLabel(string $health): string
    {
        return match ($health) {
            'out' => 'Out of stock',
            'fully_allocated' => 'Fully allocated',
            'critical' => 'Critical',
            'low' => 'Low',
            default => 'Healthy',
        };
    }

    private function ageDays(mixed $distributionDate, Carbon $asOf): ?int
    {
        if (! $distributionDate) {
            return null;
        }

        $received = Carbon::parse($distributionDate)->startOfDay();
        $days = (int) $received->diffInDays($asOf->copy()->startOfDay());

        return max(0, $days);
    }

    private function agingBucket(?int $ageDays): string
    {
        if ($ageDays === null) {
            return 'undated';
        }

        return match (true) {
            $ageDays <= 30 => '0-30',
            $ageDays <= 60 => '31-60',
            $ageDays <= 90 => '61-90',
            default => '90+',
        };
    }
}
