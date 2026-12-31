<?php

namespace App\Repositories;

use App\Contracts\Repositories\VisitDispatchReportRepositoryInterface;
use App\Models\Branch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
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

class VisitDispatchReportRepository implements VisitDispatchReportRepositoryInterface
{
    private const VISIT_TYPE_LABELS = [
        'distribution' => 'Distribution',
        'follow_up' => 'Visit',
    ];

    private const WEEKLY_BUCKET_THRESHOLD_DAYS = 60;

    private const LEADERBOARD_LIMIT = 8;

    private function normalizeFilters(array $filters): array
    {
        if (isset($filters['visit_type']) && $filters['visit_type'] === 'visit') {
            $filters['visit_type'] = 'follow_up';
        }

        return $filters;
    }

    public function summary(array $filters): array
    {
        $filters = $this->normalizeFilters($filters);
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        $periodSeconds = $dateFrom->diffInSeconds($dateTo);
        $previousTo = $dateFrom->copy()->subSecond();
        $previousFrom = $previousTo->copy()->subSeconds($periodSeconds);

        return [
            'kpis' => $this->kpis($filters, $dateFrom, $dateTo, $previousFrom, $previousTo),
            'trend' => $this->trend($filters, $dateFrom, $dateTo),
            'branches' => $this->branchBreakdown($filters, $dateFrom, $dateTo),
            'visit_types' => $this->visitTypeBreakdown($filters, $dateFrom, $dateTo),
            'top_salesmen' => $this->topSalesmen($filters, $dateFrom, $dateTo),
            'top_customers' => $this->topCustomers($filters, $dateFrom, $dateTo),
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $filters = $this->normalizeFilters($filters);
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100000));

        $paginator = $this->baseVisitQuery($filters, $dateFrom, $dateTo)
            ->with([
                'customer:id,name,code,shop_name',
                'salesman.user:id,name',
                'salesman.branch:id,name',
            ])
            ->withCount([
                'dispatches' => fn ($q) => ! empty($filters['catalog_id']) ? $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']) : $q,
            ])
            ->withSum([
                'dispatches as dispatched_quantity' => fn ($q) => ! empty($filters['catalog_id']) ? $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']) : $q,
            ], 'quantity')
            ->orderByDesc('visit_date')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (Visit $visit) => [
            'id' => $visit->id,
            'code' => $visit->code,
            'visit_date' => optional($visit->visit_date)->format('d M Y, h:i A'),
            'visit_date_iso' => $visit->visit_date?->toJSON(),
            'visit_type' => $visit->visit_type,
            'customer' => $visit->customer?->name,
            'shop_name' => $visit->customer?->shop_name ?? $visit->customer?->name,
            'customer_code' => $visit->customer?->code,
            'salesman' => $visit->salesman?->user?->name,
            'branch' => $visit->salesman?->branch?->name,
            'dispatches_count' => (int) $visit->dispatches_count,
            'dispatched_quantity' => (int) ($visit->dispatched_quantity ?? 0),
        ]);

        return $paginator;
    }

    public function dispatchDetails(array $filters): LengthAwarePaginator
    {
        $filters = $this->normalizeFilters($filters);
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100000));

        $paginator = $this->baseDispatchQuery($filters, $dateFrom, $dateTo)
            ->with([
                'catalog:id,name,code',
                'batch:id,batch_number',
                'customer:id,name,code,shop_name',
                'salesman.user:id,name',
                'salesman.branch:id,name',
            ])
            ->orderByDesc('dispatched_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (CatalogDispatch $dispatch) => [
            'id' => $dispatch->id,
            'dispatched_at' => optional($dispatch->dispatched_at)->format('d M Y, h:i A'),
            'dispatched_at_iso' => $dispatch->dispatched_at?->toJSON(),
            'code' => $dispatch->code,
            'catalog' => $dispatch->catalog?->name,
            'catalog_code' => $dispatch->catalog?->code,
            'batch_number' => $dispatch->batch?->batch_number,
            'customer' => $dispatch->customer?->name,
            'shop_name' => $dispatch->customer?->shop_name ?? $dispatch->customer?->name,
            'customer_code' => $dispatch->customer?->code,
            'salesman' => $dispatch->salesman?->user?->name,
            'branch' => $dispatch->salesman?->branch?->name,
            'quantity' => (int) $dispatch->quantity,
            'notes' => $dispatch->notes,
        ]);

        return $paginator;
    }

    private function baseVisitQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = Visit::query()
            ->whereBetween('visit_date', [$from, $to])
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('customer_id', $filters['customer_id']))
            ->when(! empty($filters['salesman_id']), fn ($q) => $q->where('salesman_id', $filters['salesman_id']))
            ->when(
                ! empty($filters['visit_type']) && $filters['visit_type'] !== 'all',
                fn ($q) => $q->where('visit_type', $filters['visit_type'])
            )
            ->when(! empty($filters['catalog_id']), function ($q) use ($filters) {
                $q->where(function ($sub) use ($filters) {
                    $sub->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                        ->orWhereHas('customer', function ($cq) use ($filters) {
                            $cq->whereHas('dispatches', fn ($dq) => $dq->where('catalog_dispatches.catalog_id', $filters['catalog_id']))
                                ->orWhereHas('openingStocks', fn ($oq) => $oq->where('opening_stocks.catalog_id', $filters['catalog_id']));
                        });
                });
            });

        BranchAccess::constrainRelation(
            $query,
            'salesman',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseSalesmanReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        if (! empty($filters['visit_type']) && $filters['visit_type'] === 'follow_up') {
            return SalesmanCatalogReturn::query()->whereRaw('1 = 0');
        }

        $query = SalesmanCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->when(! empty($filters['salesman_id']), fn ($q) => $q->where('salesman_id', $filters['salesman_id']))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_id', $filters['catalog_id']));

        BranchAccess::constrainRelation(
            $query,
            'salesman',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseDispatchQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        $query = CatalogDispatch::query()
            ->whereBetween(
                'catalog_dispatches.dispatched_at',
                [$from, $to]
            )
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('catalog_dispatches.customer_id', $filters['customer_id']))
            ->when(
                ! empty($filters['salesman_id']),
                fn ($q) => $q->where(
                    'catalog_dispatches.salesman_id',
                    $filters['salesman_id']
                )
            )
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_dispatches.catalog_id', $filters['catalog_id']));

        if (
            ! empty($filters['visit_type']) &&
            $filters['visit_type'] !== 'all'
        ) {
            if ($filters['visit_type'] === 'follow_up') {
                $query->whereHas(
                    'visit',
                    fn ($v) => $v->where(
                        'visits.visit_type',
                        'follow_up'
                    )
                );
            }
        }

        BranchAccess::constrainRelation(
            $query,
            'salesman',
            'branch_id',
            ! empty($filters['branch_id'])
                ? (int) $filters['branch_id']
                : null,
        );

        return $query;
    }

    private function baseOpeningStockQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        if (! empty($filters['visit_type']) && $filters['visit_type'] === 'follow_up') {
            return OpeningStock::query()->whereRaw('1 = 0');
        }

        $query = OpeningStock::query()
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('opening_stocks.customer_id', $filters['customer_id']))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('opening_stocks.catalog_id', $filters['catalog_id']))
            ->when(! empty($filters['salesman_id']), function (Builder $q) use ($filters) {
                $salesman = Salesman::query()->find($filters['salesman_id']);
                $userId = $salesman?->user_id;

                $q->where(function (Builder $sub) use ($filters, $userId) {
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
            });

        BranchAccess::constrainRelation(
            $query,
            'customer',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        if (! empty($filters['visit_type']) && $filters['visit_type'] === 'follow_up') {
            return CustomerCatalogReturn::query()->whereRaw('1 = 0');
        }

        $query = CustomerCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('customer_catalog_returns.customer_id', $filters['customer_id']))
            ->when(! empty($filters['salesman_id']), fn ($q) => $q->where('customer_catalog_returns.salesman_id', $filters['salesman_id']))
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('customer_catalog_returns.catalog_id', $filters['catalog_id']));

        BranchAccess::constrainRelation(
            $query,
            'salesman',
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        return $query;
    }

    private function baseDamageQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        if (! empty($filters['visit_type']) && $filters['visit_type'] === 'follow_up') {
            return CustomerCatalogDamage::query()->whereRaw('1 = 0');
        }

        $query = CustomerCatalogDamage::query()
            ->whereNotNull('customer_id')
            ->whereBetween('reported_at', [$from, $to])
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('customer_catalog_damages.customer_id', $filters['customer_id']))
            ->when(! empty($filters['salesman_id']), function (Builder $q) use ($filters) {
                $q->where(function (Builder $owner) use ($filters) {
                    $owner->where('customer_catalog_damages.salesman_id', $filters['salesman_id'])
                        ->orWhere(function (Builder $fallback) use ($filters) {
                            $fallback->whereNull('customer_catalog_damages.salesman_id')
                                ->whereHas('customer', function (Builder $customer) use ($filters) {
                                    $customer->where('last_entry_salesman_id', $filters['salesman_id'])
                                        ->orWhere(function (Builder $nested) use ($filters) {
                                            $nested->whereNull('last_entry_salesman_id')
                                                ->where('salesman_id', $filters['salesman_id']);
                                        });
                                });
                        });
                });
            })
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('customer_catalog_damages.catalog_id', $filters['catalog_id']));

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        if ($branchId !== null || BranchAccess::ids() !== null) {
            $query->where(function (Builder $scope) use ($branchId) {
                $scope->whereHas('salesman', fn (Builder $salesman) => BranchAccess::constrain($salesman, 'branch_id', $branchId))
                    ->orWhereHas('customer', fn (Builder $customer) => BranchAccess::constrain($customer, 'branch_id', $branchId));
            });
        }

        return $query;
    }

    private function kpis(array $filters, Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = $this->kpiValues($filters, $from, $to);
        $previous = $this->kpiValues($filters, $prevFrom, $prevTo);

        return [
            'total_visits' => $this->metric(
                $current['total_visits'],
                $previous['total_visits']
            ),

            'total_dispatches' => $this->metric(
                $current['total_dispatches'],
                $previous['total_dispatches']
            ),

            'dispatched_quantity' => $this->metric(
                $current['dispatched_quantity'],
                $previous['dispatched_quantity']
            ),

            'customer_returned_quantity' => $this->metric(
                $current['customer_returned_quantity'],
                $previous['customer_returned_quantity']
            ),

            'godown_returned_quantity' => $this->metric(
                $current['godown_returned_quantity'],
                $previous['godown_returned_quantity']
            ),

            'damaged_quantity' => $this->metric(
                $current['damaged_quantity'],
                $previous['damaged_quantity']
            ),

            'lost_quantity' => $this->metric(
                $current['lost_quantity'],
                $previous['lost_quantity']
            ),

            'customers_reached' => $this->metric(
                $current['customers_reached'],
                $previous['customers_reached']
            ),

            'catalogs' => $this->metric(
                $current['catalogs'],
                $previous['catalogs']
            ),

            'conversion_rate' => $this->metric(
                $current['conversion_rate'],
                $previous['conversion_rate']
            ),

            'active_salesmen' => $this->metric(
                $current['active_salesmen'],
                $previous['active_salesmen']
            ),
        ];
    }

    private function kpiValues(array $filters, Carbon $from, Carbon $to): array
    {
        $visitType = $filters['visit_type'] ?? 'all';
        $customerReturnedQuantity = (int) $this->baseReturnQuery($filters, $from, $to)->sum('quantity');
        $godownReturnedQuantity = (int) $this->baseSalesmanReturnQuery($filters, $from, $to)->sum('quantity');
        $damagedQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'damaged')
            ->sum('quantity');
        $lostQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'lost')
            ->sum('quantity');

        if ($visitType === 'distribution') {
            $totalDispatches = $this->baseDispatchQuery(
                $filters,
                $from,
                $to
            )->count() + $this->baseOpeningStockQuery($filters, $from, $to)->count();

            $dispatchedQuantity = (int) $this->baseDispatchQuery($filters, $from, $to)->sum('quantity')
                + (int) $this->baseOpeningStockQuery($filters, $from, $to)->sum('quantity');

            $activeSalesmen = $this->baseDispatchQuery(
                $filters,
                $from,
                $to
            )
                ->distinct('salesman_id')
                ->count('salesman_id');

            $customersReached = $this->baseDispatchQuery(
                $filters,
                $from,
                $to
            )
                ->whereNotNull('customer_id')
                ->distinct('customer_id')
                ->pluck('customer_id')
                ->merge(
                    $this->baseOpeningStockQuery($filters, $from, $to)
                        ->whereNotNull('customer_id')
                        ->distinct('customer_id')
                        ->pluck('customer_id')
                )
                ->unique()
                ->count();

            $catalogs = $this->baseDispatchQuery(
                $filters,
                $from,
                $to
            )
                ->distinct('catalog_id')
                ->pluck('catalog_id')
                ->merge(
                    $this->baseOpeningStockQuery($filters, $from, $to)
                        ->distinct('catalog_id')
                        ->pluck('catalog_id')
                )
                ->unique()
                ->count();

            return [
                'total_visits' => 0,
                'total_dispatches' => $totalDispatches,
                'dispatched_quantity' => $dispatchedQuantity,
                'customer_returned_quantity' => $customerReturnedQuantity,
                'godown_returned_quantity' => $godownReturnedQuantity,
                'damaged_quantity' => $damagedQuantity,
                'lost_quantity' => $lostQuantity,
                'conversion_rate' => 0.0,
                'active_salesmen' => $activeSalesmen,
                'customers_reached' => $customersReached,
                'catalogs' => $catalogs,
            ];
        }

        // Existing logic for all / follow_up
        $totalVisits = $this->baseVisitQuery(
            $filters,
            $from,
            $to
        )->count();

        $totalDispatches = $this->baseDispatchQuery(
            $filters,
            $from,
            $to
        )->count() + $this->baseOpeningStockQuery($filters, $from, $to)->count();

        $dispatchedQuantity = (int) $this->baseDispatchQuery($filters, $from, $to)->sum('quantity')
            + (int) $this->baseOpeningStockQuery($filters, $from, $to)->sum('quantity');

        $visitsWithDispatch = $this->baseVisitQuery(
            $filters,
            $from,
            $to
        )->whereHas('dispatches')->count();

        $activeSalesmen = $this->baseVisitQuery(
            $filters,
            $from,
            $to
        )
            ->distinct('salesman_id')
            ->count('salesman_id');

        $visitCustomerIds = $this->baseVisitQuery(
            $filters,
            $from,
            $to
        )
            ->whereNotNull('customer_id')
            ->distinct()
            ->pluck('customer_id');

        $dispatchCustomerIds = $this->baseDispatchQuery(
            $filters,
            $from,
            $to
        )
            ->whereNotNull('catalog_dispatches.customer_id')
            ->distinct()
            ->pluck('catalog_dispatches.customer_id');

        $openingCustomerIds = $this->baseOpeningStockQuery(
            $filters,
            $from,
            $to
        )
            ->whereNotNull('opening_stocks.customer_id')
            ->distinct()
            ->pluck('opening_stocks.customer_id');

        $customersReached = $visitCustomerIds
            ->merge($dispatchCustomerIds)
            ->merge($openingCustomerIds)
            ->unique()
            ->count();

        $catalogs = $this->baseDispatchQuery(
            $filters,
            $from,
            $to
        )
            ->distinct('catalog_id')
            ->pluck('catalog_id')
            ->merge(
                $this->baseOpeningStockQuery($filters, $from, $to)
                    ->distinct('catalog_id')
                    ->pluck('catalog_id')
            )
            ->unique()
            ->count();

        return [
            'total_visits' => $totalVisits,
            'total_dispatches' => $totalDispatches,
            'dispatched_quantity' => $dispatchedQuantity,
            'customer_returned_quantity' => $customerReturnedQuantity,
            'godown_returned_quantity' => $godownReturnedQuantity,
            'damaged_quantity' => $damagedQuantity,
            'lost_quantity' => $lostQuantity,
            'catalogs' => $catalogs,
            'conversion_rate' => $totalVisits > 0
                ? round(
                    ($visitsWithDispatch / $totalVisits) * 100,
                    1
                )
                : 0.0,
            'active_salesmen' => $activeSalesmen,
            'customers_reached' => $customersReached,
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
                $buckets[$key] = ['visits' => 0, 'dispatches' => 0];
                $cursor->addWeek();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(visit_date, 3) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(dispatched_at, 3) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(added_at, 3) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        } else {
            $cursor = $from->copy()->startOfDay();
            $end = $to->copy()->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['visits' => 0, 'dispatches' => 0];
                $cursor->addDay();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('DATE(visit_date) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('DATE(dispatched_at) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('DATE(added_at) as bucket, COUNT(*) as total')
                ->groupBy('bucket')
                ->pluck('total', 'bucket');
        }

        foreach ($buckets as $key => &$bucket) {
            $bucket['visits'] = (int) ($visitRows[$key] ?? 0);
            $bucket['dispatches'] = (int) ($dispatchRows[$key] ?? 0)
                + (int) ($openingRows[$key] ?? 0);
        }
        unset($bucket);

        return [
            'labels' => $labels,
            'visits' => array_values(array_column($buckets, 'visits')),
            'dispatches' => array_values(array_column($buckets, 'dispatches')),
        ];
    }

    private function branchBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $visitRows = $this->baseVisitQuery($filters, $from, $to)
            ->join('salesmen', 'salesmen.id', '=', 'visits.salesman_id')
            ->selectRaw('salesmen.branch_id as branch_id, COUNT(*) as total')
            ->groupBy('salesmen.branch_id')
            ->pluck('total', 'branch_id');

        $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
            ->join('salesmen', 'salesmen.id', '=', 'catalog_dispatches.salesman_id')
            ->selectRaw('salesmen.branch_id as branch_id, COUNT(*) as total, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('salesmen.branch_id')
            ->get()
            ->keyBy('branch_id');

        $openingSums = $this->baseOpeningStockQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'opening_stocks.customer_id')
            ->selectRaw('customers.branch_id as branch_id, COUNT(*) as total, SUM(opening_stocks.quantity) as quantity')
            ->groupBy('customers.branch_id')
            ->get()
            ->keyBy('branch_id');

        $branchIds = collect($visitRows->keys())->merge($dispatchRows->keys())->merge($openingSums->keys())->unique();
        $validIds = $branchIds->filter(fn ($id) => $id !== null);
        $branchNames = Branch::query()->whereIn('id', $validIds)->pluck('name', 'id');

        return $branchIds
            ->map(function ($branchId) use ($branchNames, $visitRows, $dispatchRows, $openingSums) {
                $visits = (int) ($visitRows[$branchId] ?? 0);
                $dispatchRow = $dispatchRows[$branchId] ?? null;
                $openingRow = $openingSums[$branchId] ?? null;
                $dispatches = (int) ($dispatchRow->total ?? 0) + (int) ($openingRow->total ?? 0);
                $dispatchedQuantity = (int) ($dispatchRow->quantity ?? 0) + (int) ($openingRow->quantity ?? 0);

                return [
                    'branch_id' => $branchId,
                    'branch' => $branchId !== null ? ($branchNames[$branchId] ?? 'Unknown branch') : 'Unassigned',
                    'visits' => $visits,
                    'dispatches' => $dispatches,
                    'dispatched_quantity' => $dispatchedQuantity,
                    'conversion_rate' => $visits > 0 ? round(($dispatches / $visits) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('visits')
            ->values()
            ->all();
    }

    private function visitTypeBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $visitType = $filters['visit_type'] ?? 'all';

        if ($visitType === 'distribution') {
            $count = $this->baseDispatchQuery(
                $filters,
                $from,
                $to
            )->count() + $this->baseOpeningStockQuery(
                $filters,
                $from,
                $to
            )->count();

            return [
                [
                    'type' => 'distribution',
                    'label' => 'Distribution',
                    'count' => $count,
                ],
            ];
        }

        if ($visitType === 'follow_up') {
            $count = $this->baseVisitQuery(
                $filters,
                $from,
                $to
            )->count();

            return [
                [
                    'type' => 'follow_up',
                    'label' => 'Visit',
                    'count' => $count,
                ],
            ];
        }

        $visitRows = $this->baseVisitQuery(
            $filters,
            $from,
            $to
        )
            ->selectRaw('visits.visit_type, COUNT(*) as total')
            ->groupBy('visits.visit_type')
            ->pluck('total', 'visit_type');

        $dispatchCount = $this->baseDispatchQuery(
            ['visit_type' => 'all'] + $filters,
            $from,
            $to
        )->count() + $this->baseOpeningStockQuery(
            ['visit_type' => 'all'] + $filters,
            $from,
            $to
        )->count();

        return [
            [
                'type' => 'distribution',
                'label' => 'Distribution',
                'count' => $dispatchCount,
            ],
            [
                'type' => 'follow_up',
                'label' => 'Visit',
                'count' => (int) ($visitRows['follow_up'] ?? 0),
            ],
        ];
    }

    private function topSalesmen(array $filters, Carbon $from, Carbon $to): array
    {
        $visitCounts = $this->baseVisitQuery($filters, $from, $to)
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        $dispatchSums = $this->baseDispatchQuery($filters, $from, $to)
            ->selectRaw('salesman_id, SUM(quantity) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->with(['customer:id,salesman_id,last_entry_salesman_id', 'addedBy.salesman:id,user_id'])
            ->get();
        $openingSums = [];
        foreach ($openingRows as $os) {
            $sid = $os->addedBy?->salesman?->id ?? ($os->added_by ? null : ($os->customer?->last_entry_salesman_id ?? $os->customer?->salesman_id));
            if ($sid) {
                $openingSums[$sid] = ($openingSums[$sid] ?? 0) + (int) $os->quantity;
            }
        }

        $topIds = $visitCounts->sortDesc()->take(self::LEADERBOARD_LIMIT)->keys();

        $salesmen = Salesman::query()
            ->whereIn('id', $topIds)
            ->with('user:id,name')
            ->get()
            ->keyBy('id');

        return $topIds
            ->map(fn ($id) => [
                'salesman_id' => $id,
                'name' => $salesmen[$id]?->user?->name ?? 'Unknown',
                'visits' => (int) ($visitCounts[$id] ?? 0),
                'dispatched_quantity' => (int) ($dispatchSums[$id] ?? 0) + (int) ($openingSums[$id] ?? 0),
            ])
            ->values()
            ->all();
    }

    private function topCustomers(array $filters, Carbon $from, Carbon $to): array
    {
        $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
            ->selectRaw('customer_id, SUM(quantity) as quantity, COUNT(*) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $openingSums = $this->baseOpeningStockQuery($filters, $from, $to)
            ->selectRaw('customer_id, COUNT(*) as total, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $customerIds = collect($dispatchRows->keys())->merge($openingSums->keys())->unique();

        $netQuantities = $customerIds->mapWithKeys(function ($id) use ($dispatchRows, $openingSums) {
            $dispatchQty = (int) ($dispatchRows[$id]->quantity ?? 0);
            $openingQty = (int) ($openingSums[$id]->quantity ?? 0);

            return [$id => $dispatchQty + $openingQty];
        });

        $topCustomerIds = $netQuantities->sortDesc()->take(self::LEADERBOARD_LIMIT)->keys();

        $customers = Customer::query()
            ->whereIn('id', $topCustomerIds)
            ->get(['id', 'name', 'shop_name'])
            ->keyBy('id');

        return $topCustomerIds
            ->map(fn ($id) => [
                'customer_id' => $id,
                'name' => $customers[$id]?->shop_name ?? $customers[$id]?->name ?? 'Unknown',
                'dispatched_quantity' => (int) ($netQuantities[$id] ?? 0),
                'dispatches' => (int) ($dispatchRows[$id]->total ?? 0) + (int) ($openingSums[$id]->total ?? 0),
            ])
            ->values()
            ->all();
    }
}
