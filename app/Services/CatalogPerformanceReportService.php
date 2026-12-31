<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogPerformanceReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class CatalogPerformanceReportService
{
    public function __construct(
        private CatalogPerformanceReportRepositoryInterface $reportRepository,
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
