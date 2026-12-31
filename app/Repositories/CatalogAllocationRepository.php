<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogAllocationRepositoryInterface;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\Salesman;
use App\Models\StockMovement;
use App\Services\NotificationService;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogAllocationRepository implements CatalogAllocationRepositoryInterface
{
    private const SORTABLE_COLUMNS = [
        'created_at',
        'distribution_date',
        'available_stock',
        'allocated_stock',
        'remaining_stock',
    ];

    public function paginateBatches(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $allocatedStockSql = "CASE
            WHEN EXISTS (SELECT 1 FROM catalog_allocations WHERE catalog_allocations.catalog_batch_id = catalog_batches.id)
            THEN COALESCE((
                SELECT SUM(CASE WHEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) > 0 THEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) ELSE 0 END)
                FROM catalog_allocations
                WHERE catalog_allocations.catalog_batch_id = catalog_batches.id
                  AND catalog_allocations.status = 'active'
            ), 0)
            ELSE (CASE WHEN CAST(catalog_batches.allocated_stock AS SIGNED) > 0 THEN CAST(catalog_batches.allocated_stock AS SIGNED) ELSE 0 END)
        END";

        $damageStockSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'damage'
        ), 0)";

        $initialReceiptSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStock'
        ), 0)";

        $transfersInSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $transfersOutSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type IN ('outgoing', 'transfer')
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $totalStockSql = "CASE
            WHEN ({$initialReceiptSql}) > 0
            THEN CASE WHEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED)) > 0
                 THEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED))
                 ELSE 0 END
            ELSE CASE WHEN CAST(catalog_batches.available_stock AS SIGNED) > 0 THEN CAST(catalog_batches.available_stock AS SIGNED) ELSE 0 END
        END";

        $remainingStockSql = "CASE WHEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) > 0 THEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) ELSE 0 END";

        $query = CatalogBatch::query()
            ->select('catalog_batches.*')
            ->selectRaw("({$totalStockSql}) as available_stock")
            ->selectRaw("({$allocatedStockSql}) as allocated_stock")
            ->selectRaw("({$remainingStockSql}) as remaining_stock")
            ->with(['catalog', 'branch'])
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
            ->when(isset($filters['available_min']), fn ($query) => $query->having('available_stock', '>=', $filters['available_min']))
            ->when(isset($filters['available_max']), fn ($query) => $query->having('available_stock', '<=', $filters['available_max']))
            ->when(isset($filters['allocated_min']), fn ($query) => $query->having('allocated_stock', '>=', $filters['allocated_min']))
            ->when(isset($filters['allocated_max']), fn ($query) => $query->having('allocated_stock', '<=', $filters['allocated_max']))
            ->when(
                ($filters['availability'] ?? 'all') === 'has_remaining',
                fn ($query) => $query->having('remaining_stock', '>', 0)
            )
            ->when(
                ($filters['availability'] ?? 'all') === 'fully_allocated',
                fn ($query) => $query->having('remaining_stock', '<=', 0)
            );

        if ($sortBy === 'remaining_stock') {
            $query->orderByRaw("({$remainingStockSql}) ".$sortDir);
        } else {
            $query->orderBy($sortBy, $sortDir);
        }
        $query->orderByDesc('catalog_batches.id');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (CatalogBatch $batch) => $this->transformBatch($batch));

        return $paginator;
    }

    public function findBatch(CatalogBatch $catalogBatch): array
    {
        $catalogBatch->loadMissing(['catalog', 'branch']);

        $activeAllocations = CatalogAllocation::query()
            ->where('catalog_batch_id', $catalogBatch->id)
            ->where('status', 'active')
            ->get();

        if ($activeAllocations->isNotEmpty()) {
            $catalogBatch->allocated_stock = (int) $activeAllocations->sum(
                fn (CatalogAllocation $a) => max(0, (int) $a->quantity - (int) $a->returned_quantity - (int) $a->damaged_quantity)
            );
        }

        $initialReceipt = (int) DB::table('stock_movements')
            ->where('catalog_batch_id', $catalogBatch->id)
            ->where('movement_type', 'incoming')
            ->where('reference_type', 'App\Models\CatalogStock')
            ->sum('quantity');

        if ($initialReceipt > 0) {
            $transfersIn = (int) DB::table('stock_movements')
                ->where('catalog_batch_id', $catalogBatch->id)
                ->where('movement_type', 'incoming')
                ->where('reference_type', 'App\Models\CatalogStockTransfer')
                ->sum('quantity');

            $transfersOut = (int) DB::table('stock_movements')
                ->where('catalog_batch_id', $catalogBatch->id)
                ->whereIn('movement_type', ['outgoing', 'transfer'])
                ->where('reference_type', 'App\Models\CatalogStockTransfer')
                ->sum('quantity');

            $damages = (int) DB::table('stock_movements')
                ->where('catalog_batch_id', $catalogBatch->id)
                ->where('movement_type', 'damage')
                ->sum('quantity');

            $catalogBatch->available_stock = max(0, $initialReceipt + $transfersIn - $transfersOut - $damages);
        }

        $catalogBatch->remaining_stock = max(0, (int) $catalogBatch->available_stock - (int) $catalogBatch->allocated_stock);

        return $this->transformBatch($catalogBatch);
    }

    private function transformBatch(CatalogBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'batch_number' => $batch->batch_number,
            'catalog_id' => $batch->catalog_id,
            'catalog' => $batch->catalog?->name,
            'catalog_code' => $batch->catalog?->code,
            'branch_id' => $batch->branch_id,
            'branch' => $batch->branch?->name,
            'branch_code' => $batch->branch?->code,
            'distribution_date' => optional($batch->distribution_date)->format('Y-m-d'),
            'available_stock' => (int) $batch->available_stock,
            'allocated_stock' => (int) $batch->allocated_stock,
            'remaining_stock' => (int) $batch->remaining_stock,
        ];
    }

    public function stats(): array
    {
        $allocatedStockSql = "CASE
            WHEN EXISTS (SELECT 1 FROM catalog_allocations WHERE catalog_allocations.catalog_batch_id = catalog_batches.id)
            THEN COALESCE((
                SELECT SUM(CASE WHEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) > 0 THEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) ELSE 0 END)
                FROM catalog_allocations
                WHERE catalog_allocations.catalog_batch_id = catalog_batches.id
                  AND catalog_allocations.status = 'active'
            ), 0)
            ELSE (CASE WHEN CAST(catalog_batches.allocated_stock AS SIGNED) > 0 THEN CAST(catalog_batches.allocated_stock AS SIGNED) ELSE 0 END)
        END";

        $damageStockSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'damage'
        ), 0)";

        $initialReceiptSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStock'
        ), 0)";

        $transfersInSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $transfersOutSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type IN ('outgoing', 'transfer')
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $totalStockSql = "CASE
            WHEN ({$initialReceiptSql}) > 0
            THEN CASE WHEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED)) > 0
                 THEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED))
                 ELSE 0 END
            ELSE CASE WHEN CAST(catalog_batches.available_stock AS SIGNED) > 0 THEN CAST(catalog_batches.available_stock AS SIGNED) ELSE 0 END
        END";

        $remainingStockSql = "CASE WHEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) > 0 THEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) ELSE 0 END";

        $query = CatalogBatch::query();
        BranchAccess::constrain($query);

        $totals = $query
            ->selectRaw("COUNT(*) as total_batches, COALESCE(SUM({$totalStockSql}), 0) as total_available, COALESCE(SUM({$allocatedStockSql}), 0) as total_allocated, COALESCE(SUM({$remainingStockSql}), 0) as total_remaining")
            ->first();

        return [
            'total_batches' => (int) $totals->total_batches,
            'total_available' => (int) $totals->total_available,
            'total_allocated' => (int) $totals->total_allocated,
            'total_remaining' => (int) $totals->total_remaining,
        ];
    }

    public function allocationsForBatch(CatalogBatch $catalogBatch): Collection
    {
        return CatalogAllocation::query()
            ->where('catalog_batch_id', $catalogBatch->id)
            ->with(['salesman.user', 'allocator'])
            ->latest('allocated_at')
            ->get()
            ->map(fn (CatalogAllocation $allocation) => [
                'id' => $allocation->id,
                'code' => $allocation->code,
                'salesman_id' => $allocation->salesman_id,
                'salesman' => $allocation->salesman?->user?->name,
                'employee_code' => $allocation->salesman?->employee_code,
                'quantity' => max(0, (int) $allocation->quantity - (int) $allocation->returned_quantity - (int) $allocation->damaged_quantity),
                'initial_quantity' => (int) $allocation->quantity,
                'returned_quantity' => (int) $allocation->returned_quantity,
                'consumed_quantity' => (int) $allocation->consumed_quantity,
                'damaged_quantity' => (int) $allocation->damaged_quantity,
                'status' => $allocation->status,
                'notes' => $allocation->notes,
                'allocated_by' => $allocation->allocator?->name,
                'allocated_at' => optional($allocation->allocated_at)->toDateString(),
            ]);
    }

    public function nextAllocationCode(): string
    {
        $max = CatalogAllocation::query()
            ->where('code', 'like', 'CAT%')
            ->pluck('code')
            ->map(fn (string $code) => (int) substr($code, 3))
            ->max();

        return 'CAT'.str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function createMany(CatalogBatch $catalogBatch, array $rows, ?int $allocatedBy): array
    {
        return DB::transaction(function () use ($catalogBatch, $rows, $allocatedBy) {
            /** @var CatalogBatch $batch */
            $batch = CatalogBatch::query()->whereKey($catalogBatch->id)->lockForUpdate()->firstOrFail();

            $remaining = $batch->available_stock - $batch->allocated_stock;
            $requested = array_sum(array_column($rows, 'quantity'));

            if ($requested > $remaining) {
                throw ValidationException::withMessages([
                    'allocations' => "Requested quantity ({$requested}) exceeds the remaining stock ({$remaining}) for this batch.",
                ]);
            }

            $nextNumber = (int) substr($this->nextAllocationCode(), 3);
            $created = [];

            foreach ($rows as $row) {
                $allocation = CatalogAllocation::query()->create([
                    'code' => 'CAT'.str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT),
                    'catalog_id' => $batch->catalog_id,
                    'catalog_batch_id' => $batch->id,
                    'salesman_id' => $row['salesman_id'],
                    'quantity' => $row['quantity'],
                    'returned_quantity' => 0,
                    'consumed_quantity' => 0,
                    'status' => 'active',
                    'notes' => $row['notes'] ?? null,
                    'allocated_by' => $allocatedBy,
                    'allocated_at' => now(),
                ]);

                // app(NotificationService::class)->send(
                //     $salesman->user,
                //     'Stock Allocated',
                //     $catalog->name,
                //     'stock_allocated',
                //     CatalogAllocation::class,
                //     $allocation->id
                // );

                $created[] = $allocation;

                StockMovement::query()->create([
                    'catalog_id' => $batch->catalog_id,
                    'catalog_batch_id' => $batch->id,
                    'salesman_id' => $row['salesman_id'],
                    'movement_type' => 'allocated',
                    'quantity' => (int) $row['quantity'],
                    'reference_type' => CatalogAllocation::class,
                    'reference_id' => $allocation->id,
                    'notes' => $row['notes'] ?? 'Catalog allocated to salesman',
                    'performed_by' => $allocatedBy,
                ]);

                $nextNumber++;
            }

            $batch->increment('allocated_stock', $requested);

            return $created;
        });
    }

    public function availableBatchesForSalesman(Salesman $salesman): Collection
    {
        $allocatedStockSql = "CASE
            WHEN EXISTS (SELECT 1 FROM catalog_allocations WHERE catalog_allocations.catalog_batch_id = catalog_batches.id)
            THEN COALESCE((
                SELECT SUM(CASE WHEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) > 0 THEN (CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED)) ELSE 0 END)
                FROM catalog_allocations
                WHERE catalog_allocations.catalog_batch_id = catalog_batches.id
                  AND catalog_allocations.status = 'active'
            ), 0)
            ELSE (CASE WHEN CAST(catalog_batches.allocated_stock AS SIGNED) > 0 THEN CAST(catalog_batches.allocated_stock AS SIGNED) ELSE 0 END)
        END";

        $damageStockSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'damage'
        ), 0)";

        $initialReceiptSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStock'
        ), 0)";

        $transfersInSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type = 'incoming'
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $transfersOutSql = "COALESCE((
            SELECT SUM(quantity)
            FROM stock_movements
            WHERE stock_movements.catalog_batch_id = catalog_batches.id
              AND stock_movements.movement_type IN ('outgoing', 'transfer')
              AND stock_movements.reference_type = 'App\\\\Models\\\\CatalogStockTransfer'
        ), 0)";

        $totalStockSql = "CASE
            WHEN ({$initialReceiptSql}) > 0
            THEN CASE WHEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED)) > 0
                 THEN (CAST(({$initialReceiptSql}) AS SIGNED) + CAST(({$transfersInSql}) AS SIGNED) - CAST(({$transfersOutSql}) AS SIGNED) - CAST(({$damageStockSql}) AS SIGNED))
                 ELSE 0 END
            ELSE CASE WHEN CAST(catalog_batches.available_stock AS SIGNED) > 0 THEN CAST(catalog_batches.available_stock AS SIGNED) ELSE 0 END
        END";

        $remainingStockSql = "CASE WHEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) > 0 THEN (CAST(({$totalStockSql}) AS SIGNED) - CAST(({$allocatedStockSql}) AS SIGNED)) ELSE 0 END";

        $query = CatalogBatch::query()
            ->with(['catalog', 'branch'])
            ->select('catalog_batches.*')
            ->selectRaw("({$totalStockSql}) as available_stock")
            ->selectRaw("({$allocatedStockSql}) as allocated_stock")
            ->selectRaw("({$remainingStockSql}) as remaining_stock")
            ->whereRaw("({$remainingStockSql}) > 0");

        BranchAccess::constrain($query);

        if ($salesman->branch_id) {
            $query->where('branch_id', $salesman->branch_id);
        }

        return $query
            ->orderByDesc('remaining_stock')
            ->orderByDesc('id')
            ->get()
            ->sortBy(fn (CatalogBatch $batch) => mb_strtolower($batch->catalog?->name ?? ''))
            ->values()
            ->map(fn (CatalogBatch $batch) => $this->transformBatch($batch));
    }

    public function allocationsForSalesman(Salesman $salesman): Collection
    {
        $query = CatalogAllocation::query()
            ->where('salesman_id', $salesman->id)
            ->with(['catalog', 'batch', 'allocator'])
            ->latest('allocated_at');

        BranchAccess::constrainRelation($query, 'batch');

        return $query
            ->get()
            ->map(fn (CatalogAllocation $allocation) => [
                'id' => $allocation->id,
                'code' => $allocation->code,
                'catalog_id' => $allocation->catalog_id,
                'catalog' => $allocation->catalog?->name,
                'catalog_code' => $allocation->catalog?->code,
                'catalog_batch_id' => $allocation->catalog_batch_id,
                'batch_number' => $allocation->batch?->batch_number,
                'quantity' => max(0, (int) $allocation->quantity - (int) $allocation->returned_quantity - (int) $allocation->damaged_quantity),
                'initial_quantity' => (int) $allocation->quantity,
                'returned_quantity' => $allocation->returned_quantity,
                'consumed_quantity' => $allocation->consumed_quantity,
                'damaged_quantity' => $allocation->damaged_quantity,
                'status' => $allocation->status,
                'notes' => $allocation->notes,
                'allocated_by' => $allocation->allocator?->name,
                'allocated_at' => optional($allocation->allocated_at)->toDateString(),
            ]);
    }

    public function createManyForSalesman(Salesman $salesman, array $rows, ?int $allocatedBy): array
    {
        return DB::transaction(function () use ($salesman, $rows, $allocatedBy) {
            $nextNumber = (int) substr($this->nextAllocationCode(), 3);
            $created = [];

            foreach ($rows as $row) {
                /** @var CatalogBatch $batch */
                $batch = CatalogBatch::query()->whereKey($row['catalog_batch_id'])->lockForUpdate()->firstOrFail();
                $remaining = $batch->available_stock - $batch->allocated_stock;
                $quantity = (int) $row['quantity'];

                if ($quantity > $remaining) {
                    throw ValidationException::withMessages([
                        'allocations' => "Requested quantity ({$quantity}) exceeds the remaining stock ({$remaining}) for {$batch->catalog?->name}.",
                    ]);
                }

                $allocation = CatalogAllocation::query()->create([
                    'code' => 'CAT'.str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT),
                    'catalog_id' => $batch->catalog_id,
                    'catalog_batch_id' => $batch->id,
                    'salesman_id' => $salesman->id,
                    'quantity' => $quantity,
                    'returned_quantity' => 0,
                    'consumed_quantity' => 0,
                    'status' => 'active',
                    'notes' => $row['notes'] ?? null,
                    'allocated_by' => $allocatedBy,
                    'allocated_at' => now(),
                ]);

                $created[] = $allocation;

                StockMovement::query()->create([
                    'catalog_id' => $batch->catalog_id,
                    'catalog_batch_id' => $batch->id,
                    'salesman_id' => $salesman->id,
                    'movement_type' => 'allocated',
                    'quantity' => $quantity,
                    'reference_type' => CatalogAllocation::class,
                    'reference_id' => $allocation->id,
                    'notes' => $row['notes'] ?? 'Catalog allocated to salesman',
                    'performed_by' => $allocatedBy,
                ]);

                $batch->increment('allocated_stock', $quantity);
                $nextNumber++;
            }

            return $created;
        });
    }

    public function cancel(CatalogAllocation $catalogAllocation): void
    {
        DB::transaction(function () use ($catalogAllocation) {
            $allocation = CatalogAllocation::query()->whereKey($catalogAllocation->id)->lockForUpdate()->firstOrFail();

            if ($allocation->consumed_quantity > 0 || $allocation->damaged_quantity > 0) {
                throw ValidationException::withMessages([
                    'allocation' => 'This allocation cannot be cancelled because some stock has been dispatched or damaged.',
                ]);
            }

            $batch = CatalogBatch::query()->whereKey($allocation->catalog_batch_id)->lockForUpdate()->firstOrFail();
            $unreturned = max(0, (int) $allocation->quantity - (int) $allocation->returned_quantity);
            $batch->decrement('allocated_stock', min($unreturned, (int) $batch->allocated_stock));

            StockMovement::query()
                ->where('reference_type', CatalogAllocation::class)
                ->where('reference_id', $allocation->id)
                ->delete();

            $allocation->delete();
        });
    }
}
