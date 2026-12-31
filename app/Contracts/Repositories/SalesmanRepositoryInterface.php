<?php

namespace App\Contracts\Repositories;

use App\Models\Salesman;
use Illuminate\Pagination\LengthAwarePaginator;

interface SalesmanRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;

    public function create(array $attributes): Salesman;

    public function update(Salesman $salesman, array $attributes): Salesman;

    public function delete(Salesman $salesman): void;

    public function generateEmployeeCode(): string;
}
