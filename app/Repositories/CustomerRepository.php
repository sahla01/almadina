<?php

namespace App\Repositories;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\Visit;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class CustomerRepository implements CustomerRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['id', 'code', 'name', 'created_at'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Customer::query()->with(['country', 'branch', 'area', 'salesman.user', 'customerGroup', 'route']);

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);

            // Remove extra spaces
            $search = preg_replace('/\s+/', ' ', $search);

            // Search each word separately
            $searchWords = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

            foreach ($searchWords as $word) {
                $query->where(function ($q) use ($word) {
                    $q->where('code', 'like', "%{$word}%")
                        ->orWhere('name', 'like', "%{$word}%")
                        ->orWhere('shop_name', 'like', "%{$word}%")
                        ->orWhere('phone', 'like', "%{$word}%")
                        ->orWhere('city', 'like', "%{$word}%");
                });
            }
        }

        if (($filters['status'] ?? 'all') !== 'all') {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['customer_type']) && $filters['customer_type'] !== 'all') {
            $query->where('customer_type', $filters['customer_type']);
        }

        if (! empty($filters['country_id'])) {
            $query->where('country_id', $filters['country_id']);
        }

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        if (! empty($filters['salesman_id'])) {
            $query->where('salesman_id', $filters['salesman_id']);
        }

        if (! empty($filters['customer_group_id'])) {
            $query->where('customer_group_id', $filters['customer_group_id']);
        }

        // if (! empty($filters['route_id'])) {
        //     $query->where('route_id', $filters['route_id']);
        // }

        if (! empty($filters['area_id'])) {
            $query->where('area_id', $filters['area_id']);
        }

        if (! empty($filters['city'])) {
            $query->where('city', 'like', "%{$filters['city']}%");
        }

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'id';

        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function stats(): array
    {
        $base = Customer::query();
        BranchAccess::constrain($base);

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'active')->count(),
            'inactive' => (clone $base)->where('status', 'inactive')->count(),
        ];
    }

    public function generateCode(): string
    {
        $last = Customer::withTrashed()
            ->where('code', 'like', 'CX%')
            ->orderByRaw('LENGTH(code) DESC, code DESC')
            ->value('code');

        $number = 1;

        if ($last) {
            $digits = preg_replace('/[^0-9]/', '', $last);

            if ($digits !== '') {
                $number = (int) $digits + 1;
            }
        }

        while (
            Customer::withTrashed()
                ->where('code', 'CX'.str_pad($number, 5, '0', STR_PAD_LEFT))
                ->exists()
        ) {
            $number++;
        }

        return 'CX'.str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    public function create(array $attributes): Customer
    {
        $attributes = $this->uppercaseCustomerFields($attributes);

        if (! isset($attributes['last_entry_salesman_id']) && isset($attributes['salesman_id'])) {
            $attributes['last_entry_salesman_id'] = $attributes['salesman_id'];
        }

        return Customer::query()->create($attributes);
    }

    public function update(Customer $customer, array $attributes): Customer
    {
        $attributes = $this->uppercaseCustomerFields($attributes);

        $customer->update($attributes);

        return $customer->fresh();
    }

    private function uppercaseCustomerFields(array $attributes): array
    {
        $uppercaseFields = [
            'name',
            'shop_name',
            'contact_person',
            'address',
            'city',
            'state',
            'vat_number',
        ];

        foreach ($uppercaseFields as $field) {
            if (isset($attributes[$field]) && is_string($attributes[$field])) {
                $attributes[$field] = strtoupper($attributes[$field]);
            }
        }

        return $attributes;
    }

    public function delete(Customer $customer): void
    {
        $hasVisit = Visit::query()
            ->where('customer_id', $customer->id)
            ->exists();

        $hasDispatch = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->exists();

        if ($hasVisit || $hasDispatch) {
            throw ValidationException::withMessages([
                'customer' => 'Customer cannot be deleted because visit or dispatch activity already exists for this customer.',
            ]);
        }

        $customer->delete();
    }
}
