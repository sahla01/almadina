<?php

namespace App\Repositories;

use App\Contracts\Repositories\SalesmanRepositoryInterface;
use App\Models\Salesman;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;

class SalesmanRepository implements SalesmanRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['id', 'employee_code', 'created_at', 'hire_date', 'name'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Salesman::query()->with(['user', 'country', 'branch', 'weeklyRoutes.route', 'areas:id,name,branch_id']);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('employee_code', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if (($filters['status'] ?? 'all') !== 'all') {
            $query->where('is_active', $filters['status'] === 'active');
        }

        if (! empty($filters['country_id'])) {
            $query->where('country_id', $filters['country_id']);
        }

        BranchAccess::constrain(
            $query,
            'branch_id',
            ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
        );

        if (! empty($filters['area_id'])) {
            $query->whereHas('areas', function ($areaQuery) use ($filters) {
                $areaQuery->where('areas.id', (int) $filters['area_id']);
            });
        }

        if (! empty($filters['hire_date_from'])) {
            $query->whereDate('hire_date', '>=', $filters['hire_date_from']);
        }

        if (! empty($filters['hire_date_to'])) {
            $query->whereDate('hire_date', '<=', $filters['hire_date_to']);
        }

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'id';

        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'name') {
            $query->select('salesmen.*')
                ->join('users', 'users.id', '=', 'salesmen.user_id')
                ->orderBy('users.name', $sortDir);
        } else {
            $query->orderBy($sortBy, $sortDir);
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 10), 1), 100);

        return $query->paginate($perPage)->withQueryString();
    }

    public function stats(): array
    {
        $base = Salesman::query();
        BranchAccess::constrain($base);

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->count(),
            'inactive' => (clone $base)->where('is_active', false)->count(),
        ];
    }

    public function generateEmployeeCode(): string
    {
        // Do not derive the next code from the latest row. Records can be
        // imported, soft-deleted, or inserted out of sequence, which can
        // otherwise make the generated code collide with an existing one.
        $highestNumber = Salesman::withTrashed()
            ->where('employee_code', 'like', 'EMP%')
            ->pluck('employee_code')
            ->reduce(function (int $highest, ?string $code): int {
                if (preg_match('/^EMP(\d+)$/', (string) $code, $matches) !== 1) {
                    return $highest;
                }

                return max($highest, (int) $matches[1]);
            }, 0);

        $number = $highestNumber + 1;

        do {
            $employeeCode = 'EMP'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $number++;
        } while (Salesman::withTrashed()->where('employee_code', $employeeCode)->exists());

        return $employeeCode;
    }

    public function create(array $attributes): Salesman
    {
        return Salesman::query()->create($attributes);
    }

    public function update(Salesman $salesman, array $attributes): Salesman
    {
        $salesman->update($attributes);

        return $salesman->fresh();
    }

    public function delete(Salesman $salesman): void
    {
        $salesman->delete();
    }
}
