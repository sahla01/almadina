<?php

namespace App\Contracts\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;

interface VisitRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;
}
