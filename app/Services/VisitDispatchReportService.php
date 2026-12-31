<?php

namespace App\Services;

use App\Contracts\Repositories\VisitDispatchReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class VisitDispatchReportService
{
    public function __construct(
        private VisitDispatchReportRepositoryInterface $reportRepository,
    ) {}

    public function summary(array $filters): array
    {
        return $this->reportRepository->summary($filters);
    }

    public function details(array $filters): LengthAwarePaginator
    {
        return $this->reportRepository->details($filters);
    }

    public function dispatchDetails(array $filters): LengthAwarePaginator
    {
        return $this->reportRepository->dispatchDetails($filters);
    }
}
