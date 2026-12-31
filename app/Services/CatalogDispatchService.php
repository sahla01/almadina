<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogDispatchRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class CatalogDispatchService
{
    public function __construct(
        private CatalogDispatchRepositoryInterface $repository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    public function stats(): array
    {
        return $this->repository->stats();
    }
}
