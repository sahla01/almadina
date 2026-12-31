<?php

namespace App\Services;

use App\Models\Area;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class AreaService
{
    public function paginate(string $search, string $status, ?int $countryId, ?int $branchId, int $page, int $perPage): LengthAwarePaginator
    {
        $query = Area::query()->with(['country:id,name', 'branch:id,name']);

        BranchAccess::constrain($query, 'branch_id', $branchId);

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($countryId) {
            $query->where('country_id', $countryId);
        }

        return $query->orderBy('id', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function stats(): array
    {
        $query = Area::query();
        BranchAccess::constrain($query);

        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'inactive' => (clone $query)->where('is_active', false)->count(),
        ];
    }

    public function create(array $data): Area
    {
        $area = Area::query()->create([
            'code' => $this->generateNextCode(),
            'country_id' => $data['country_id'],
            'branch_id' => $data['branch_id'],
            'name' => strtoupper($data['name']),
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $area->refresh()->load([
            'country:id,name',
            'branch:id,name',
        ]);
    }

    private function generateNextCode(): string
    {
        $lastCode = Area::query()
            ->where('code', 'like', 'AR%')
            ->orderByRaw('CAST(SUBSTRING(code, 3) AS UNSIGNED) DESC')
            ->value('code');

        $nextNumber = $lastCode
            ? ((int) substr($lastCode, 2)) + 1
            : 1;

        return 'AR'.str_pad(
            (string) $nextNumber,
            4,
            '0',
            STR_PAD_LEFT
        );
    }

    public function nextCode(): string
    {
        return $this->generateNextCode();
    }

    public function update(Area $area, array $data): Area
    {
        $area->update([
            'country_id' => $data['country_id'],
            'branch_id' => $data['branch_id'],
            'name' => strtoupper($data['name']),
            'is_active' => $data['is_active'] ?? $area->is_active,
        ]);

        return $area->refresh()->load(['country:id,name', 'branch:id,name']);
    }

    public function toggleActive(Area $area): Area
    {
        $area->update(['is_active' => ! $area->is_active]);

        return $area->refresh()->load(['country:id,name', 'branch:id,name']);
    }

    public function delete(Area $area): void
    {
        if ($area->customers()->exists()) {
            throw ValidationException::withMessages([
                'area' => 'Cannot delete this area because it has customers assigned to it.',
            ]);
        }

        $area->delete();
    }
}
