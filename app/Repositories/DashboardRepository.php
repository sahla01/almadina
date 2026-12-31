<?php

namespace App\Repositories;

use App\Contracts\Repositories\DashboardRepositoryInterface;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\UserActivityLog;
use App\Models\Visit;
use App\Support\BranchAccess;
use App\Support\DashboardWidgets;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

class DashboardRepository implements DashboardRepositoryInterface
{
    private const LOW_STOCK_RATIO = 0.2;

    private const CRITICAL_STOCK_RATIO = 0.1;

    private const TOP_SALESMEN_LIMIT = 5;

    private const RECENT_VISITS_LIMIT = 8;

    private const RECENT_DISPATCHES_LIMIT = 8;

    private const STOCK_ALERTS_LIMIT = 6;

    private const ACTIVITY_LIMIT = 7;

    /**
     * @param  list<string>|null  $widgets
     */
    public function summary(?array $widgets = null, string $period = 'day'): array
    {
        $allWidgets = array_keys(config('permissions.dashboard_widgets', [
            'stats' => true,
            'visits_trend' => true,
            'regions' => true,
            'recent_visits' => true,
            'recent_dispatches' => true,
            'top_salesmen' => true,
            'stock_alerts' => true,
            'activity' => true,
            'customer_map' => true,
            'active_salesmen' => true,
        ]));

        $enabled = $widgets === null || $widgets === []
            ? $allWidgets
            : array_values(array_intersect($widgets, $allWidgets));

        if ($enabled === []) {
            $enabled = DashboardWidgets::normalize(null);
        }

        $now = Carbon::now();
        $today = $now->copy()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $weekStart = $now->copy()->startOfWeek();
        $monthStart = $now->copy()->startOfMonth();
        $priorMonthStart = $monthStart->copy()->subMonth();
        $priorMonthSamePoint = $priorMonthStart->copy()->addDays(max(0, $now->day - 1))->endOfDay();
        $visitsTodayQuery = Visit::query()->whereBetween('visit_date', [$today, $now]);
        BranchAccess::constrainRelation($visitsTodayQuery, 'salesman');
        $visitsToday = $visitsTodayQuery->count();

        $needsStats = in_array('stats', $enabled, true);
        $needsTrend = in_array('visits_trend', $enabled, true);
        $needsRegions = in_array('regions', $enabled, true);
        $needsRecent = in_array('recent_visits', $enabled, true);
        $needsRecentDispatches = in_array('recent_dispatches', $enabled, true);
        $needsTop = in_array('top_salesmen', $enabled, true);
        $needsStock = in_array('stock_alerts', $enabled, true);
        $needsActivity = in_array('activity', $enabled, true);
        $needsMap = in_array('customer_map', $enabled, true);
        $needsActiveSalesmen = in_array('active_salesmen', $enabled, true);

        return [
            'enabledWidgets' => $enabled,
            'stats' => $needsStats
                ? $this->stats($visitsToday, $now, $today, $yesterday, $weekStart, $monthStart, $priorMonthStart, $priorMonthSamePoint)
                : [],
            'visitsToday' => $visitsToday,
            'visitsTrend' => $needsTrend ? $this->visitsTrend() : [],
            'salesmen' => $this->salesmenList(),
            'regions' => $needsRegions ? $this->regions($monthStart, $now) : [],
            'recentVisits' => $needsRecent ? $this->recentVisits() : [],
            'recentDispatches' => $needsRecentDispatches ? $this->recentDispatches() : [],
            'topSalesmen' => $needsTop ? $this->topSalesmen($monthStart, $now) : [],
            'stockAlerts' => $needsStock ? $this->stockAlerts() : [],
            'activity' => $needsActivity ? $this->activity() : [],
            'customerLocations' => $needsMap ? $this->customerLocations() : [
                'total' => 0,
                'plotted' => 0,
                'groups' => [],
                'points' => [],
            ],
            // 'activeSalesmen' => $this->activeSalesmen($period),
            'activeSalesmen' => $needsActiveSalesmen
                ? $this->activeSalesmen($period)
                : [],
            'branches' => BranchAccess::options(['id', 'name', 'code'], activeOnly: true),
        ];
    }

    public function activeSalesmen(string $period = 'day', ?string $startDate = null, ?string $endDate = null, ?int $branchId = null): array
    {
        $now = Carbon::now();

        Log::info('Active Salesmen Service Input', [
            'period' => $period,
            'startDate_raw' => $startDate,
            'endDate_raw' => $endDate,
            'branchId' => $branchId,
        ]);

        // Date range
        if ($startDate !== null && $endDate !== null) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->endOfDay();

            Log::info('Using Custom Date Range', [
                'start' => $start->toDateTimeString(),
                'end' => $end->toDateTimeString(),
            ]);
        } else {
            $start = match ($period) {
                'week' => $now->copy()->startOfWeek(),
                'month' => $now->copy()->startOfMonth(),
                default => $now->copy()->startOfDay(),
            };

            $end = match ($period) {
                'week' => $now->copy()->endOfWeek(),
                'month' => $now->copy()->endOfMonth(),
                default => $now->copy()->endOfDay(),
            };

            Log::info('Using Period Date Range', [
                'period' => $period,
                'start' => $start->toDateTimeString(),
                'end' => $end->toDateTimeString(),
            ]);
        }

        $salesmenQuery = Salesman::query()
            ->where('is_active', true)
            ->with(['user:id,name']);

        BranchAccess::constrain($salesmenQuery, 'branch_id', $branchId);

        $salesmen = $salesmenQuery->get();

        if ($salesmen->isEmpty()) {
            return [];
        }

        $salesmanIds = $salesmen->pluck('id');

        // Visit count
        $visitCounts = Visit::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('visit_date', [$start, $end])
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        // Total dispatched quantity
        $dispatchCounts = CatalogDispatch::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('dispatched_at', [$start, $end])
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        // New customers
        $newCustomerCounts = Customer::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        $latestVisits = Visit::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('visit_date', [$start, $end])
            ->selectRaw('salesman_id, MAX(visit_date) as latest_visit')
            ->groupBy('salesman_id')
            ->pluck('latest_visit', 'salesman_id');

        $latestDispatches = CatalogDispatch::query()
            ->whereIn('salesman_id', $salesmanIds)
            ->whereBetween('dispatched_at', [$start, $end])
            ->selectRaw('salesman_id, MAX(dispatched_at) as latest_dispatch')
            ->groupBy('salesman_id')
            ->pluck('latest_dispatch', 'salesman_id');

        return $salesmen
            ->map(function (Salesman $salesman) use (
                $visitCounts,
                $dispatchCounts,
                $newCustomerCounts,
                $latestVisits,
                $latestDispatches
            ) {
                $latestVisit = $latestVisits[$salesman->id] ?? null;
                $latestDispatch = $latestDispatches[$salesman->id] ?? null;

                $latestActivity = collect([
                    $latestVisit,
                    $latestDispatch,
                ])
                    ->filter()
                    ->max();

                return [
                    'id' => $salesman->id,
                    'name' => $salesman->user?->name ?? 'N/A',
                    'visits' => (int) ($visitCounts[$salesman->id] ?? 0),
                    'dispatches' => (int) ($dispatchCounts[$salesman->id] ?? 0),
                    'new_customers' => (int) ($newCustomerCounts[$salesman->id] ?? 0),
                    'latest_activity' => $latestActivity,
                ];
            })
            ->sortByDesc('latest_activity')
            ->values()
            ->all();
    }

    private function stats(int $visitsToday, Carbon $now, Carbon $today, Carbon $yesterday, Carbon $weekStart, Carbon $monthStart, Carbon $priorMonthStart, Carbon $priorMonthSamePoint): array
    {
        $activeSalesmenQuery = Salesman::query()->where('is_active', true);
        BranchAccess::constrain($activeSalesmenQuery);
        $activeSalesmen = $activeSalesmenQuery->count();

        $activeSalesmenPrevQuery = Salesman::query()->where('is_active', true)->where('created_at', '<', $monthStart);
        BranchAccess::constrain($activeSalesmenPrevQuery);
        $activeSalesmenPrev = $activeSalesmenPrevQuery->count();

        $onFieldTodayQuery = Visit::query()->whereBetween('visit_date', [$today, $now]);
        BranchAccess::constrainRelation($onFieldTodayQuery, 'salesman');
        $onFieldToday = $onFieldTodayQuery->distinct('salesman_id')->count('salesman_id');
        $salesmenGrowth = $this->growth($activeSalesmen, $activeSalesmenPrev);

        $visitsYesterdayQuery = Visit::query()->whereBetween('visit_date', [$yesterday, $today->copy()->subSecond()]);
        BranchAccess::constrainRelation($visitsYesterdayQuery, 'salesman');
        $visitsYesterday = $visitsYesterdayQuery->count();

        $visitsThisWeekQuery = Visit::query()->whereBetween('visit_date', [$weekStart, $now]);
        BranchAccess::constrainRelation($visitsThisWeekQuery, 'salesman');
        $visitsThisWeek = $visitsThisWeekQuery->count();
        $visitsGrowth = $this->growth($visitsToday, $visitsYesterday);

        $catalogsThisMonthQuery = CatalogDispatch::query()->whereBetween('dispatched_at', [$monthStart, $now]);
        BranchAccess::constrainRelation($catalogsThisMonthQuery, 'salesman');
        $catalogsThisMonth = (int) $catalogsThisMonthQuery->sum('quantity');

        $returnsThisMonthQuery = CustomerCatalogReturn::query()->whereBetween('returned_at', [$monthStart, $now]);
        BranchAccess::constrainRelation($returnsThisMonthQuery, 'salesman');
        $returnsThisMonth = (int) $returnsThisMonthQuery->sum('quantity');

        $damagesThisMonthQuery = CustomerCatalogDamage::query()->whereNotNull('customer_id')->whereBetween('reported_at', [$monthStart, $now]);
        BranchAccess::constrainRelation($damagesThisMonthQuery, 'salesman');
        $damagesThisMonth = (int) $damagesThisMonthQuery->sum('quantity');

        $catalogsThisMonth = max(0, $catalogsThisMonth - $returnsThisMonth - $damagesThisMonth);

        $catalogsPriorQuery = CatalogDispatch::query()->whereBetween('dispatched_at', [$priorMonthStart, $priorMonthSamePoint]);
        BranchAccess::constrainRelation($catalogsPriorQuery, 'salesman');
        $catalogsPriorSamePoint = (int) $catalogsPriorQuery->sum('quantity');

        $returnsPriorQuery = CustomerCatalogReturn::query()->whereBetween('returned_at', [$priorMonthStart, $priorMonthSamePoint]);
        BranchAccess::constrainRelation($returnsPriorQuery, 'salesman');
        $returnsPrior = (int) $returnsPriorQuery->sum('quantity');

        $damagesPriorQuery = CustomerCatalogDamage::query()->whereNotNull('customer_id')->whereBetween('reported_at', [$priorMonthStart, $priorMonthSamePoint]);
        BranchAccess::constrainRelation($damagesPriorQuery, 'salesman');
        $damagesPrior = (int) $damagesPriorQuery->sum('quantity');

        $catalogsPriorSamePoint = max(0, $catalogsPriorSamePoint - $returnsPrior - $damagesPrior);
        $catalogsGrowth = $this->growth($catalogsThisMonth, $catalogsPriorSamePoint);

        $customersTotalQuery = Customer::query();
        BranchAccess::constrain($customersTotalQuery);
        $customersTotal = $customersTotalQuery->count();

        $customersPrevQuery = Customer::query()->where('created_at', '<', $monthStart);
        BranchAccess::constrain($customersPrevQuery);
        $customersPrevTotal = $customersPrevQuery->count();

        $customersWeekQuery = Customer::query()->where('created_at', '>=', $weekStart);
        BranchAccess::constrain($customersWeekQuery);
        $customersThisWeek = $customersWeekQuery->count();
        $customersGrowth = $this->growth($customersTotal, $customersPrevTotal);

        $lowStockBatches = $this->lowStockBatchQuery()->get(['id', 'branch_id']);
        $lowStockCount = $lowStockBatches->count();
        $lowStockBranches = $lowStockBatches->pluck('branch_id')->filter()->unique()->count();

        $pendingAllocationsQuery = CatalogAllocation::query()
            ->where('status', 'active')
            ->whereRaw('(CAST(quantity AS SIGNED) - CAST(consumed_quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) > 0');
        BranchAccess::constrainRelation($pendingAllocationsQuery, 'batch');
        $pendingAllocations = $pendingAllocationsQuery
            ->selectRaw('COALESCE(SUM(CAST(quantity AS SIGNED) - CAST(consumed_quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)), 0) as total_remaining, COUNT(*) as total_count')
            ->first();
        $pendingDispatchQty = (int) ($pendingAllocations->total_remaining ?? 0);
        $pendingAllocationsCount = (int) ($pendingAllocations->total_count ?? 0);

        return [
            [
                'icon' => 'users',
                'label' => 'Active Salesmen',
                'value' => number_format($activeSalesmen),
                'raw' => $activeSalesmen,
                'meta' => $onFieldToday.' on field today',
                'trend' => $salesmenGrowth['label'],
                'up' => $salesmenGrowth['up'],
            ],
            [
                'icon' => 'map-pin',
                'label' => 'Visits Today',
                'value' => number_format($visitsToday),
                'raw' => $visitsToday,
                'meta' => number_format($visitsThisWeek).' this week',
                'trend' => $visitsGrowth['label'],
                'up' => $visitsGrowth['up'],
            ],
            [
                'icon' => 'book-open',
                'label' => 'Catalogs Distributed',
                'value' => number_format($catalogsThisMonth),
                'raw' => $catalogsThisMonth,
                'meta' => 'This month',
                'trend' => $catalogsGrowth['label'],
                'up' => $catalogsGrowth['up'],
            ],
            [
                'icon' => 'identification',
                'label' => 'Registered Customers',
                'value' => number_format($customersTotal),
                'raw' => $customersTotal,
                'meta' => number_format($customersThisWeek).' added this week',
                'trend' => $customersGrowth['label'],
                'up' => $customersGrowth['up'],
            ],
            [
                'icon' => 'archive-box',
                'label' => 'Low Stock Alerts',
                'value' => number_format($lowStockCount),
                'raw' => $lowStockCount,
                'meta' => 'Across '.$lowStockBranches.' branch'.($lowStockBranches === 1 ? '' : 'es'),
                'trend' => null,
                'up' => false,
            ],
            [
                'icon' => 'truck',
                'label' => 'Pending Dispatches',
                'value' => number_format($pendingAllocationsCount),
                'raw' => $pendingAllocationsCount,
                'meta' => number_format($pendingDispatchQty).' units awaiting dispatch',
                'trend' => null,
                'up' => false,
            ],
        ];
    }

    private function growth(float $current, float $previous): array
    {
        if ($previous > 0) {
            $delta = round((($current - $previous) / $previous) * 100, 1);
        } elseif ($current > 0) {
            $delta = 100.0;
        } else {
            return ['label' => null, 'up' => true];
        }

        return ['label' => ($delta >= 0 ? '+' : '').$delta.'%', 'up' => $delta >= 0];
    }

    public function visitsTrend(?int $salesmanId = null): array
    {
        $now = Carbon::now();
        $start = $now->copy()->subDays(6)->startOfDay();

        $rowsQuery = Visit::query()->whereBetween('visit_date', [$start, $now]);
        if ($salesmanId) {
            $rowsQuery->where('salesman_id', $salesmanId);
        }
        BranchAccess::constrainRelation($rowsQuery, 'salesman');
        $rows = $rowsQuery
            ->selectRaw('DATE(visit_date) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $trend = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = $now->copy()->subDays($i);
            $key = $date->format('Y-m-d');
            $trend[] = [
                'day' => $date->format('D'),
                'date' => $date->format('d M'),
                'value' => (int) ($rows[$key] ?? 0),
            ];
        }

        return $trend;
    }

    private function regions(Carbon $monthStart, Carbon $now): array
    {
        $salesmenByCountryQuery = Salesman::query()->where('is_active', true);
        BranchAccess::constrain($salesmenByCountryQuery);
        $salesmenByCountry = $salesmenByCountryQuery
            ->selectRaw('country_id, COUNT(*) as total, SUM(target_visits) as target_visits')
            ->groupBy('country_id')
            ->get()
            ->keyBy('country_id');

        if ($salesmenByCountry->isEmpty()) {
            return [];
        }

        $visitsByCountryQuery = Visit::query()
            ->join('salesmen', 'salesmen.id', '=', 'visits.salesman_id')
            ->whereBetween('visits.visit_date', [$monthStart, $now]);
        BranchAccess::constrain($visitsByCountryQuery, 'salesmen.branch_id');
        $visitsByCountry = $visitsByCountryQuery
            ->selectRaw('salesmen.country_id as country_id, COUNT(*) as total')
            ->groupBy('salesmen.country_id')
            ->pluck('total', 'country_id');

        $countryNames = Country::query()->whereIn('id', $salesmenByCountry->keys())->pluck('name', 'id');

        return $salesmenByCountry
            ->map(function ($row, $countryId) use ($countryNames, $visitsByCountry) {
                $target = (int) $row->target_visits;
                $visits = (int) ($visitsByCountry[$countryId] ?? 0);

                return [
                    'name' => $countryNames[$countryId] ?? 'Unassigned',
                    'visits' => $visits,
                    'target' => $target,
                    'percent' => $target > 0 ? min(100, (int) round(($visits / $target) * 100)) : 0,
                ];
            })
            ->sortByDesc('visits')
            ->values()
            ->all();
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

    private function recentVisits(): array
    {
        $timezone = $this->resolveTimezone();

        $recentQuery = Visit::query()
            ->with([
                'customer:id,name,shop_name',
                'salesman.user:id,name',
                'salesman.branch:id,name',
            ]);

        BranchAccess::constrainRelation($recentQuery, 'salesman');

        return $recentQuery
            ->latest('visit_date')
            ->take(self::RECENT_VISITS_LIMIT)
            ->get()
            ->map(fn (Visit $visit) => [
                'code' => $visit->code,
                'customer' => $visit->customer?->shop_name ?: ($visit->customer?->name ?: 'Unknown customer'),
                'salesman' => $visit->salesman?->user?->name ?? 'Unknown',
                'branch' => $visit->salesman?->branch?->name ?? 'Unassigned',
                'visit_type' => $visit->visit_type,

                'time' => $visit->visit_date
                    ? $visit->visit_date
                        ->timezone($timezone)
                        ->format('d M Y, h:i A')
                    : '—',
                'time_iso' => $visit->visit_date?->toJSON(),
            ])
            ->all();
    }

    private function recentDispatches(): array
    {
        $timezone = $this->resolveTimezone();

        $recentQuery = CatalogDispatch::query()
            ->with([
                'visit:id,code',
                'customer:id,name,shop_name',
                'salesman.user:id,name',
                'salesman.branch:id,name',
                'catalog:id,name',
            ]);

        BranchAccess::constrainRelation($recentQuery, 'salesman');

        return $recentQuery
            ->latest('dispatched_at')
            ->take(self::RECENT_DISPATCHES_LIMIT)
            ->get()
            ->map(fn (CatalogDispatch $dispatch) => [
                'code' => $dispatch->visit?->code ?? sprintf('D%05d', $dispatch->id),
                'catalog' => $dispatch->catalog?->name ?? 'Unknown catalog',
                'customer' => $dispatch->customer?->shop_name ?: ($dispatch->customer?->name ?: 'Unknown customer'),
                'salesman' => $dispatch->salesman?->user?->name ?? 'Unknown',
                'branch' => $dispatch->salesman?->branch?->name ?? 'Unassigned',
                'quantity' => (int) $dispatch->quantity,
                'time' => $dispatch->dispatched_at
                    ? $dispatch->dispatched_at->timezone($timezone)->format('d M Y, h:i A')
                    : '—',
                'time_iso' => $dispatch->dispatched_at?->toJSON(),
            ])
            ->all();
    }

    private function topSalesmen(Carbon $monthStart, Carbon $now): array
    {
        $salesmenQuery = Salesman::query()
            ->where('is_active', true)
            ->where('target_visits', '>', 0)
            ->with(['user:id,name', 'branch:id,name', 'country:id,name']);
        BranchAccess::constrain($salesmenQuery);
        $salesmen = $salesmenQuery->get();

        if ($salesmen->isEmpty()) {
            return [];
        }

        $visitCounts = Visit::query()
            ->whereIn('salesman_id', $salesmen->pluck('id'))
            ->whereBetween('visit_date', [$monthStart, $now])
            ->selectRaw('salesman_id, COUNT(*) as total')
            ->groupBy('salesman_id')
            ->pluck('total', 'salesman_id');

        return $salesmen
            ->map(fn (Salesman $salesman) => [
                'name' => $salesman->user?->name ?? 'Unknown',
                'branch' => $salesman->branch?->name ?? $salesman->country?->name ?? 'Unassigned',
                'visits' => (int) ($visitCounts[$salesman->id] ?? 0),
                'target' => (int) $salesman->target_visits,
            ])
            ->sortByDesc('visits')
            ->take(self::TOP_SALESMEN_LIMIT)
            ->values()
            ->all();
    }

    private function lowStockBatchQuery(): Builder
    {
        $query = CatalogBatch::query()
            ->whereRaw('(available_stock + allocated_stock) > 0')
            ->whereRaw('available_stock <= ? * (available_stock + allocated_stock)', [self::LOW_STOCK_RATIO]);
        BranchAccess::constrain($query);

        return $query;
    }

    private function stockAlerts(): array
    {
        return $this->lowStockBatchQuery()
            ->with(['catalog:id,name', 'branch:id,name'])
            ->get()
            ->map(function (CatalogBatch $batch) {
                $total = $batch->available_stock + $batch->allocated_stock;
                $remainingPct = $total > 0 ? round(($batch->available_stock / $total) * 100, 1) : 0.0;

                return [
                    'catalog' => $batch->catalog?->name ?? 'Unknown catalog',
                    'branch' => $batch->branch?->name ?? 'Unassigned',
                    'available' => (int) $batch->available_stock,
                    'threshold' => (int) round($total * self::LOW_STOCK_RATIO),
                    'level' => $remainingPct <= (self::CRITICAL_STOCK_RATIO * 100) ? 'Critical' : 'Low',
                    'remaining_pct' => $remainingPct,
                ];
            })
            ->sortBy('remaining_pct')
            ->take(self::STOCK_ALERTS_LIMIT)
            ->values()
            ->all();
    }

    private function activity(): array
    {
        $logQuery = UserActivityLog::query()
            ->with('user:id,name')
            ->where('status', UserActivityLog::STATUS_SUCCESS)
            ->latest('created_at')
            ->limit(self::ACTIVITY_LIMIT);
        BranchAccess::constrain($logQuery);

        $fromLogs = $logQuery->get();

        if ($fromLogs->isNotEmpty()) {
            return $fromLogs
                ->map(fn (UserActivityLog $log) => [
                    'user' => $log->user?->name ?? 'System',
                    'action' => $log->description
                        ?? trim(($log->log_name ?? 'activity').' '.$log->event),
                    'time' => $log->created_at?->diffForHumans() ?? '',
                ])
                ->values()
                ->all();
        }

        $events = collect();

        $visitActivity = Visit::query()->with(['customer:id,name,shop_name', 'salesman.user:id,name']);
        BranchAccess::constrainRelation($visitActivity, 'salesman');
        $visitActivity->latest('created_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (Visit $visit) use ($events) {
                $customerName = $visit->customer?->shop_name ?: ($visit->customer?->name ?: 'a customer');
                $events->push([
                    'user' => $visit->salesman?->user?->name ?? 'A salesman',
                    'action' => 'logged a visit at '.$customerName,
                    'time' => $visit->created_at,
                ]);
            });

        $customerActivity = Customer::query()->with('registeredBy:id,name');
        BranchAccess::constrain($customerActivity);
        $customerActivity->latest('created_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (Customer $customer) use ($events) {
                $customerName = $customer->shop_name ?: ($customer->name ?: 'a customer');
                $events->push([
                    'user' => $customer->registeredBy?->name ?? 'System',
                    'action' => 'registered a new customer, '.$customerName,
                    'time' => $customer->created_at,
                ]);
            });

        $dispatchActivity = CatalogDispatch::query()->with(['salesman.user:id,name', 'catalog:id,name', 'customer:id,name,shop_name']);
        BranchAccess::constrainRelation($dispatchActivity, 'salesman');
        $dispatchActivity->latest('created_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (CatalogDispatch $dispatch) use ($events) {
                $customerName = $dispatch->customer?->shop_name ?: ($dispatch->customer?->name ?: 'a customer');
                $events->push([
                    'user' => $dispatch->salesman?->user?->name ?? 'A salesman',
                    'action' => 'dispatched '.$dispatch->quantity.' × '.($dispatch->catalog?->name ?? 'catalogs').' to '.$customerName,
                    'time' => $dispatch->created_at,
                ]);
            });

        $allocationActivity = CatalogAllocation::query()->with(['salesman.user:id,name', 'catalog:id,name', 'allocator:id,name']);
        BranchAccess::constrainRelation($allocationActivity, 'batch');
        $allocationActivity->latest('created_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (CatalogAllocation $allocation) use ($events) {
                $events->push([
                    'user' => $allocation->allocator?->name ?? 'System',
                    'action' => 'allocated '.$allocation->quantity.' × '.($allocation->catalog?->name ?? 'catalogs').' to '.($allocation->salesman?->user?->name ?? 'a salesman'),
                    'time' => $allocation->created_at,
                ]);
            });

        $returnActivity = SalesmanCatalogReturn::query()->with(['salesman.user:id,name', 'catalog:id,name']);
        BranchAccess::constrainRelation($returnActivity, 'salesman');
        $returnActivity->latest('returned_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (SalesmanCatalogReturn $ret) use ($events) {
                $events->push([
                    'user' => $ret->salesman?->user?->name ?? 'A salesman',
                    'action' => 'returned '.$ret->quantity.' × '.($ret->catalog?->name ?? 'catalogs').' to godown',
                    'time' => $ret->returned_at,
                ]);
            });

        $damageActivity = CustomerCatalogDamage::query()->with(['salesman.user:id,name', 'catalog:id,name', 'customer:id,name,shop_name']);
        BranchAccess::constrainRelation($damageActivity, 'salesman');
        $damageActivity->latest('reported_at')
            ->take(self::ACTIVITY_LIMIT)
            ->get()
            ->each(function (CustomerCatalogDamage $dmg) use ($events) {
                $target = $dmg->customer ? 'for '.($dmg->customer->shop_name ?? $dmg->customer->name) : 'from salesman stock';
                $events->push([
                    'user' => $dmg->salesman?->user?->name ?? 'A salesman',
                    'action' => 'reported '.$dmg->quantity.' × '.($dmg->catalog?->name ?? 'catalogs').' as '.$dmg->type.' '.$target,
                    'time' => $dmg->reported_at,
                ]);
            });

        return $events
            ->filter(fn (array $event) => $event['time'] !== null)
            ->sortByDesc(fn (array $event) => $event['time'])
            ->take(self::ACTIVITY_LIMIT)
            ->map(fn (array $event) => [
                'user' => $event['user'],
                'action' => $event['action'],
                'time' => $event['time']->diffForHumans(),
            ])
            ->values()
            ->all();
    }

    private function customerLocations(): array
    {
        $totalCustomersQuery = Customer::query()->where('status', 'active');
        BranchAccess::constrain($totalCustomersQuery);
        $totalCustomers = $totalCustomersQuery->count();

        $customersQuery = Customer::query()
            ->where('status', 'active')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('customerGroup:id,name');
        BranchAccess::constrain($customersQuery);
        $customers = $customersQuery->get(['id', 'code', 'name', 'shop_name', 'phone', 'address', 'city', 'customer_group_id', 'latitude', 'longitude']);

        $groups = $customers
            ->pluck('customerGroup')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->map(fn ($group) => ['id' => $group->id, 'name' => $group->name])
            ->all();

        $showRouteExists = Route::has('customers.show');

        $points = $customers
            ->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'shop_name' => $customer->shop_name,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'city' => $customer->city,
                'customer_group_id' => $customer->customer_group_id,
                'customer_group' => $customer->customerGroup?->name ?? 'Ungrouped',
                'url' => $showRouteExists ? route('customers.show', $customer->id) : null,
                'lat' => (float) $customer->latitude,
                'lng' => (float) $customer->longitude,
            ])
            ->values()
            ->all();

        return [
            'total' => $totalCustomers,
            'plotted' => count($points),
            'groups' => $groups,
            'points' => $points,
        ];
    }

    private function salesmenList(): array
    {
        $query = Salesman::query()
            ->with('user:id,name')
            ->where('is_active', true);

        BranchAccess::constrain($query);

        return $query->get()
            ->map(fn (Salesman $salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name ?? 'Salesman #'.$salesman->id,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
