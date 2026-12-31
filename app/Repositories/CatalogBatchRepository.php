<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogBatchRepositoryInterface;
use App\Models\CatalogBatch;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;

class CatalogBatchRepository implements CatalogBatchRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['created_at', 'distribution_date', 'available_stock'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $paginator = CatalogBatch::query()
            ->with(['catalog', 'branch', 'creator'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(batch_number) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('catalog', fn ($c) => $c->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]));
                });
            })
            ->when(! empty($filters['catalog_id']), fn ($query) => $query->where('catalog_id', $filters['catalog_id']))
            ->tap(fn ($query) => BranchAccess::constrain(
                $query,
                'branch_id',
                ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
            ))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('distribution_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('distribution_date', '<=', $filters['date_to']))
            ->when(isset($filters['stock_min']), fn ($query) => $query->where('available_stock', '>=', $filters['stock_min']))
            ->when(isset($filters['stock_max']), fn ($query) => $query->where('available_stock', '<=', $filters['stock_max']))
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (CatalogBatch $batch) => [
            'id' => $batch->id,
            'batch_number' => $batch->batch_number,
            'catalog_id' => $batch->catalog_id,
            'catalog' => $batch->catalog?->name,
            'catalog_code' => $batch->catalog?->code,
            'branch_id' => $batch->branch_id,
            'branch' => $batch->branch?->name,
            'branch_code' => $batch->branch?->code,
            'distribution_date' => optional($batch->distribution_date)->format('Y-m-d'),
            'available_stock' => $batch->available_stock,
            'notes' => $batch->notes,
            'created_by' => $batch->creator?->name,
        ]);

        return $paginator;
    }

    public function stats(): array
    {
        $base = CatalogBatch::query();
        BranchAccess::constrain($base);

        return [
            'total_batches' => (clone $base)->count(),
            'total_available' => (int) (clone $base)->sum('available_stock'),
            'catalogs_tracked' => (clone $base)->distinct()->count('catalog_id'),
        ];
    }

    public function nextBatchNumber(): string
    {
        $max = CatalogBatch::query()
            ->where('batch_number', 'like', 'B%')
            ->pluck('batch_number')
            ->map(fn (string $number) => (int) substr($number, 1))
            ->max();

        return 'B'.str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function create(array $attributes): CatalogBatch
    {
        return CatalogBatch::query()->create($attributes);
    }

    public function update(CatalogBatch $catalogBatch, array $attributes): CatalogBatch
    {
        $catalogBatch->update($attributes);

        return $catalogBatch->fresh();
    }

    public function delete(CatalogBatch $catalogBatch): void
    {
        $catalogBatch->delete();
    }
}
