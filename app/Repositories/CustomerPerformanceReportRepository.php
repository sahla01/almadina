<?php

namespace App\Repositories;

use App\Contracts\Repositories\CustomerPerformanceReportRepositoryInterface;
use App\Models\Branch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\CustomerGroup;
use App\Models\OpeningStock;
use App\Models\Visit;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerPerformanceReportRepository implements CustomerPerformanceReportRepositoryInterface
{
    private const WEEKLY_BUCKET_THRESHOLD_DAYS = 60;

    private const LEADERBOARD_LIMIT = 8;

    private const DORMANT_THRESHOLD_DAYS = 45;

    public function summary(array $filters): array
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        $periodSeconds = $dateFrom->diffInSeconds($dateTo);
        $previousTo = $dateFrom->copy()->subSecond();
        $previousFrom = $previousTo->copy()->subSeconds($periodSeconds);

        return [
            'kpis' => $this->kpis($filters, $dateFrom, $dateTo, $previousFrom, $previousTo),
            'trend' => $this->trend($filters, $dateFrom, $dateTo),
            'branches' => $this->branchBreakdown($filters, $dateFrom, $dateTo),
            'groups' => $this->groupBreakdown($filters, $dateFrom, $dateTo),
            'most_visited' => $this->mostVisited($filters, $dateFrom, $dateTo),
            'needs_attention' => $this->needsAttention($filters, $dateTo),
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100000));

        $paginator = $this->baseCustomerQuery($filters, $dateTo)
            ->with(['branch:id,name', 'customerGroup:id,name', 'salesman.user:id,name', 'lastEntrySalesman.user:id,name'])
            ->withCount(['visits as visits_count' => fn (Builder $q) => $q->whereBetween('visit_date', [$dateFrom, $dateTo])])
            ->withMax(['visits as last_visit_at' => fn (Builder $q) => $q->where('visit_date', '<=', $dateTo)], 'visit_date')
            ->orderByDesc('visits_count')
            ->paginate($perPage, ['*'], 'page', $page);

        $ids = $paginator->getCollection()->pluck('id');

        $dispatchSums = CatalogDispatch::query()
            ->whereIn('customer_id', $ids)
            ->whereBetween('dispatched_at', [$dateFrom, $dateTo])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->pluck('quantity', 'customer_id');

        $openingSums = OpeningStock::query()
            ->whereIn('customer_id', $ids)
            ->whereBetween('added_at', [$dateFrom, $dateTo])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->pluck('quantity', 'customer_id');

        $returnSums = $this->baseReturnQuery($filters, $dateFrom, $dateTo)
            ->whereIn('customer_id', $ids)
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->pluck('quantity', 'customer_id');

        $damageSums = $this->baseDamageQuery($filters, $dateFrom, $dateTo)
            ->whereIn('customer_id', $ids)
            ->selectRaw("customer_id, SUM(CASE WHEN type = 'damaged' THEN quantity ELSE 0 END) as damaged_quantity, SUM(CASE WHEN type = 'lost' THEN quantity ELSE 0 END) as lost_quantity")
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $paginator->getCollection()->transform(function (Customer $customer) use ($dispatchSums, $openingSums, $returnSums, $damageSums) {
            $damage = $damageSums->get($customer->id);

            return [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->shop_name ?? $customer->name,
                'customer_name' => $customer->name,
                'shop_name' => $customer->shop_name ?? $customer->name,
                'branch' => $customer->branch?->name,
                'group' => $customer->customerGroup?->name,
                'salesman' => $customer->lastEntrySalesman?->user?->name ?? $customer->salesman?->user?->name,
                'status' => $customer->status,
                'visits_count' => (int) $customer->visits_count,
                'last_visit_date' => $customer->last_visit_at ? Carbon::parse($customer->last_visit_at)->format('Y-m-d') : null,
                'dispatched_quantity' => (int) (($dispatchSums[$customer->id] ?? 0) + ($openingSums[$customer->id] ?? 0)),
                'customer_returned_quantity' => (int) ($returnSums[$customer->id] ?? 0),
                'damaged_quantity' => (int) ($damage?->damaged_quantity ?? 0),
                'lost_quantity' => (int) ($damage?->lost_quantity ?? 0),
            ];
        });

        return $paginator;
    }

    private function baseCustomerQuery(array $filters, ?Carbon $asOf = null): Builder
    {
        $query = Customer::query()
            ->when(
                $asOf,
                fn (Builder $q) => $q->where('created_at', '<=', $asOf)
            )
            ->when(
                ! empty($filters['customer_id']),
                fn (Builder $q) => $q->where('id', $filters['customer_id'])
            )
            ->when(! empty($filters['customer_group_id']), fn (Builder $q) => $q->where('customer_group_id', $filters['customer_group_id']))
            ->when(
                ! empty($filters['salesman_id']),
                fn (Builder $q) => $q->where(function (Builder $sub) use ($filters) {
                    $sub->where('last_entry_salesman_id', $filters['salesman_id'])
                        ->orWhere(function (Builder $nested) use ($filters) {
                            $nested->whereNull('last_entry_salesman_id')
                                ->where('salesman_id', $filters['salesman_id']);
                        });
                })
            )
            ->when(
                ! empty($filters['catalog_id']),
                fn (Builder $q) => $q->where(function (Builder $sub) use ($filters) {
                    $sub->whereHas('dispatches', fn (Builder $dispatches) => $dispatches->where('catalog_id', $filters['catalog_id']))
                        ->orWhereHas('openingStocks', fn (Builder $opening) => $opening->where('catalog_id', $filters['catalog_id']))
                        ->orWhereIn('id', CustomerCatalogReturn::query()
                            ->select('customer_id')
                            ->where('catalog_id', $filters['catalog_id']))
                        ->orWhereIn('id', CustomerCatalogDamage::query()
                            ->select('customer_id')
                            ->where('catalog_id', $filters['catalog_id']));
                })
            )
            ->when(
                ! empty($filters['status']) && $filters['status'] !== 'all',
                fn (Builder $q) => $q->where('status', $filters['status'])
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

    private function applyCustomerFilters(Builder $query, array $filters): Builder
    {
        $query
            ->when(
                ! empty($filters['customer_id']),
                fn (Builder $q) => $q->where('id', $filters['customer_id'])
            )
            ->when(! empty($filters['customer_group_id']), fn (Builder $q) => $q->where('customer_group_id', $filters['customer_group_id']))
            ->when(
                ! empty($filters['salesman_id']),
                fn (Builder $q) => $q->where(function (Builder $sub) use ($filters) {
                    $sub->where('last_entry_salesman_id', $filters['salesman_id'])
                        ->orWhere(function (Builder $nested) use ($filters) {
                            $nested->whereNull('last_entry_salesman_id')
                                ->where('salesman_id', $filters['salesman_id']);
                        });
                })
            )
            ->when(
                ! empty($filters['catalog_id']),
                fn (Builder $q) => $q->where(function (Builder $sub) use ($filters) {
                    $sub->whereHas('dispatches', fn (Builder $dispatches) => $dispatches->where('catalog_id', $filters['catalog_id']))
                        ->orWhereHas('openingStocks', fn (Builder $opening) => $opening->where('catalog_id', $filters['catalog_id']))
                        ->orWhereIn('id', CustomerCatalogReturn::query()
                            ->select('customer_id')
                            ->where('catalog_id', $filters['catalog_id']))
                        ->orWhereIn('id', CustomerCatalogDamage::query()
                            ->select('customer_id')
                            ->where('catalog_id', $filters['catalog_id']));
                })
            )
            ->when(
                ! empty($filters['status']) && $filters['status'] !== 'all',
                fn (Builder $q) => $q->where('status', $filters['status'])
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
            ->whereHas('customer', fn (Builder $q) => $this->applyCustomerFilters($q, $filters));
    }

    private function baseDispatchQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CatalogDispatch::query()
            ->whereBetween('dispatched_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->whereHas('customer', fn (Builder $q) => $this->applyCustomerFilters($q, $filters));
    }

    private function baseOpeningStockQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return OpeningStock::query()
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->whereHas('customer', fn (Builder $q) => $this->applyCustomerFilters($q, $filters));
    }

    private function baseReturnQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CustomerCatalogReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->whereHas('customer', fn (Builder $q) => $this->applyCustomerFilters($q, $filters));
    }

    private function baseDamageQuery(array $filters, Carbon $from, Carbon $to): Builder
    {
        return CustomerCatalogDamage::query()
            ->whereBetween('reported_at', [$from, $to])
            ->whereNotNull('customer_id')
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->whereHas('customer', fn (Builder $q) => $this->applyCustomerFilters($q, $filters));
    }

    private function kpis(array $filters, Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = $this->kpiValues($filters, $from, $to);
        $previous = $this->kpiValues($filters, $prevFrom, $prevTo);

        return [
            'total_customers' => $this->metric($current['total_customers'], $previous['total_customers']),
            'active_customers' => $this->metric($current['active_customers'], $previous['active_customers']),
            'total_visits' => $this->metric($current['total_visits'], $previous['total_visits']),
            'avg_visits_per_customer' => $this->metric($current['avg_visits_per_customer'], $previous['avg_visits_per_customer']),
            'dispatched_quantity' => $this->metric($current['dispatched_quantity'], $previous['dispatched_quantity']),
            'customer_returned_quantity' => $this->metric($current['customer_returned_quantity'], $previous['customer_returned_quantity']),
            'damaged_quantity' => $this->metric($current['damaged_quantity'], $previous['damaged_quantity']),
            'lost_quantity' => $this->metric($current['lost_quantity'], $previous['lost_quantity']),
            'dormant_customers' => $this->metric($current['dormant_customers'], $previous['dormant_customers'], invert: true),
        ];
    }

    private function kpiValues(array $filters, Carbon $from, Carbon $to): array
    {
        $totalCustomers = $this->baseCustomerQuery($filters, $to)->count();
        $totalVisits = $this->baseVisitQuery($filters, $from, $to)->count();
        $activeCustomers = $this->baseVisitQuery(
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
            ->whereNotNull('customer_id')
            ->distinct()
            ->pluck('customer_id');

        $openingCustomerIds = $this->baseOpeningStockQuery(
            $filters,
            $from,
            $to
        )
            ->whereNotNull('customer_id')
            ->distinct()
            ->pluck('customer_id');

        $activeCustomers = $activeCustomers
            ->merge($dispatchCustomerIds)
            ->merge($openingCustomerIds)
            ->unique()
            ->count();
        $dispatchedQuantity = (int) $this->baseDispatchQuery($filters, $from, $to)->sum('quantity')
            + (int) $this->baseOpeningStockQuery($filters, $from, $to)->sum('quantity');
        $customerReturnedQuantity = (int) $this->baseReturnQuery($filters, $from, $to)->sum('quantity');
        $damagedQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'damaged')
            ->sum('quantity');
        $lostQuantity = (int) $this->baseDamageQuery($filters, $from, $to)
            ->where('type', 'lost')
            ->sum('quantity');

        return [
            'total_customers' => $totalCustomers,
            'active_customers' => $activeCustomers,
            'total_visits' => $totalVisits,
            'avg_visits_per_customer' => $activeCustomers > 0 ? round($totalVisits / $activeCustomers, 1) : 0.0,
            'dispatched_quantity' => $dispatchedQuantity,
            'customer_returned_quantity' => $customerReturnedQuantity,
            'damaged_quantity' => $damagedQuantity,
            'lost_quantity' => $lostQuantity,
            'dormant_customers' => $this->dormantCount($filters, $to),
        ];
    }

    private function dormantCount(array $filters, Carbon $asOf): int
    {
        $customerIds = $this->baseCustomerQuery($filters, $asOf)->pluck('id');

        if ($customerIds->isEmpty()) {
            return 0;
        }

        $cutoff = $asOf->copy()->subDays(self::DORMANT_THRESHOLD_DAYS);

        $lastVisits = Visit::query()
            ->whereIn('customer_id', $customerIds)
            ->where('visit_date', '<=', $asOf)
            ->selectRaw('customer_id, MAX(visit_date) as last_visit')
            ->groupBy('customer_id')
            ->pluck('last_visit', 'customer_id');

        $lastDispatches = CatalogDispatch::query()
            ->whereIn('customer_id', $customerIds)
            ->where('dispatched_at', '<=', $asOf)
            ->selectRaw('customer_id, MAX(dispatched_at) as last_dispatch')
            ->groupBy('customer_id')
            ->pluck('last_dispatch', 'customer_id');

        $lastOpenings = OpeningStock::query()
            ->whereIn('customer_id', $customerIds)
            ->where('added_at', '<=', $asOf)
            ->selectRaw('customer_id, MAX(added_at) as last_opening')
            ->groupBy('customer_id')
            ->pluck('last_opening', 'customer_id');

        return $customerIds
            ->filter(function ($id) use ($lastVisits, $lastDispatches, $lastOpenings, $cutoff) {
                $lastVisit = $lastVisits[$id] ?? null;
                $lastDispatch = $lastDispatches[$id] ?? null;
                $lastOpening = $lastOpenings[$id] ?? null;

                // No visit AND no dispatch AND no opening stock = dormant
                if ($lastVisit === null && $lastDispatch === null && $lastOpening === null) {
                    return true;
                }

                // Latest activity from visit, dispatch, or opening stock
                $lastActivity = collect([
                    $lastVisit,
                    $lastDispatch,
                    $lastOpening,
                ])
                    ->filter()
                    ->map(fn ($date) => Carbon::parse($date))
                    ->max();

                return $lastActivity->lt($cutoff);
            })
            ->count();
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
                $buckets[$key] = ['visits' => 0, 'customers' => 0];
                $cursor->addWeek();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(visit_date, 3) as bucket, COUNT(*) as total, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(dispatched_at, 3) as bucket, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('YEARWEEK(added_at, 3) as bucket, COUNT(*) as total, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();
        } else {
            $cursor = $from->copy()->startOfDay();
            $end = $to->copy()->startOfDay();

            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $buckets[$key] = ['visits' => 0, 'customers' => 0];
                $cursor->addDay();
            }

            $visitRows = $this->baseVisitQuery($filters, $from, $to)
                ->selectRaw('DATE(visit_date) as bucket, COUNT(*) as total, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();

            $dispatchRows = $this->baseDispatchQuery($filters, $from, $to)
                ->selectRaw('DATE(dispatched_at) as bucket, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();

            $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
                ->selectRaw('DATE(added_at) as bucket, COUNT(*) as total, customer_id')
                ->whereNotNull('customer_id')
                ->groupBy('bucket', 'customer_id')
                ->get();
        }

        $visitsByBucket = $visitRows->groupBy('bucket');
        $dispatchesByBucket = $dispatchRows->groupBy('bucket');
        $openingsByBucket = $openingRows->groupBy('bucket');

        foreach ($buckets as $key => &$bucket) {
            $vItems = $visitsByBucket->get($key, collect());
            $dItems = $dispatchesByBucket->get($key, collect());
            $oItems = $openingsByBucket->get($key, collect());

            $bucket['visits'] = (int) $vItems->sum('total') + (int) $oItems->sum('total');
            $bucket['customers'] = $vItems->pluck('customer_id')
                ->merge($dItems->pluck('customer_id'))
                ->merge($oItems->pluck('customer_id'))
                ->filter()
                ->unique()
                ->count();
        }
        unset($bucket);

        return [
            'labels' => $labels,
            'visits' => array_values(array_column($buckets, 'visits')),
            'customers' => array_values(array_column($buckets, 'customers')),
        ];
    }

    private function branchBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $customerCounts = $this->baseCustomerQuery($filters, $to)
            ->selectRaw('branch_id, COUNT(*) as total')
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $visitRows = $this->baseVisitQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'visits.customer_id')
            ->selectRaw('customers.branch_id as branch_id, COUNT(*) as total, COUNT(DISTINCT visits.customer_id) as active_customers')
            ->groupBy('customers.branch_id')
            ->get()
            ->keyBy('branch_id');

        $dispatchSums = $this->baseDispatchQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'catalog_dispatches.customer_id')
            ->selectRaw('customers.branch_id as branch_id, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('customers.branch_id')
            ->pluck('quantity', 'branch_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'opening_stocks.customer_id')
            ->selectRaw('customers.branch_id as branch_id, COUNT(*) as total, COUNT(DISTINCT opening_stocks.customer_id) as active_customers, SUM(opening_stocks.quantity) as quantity')
            ->groupBy('customers.branch_id')
            ->get()
            ->keyBy('branch_id');

        $branchIds = collect($customerCounts->keys())
            ->merge($visitRows->keys())
            ->merge($dispatchSums->keys())
            ->merge($openingRows->keys())
            ->unique();
        $validIds = $branchIds->filter(fn ($id) => $id !== null);
        $names = Branch::query()->whereIn('id', $validIds)->pluck('name', 'id');

        return $branchIds
            ->map(function ($branchId) use ($names, $customerCounts, $visitRows, $dispatchSums, $openingRows) {
                $visitRow = $visitRows[$branchId] ?? null;
                $openingRow = $openingRows[$branchId] ?? null;
                $customerCount = (int) ($customerCounts[$branchId] ?? 0);
                $visits = (int) ($visitRow->total ?? 0) + (int) ($openingRow->total ?? 0);
                $activeCustomers = max(
                    (int) ($visitRow->active_customers ?? 0),
                    (int) ($openingRow->active_customers ?? 0)
                );

                return [
                    'branch_id' => $branchId,
                    'branch' => $branchId !== null ? ($names[$branchId] ?? 'Unknown branch') : 'Unassigned',
                    'customers' => $customerCount,
                    'visits' => $visits,
                    'active_customers' => $activeCustomers,
                    'dispatched_quantity' => (int) (($dispatchSums[$branchId] ?? 0) + ($openingRow->quantity ?? 0)),
                    'avg_visits_per_customer' => $customerCount > 0 ? round($visits / $customerCount, 1) : 0.0,
                ];
            })
            ->sortByDesc('visits')
            ->values()
            ->all();
    }

    private function groupBreakdown(array $filters, Carbon $from, Carbon $to): array
    {
        $customerCounts = $this->baseCustomerQuery($filters, $to)
            ->selectRaw('customer_group_id, COUNT(*) as total')
            ->groupBy('customer_group_id')
            ->pluck('total', 'customer_group_id');

        $visitRows = $this->baseVisitQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'visits.customer_id')
            ->selectRaw('customers.customer_group_id as group_id, COUNT(*) as total, COUNT(DISTINCT visits.customer_id) as active_customers')
            ->groupBy('customers.customer_group_id')
            ->get()
            ->keyBy('group_id');

        $dispatchSums = $this->baseDispatchQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'catalog_dispatches.customer_id')
            ->selectRaw('customers.customer_group_id as group_id, SUM(catalog_dispatches.quantity) as quantity')
            ->groupBy('customers.customer_group_id')
            ->pluck('quantity', 'group_id');

        $openingRows = $this->baseOpeningStockQuery($filters, $from, $to)
            ->join('customers', 'customers.id', '=', 'opening_stocks.customer_id')
            ->selectRaw('customers.customer_group_id as group_id, COUNT(*) as total, COUNT(DISTINCT opening_stocks.customer_id) as active_customers, SUM(opening_stocks.quantity) as quantity')
            ->groupBy('customers.customer_group_id')
            ->get()
            ->keyBy('group_id');

        $groupIds = collect($customerCounts->keys())
            ->merge($visitRows->keys())
            ->merge($dispatchSums->keys())
            ->merge($openingRows->keys())
            ->unique();
        $names = CustomerGroup::query()->whereIn('id', $groupIds)->pluck('name', 'id');

        return $groupIds
            ->map(function ($groupId) use ($names, $customerCounts, $visitRows, $dispatchSums, $openingRows) {
                $visitRow = $visitRows[$groupId] ?? null;
                $openingRow = $openingRows[$groupId] ?? null;
                $customerCount = (int) ($customerCounts[$groupId] ?? 0);
                $visits = (int) ($visitRow->total ?? 0) + (int) ($openingRow->total ?? 0);
                $activeCustomers = max(
                    (int) ($visitRow->active_customers ?? 0),
                    (int) ($openingRow->active_customers ?? 0)
                );

                return [
                    'group_id' => $groupId,
                    'group' => $names[$groupId] ?? 'Uncategorized',
                    'customers' => $customerCount,
                    'visits' => $visits,
                    'active_customers' => $activeCustomers,
                    'dispatched_quantity' => (int) (($dispatchSums[$groupId] ?? 0) + ($openingRow->quantity ?? 0)),
                ];
            })
            ->sortByDesc('visits')
            ->values()
            ->all();
    }

    private function mostVisited(array $filters, Carbon $from, Carbon $to): array
    {
        $visitCounts = $this->baseVisitQuery($filters, $from, $to)
            ->selectRaw('customer_id, COUNT(*) as total')
            ->groupBy('customer_id')
            ->pluck('total', 'customer_id');

        $openingCounts = $this->baseOpeningStockQuery($filters, $from, $to)
            ->selectRaw('customer_id, COUNT(*) as total')
            ->groupBy('customer_id')
            ->pluck('total', 'customer_id');

        $allCustomerIds = collect($visitCounts->keys())
            ->merge($openingCounts->keys())
            ->unique();

        $rankedCustomerIds = $allCustomerIds
            ->mapWithKeys(fn ($id) => [$id => (int) ($visitCounts[$id] ?? 0) + (int) ($openingCounts[$id] ?? 0)])
            ->sortDesc()
            ->take(self::LEADERBOARD_LIMIT);

        $ids = $rankedCustomerIds->keys();

        $customers = Customer::query()
            ->whereIn('id', $ids)
            ->with('branch:id,name')
            ->get()
            ->keyBy('id');

        $dispatchSums = CatalogDispatch::query()
            ->whereIn('customer_id', $ids)
            ->whereBetween('dispatched_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->pluck('quantity', 'customer_id');

        $openingSums = OpeningStock::query()
            ->whereIn('customer_id', $ids)
            ->whereBetween('added_at', [$from, $to])
            ->when(! empty($filters['catalog_id']), fn (Builder $q) => $q->where('catalog_id', $filters['catalog_id']))
            ->selectRaw('customer_id, SUM(quantity) as quantity')
            ->groupBy('customer_id')
            ->pluck('quantity', 'customer_id');

        return $ids
            ->map(function ($id) use ($customers, $rankedCustomerIds, $dispatchSums, $openingSums) {
                $customer = $customers->get($id);

                return [
                    'customer_id' => $id,
                    'name' => $customer?->shop_name ?? $customer?->name ?? 'Unknown',
                    'shop_name' => $customer?->shop_name ?? $customer?->name,
                    'code' => $customer?->code,
                    'branch' => $customer?->branch?->name,
                    'visits' => (int) ($rankedCustomerIds[$id] ?? 0),
                    'dispatched_quantity' => (int) (($dispatchSums[$id] ?? 0) + ($openingSums[$id] ?? 0)),
                ];
            })
            ->values()
            ->all();
    }

    private function needsAttention(array $filters, Carbon $to): array
    {
        $cutoffDate = $to->copy()->subDays(15);

        $customerQuery = $this->baseCustomerQuery($filters, $to)
            ->with([
                'branch:id,name,country_id',
                'branch.country:id,name,code',
                'area:id,name',
                'salesman.user:id,name',
                'salesman.branch.country:id,name,code',
                'salesman.country:id,name,code',
                'lastEntrySalesman.user:id,name',
            ]);

        // Exclude customers who have visit activity within the 15-day threshold
        $customerQuery->whereDoesntHave('visits', function ($vq) use ($cutoffDate, $to) {
            $vq->whereBetween('visit_date', [$cutoffDate, $to]);
        });

        // Exclude customers who have dispatch activity within the 15-day threshold
        $customerQuery->whereNotExists(function ($query) use ($cutoffDate, $to) {
            $query->selectRaw('1')
                ->from('catalog_dispatches')
                ->whereColumn('catalog_dispatches.customer_id', 'customers.id')
                ->whereBetween('catalog_dispatches.dispatched_at', [$cutoffDate, $to]);
        });

        // Exclude customers who have opening stock activity within the 15-day threshold
        $customerQuery->whereNotExists(function ($query) use ($cutoffDate, $to) {
            $query->selectRaw('1')
                ->from('opening_stocks')
                ->whereColumn('opening_stocks.customer_id', 'customers.id')
                ->whereBetween('opening_stocks.added_at', [$cutoffDate, $to]);
        });

        $customers = $customerQuery->get();

        if ($customers->isEmpty()) {
            return [];
        }

        $customerIds = $customers->pluck('id');

        $lastVisits = Visit::query()
            ->whereIn('customer_id', $customerIds)
            ->where('visit_date', '<=', $to)
            ->selectRaw('customer_id, MAX(visit_date) as last_visit')
            ->groupBy('customer_id')
            ->pluck('last_visit', 'customer_id');

        $lastDispatches = CatalogDispatch::query()
            ->whereIn('customer_id', $customerIds)
            ->where('dispatched_at', '<=', $to)
            ->selectRaw('customer_id, MAX(dispatched_at) as last_dispatch')
            ->groupBy('customer_id')
            ->pluck('last_dispatch', 'customer_id');

        $lastOpenings = OpeningStock::query()
            ->whereIn('customer_id', $customerIds)
            ->where('added_at', '<=', $to)
            ->selectRaw('customer_id, MAX(added_at) as last_opening')
            ->groupBy('customer_id')
            ->pluck('last_opening', 'customer_id');

        return $customers
            ->map(function (Customer $customer) use ($lastVisits, $lastDispatches, $lastOpenings, $to) {
                $lastActivity = collect([
                    $lastVisits[$customer->id] ?? null,
                    $lastDispatches[$customer->id] ?? null,
                    $lastOpenings[$customer->id] ?? null,
                ])
                    ->filter()
                    ->max();

                $referenceDate = $lastActivity ? Carbon::parse($lastActivity) : Carbon::parse($customer->created_at);
                $daysSince = max(0, (int) floor($referenceDate->diffInDays($to)));

                $salesmanName = $customer->lastEntrySalesman?->user?->name
                    ?? $customer->salesman?->user?->name
                    ?? 'Unassigned';

                $country = $customer->salesman?->branch?->country?->code
                    ?: $customer->salesman?->country?->code
                    ?: $customer->branch?->country?->code
                    ?: $customer->branch?->country?->name
                    ?: $customer->branch?->name
                    ?: '';

                $subtitle = $country ? "Assigned to {$salesmanName} · {$country}" : "Assigned to {$salesmanName}";
                $shopName = strtoupper($customer->shop_name ?: ($customer->name ?: 'Customer'));
                $formattedDays = "{$daysSince} days";

                return [
                    'customer_id' => $customer->id,
                    'name' => $customer->shop_name ?? $customer->name,
                    'shop_name' => $shopName,
                    'code' => $customer->code,
                    'branch' => $customer->branch?->name,
                    'area' => $customer->area?->name,
                    'country' => $country,
                    'salesman' => $salesmanName,
                    'subtitle' => $subtitle,
                    'last_visit_date' => $lastActivity ? Carbon::parse($lastActivity)->format('Y-m-d') : null,
                    'days_since' => $daysSince,
                    'formatted_days' => $formattedDays,
                ];
            })
            ->filter(fn ($row) => $row['days_since'] >= 15)
            ->sortByDesc(fn ($row) => $row['days_since'])
            ->values()
            ->all();
    }
}
