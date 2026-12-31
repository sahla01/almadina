<?php

namespace App\Contracts\Repositories;

use App\Models\CatalogBatch;
use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogBatchRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;

    public function nextBatchNumber(): string;

    public function create(array $attributes): CatalogBatch;

    public function update(CatalogBatch $catalogBatch, array $attributes): CatalogBatch;

    public function delete(CatalogBatch $catalogBatch): void;
}
