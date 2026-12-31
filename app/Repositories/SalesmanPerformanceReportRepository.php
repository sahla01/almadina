<?php

namespace App\Repositories;

use App\Contracts\Repositories\SalesmanPerformanceReportRepositoryInterface;
use App\Models\Branch;
use App\Models\CatalogDispatch;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\Visit;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SalesmanPerformanceReportRepository implements SalesmanPerformanceReportRepositoryInterface
{
    private const WEEKLY_BUCKET_THRESHOLD_DAYS = 60;

    private const LEADERBOARD_LIMIT = 8;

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
            'top_performers' => $performance->sortByDesc('achievement_pct')->take(self::LEADERBOARD_LIMIT)->values()->all(),
            'needs_attention' => $performance->sortBy('achievement_pct')->take(self::LEADERBOARD_LIMIT)->values()->all(),
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $paginator = $this->baseSalesmanQuery($filters, $dateTo)
            ->with(['user:id,name', 'branch:id,name'])
            ->withCount(['visits as visits_count' => fn (Builder $q) => $q->whereBetween('visit_date', [$dateFrom, $dateTo])
                ->when(! empty($filters['catalog_id']), function ($vq) use ($filters) {
                    $vq->where(function ($sub) use ($filters) {
                        $sub->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                            ->orWhereHas('customer', function ($cq) use ($filters) {
                                $cq->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                                    ->orWhereHas('openingStocks', fn ($oq) => $oq->where('opening_stocks.catalog_id', $filters['catalog_id']));
                            });
                    });
                })])
            ->withCount('customers')
            ->orderByDesc('visits_count')
            ->paginate($perPage, ['*'], 'page', $page);

        $ids = $paginator->getCollection()->pluck('id');

        $dispatchSums = CatalogDispatch::query()
            ->whereIn('salesman_id', $ids)
            ->whereBetween('dispatched_at', [$dateFrom, $dateTo])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
            ->selectRaw('salesman_id, SUM(quantity) as quantity')
            ->groupBy('salesman_id')
            ->pluck('quantity', 'salesman_id');

        $openingRows = OpeningStock::query()
            ->whereBetween('added_at', [$dateFrom, $dateTo])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', $filters['catalog_id']))
            ->where(function (Builder $q) use ($ids) {
                $q->whereHas('customer', fn ($cq) => $cq->whereIn('last_entry_salesman_id', $ids)->orWhere(fn ($sq) => $sq->whereNull('last_entry_salesman_id')->whereIn('salesman_id', $ids)))
                    ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->whereIn('id', $ids));
            })
            ->with(['customer:id,salesman_id,last_entry_salesman_id', 'addedBy.salesman:id,user_id'])
            ->get();
        $openingSums = [];
        foreach ($openingRows as $os) {
            $sid = $os->addedBy?->salesman?->id ?? $os->customer?->last_entry_salesman_id ?? $os->customer?->salesman_id;
            if ($sid && $ids->contains($sid)) {
                $openingSums[$sid] = ($openingSums[$sid] ?? 0) + (int) $os->quantity;
            }
        }

        $customerReturnSums = $this->baseReturnQuery($filters, $dateFrom, $dateTo)
            ->whereIn('salesman_id', $ids)
            ->selectRaw('salesman_id, SUM(quantity) as quantity')
            ->groupBy('salesman_id')
            ->pluck('quantity', 'salesman_id');

        $godownReturnSums = $this->baseSalesmanReturnQuery($filters, $dateFrom, $dateTo)
            ->whereIn('salesman_id', $ids)
            ->selectRaw('salesman_id, SUM(quantity) as quantity')
            ->groupBy('salesman_id')
            ->pluck('quantity', 'salesman_id');

        $damageRows = $this->baseDamageQuery($filters, $dateFrom, $dateTo)
            ->where(function (Builder $query) use ($ids) {
                $query->whereIn('salesman_id', $ids)
                    ->orWhere(function (Builder $fallback) use ($ids) {
                        $fallback->whereNull('salesman_id')
                            ->whereHas('customer', fn (Builder $customer) => $customer
                                ->whereIn('last_entry_salesman_id', $ids)
                                ->orWhere(fn (Builder $nested) => $nested
                                    ->whereNull('last_entry_salesman_id')
                                    ->whereIn('salesman_id', $ids)));
                    });
            })
            ->with('customer:id,salesman_id,last_entry_salesman_id')
            ->get()
            ->groupBy(fn (CustomerCatalogDamage $damage) => $damage->salesman_id
                ?? $damage->customer?->last_entry_salesman_id
                ?? $damage->customer?->salesman_id);

        $damageSums = $damageRows->map(fn ($rows) => [
            'damaged_quantity' => (int) $rows->where('type', 'damaged')->sum('quantity'),
            'lost_quantity' => (int) $rows->where('type', 'lost')->sum('quantity'),
        ]);

        $paginator->getCollection()->transform(function (Salesman $salesman) use ($dispatchSums, $openingSums, $customerReturnSums, $godownReturnSums, $damageSums) {
            $dispatchedQuantity = (int) ($dispatchSums[$salesman->id] ?? 0)
                + (int) ($openingSums[$salesman->id] ?? 0);
            $damage = $damageSums->get($salesman->id, []);

            return [
                'id' => $salesman->id,
                'employee_code' => $salesman->employee_code,
                'name' => $salesman->user?->name,
                'branch' => $salesman->branch?->name,
                'is_active' => (bool) $salesman->is_active,
                'visits_count' => (int) $salesman->visits_count,
                'target_visits' => (int) $salesman->target_visits,
                'visit_achievement_pct' => $salesman->target_visits > 0
                    ? round(($salesman->visits_count / $salesman->target_visits) * 100, 1)
                    : null,
                'dispatched_quantity' => $dispatchedQuantity,
                'target_catalogs' => (int) $salesman->target_catalogs,
                'catalog_achievement_pct' => $salesman->target_catalogs > 0
                    ? round(($dispatchedQuantity / $salesman->target_catalogs) * 100, 1)
                    : null,
                'customer_returned_quantity' => (int) ($customerReturnSums[$salesman->id] ?? 0),
                'godown_returned_quantity' => (int) ($godownReturnSums[$salesman->id] ?? 0),
                'damaged_quantity' => (int) ($damage['damaged_quantity'] ?? 0),
                'lost_quantity' => (int) ($damage['lost_quantity'] ?? 0),
                'customers_count' => (int) $salesman->customers_count,
            ];
        });

        return $paginator;
    }

    private function baseSalesmanQuery(array $filters, ?Carbon $asOf = null): Builder
    {
        $query = Salesman::query()
            ->when(
                $asOf,
                fn (Builder $q) => $q->where('created_at', '<=', $asOf)
            )
            ->when(
                ! empty($filters['status']) && $filters['status'] !== 'all',
                fn (Builder $q) => $q->where(
                    'is_active',
                    $filters['status'] === 'active'
                )
            )
            ->when(
                ! empty($filters['salesman_id']),
                fn (Builder $q) => $q->where(
                    'id',
                    (int) $filters['salesman_id']
                )
            );

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id'])
                ? (int) $filters['branch_id']
                : null,
        );

        return $query;
    }

    private function applySalesmanFilters(Builder $query, array $filters): Builder
    {
        $query->when(
            ! empty($filters['status']) && $filters['status'] !== 'all',
            fn (Builder $q) => $q->where(
                'is_active',
                $filters['status'] === 'active'
            )
        );

        $query->when(
            ! empty($filters['salesman_id']),
            fn (Builder $q) => $q->where(
                'id',
                (int) $filters['salesman_id']
            )
        );

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id'])
                ? (int) $filters['branch_id']
                : null,
        );

        return $query;
    }

    private function baseVisitQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return Visit::query()
            ->whereBetween('visit_date', [$from, $to])
            ->whereHas('salesman', fn (Builder $q) => $this->applySalesmanFilters($q, $filters))
            ->when(! empty($filters['catalog_id']), function ($q) use ($filters) {
                $q->where(function ($sub) use ($filters) {
                    $sub->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                        ->orWhereHas('customer', function ($cq) use ($filters) {
                            $cq->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                                ->orWhereHas('openingStocks', fn ($oq) => $oq->where('opening_stocks.catalog_id', $filters['catalog_id']));
                        });
                });
            });
    }

    private function baseDispatchQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$from, $to])
            ->whereHas('salesman', fn (Builder $q) => $this->applySalesmanFilters($q, $filters))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']));
    }

    private function baseReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CustomerCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->whereHas('salesman', fn (Builder $q) => $this->applySalesmanFilters($q, $filters))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('customer_catalog_returns.catalog_id', $filters['catalog_id']));
    }

    private function baseDamageQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CustomerCatalogDamage::query()
            ->whereNotNull('customer_id')
            ->whereBetween('reported_at', [$from, $to])
            ->where(function (Builder $query) use ($filters) {
                $query->whereHas('salesman', fn (Builder $salesman) => $this->applySalesmanFilters($salesman, $filters))
                    ->orWhere(function (Builder $fallback) use ($filters) {
                        $fallback->whereNull('salesman_id')
                            ->whereHas('customer', function (Builder $customer) use ($filters) {
                                $customer->whereHas('lastEntrySalesman', fn (Builder $salesman) => $this->applySalesmanFilters($salesman, $filters))
                                    ->orWhere(function (Builder $nested) use ($filters) {
                                        $nested->whereNull('last_entry_salesman_id')
                                            ->whereHas('salesman', fn (Builder $salesman) => $this->applySalesmanFilters($salesman, $filters));
                                    });
                            });
                    });
            })
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('customer_catalog_damages.catalog_id', $filters['catalog_id']));
    }

    private function baseSalesmanReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return SalesmanCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->whereHas('salesman', fn (Builder $q) => $this->applySalesmanFilters($q, $filters))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('salesman_catalog_returns.catalog_id', $filters['catalog_id']));
    }

    private function baseOpeningStockQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = OpeningStock::query()
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', $filters['catalog_id']));

        if (! empty($filters['salesman_id'])) {
            $salesman = Salesman::query()->find($filters['salesman_id']);
            $userId = $salesman?->user_id;

            $query->where(function (Builder $sub) use ($filters, $userId) {
                if ($userId) {
                    $sub->where('opening_stocks.added_by', $userId);
                }
                $sub->orWhere(function (Builder $fallback) use ($filters) {
                    $fallback->whereNull('opening_stocks.added_by')
                        ->whereHas('customer', function (Builder $cq) use ($filters) {
                            $cq->where('last_entry_salesman_id', $filters['salesman_id'])
                                ->orWhere(function (Builder $nested) use ($filters) {
                                    $nested->whereNull('last_entry_salesman_id')
                                        ->where('salesman_id', $filters['salesman_id']);
                                });
                        });
                });
            });
        } else {
            $query->where(function (Builder $sub) use ($filters) {
                $sub->whereHas('customer', function (Builder $cq) use ($filters) {
                    $cq->where(function (Builder $cq2) use ($filters) {
                        $cq2->whereHas('lastEntrySalesman', fn (Builder $sq) => $this->applySalesmanFilters($sq, $filters))
                            ->orWhere(function (Builder $nested) use ($filters) {
                                $nested->whereNull('last_entry_salesman_id')
                                    ->whereHas('salesman', fn (Builder $sq) => $this->applySalesmanFilters($sq, $filters));
                            });
                    });
                })->orWhereHas('addedBy.salesman', function (Builder $sq) use ($filters) {
                    $this->applySalesmanFilters($sq, $filters);
                });
            });
        }

        BranchAccess::constrainRelation(
            $query,
            'customer',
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
            'total_salesmen' => $this->metric($current['total_salesmen'], $previous['total_salesmen']),
            'total_visits' => $this->metric($current['total_visits'], $previous['total_visits']),
            'avg_visits_per_salesman' => $this->metric($current['avg_visits_per_salesman'], $previous['avg_visits_per_salesman']),
            'visit_achievement_pct' => $this->metric($current['visit_achievement_pct'], $previous['visit_achievement_pct']),
            'dispatched_quantity' => $this->metric($current['dispatched_quantity'], $previous['dispatched_quantity']),
            'customer_returned_quantity' => $this->metric($current['customer_returned_quantity'], $previous['customer_returned_quantity']),
            'godown_returned_quantity' => $this->metric($current['godown_returned_quantity'], $previous['godown_returned_quantity']),
            'damaged_quantity' => $this->metric($current['damaged_quantity'], $previous['damaged_quantity']),
            'lost_quantity' => $this->metric($current['lost_quantity'], $previous['lost_quantity']),
            'catalog_achievement_pct' => $this->metric($current['catalog_achievement_pct'], $previous['catalog_achievement_pct']),
        ];
    }

    private function kpiValues(array $filters, Carbon $from, Carbon $to): array
    {
        $totalSalesmen = $this->baseSalesmanQuery($filters, $to)->count();
        $totalVisits = $this->baseVisitQuery($filters, $from, $to)->count();
        $dispatchedQuantity = (int) $this->baseDispatchQuery($filters, $from, $to)->sum('quantity')
            + (int) $this->baseOpeningStockQuery($filters, $from, $to)->sum('quantity');
        $customerReturnedQuantity = (int) $this->baseReturnQuery($filters, $from, $to)->sum('quantity');
        $godownReturnedQuantity = (int) $this->baseSalesmanReturnQuery($filters, $from, $to)->sum('quantity');
        $damagedQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'damaged')
            ->sum('quantity');
        $lostQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'lost')
            ->sum('quantity');

        $visitAchievement = $this->targetAchievement($filters, $from, $to, 'target_visits', Visit::class, 'visit_date');
        $catalogAchievement = $this->targetAchievement($filters, $from, $to, 'target_catalogs', CatalogDispatch::class, 'dispatched_at', 'quantity');

        return [
            'total_salesmen' => $totalSalesmen,
            'total_visits' => $totalVisits,
            'avg_visits_per_salesman' => $totalSalesmen > 0 ? round($totalVisits / $totalSalesmen, 1) : 0.0,
            'visit_achievement_pct' => $visitAchievement['pct'],
            'dispatched_quantity' => $dispatchedQuantity,
            'customer_returned_quantity' => $customerReturnedQuantity,
            'godown_returned_quantity' => $godownReturnedQuantity,
            'damaged_quantity' => $damagedQuantity,
            'lost_quantity' => $lostQuantity,
            'catalog_achievement_pct' => $catalogAchievement['pct'],
        ];
    }

    /**
     * Compares actual activity against the sum of salesman targets for a given metric.
     */
    private function targetAchievement(array $filters, Carbon $from, Carbon $to, string $targetColumn, string $model, string $dateColumn, ?string $sumColumn = null): array
    {
        $targets = $this->baseSalesmanQuery($filters, $to)->where($targetColumn, '>', 0)->pluck($targetColumn, 'id');

        if ($targets->isEmpty()) {
            return ['achieved' => 0, 'target' => 0, 'pct' => 0.0];
        }

        $query = $model::query()
            ->whereIn('salesman_id', $targets->keys())
            ->whereBetween($dateColumn, [$from, $to])
            ->when(! empty($filters['catalog_id']), function ($q) use ($filters, $model) {
                if ($model === CatalogDispatch::class) {
                    $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']);
                }
            });
        $achieved = $sumColumn ? (int) $query->sum($sumColumn) : $query->count();
        if ($model === CatalogDispatch::class && $sumColumn === 'quantity') {
            $openingRows = OpeningStock::query()
                ->whereBetween('added_at', [$from, $to])
                ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', $filters['catalog_id']))
                ->where(function (Builder $q) use ($targets) {
                    $ids = $targets->keys();
                    $q->whereHas('customer', fn ($cq) => $cq->whereIn('last_entry_salesman_id', $ids)->orWhere(fn ($sq) => $sq->whereNull('last_entry_salesman_id')->whereIn('salesman_id', $ids)))
                        ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->whereIn('id', $ids));
                })
                ->with(['customer:id,salesman_id,last_entry_salesman_id', 'addedBy.salesman:id,user_id'])
                ->get();
            $openingSums = [];
            foreach ($openingRows as $os) {
                $sid = $os->addedBy?->salesman?->id ?? $os->customer?->last_entry_salesman_id ?? $os->customer?->salesman_id;
                if ($sid && $targets->has($sid)) {
                    $openingSums[$sid] = ($openingSums[$sid] ?? 0) + (int) $os->quantity;
                }
            }
            $opening = array_sum($openingSums);
            $achieved = $achieved + $opening;
        }
        $target = (int) $targets->sum();

        return [
            'achieved' => $achieved,
            'target' => $target,
            'pct' => $target > 0 ? round(($achieved / $target) * 100, 1) : 0.0,
        ];
    }

    private function metric(float $current, float $previous): array
    {
        $delta = null;

        if ($previous > 0) {
            $delta = round((($current - $previous) / $previous) * 100, 1);
        } elseif ($current > 0) {
            $delta = 100.0;
        }

        return [
            'value' => $current,
            'delta_pct' => $delta,
            'up' => $delta === null || $delta >= 0,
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
                $buckets[$key] = ['visits' => 0, 'dispatched_quantity' => 0];
                $cursor->addWeek();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(visit_date, 3) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(dispatched_at, 3) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(added_at, 3) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        } else {
            $cursor = $from->copy()->startOfDay();
            $end = $to->copy()->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['visits' => 0, 'dispatched_quantity' => 0];
                $cursor->addDay();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('DATE(visit_date) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('DATE(dispatched_at) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('DATE(added_at) as bucket, SUM(quantity) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        }

        foreach ($buckets as $key => &$bucket) {
            $bucket['visits'] = (int) ($visitRows[$key] ?? 0);
            $bucket['dispatched_quantity'] = (int) ($dispatchRows[$key] ?? 0)
                + (int) ($openingRows[$key] ?? 0);
        }
        unset($bucket);

        return [
            'labels' => $labels,
            'visits' => array_values(array_column($buckets, 'visits')),
            'dispatched_quantity' => array_values(array_column($buckets, 'dispatched_quantity')),
        ];
    }

    private function branchBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $salesmenRows = $this->baseSalesmanQuery($filters, $to)
            ->selectRaw('branch_id, COUNT(*) as total, SUM(target_visits) as target_visits')
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $visitRows = $this->baseVisitQuery($filters, $from, $to)
            ->join('salesmen', 'salesmen.id', '=', 'visits.salesman_id')
            ->selectRaw('salesmen.branch_id as branch_id, COUNT(*) as total')
            ->groupBy('salesmen.branch_id')
            ->pluck('total', 'branch_id');

        $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
            ->join('salesmen', 'salesmen.id', '=', 'catalog_dispatches.salesman_id')
            ->selectRaw('salesmen.branch_id as branch_id, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('salesmen.branch_id')
            ->pluck('quantity', 'branch_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'opening_stocks.customer_id')
            ->selectRaw('customers.branch_id as branch_id, SUM(opening_stocks.quantity) as quantity')
            ->groupBy('customers.branch_id')
            ->pluck('quantity', 'branch_id');

        $branchIds = collect($salesmenRows->keys())->merge($visitRows->keys())->merge($openingRows->keys())->unique();
        $validIds = $branchIds->filter(fn ($id) => $id !== null);
        $names = Branch::query()->whereIn('id', $validIds)->pluck('name', 'id');

        return $branchIds
            ->map(function ($branchId) use ($names, $salesmenRows, $visitRows, $dispatchRows, $openingRows) {
                $row = $salesmenRows[$branchId] ?? null;
                $salesmenCount = (int) ($row->total ?? 0);
                $targetVisits = (int) ($row->target_visits ?? 0);
                $visits = (int) ($visitRows[$branchId] ?? 0);
                $dispatchedQuantity = (int) ($dispatchRows[$branchId] ?? 0)
                    + (int) ($openingRows[$branchId] ?? 0);

                return [
                    'branch_id' => $branchId,
                    'branch' => $branchId !== null ? ($names[$branchId] ?? 'Unknown branch') : 'Unassigned',
                    'salesmen' => $salesmenCount,
                    'visits' => $visits,
                    'dispatched_quantity' => $dispatchedQuantity,
                    'avg_visits_per_salesman' => $salesmenCount > 0 ? round($visits / $salesmenCount, 1) : 0.0,
                    'visit_achievement_pct' => $targetVisits > 0 ? round(($visits / $targetVisits) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('visits')
            ->values()
            ->all();
    }

    private function performanceRows(array $filters, Carbon $from, Carbon $to): Collection
    {
        $salesmen = $this->baseSalesmanQuery($filters, $to)
            ->where('target_visits', '>', 0)
            ->with(['user:id,name', 'branch:id,name'])
            ->get();

        if ($salesmen->isEmpty()) {
            return collect();
        }

        $ids = $salesmen->pluck('id');

        $visitCounts = Visit::query()
            ->whereIn('salesman_id', $ids)
            ->whereBetween('visit_date', [$from, $to])
            ->when(! empty($filters['catalog_id']), function ($vq) use ($filters) {
                $vq->where(function ($sub) use ($filters) {
                    $sub->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                        ->orWhereHas('customer', function ($cq) use ($filters) {
                            $cq->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                                ->orWhereHas('openingStocks', fn ($oq) => $oq->where('opening_stocks.catalog_id', $filters['catalog_id']));
                        });
                });
            })
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        $dispatchSums = CatalogDispatch::query()
            ->whereIn('salesman_id', $ids)
            ->whereBetween('dispatched_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
            ->selectRaw('salesman_id, SUM(quantity) as quantity')
            ->groupBy('salesman_id')
            ->pluck('quantity', 'salesman_id');

        $openingRows = OpeningStock::query()
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', $filters['catalog_id']))
            ->where(function (Builder $q) use ($ids) {
                $q->whereHas('customer', fn ($cq) => $cq->whereIn('last_entry_salesman_id', $ids)->orWhere(fn ($sq) => $sq->whereNull('last_entry_salesman_id')->whereIn('salesman_id', $ids)))
                    ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->whereIn('id', $ids));
            })
            ->with(['customer:id,salesman_id,last_entry_salesman_id', 'addedBy.salesman:id,user_id'])
            ->get();
        $openingSums = [];
        foreach ($openingRows as $os) {
            $sid = $os->addedBy?->salesman?->id ?? $os->customer?->last_entry_salesman_id ?? $os->customer?->salesman_id;
            if ($sid && $ids->contains($sid)) {
                $openingSums[$sid] = ($openingSums[$sid] ?? 0) + (int) $os->quantity;
            }
        }

        return $salesmen
            ->map(function (Salesman $salesman) use ($visitCounts, $dispatchSums, $openingSums) {
                $visits = (int) ($visitCounts[$salesman->id] ?? 0);
                $dispatchedQuantity = (int) ($dispatchSums[$salesman->id] ?? 0)
                    + (int) ($openingSums[$salesman->id] ?? 0);

                return [
                    'salesman_id' => $salesman->id,
                    'name' => $salesman->user?->name ?? 'Unknown',
                    'employee_code' => $salesman->employee_code,
                    'branch' => $salesman->branch?->name,
                    'visits' => $visits,
                    'target_visits' => (int) $salesman->target_visits,
                    'achievement_pct' => $salesman->target_visits > 0 ? round(($visits / $salesman->target_visits) * 100, 1) : 0.0,
                    'dispatched_quantity' => $dispatchedQuantity,
                ];
            })
            ->values();
    }
}
