<?php

namespace App\Repositories;

use App\Contracts\Repositories\CountryRepositoryInterface;
use App\Models\Country;
use Illuminate\Pagination\LengthAwarePaginator;

class CountryRepository implements CountryRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['name', 'code', 'currency', 'created_at'];

   public function paginate(array $filters): LengthAwarePaginator
{
    $query = Country::query()->withCount([
    'branches',
    'salesmen',
    'customers as customers_count' => function ($q) {
        $q->where('status', 'active');
    },
]);
    if (! empty($filters['search'])) {
        $search = $filters['search'];

        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('currency', 'like', "%{$search}%");
        });
    }

    if (($filters['status'] ?? 'all') !== 'all') {
        $query->where('is_active', $filters['status'] === 'active');
    }

    $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
        ? $filters['sort_by']
        : 'name';

    $sortDir = ($filters['sort_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

    $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);

    return $query->orderBy($sortBy, $sortDir)
        ->paginate($perPage)
        ->withQueryString();
}
    public function stats(): array
    {
        return [
            'total' => Country::query()->count(),
            'active' => Country::query()->where('is_active', true)->count(),
            'inactive' => Country::query()->where('is_active', false)->count(),
            'currencies' => Country::query()->whereNotNull('currency')->distinct()->count('currency'),
        ];
    }

    public function create(array $attributes): Country
    {
        return Country::query()->create($attributes);
    }

    public function update(Country $country, array $attributes): Country
    {
        $country->update($attributes);

        return $country->fresh();
    }

    public function delete(Country $country): void
    {
        $country->delete();
    }
}
