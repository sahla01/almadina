<?php

namespace App\Contracts\Repositories;

use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface CatalogAllocationRepositoryInterface
{
    public function paginateBatches(array $filters): LengthAwarePaginator;

    public function findBatch(CatalogBatch $catalogBatch): array;

    public function stats(): array;

    public function allocationsForBatch(CatalogBatch $catalogBatch): Collection;

    public function nextAllocationCode(): string;

    /**
     * @param  array<int, array{salesman_id: int, quantity: int, notes: ?string}>  $rows
     * @return array<int, CatalogAllocation>
     */
    public function createMany(CatalogBatch $catalogBatch, array $rows, ?int $allocatedBy): array;

    public function availableBatchesForSalesman(Salesman $salesman): Collection;

    public function allocationsForSalesman(Salesman $salesman): Collection;

    /**
     * @param  array<int, array{catalog_batch_id: int, quantity: int, notes: ?string}>  $rows
     * @return array<int, CatalogAllocation>
     */
    public function createManyForSalesman(Salesman $salesman, array $rows, ?int $allocatedBy): array;

    public function cancel(CatalogAllocation $catalogAllocation): void;
}
