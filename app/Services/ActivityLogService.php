<?php

namespace App\Services;

use App\Contracts\Repositories\ActivityLogRepositoryInterface;
use App\Models\UserActivityLog;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ActivityLogService
{
    public function __construct(
        private ActivityLogRepositoryInterface $repository,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function stats(array $filters = []): array
    {
        return $this->repository->stats($filters);
    }

    public function find(int $id, bool $applyBranchScope = true): UserActivityLog
    {
        $log = $this->repository->find($id, $applyBranchScope);

        if (! $log) {
            throw new NotFoundHttpException('Activity log not found.');
        }

        return $log;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id, bool $applyBranchScope = true): array
    {
        $log = $this->find($id, $applyBranchScope);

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
                'phone' => $log->user->phone,
            ] : null,
            'impersonator' => $log->impersonator ? [
                'id' => $log->impersonator->id,
                'name' => $log->impersonator->name,
                'email' => $log->impersonator->email,
            ] : null,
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
            'created_at' => $log->created_at?->toIso8601String(),
            'created_at_formatted' => $log->created_at?->format('Y-m-d H:i:s'),
            'created_at_human' => $log->created_at?->diffForHumans(),
        ];
    }

    /**
     * @return array{log_names: list<string>, events: list<string>, sources: list<string>, statuses: list<string>}
     */
    public function filterOptions(): array
    {
        return $this->repository->filterOptions();
    }

    public function userOptions(): Collection
    {
        return $this->repository->userOptions();
    }

    /**
     * API: paginated activity for the authenticated user (or all when staff with permission).
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForApi(array $filters, int $authUserId, bool $canViewAll): LengthAwarePaginator
    {
        if (! $canViewAll) {
            $filters['user_id'] = $authUserId;
            // Own timeline should not be empty solely because branch_id is null/mismatched.
            $filters['ignore_branch_scope'] = true;
        }

        return $this->repository->paginate($filters);
    }

    /**
     * @return list<array{id: int, name: string, code: string|null}>
     */
    public function branchOptions(): array
    {
        return BranchAccess::options(['id', 'name', 'code'], activeOnly: true)
            ->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Hard-delete a single activity log (permanent).
     */
    public function permanentlyDelete(int $id): void
    {
        $log = $this->find($id);
        $this->repository->permanentlyDelete($log);
    }

    /**
     * Permanently remove activity logs according to purge mode.
     *
     * @param  array<string, mixed>  $data
     * @return array{deleted: int, mode: string}
     */
    public function permanentlyPurge(array $data): array
    {
        $mode = (string) ($data['mode'] ?? '');

        $deleted = match ($mode) {
            'selected' => $this->repository->permanentlyDeleteByIds($data['ids'] ?? []),
            'older_than' => $this->repository->permanentlyDeleteMatching([
                'older_than_days' => (int) ($data['older_than_days'] ?? 0),
            ]),
            'filtered' => $this->purgeFiltered($data),
            'all' => $this->repository->permanentlyDeleteMatching([]),
            default => throw ValidationException::withMessages([
                'mode' => 'Invalid purge mode.',
            ]),
        };

        return [
            'deleted' => $deleted,
            'mode' => $mode,
        ];
    }

    /**
     * Preview how many logs a purge would remove.
     *
     * @param  array<string, mixed>  $data
     */
    public function purgePreviewCount(array $data): int
    {
        $mode = (string) ($data['mode'] ?? '');

        return match ($mode) {
            'selected' => count(array_unique(array_map('intval', $data['ids'] ?? []))),
            'older_than' => $this->repository->countMatching([
                'older_than_days' => (int) ($data['older_than_days'] ?? 0),
            ]),
            'filtered' => $this->repository->countMatching($this->filtersForPurge($data)),
            'all' => $this->repository->countMatching([]),
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function purgeFiltered(array $data): int
    {
        $filters = $this->filtersForPurge($data);

        if ($this->filtersAreEmpty($filters)) {
            throw ValidationException::withMessages([
                'mode' => 'Apply at least one filter before purging matching logs, or use “all”.',
            ]);
        }

        return $this->repository->permanentlyDeleteMatching($filters);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function filtersForPurge(array $data): array
    {
        return [
            'search' => $data['search'] ?? null,
            'user_id' => ! empty($data['user_id']) ? (int) $data['user_id'] : null,
            'log_name' => $data['log_name'] ?? null,
            'event' => $data['event'] ?? null,
            'source' => $data['source'] ?? null,
            'status' => $data['status'] ?? null,
            'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
            'country_id' => ! empty($data['country_id']) ? (int) $data['country_id'] : null,
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'device_type' => $data['device_type'] ?? null,
            'platform' => $data['platform'] ?? null,
            'only_failed' => (bool) ($data['only_failed'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filtersAreEmpty(array $filters): bool
    {
        foreach ($filters as $key => $value) {
            if ($key === 'only_failed') {
                if ($value) {
                    return false;
                }

                continue;
            }

            if ($value !== null && $value !== '' && $value !== false) {
                return false;
            }
        }

        return true;
    }
}
