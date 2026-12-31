<?php

namespace App\Services;

use App\Contracts\Repositories\CustomerPerformanceReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerPerformanceReportService
{
    public function __construct(
        private CustomerPerformanceReportRepositoryInterface $reportRepository,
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
