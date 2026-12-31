<?php

namespace App\Contracts\Repositories;

use App\Models\CatalogStock;
use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogStockRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function find(CatalogStock $catalogStock): array;

    public function stats(): array;

    public function nextStockNumber(): string;

    /**
     * @param  array{branch_id: int, distribution_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function create(array $data, ?int $createdBy): CatalogStock;

    /**
     * @param  array{distribution_date?: ?string, notes?: ?string, items: array<int, array{id?: int|null, catalog_id: int, quantity: int}>}  $data
     */
    public function update(CatalogStock $catalogStock, array $data): CatalogStock;

    public function delete(CatalogStock $catalogStock): void;
}
