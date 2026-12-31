<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogStockRepositoryInterface;
use App\Models\CatalogStock;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class CatalogStockService
{
    public function __construct(
        private CatalogStockRepositoryInterface $repository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    public function find(CatalogStock $catalogStock): array
    {
        return $this->repository->find($catalogStock);
    }

    public function stats(): array
    {
        return $this->repository->stats();
    }

    /**
     * @param  array{branch_id: int, distribution_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function create(array $data): CatalogStock
    {
        return $this->repository->create($data, Auth::id());
    }

    /**
     * @param  array{distribution_date: string, notes?: ?string, items: array<int, array{id?: int|null, catalog_id: int, quantity: int}>}  $data
     */
    public function update(CatalogStock $catalogStock, array $data): CatalogStock
    {
        return $this->repository->update($catalogStock, $data);
    }

    public function delete(CatalogStock $catalogStock): void
    {
        $this->repository->delete($catalogStock);
    }
}
