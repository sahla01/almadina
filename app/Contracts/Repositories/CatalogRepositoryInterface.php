<?php

namespace App\Contracts\Repositories;

use App\Models\Catalog;
use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;

    public function generateCode(): string;

    /**
     * Stock overview, batches, allocation rows, and per-salesman remaining stock for a catalog.
     *
     * @return array{
     *     stats: array<string, int|float>,
     *     batches: list<array<string, mixed>>,
     *     salesmen: list<array<string, mixed>>,
     *     allocations: list<array<string, mixed>>
     * }
     */
    public function detail(Catalog $catalog, ?int $branchId = null): array;

    public function create(array $attributes): Catalog;

    public function update(Catalog $catalog, array $attributes): Catalog;

    public function delete(Catalog $catalog): void;
}
