<?php

namespace App\Services;

use App\Contracts\Repositories\SalesmanPerformanceReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class SalesmanPerformanceReportService
{
    public function __construct(
        private SalesmanPerformanceReportRepositoryInterface $reportRepository,
    ) {}

    public function summary(array $filters): array
    {
        return $this->reportRepository->summary($filters);
    }

    public function details(array $filters): LengthAwarePaginator
    {
        return $this->reportRepository->details($filters);
    }
}
