<?php

namespace App\Services;

use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DirectorVisitAnalysisService
{
    public function visitAnalysis(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $branchId = $this->parseBranchId($request);
        $period = strtolower(trim((string) $request->query('period', 'month')));

        if (! in_array($period, ['today', 'week', 'month', 'year'], true)) {
            $period = 'month';
        }

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $now = Carbon::now();

        $salesmanId = $this->parseSalesmanId($request);

        if ($salesmanId !== null) {
            $this->validateSalesmanAccess($salesmanId, $branchId, $user);
        }
        [$currentStart, $currentEnd, $prevStart, $prevEnd, $prevLabel] = $this->resolveDateRanges($period, $now);

        $baseVisitQuery = Visit::query();

        BranchAccess::constrainRelation(
            $baseVisitQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        if ($salesmanId !== null) {
            $baseVisitQuery->where('salesman_id', $salesmanId);
        }

        // Total Visits Card
        $currentVisitsCount = (int) (clone $baseVisitQuery)
            ->whereBetween('visit_date', [$currentStart, $currentEnd])
            ->count();

        $prevVisitsCount = (int) (clone $baseVisitQuery)
            ->whereBetween('visit_date', [$prevStart, $prevEnd])
            ->count();

        // Catalogs distributed during the visits in this period
        $catalogsQuery = CatalogDispatch::query()
            ->where(function ($dq) use ($currentStart, $currentEnd, $branchId, $salesmanId, $user) {
                $dq->whereHas('visit', function ($vq) use ($currentStart, $currentEnd, $branchId, $salesmanId, $user) {
                    $vq->whereBetween('visit_date', [$currentStart, $currentEnd]);
                    if ($salesmanId !== null) {
                        $vq->where('salesman_id', $salesmanId);
                    }
                    BranchAccess::constrainRelation($vq, 'salesman', 'branch_id', $branchId, $user);
                })
                    ->orWhere(function ($oq) use ($currentStart, $currentEnd, $branchId, $salesmanId, $user) {
                        $oq->whereBetween('dispatched_at', [$currentStart, $currentEnd]);
                        if ($salesmanId !== null) {
                            $oq->where('salesman_id', $salesmanId);
                        }
                        BranchAccess::constrainRelation($oq, 'salesman', 'branch_id', $branchId, $user);
                    });
            });

        if ($salesmanId !== null) {
            $catalogsQuery->where('salesman_id', $salesmanId);
        }

        $catalogsCount = (int) $catalogsQuery->sum('quantity');

        $comparisonText = $this->calculateComparisonText($currentVisitsCount, $prevVisitsCount, $prevLabel);

        $mostVisited = $this->buildMostVisitedCustomers($baseVisitQuery, $currentStart, $currentEnd);

        $notVisitedOverview = $this->buildNotVisitedOverview($branchId, $salesmanId, $user, $now);

        $salesmanListQuery = BranchAccess::salesmenQuery($branchId, $user)
            ->with(['user:id,name', 'branch:id,name'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId));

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

        return [
            'status' => true,
            'message' => 'Visit analysis loaded successfully.',
            'result' => [
                'period' => $period,
                'selected_branch_id' => $branchId,
                'selected_salesman_id' => $salesmanId,
                'salesmen' => $salesmen,
                'summary' => [
                    'title' => 'Total visits',
                    'total_visits' => $currentVisitsCount,
                    'catalogs' => $catalogsCount,
                    'formatted_visits' => (string) $currentVisitsCount,
                    'formatted_catalogs' => $catalogsCount.' Catalogs',
                    'comparison_text' => $comparisonText,
                ],
                'most_visited_customers' => $mostVisited,
                'not_visited_recently' => $notVisitedOverview,
            ],
        ];
    }

    public function mostVisitedCustomers(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();

        $branchId = $this->parseBranchId($request);
        $salesmanId = $this->parseSalesmanId($request);

        $period = strtolower(trim((string) $request->query('period', 'month')));

        if (! in_array($period, ['today', 'week', 'month', 'year'], true)) {
            $period = 'month';
        }

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        if ($salesmanId !== null) {
            $this->validateSalesmanAccess($salesmanId, $branchId, $user);
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $now = Carbon::now();

        [$currentStart, $currentEnd] = $this->resolveDateRanges($period, $now);

        $baseVisitQuery = Visit::query();

        BranchAccess::constrainRelation(
            $baseVisitQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        if ($salesmanId !== null) {
            $baseVisitQuery->where('salesman_id', $salesmanId);
        }

        $visits = (clone $baseVisitQuery)
            ->whereBetween('visit_date', [$currentStart, $currentEnd])
            ->selectRaw('customer_id, COUNT(*) as visits_count')
            ->groupBy('customer_id')
            ->orderByDesc('visits_count')
            ->orderBy('customer_id')
            ->with(['customer:id,name,shop_name,code'])
            ->paginate($perPage, ['*'], 'page', $page);

        $customers = $visits->getCollection()
            ->map(function ($item) {
                $shopName = $item->customer?->shop_name
                    ?: ($item->customer?->name ?: 'Customer');

                return [
                    'customer_id' => $item->customer_id,
                    'customer_code' => $item->customer?->code,
                    'shop_name' => $shopName,
                    'visits_count' => (int) $item->visits_count,
                ];
            })
            ->values();

        return [
            'status' => true,
            'message' => 'Most visited customers loaded successfully.',
            'result' => [
                'period' => $period,
                'selected_branch_id' => $branchId,
                'selected_salesman_id' => $salesmanId,
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'per_page' => $visits->perPage(),
                'total' => $visits->total(),
                'from' => $visits->firstItem(),
                'to' => $visits->lastItem(),
                'customers' => $customers,
            ],
        ];
    }

    public function notVisitedCustomers(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $branchId = $this->parseBranchId($request);
        $salesmanId = $this->parseSalesmanId($request);
        $search = trim((string) $request->query('search', ''));
        $daysThreshold = max(1, (int) $request->query('days', 15));
        $page = max(1, (int) $request->query('page', 1));
        $perPageParam = $request->query('per_page', 15);

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $this->validateSalesmanAccess($salesmanId, $branchId, $user);

        $now = Carbon::now();
        $cutoffDate = $now->copy()->subDays($daysThreshold);

        $customerQuery = Customer::query()
            ->withMax('visits as last_visit_date', 'visit_date')
            ->with([
                'salesman.user:id,name',
                'salesman.branch.country:id,name,code',
                'salesman.country:id,name,code',
                'branch:id,name,country_id',
                'branch.country:id,name,code',
                'country:id,name,code',
                'area:id,name',
            ]);

        if ($salesmanId !== null) {
            $customerQuery->where('salesman_id', $salesmanId);
        }

        BranchAccess::constrain($customerQuery, 'branch_id', $branchId, $user);

        $customerQuery
            ->whereDoesntHave('visits', function ($vq) use ($cutoffDate) {
                $vq->where('visit_date', '>=', $cutoffDate);
            })
            ->whereNotExists(function ($query) use ($cutoffDate) {
                $query->selectRaw('1')
                    ->from('catalog_dispatches')
                    ->whereColumn('catalog_dispatches.customer_id', 'customers.id')
                    ->where('catalog_dispatches.dispatched_at', '>=', $cutoffDate);
            });

        $customerQuery->where(function ($q) use ($cutoffDate) {
            $q->whereHas('visits')
                ->orWhere('created_at', '<=', $cutoffDate);
        });

        if ($search !== '') {
            $customerQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('salesman.user', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $customers = $customerQuery->get();

        $salesmen = BranchAccess::salesmenQuery($branchId, $user)
            ->with(['user:id,name', 'branch:id,name'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get()
            ->map(fn (Salesman $salesman) => [
                'id' => (int) $salesman->id,
                'salesman_id' => (int) $salesman->id,
                'name' => $salesman->user?->name ?? '—',
                'employee_code' => $salesman->employee_code,
                'branch_id' => (int) $salesman->branch_id,
                'branch_name' => $salesman->branch?->name,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $items = $customers->map(function (Customer $customer) use ($now) {
            $lastVisit = $customer->last_visit_date ? Carbon::parse($customer->last_visit_date) : null;
            $referenceDate = $lastVisit ?? Carbon::parse($customer->created_at);
            $daysNotVisited = max(0, (int) $referenceDate->diffInDays($now));

            $salesmanName = $customer->salesman?->user?->name ?? 'Salesman';
            $country = $customer->salesman?->branch?->country?->code
                ?: $customer->salesman?->country?->code
                ?: $customer->branch?->country?->code
                ?: $customer->country?->code
                ?: $customer->salesman?->branch?->country?->name
                ?: '';

            $subtitle = $country ? "Assigned to {$salesmanName} · {$country}" : "Assigned to {$salesmanName}";
            $shopName = $customer->shop_name ?: ($customer->name ?: 'Customer');

            return [
                'customer_id' => $customer->id,
                'customer_code' => $customer->code,
                'customer_name' => $customer->name,
                'shop_name' => $shopName,
                'salesman_name' => $salesmanName,
                'country' => $country,
                'branch' => $customer->branch?->name,
                'area' => $this->formatAreaName($customer->area?->name),
                'subtitle' => $subtitle,
                'days_not_visited' => $daysNotVisited,
                'formatted_days' => "{$daysNotVisited} days",
                'last_visit_date' => $lastVisit ? $lastVisit->format('d M Y') : null,
            ];
        })->sortByDesc('days_not_visited')->values();

        $paginated = $this->paginateCollection($items, $page, $perPageParam);

        return [
            'status' => true,
            'message' => 'Not visited customers loaded successfully.',
            'result' => [
                'title' => 'Not visited recently',
                'threshold_days' => $daysThreshold,
                'badge' => $paginated['total']." over {$daysThreshold} days",
                'selected_branch_id' => $branchId,
                'selected_salesman_id' => $salesmanId,
                'salesmen' => $salesmen,
                'current_page' => $paginated['current_page'],
                'last_page' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
                'from' => $paginated['from'],
                'to' => $paginated['to'],
                'customers' => $paginated['data'],
            ],
        ];
    }

    private function resolveDateRanges(string $period, Carbon $now): array
    {
        return match ($period) {
            'today' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                'Yesterday',
            ],
            'week' => [
                $now->copy()->startOfWeek(),
                $now->copy()->endOfWeek(),
                $now->copy()->subWeek()->startOfWeek(),
                $now->copy()->subWeek()->endOfWeek(),
                'last week',
            ],
            'year' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
                $now->copy()->subYear()->startOfYear(),
                $now->copy()->subYear()->endOfYear(),
                (string) ($now->year - 1),
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
                $now->copy()->subMonth()->startOfMonth(),
                $now->copy()->subMonth()->endOfMonth(),
                $now->copy()->subMonth()->format('M'),
            ],
        };
    }

    private function calculateComparisonText(int $current, int $prev, string $prevLabel): string
    {
        if ($prev > 0) {
            $diff = $current - $prev;
            $percentage = (int) round(($diff / $prev) * 100);
            $sign = $percentage >= 0 ? '+' : '';

            return "{$sign}{$percentage}% vs {$prevLabel}";
        }

        if ($current > 0) {
            return "+100% vs {$prevLabel}";
        }

        return "0% vs {$prevLabel}";
    }

    private function buildMostVisitedCustomers($baseQuery, Carbon $start, Carbon $end): array
    {
        $topVisits = (clone $baseQuery)
            ->whereBetween('visit_date', [$start, $end])
            ->selectRaw('customer_id, COUNT(*) as visits_count')
            ->groupBy('customer_id')
            ->orderByDesc('visits_count')
            ->take(5)
            ->with(['customer:id,name,shop_name,code'])
            ->get();

        return $topVisits->map(function ($item) {
            $shopName = $item->customer?->shop_name ?: ($item->customer?->name ?: 'Customer');
            $count = (int) $item->visits_count;

            return [
                'customer_id' => $item->customer_id,
                'customer_code' => $item->customer?->code,
                'shop_name' => $shopName,
                'visits_count' => $count,
            ];
        })->values()->all();
    }

    private function buildNotVisitedOverview(?int $branchId, ?int $salesmanId, $user, Carbon $now): array
    {
        $cutoffDate = $now->copy()->subDays(15);

        $customerQuery = Customer::query()
            ->withMax('visits as last_visit_date', 'visit_date')
            ->withMax('dispatches as last_dispatch_date', 'dispatched_at')
            ->with([
                'salesman.user:id,name',
                'salesman.branch.country:id,name,code',
                'salesman.country:id,name,code',
                'branch:id,name,country_id',
                'branch.country:id,name,code',
                'country:id,name,code',
            ]);

        BranchAccess::constrain($customerQuery, 'branch_id', $branchId, $user);
        if ($salesmanId !== null) {
            $customerQuery->where('salesman_id', $salesmanId);
        }

        // Customers who have NO visit and NO dispatch within the last 15 days
        $customerQuery
            ->whereDoesntHave('visits', function ($vq) use ($cutoffDate) {
                $vq->where('visit_date', '>=', $cutoffDate);
            })
            ->whereNotExists(function ($query) use ($cutoffDate) {
                $query->selectRaw('1')
                    ->from('catalog_dispatches')
                    ->whereColumn('catalog_dispatches.customer_id', 'customers.id')
                    ->where('catalog_dispatches.dispatched_at', '>=', $cutoffDate);
            });

        $customerQuery->where(function ($q) use ($cutoffDate) {
            $q->whereHas('visits')
                ->orWhere('created_at', '<=', $cutoffDate);
        });

        $customers = $customerQuery->get();
        $totalOver15Days = $customers->count();

        $preview = $customers->map(function (Customer $customer) use ($now) {
            $lastVisit = $customer->last_visit_date ? Carbon::parse($customer->last_visit_date) : null;
            $lastDispatch = $customer->last_dispatch_date ? Carbon::parse($customer->last_dispatch_date) : null;
            $lastActivity = $lastVisit && $lastDispatch ? ($lastVisit->gt($lastDispatch) ? $lastVisit : $lastDispatch) : ($lastVisit ?? $lastDispatch);
            $referenceDate = $lastActivity ?? Carbon::parse($customer->created_at);
            $daysNotVisited = max(0, (int) $referenceDate->diffInDays($now));

            $salesmanName = $customer->salesman?->user?->name ?? 'Salesman';
            $country = $customer->salesman?->branch?->country?->code
                ?: $customer->salesman?->country?->code
                ?: $customer->branch?->country?->code
                ?: $customer->country?->code
                ?: $customer->salesman?->branch?->country?->name
                ?: '';

            $subtitle = $country ? "Assigned to {$salesmanName} · {$country}" : "Assigned to {$salesmanName}";
            $customerName = $customer->name ?: ($customer->shop_name ?: 'Customer');

            return [
                'customer_id' => $customer->id,
                'customer_name' => $customerName,
                'shop_name' => $customer->shop_name ?: $customerName,
                'salesman_name' => $salesmanName,
                'country' => $country,
                'subtitle' => $subtitle,
                'days_not_visited' => $daysNotVisited,
                'formatted_days' => "{$daysNotVisited} days",
                'last_visit_date' => $lastVisit ? $lastVisit->format('d M Y') : null,
            ];
        })->sortByDesc('days_not_visited')->take(3)->values()->all();

        return [
            'title' => 'Not visited recently',
            'over_30_days_count' => $totalOver15Days,
            'badge' => "{$totalOver15Days} over 15 days",
            'preview' => $preview,
        ];
    }

    protected function parseBranchId(Request $request): ?int
    {
        $raw = $request->input('branch_id')
            ?? $request->query('branch_id')
            ?? $request->input('branchId')
            ?? $request->query('branchId')
            ?? $request->input('branch')
            ?? $request->query('branch')
            ?? $request->header('X-Branch-Id');

        if (in_array($raw, ['null', 'all', '', '0', 0], true)) {
            return null;
        }

        return (is_numeric($raw) && (int) $raw > 0) ? (int) $raw : null;
    }

    protected function parseSalesmanId(Request $request): ?int
    {
        $raw = $request->input('salesman_id')
            ?? $request->query('salesman_id')
            ?? $request->input('salesmanId')
            ?? $request->query('salesmanId')
            ?? $request->input('salesman')
            ?? $request->query('salesman');

        if (in_array($raw, ['null', 'all', '', '0', 0], true)) {
            return null;
        }

        return (is_numeric($raw) && (int) $raw > 0) ? (int) $raw : null;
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

    private function formatAreaName(?string $area): ?string
    {
        if ($area === null || trim($area) === '') {
            return null;
        }

        $cleaned = trim((string) preg_replace('/\s{2,}/', ' ', (string) preg_replace('/\s*\([^)]*\)/', '', $area)));

        return $cleaned !== '' ? $cleaned : null;
    }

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
}
