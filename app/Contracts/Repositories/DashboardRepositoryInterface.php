<?php

namespace App\Contracts\Repositories;

interface DashboardRepositoryInterface
{
    /**
     * @param  list<string>|null  $widgets
     */
    public function summary(?array $widgets = null): array;

    public function activeSalesmen(string $period = 'day', ?string $startDate = null, ?string $endDate = null, ?int $branchId = null): array;

    public function visitsTrend(?int $salesmanId = null): array;
}
