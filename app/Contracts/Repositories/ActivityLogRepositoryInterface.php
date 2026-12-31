<?php

namespace App\Contracts\Repositories;

use App\Models\UserActivityLog;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ActivityLogRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, int>
     */
    public function stats(array $filters = []): array;

    public function find(int $id, bool $applyBranchScope = true): ?UserActivityLog;

    /**
     * Permanently delete a single activity log (hard delete).
     */
    public function permanentlyDelete(UserActivityLog $log): bool;

    /**
     * Permanently delete logs by primary keys (branch-scoped).
     *
     * @param  list<int>  $ids
     */
    public function permanentlyDeleteByIds(array $ids): int;

    /**
     * Permanently delete logs matching the given filters (branch-scoped).
     *
     * @param  array<string, mixed>  $filters
     */
    public function permanentlyDeleteMatching(array $filters): int;

    /**
     * Count logs that would be removed by the given filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function countMatching(array $filters): int;

    /**
     * Distinct filter option values for the UI.
     *
     * @return array{log_names: list<string>, events: list<string>, sources: list<string>, statuses: list<string>}
     */
    public function filterOptions(): array;

    /**
     * Recent feed items for dashboard widgets.
     *
     * @return list<array{user: string, action: string, time: string, source: string|null}>
     */
    public function recentFeed(int $limit = 7): array;

    /**
     * Lightweight user list for filters (branch-scoped).
     *
     * @return Collection<int, array{id: int, name: string, email: string|null}>
     */
    public function userOptions(): Collection;
}
