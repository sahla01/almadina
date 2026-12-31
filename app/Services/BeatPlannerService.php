<?php

namespace App\Services;

use App\Contracts\Repositories\BeatPlannerRepositoryInterface;
use Illuminate\Support\Collection;

class BeatPlannerService
{
    public function __construct(
        private BeatPlannerRepositoryInterface $reportRepository,
    ) {}

    public function salesmen(): Collection
    {
        return $this->reportRepository->salesmen();
    }

    public function planFor(int $salesmanId, string $date): array
    {
        return $this->reportRepository->planFor($salesmanId, $date);
    }
}
