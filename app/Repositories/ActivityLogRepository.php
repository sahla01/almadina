<?php

namespace App\Repositories;

use App\Contracts\Repositories\ActivityLogRepositoryInterface;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ActivityLogRepository implements ActivityLogRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['created_at', 'id', 'event', 'log_name', 'status', 'source'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = $this->filteredQuery($filters)
            ->with([
                'user:id,name,email,role',
                'impersonator:id,name',
                'country:id,name',
                'branch:id,name,code',
            ])
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (UserActivityLog $log) => $this->transform($log));

        return $paginator;
    }

    public function stats(array $filters = []): array
    {
        $base = $this->filteredQuery($filters);

        $today = now()->toDateString();

        return [
            'total' => (clone $base)->count(),
            'today' => (clone $base)->whereDate('created_at', $today)->count(),
            'web' => (clone $base)->where('source', UserActivityLog::SOURCE_WEB)->count(),
            'api' => (clone $base)->where('source', UserActivityLog::SOURCE_API)->count(),
            'failed' => (clone $base)->where('status', UserActivityLog::STATUS_FAILED)->count(),
            'success' => (clone $base)->where('status', UserActivityLog::STATUS_SUCCESS)->count(),
        ];
    }

    public function find(int $id, bool $applyBranchScope = true): ?UserActivityLog
    {
        $query = UserActivityLog::query()
            ->with([
                'user:id,name,email,role,phone',
                'impersonator:id,name,email',
                'country:id,name',
                'branch:id,name,code',
            ]);

        if ($applyBranchScope) {
            $this->applyBranchScope($query);
        }

        return $query->find($id);
    }

    public function permanentlyDelete(UserActivityLog $log): bool
    {
        return (bool) $log->delete();
    }

    public function permanentlyDeleteByIds(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return 0;
        }

        $query = UserActivityLog::query()->whereIn('id', $ids);
        $this->applyBranchScope($query);

        return (int) $query->delete();
    }

    public function permanentlyDeleteMatching(array $filters): int
    {
        return (int) $this->filteredQuery($filters)->delete();
    }

    public function countMatching(array $filters): int
    {
        return (int) $this->filteredQuery($filters)->count();
    }

    public function filterOptions(): array
    {
        $base = UserActivityLog::query();
        $this->applyBranchScope($base);

        return [
            'log_names' => (clone $base)
                ->whereNotNull('log_name')
                ->distinct()
                ->orderBy('log_name')
                ->pluck('log_name')
                ->filter()
                ->values()
                ->all(),
            'events' => (clone $base)
                ->whereNotNull('event')
                ->distinct()
                ->orderBy('event')
                ->pluck('event')
                ->filter()
                ->values()
                ->all(),
            'sources' => (clone $base)
                ->whereNotNull('source')
                ->distinct()
                ->orderBy('source')
                ->pluck('source')
                ->filter()
                ->values()
                ->all(),
            'statuses' => (clone $base)
                ->whereNotNull('status')
                ->distinct()
                ->orderBy('status')
                ->pluck('status')
                ->filter()
                ->values()
                ->all(),
        ];
    }

    public function recentFeed(int $limit = 7): array
    {
        $query = UserActivityLog::query()
            ->with('user:id,name')
            ->latest('created_at')
            ->limit($limit);

        $this->applyBranchScope($query);

        return $query->get()
            ->map(fn (UserActivityLog $log) => [
                'user' => $log->user?->name ?? 'System',
                'action' => $log->description
                    ?? Str::of(($log->log_name ?? 'activity').' '.$log->event)->replace('_', ' ')->headline()->toString(),
                'time' => $log->created_at?->format('d M Y, H:i') ?? '',
                'time_human' => $log->created_at?->diffForHumans() ?? '',
                'source' => $log->source,
            ])
            ->all();
    }

    public function userOptions(): Collection
    {
        $query = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->select(['id', 'name', 'email', 'branch_id']);

        BranchAccess::constrain($query);

        return $query->limit(500)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<UserActivityLog>
     */
    private function filteredQuery(array $filters): Builder
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        $query = UserActivityLog::query();

        if (empty($filters['ignore_branch_scope'])) {
            $this->applyBranchScope($query, ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null);
        } elseif (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        return $query
            ->when($search !== '', function (Builder $q) use ($search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->whereRaw('LOWER(description) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(event) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(log_name) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(route_name) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(ip_address) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                            $userQuery->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                                ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"]);
                        });
                });
            })
            ->when(! empty($filters['user_id']), fn (Builder $q) => $q->where('user_id', (int) $filters['user_id']))
            ->when(! empty($filters['log_name']), fn (Builder $q) => $q->where('log_name', $filters['log_name']))
            ->when(! empty($filters['event']), fn (Builder $q) => $q->where('event', $filters['event']))
            ->when(! empty($filters['source']), fn (Builder $q) => $q->where('source', $filters['source']))
            ->when(! empty($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['country_id']), fn (Builder $q) => $q->where('country_id', (int) $filters['country_id']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['device_type']), fn (Builder $q) => $q->where('device_type', $filters['device_type']))
            ->when(! empty($filters['platform']), fn (Builder $q) => $q->where('platform', $filters['platform']))
            ->when(! empty($filters['only_failed']), fn (Builder $q) => $q->where('status', UserActivityLog::STATUS_FAILED))
            ->when(! empty($filters['older_than_days']), function (Builder $q) use ($filters) {
                $days = max(1, (int) $filters['older_than_days']);
                $q->where('created_at', '<', now()->subDays($days)->startOfDay());
            })
            ->when(! empty($filters['before']), fn (Builder $q) => $q->where('created_at', '<', $filters['before']));
    }

    /**
     * @param  Builder<UserActivityLog>  $query
     */
    private function applyBranchScope(Builder $query, ?int $filterBranchId = null): void
    {
        BranchAccess::constrain($query, 'branch_id', $filterBranchId);
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(UserActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'log_name' => $log->log_name,
            'event' => $log->event,
            'description' => $log->description,
            'user' => $log->user ? [
                'id' => $log->user->id,
                'name' => $log->user->name,
                'email' => $log->user->email,
                'role' => $log->user->role,
            ] : null,
            'impersonator' => $log->impersonator?->name,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'subject_label' => $log->subjectLabel(),
            'properties' => $log->properties,
            'batch_uuid' => $log->batch_uuid,
            'country' => $log->country?->name,
            'branch' => $log->branch?->name,
            'branch_code' => $log->branch?->code,
            'source' => $log->source,
            'device_type' => $log->device_type,
            'platform' => $log->platform,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'session_id' => $log->session_id,
            'url' => $log->url,
            'route_name' => $log->route_name,
            'http_method' => $log->http_method,
            'status' => $log->status,
            'error_message' => $log->error_message,
            'created_at' => $log->created_at?->format('Y-m-d H:i:s'),
            'created_at_human' => $log->created_at?->diffForHumans(),
        ];
    }
}
