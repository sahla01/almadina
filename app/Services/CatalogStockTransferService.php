<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogStockTransferRepositoryInterface;
use App\Models\CatalogStockTransfer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CatalogStockTransferService
{
    public function __construct(
        private CatalogStockTransferRepositoryInterface $repository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    public function find(CatalogStockTransfer $transfer): array
    {
        return $this->repository->find($transfer);
    }

    public function stats(): array
    {
        return $this->repository->stats();
    }

    public function availableForBranch(int $branchId): Collection
    {
        return $this->repository->availableForBranch($branchId);
    }

    /**
     * @param  array{from_branch_id: int, to_branch_id: int, transfer_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function create(array $data): CatalogStockTransfer
    {
        return $this->repository->create($data, Auth::id());
    }

    public function receive(CatalogStockTransfer $transfer): CatalogStockTransfer
    {
        return $this->repository->receive($transfer, Auth::id());
    }

    public function reject(CatalogStockTransfer $transfer): CatalogStockTransfer
    {
        return $this->repository->reject($transfer, Auth::id());
    }

    /**
     * @param  array{to_branch_id: int, transfer_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function update(CatalogStockTransfer $transfer, array $data): CatalogStockTransfer
    {
        return $this->repository->update($transfer, $data, Auth::id());
    }

    public function delete(CatalogStockTransfer $transfer): void
    {
        $this->repository->delete($transfer, Auth::id());
    }
}
