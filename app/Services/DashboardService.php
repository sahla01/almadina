<?php

namespace App\Services;

use App\Contracts\Repositories\DashboardRepositoryInterface;
use App\Models\User;
use App\Support\DashboardWidgets;

class DashboardService
{
    public function __construct(
        private DashboardRepositoryInterface $repository,
    ) {}

    public function summary(?User $user = null): array
    {
        $user ??= auth()->user();
        $widgets = $user?->dashboardWidgets() ?? DashboardWidgets::normalize(null);

        return $this->repository->summary($widgets);
    }

    public function activeSalesmen(string $period = 'day', ?string $startDate = null, ?string $endDate = null, ?int $branchId = null): array
    {
        return $this->repository->activeSalesmen($period, $startDate, $endDate, $branchId);
    }

    public function visitsTrend(?int $salesmanId = null): array
    {
        return $this->repository->visitsTrend($salesmanId);
    }
}
