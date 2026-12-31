<?php

namespace App\Services;

use App\Contracts\Repositories\CountryRepositoryInterface;
use App\Exceptions\DeletionRestrictedException;
use App\Models\Country;
use App\Models\Route;
use Illuminate\Pagination\LengthAwarePaginator;

class CountryService
{
    public function __construct(
        private CountryRepositoryInterface $countryRepository,
    ) {}

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->countryRepository->paginate($filters);
    }

    public function stats(): array
    {
        return $this->countryRepository->stats();
    }

    public function create(array $data): Country
    {
        return $this->countryRepository->create($this->buildAttributes($data));
    }

    public function update(Country $country, array $data): Country
    {
        return $this->countryRepository->update($country, $this->buildAttributes($data));
    }

    public function toggleActive(Country $country): Country
    {
        // Only validate when trying to deactivate the country
        if ($country->is_active) {

            $activeBranches = $country->branches()
                ->where('is_active', true)
                ->count();

            $activeSalesmen = $country->salesmen()
                ->where('is_active', true)
                ->count();

            $activeCustomers = $country->customers()
                ->where('status', 'active')
                ->count();

            // Routes are linked to branches, not directly to countries
            $activeRoutes = Route::query()
                ->whereHas('branch', function ($query) use ($country) {
                    $query->where('country_id', $country->id);
                })
                ->where('is_active', true)
                ->count();

            if (
                $activeBranches > 0 ||
                $activeSalesmen > 0 ||
                $activeCustomers > 0 ||
                $activeRoutes > 0
            ) {
                $dependencies = [];

                if ($activeBranches > 0) {
                    $dependencies[] = "{$activeBranches} active branch".
                        ($activeBranches > 1 ? 'es' : '');
                }

                if ($activeSalesmen > 0) {
                    $dependencies[] = "{$activeSalesmen} active salesman".
                        ($activeSalesmen > 1 ? 's' : '');
                }

                if ($activeCustomers > 0) {
                    $dependencies[] = "{$activeCustomers} active customer".
                        ($activeCustomers > 1 ? 's' : '');
                }

                if ($activeRoutes > 0) {
                    $dependencies[] = "{$activeRoutes} active route".
                        ($activeRoutes > 1 ? 's' : '');
                }

                throw new \InvalidArgumentException(
                    'Cannot deactivate this country because it has '.
                    implode(', ', $dependencies).
                    '. Please deactivate the dependent records first.'
                );
            }
        }

        return $this->countryRepository->update(
            $country,
            ['is_active' => ! $country->is_active]
        );
    }

    public function delete(Country $country): void
    {
        if ($country->branches()->exists()) {
            throw new DeletionRestrictedException(
                'Cannot delete country because it has branches attached. Delete or archive the dependent branches first.'
            );
        }

        $this->countryRepository->delete($country);
    }

    private function buildAttributes(array $data): array
    {
        $settings = array_filter([
            'timezone' => $data['timezone'] ?? null,
            'locale' => $data['locale'] ?? null,
        ]);

        return [
            'name' => strtoupper($data['name']),
            'code' => strtoupper($data['code']),
            'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
            'phone_code' => $data['phone_code'] ?? null,
            'settings' => $settings ?: null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
