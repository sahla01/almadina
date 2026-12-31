<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogAllocationRepositoryInterface;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CatalogAllocationService
{
    public function __construct(
        private CatalogAllocationRepositoryInterface $repository,
    ) {}

    public function paginateBatches(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateBatches($filters);
    }

    public function findBatch(CatalogBatch $catalogBatch): array
    {
        return $this->repository->findBatch($catalogBatch);
    }

    public function stats(): array
    {
        return $this->repository->stats();
    }

    public function allocationsForBatch(CatalogBatch $catalogBatch): Collection
    {
        return $this->repository->allocationsForBatch($catalogBatch);
    }

    /**
     * @param  array<int, array{salesman_id: int, quantity: int, notes: ?string}>  $rows
     * @return array<int, CatalogAllocation>
     */
    public function allocate(CatalogBatch $catalogBatch, array $rows): array
    {
        return $this->repository->createMany($catalogBatch, $rows, Auth::id());
    }

    public function availableBatchesForSalesman(Salesman $salesman): Collection
    {
        return $this->repository->availableBatchesForSalesman($salesman);
    }

    public function allocationsForSalesman(Salesman $salesman): Collection
    {
        return $this->repository->allocationsForSalesman($salesman);
    }

    /**
     * @param  array<int, array{catalog_batch_id: int, quantity: int, notes: ?string}>  $rows
     * @return array<int, CatalogAllocation>
     */
    public function allocateToSalesman(Salesman $salesman, array $rows): array
    {
        return $this->repository->createManyForSalesman($salesman, $rows, Auth::id());
    }

    public function cancel(CatalogAllocation $catalogAllocation): void
    {
        $this->repository->cancel($catalogAllocation);
    }
}
