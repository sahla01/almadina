<?php

namespace App\Contracts\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogPerformanceReportRepositoryInterface
{
    public function summary(array $filters): array;

    public function details(array $filters): LengthAwarePaginator;
}
