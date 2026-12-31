<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogStockReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class CatalogStockReportService
{
    public function __construct(
        private CatalogStockReportRepositoryInterface $reportRepository,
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
