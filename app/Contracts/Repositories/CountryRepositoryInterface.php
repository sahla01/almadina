<?php

namespace App\Contracts\Repositories;

use App\Models\Country;
use Illuminate\Pagination\LengthAwarePaginator;

interface CountryRepositoryInterface
{
    public function paginate(array $filters): LengthAwarePaginator;

    public function stats(): array;

    public function create(array $attributes): Country;

    public function update(Country $country, array $attributes): Country;

    public function delete(Country $country): void;
}
