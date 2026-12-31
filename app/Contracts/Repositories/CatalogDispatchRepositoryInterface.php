<?php

namespace App\Contracts\Repositories;

use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogDispatchRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;
}
