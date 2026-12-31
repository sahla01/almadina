<?php

namespace App\Contracts\Repositories;

use App\Models\Customer;
use Illuminate\Pagination\LengthAwarePaginator;

interface CustomerRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;

    public function generateCode(): string;

    public function create(array $attributes): Customer;

    public function update(Customer $customer, array $attributes): Customer;

    public function delete(Customer $customer): void;
}