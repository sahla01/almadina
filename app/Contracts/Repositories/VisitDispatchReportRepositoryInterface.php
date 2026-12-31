<?php

namespace App\Contracts\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;

interface VisitDispatchReportRepositoryInterface
{
    public function summary(array $filters): array;

    public function details(array $filters): LengthAwarePaginator;

    public function dispatchDetails(array $filters): LengthAwarePaginator;
}
