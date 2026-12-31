<?php

namespace App\Services;

use App\Contracts\Repositories\StockTransferReportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class StockTransferReportService
{
    public function __construct(
        private StockTransferReportRepositoryInterface $reportRepository,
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
