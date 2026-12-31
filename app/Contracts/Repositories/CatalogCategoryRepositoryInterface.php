<?php

namespace App\Contracts\Repositories;

use App\Models\CatalogCategory;
use Illuminate\Pagination\LengthAwarePaginator;

interface CatalogCategoryRepositoryInterface
{
    public function paginate(string $search, string $status, int $page, int $perPage): LengthAwarePaginator;

    public function stats(): array;

    public function nextCode(): string;

    public function create(array $attributes): CatalogCategory;

    public function update(CatalogCategory $category, array $attributes): CatalogCategory;

    public function delete(CatalogCategory $category): void;
}
