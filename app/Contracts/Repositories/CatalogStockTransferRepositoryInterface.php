<?php

namespace App\Contracts\Repositories;

use App\Models\CatalogStockTransfer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface CatalogStockTransferRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function find(CatalogStockTransfer $transfer): array;

    public function stats(): array;

    /**
     * @return Collection<int, array{catalog_id: int, catalog: string|null, catalog_code: string|null, remaining: int}>
     */
    public function availableForBranch(int $branchId): Collection;

    /**
     * @param  array{from_branch_id: int, to_branch_id: int, transfer_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function create(array $data, ?int $createdBy): CatalogStockTransfer;

    public function receive(CatalogStockTransfer $transfer, ?int $receivedBy): CatalogStockTransfer;

    public function reject(CatalogStockTransfer $transfer, ?int $rejectedBy): CatalogStockTransfer;

    /**
     * @param  array{to_branch_id: int, transfer_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function update(CatalogStockTransfer $transfer, array $data, ?int $updatedBy): CatalogStockTransfer;

    public function delete(CatalogStockTransfer $transfer, ?int $deletedBy): void;

    public function nextTransferNumber(): string;
}
