<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogStockRepositoryInterface;
use App\Models\CatalogBatch;
use App\Models\CatalogStock;
use App\Models\CatalogStockTransfer;
use App\Models\StockMovement;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CatalogStockRepository implements CatalogStockRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['created_at', 'distribution_date', 'stock_number', 'total_available'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = CatalogStock::query()
            ->with([
                'branch:id,name,code',
                'creator:id,name',
                'items.catalog:id,name,code',
                'items.stockMovements' => fn ($query) => $query
                    ->where('movement_type', 'incoming')
                    ->where('reference_type', CatalogStock::class),
            ])
            ->withSum('items as total_available', 'available_stock')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(stock_number) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('items.catalog', fn($c) => $c->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]));
                });
            })
            ->when(! empty($filters['catalog_id']), function ($query) use ($filters) {
                $query->whereHas('items', fn($items) => $items->where('catalog_id', $filters['catalog_id']));
            })
            ->tap(fn($query) => BranchAccess::constrain(
                $query,
                'branch_id',
                ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
            ))
            ->when(! empty($filters['date_from']), fn($query) => $query->whereDate('distribution_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn($query) => $query->whereDate('distribution_date', '<=', $filters['date_to']))
            ->when(isset($filters['stock_min']), fn($query) => $query->having('total_available', '>=', $filters['stock_min']))
            ->when(isset($filters['stock_max']), fn($query) => $query->having('total_available', '<=', $filters['stock_max']));

        $paginator = $query
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn(CatalogStock $stock) => $this->transform($stock));

        return $paginator;
    }

    public function find(CatalogStock $catalogStock): array
    {
        $catalogStock->loadMissing([
            'branch:id,name,code',
            'creator:id,name',
            'items.catalog:id,name,code',
            'items.stockMovements' => fn ($query) => $query
                ->where('movement_type', 'incoming')
                ->where('reference_type', CatalogStock::class),
        ]);
        $catalogStock->loadSum('items as total_available', 'available_stock');

        return $this->transform($catalogStock);
    }

    public function stats(): array
    {
        $stocksTable = (new CatalogStock)->getTable();
        $itemsTable = (new CatalogBatch)->getTable();

        $query = CatalogStock::query();
        BranchAccess::constrain($query, "{$stocksTable}.branch_id");

        $totalStocks = (clone $query)->count();

        $totalAvailable = (int) (clone $query)
            ->join($itemsTable, "{$itemsTable}.catalog_stock_id", '=', "{$stocksTable}.id")
            ->sum("{$itemsTable}.available_stock");

        $catalogsTracked = (clone $query)
            ->join($itemsTable, "{$itemsTable}.catalog_stock_id", '=', "{$stocksTable}.id")
            ->distinct()
            ->count("{$itemsTable}.catalog_id");

        return [
            'total_stocks' => (int) $totalStocks,
            'total_available' => $totalAvailable,
            'catalogs_tracked' => (int) $catalogsTracked,
        ];
    }

    public function nextStockNumber(): string
    {
        $max = CatalogStock::query()
            ->where('stock_number', 'like', 'B%')
            ->pluck('stock_number')
            ->map(fn(string $number) => (int) substr($number, 1))
            ->max();

        return 'B' . str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    public function create(array $data, ?int $createdBy): CatalogStock
    {
        return DB::transaction(function () use ($data, $createdBy) {
            $stock = CatalogStock::query()->create([
                'stock_number' => $this->nextStockNumber(),
                'branch_id' => $data['branch_id'],
                'distribution_date' => $data['distribution_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $createdBy,
            ]);

            foreach ($data['items'] as $item) {
                $this->createItem($stock, $item);
            }

            return $stock->fresh(['items', 'branch']);
        });
    }

   public function update(CatalogStock $catalogStock, array $data): CatalogStock
{
    return DB::transaction(function () use ($catalogStock, $data) {
        $existing = $catalogStock->items()->lockForUpdate()->get()->keyBy('id');

        $hasAllocatedStock = $existing->contains(
            fn (CatalogBatch $item) => (int) $item->allocated_stock > 0
        );

        if ($hasAllocatedStock && (int) $data['branch_id'] !== (int) $catalogStock->branch_id) {
            throw ValidationException::withMessages([
                'branch_id' => 'Branch cannot be changed after stock has been allocated.',
            ]);
        }
        $batchIds = $existing->pluck('id');

        $hasTransferredStock = StockMovement::query()
            ->whereIn('catalog_batch_id', $batchIds)
            ->where('movement_type', 'transfer')
            ->where('reference_type', CatalogStockTransfer::class)
            ->exists();

        if ($hasAllocatedStock || $hasTransferredStock) {
            throw ValidationException::withMessages([
                'stock' => 'This stock cannot be edited because its catalog stock has already been allocated or transferred.',
            ]);
        }

        $catalogStock->update([
            'branch_id' => $data['branch_id'],
            'distribution_date' => $data['distribution_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        $keptIds = [];

        foreach ($data['items'] as $index => $row) {
            $itemId = isset($row['id']) ? (int) $row['id'] : null;
            $quantity = (int) $row['quantity'];
            $catalogId = (int) $row['catalog_id'];

            if ($itemId && $existing->has($itemId)) {
                /** @var CatalogBatch $item */
                $item = $existing->get($itemId);

                if ($quantity < $item->allocated_stock) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Quantity cannot be lower than allocated stock ({$item->allocated_stock}).",
                    ]);
                }

                if ($catalogId !== (int) $item->catalog_id && $item->allocated_stock > 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.catalog_id" => 'Catalog cannot be changed after stock has been allocated.',
                    ]);
                }

                $item->update([
                    'catalog_id' => $catalogId,
                    'available_stock' => $quantity,
                    'batch_number' => $catalogStock->stock_number,
                    'branch_id' => $catalogStock->branch_id,
                    'distribution_date' => $catalogStock->distribution_date,
                    'notes' => $catalogStock->notes,
                ]);

                StockMovement::where('catalog_batch_id', $item->id)
                    ->where('movement_type', 'incoming')
                    ->where('reference_type', CatalogStock::class)
                    ->where('reference_id', $catalogStock->id)
                    ->update([
                        'quantity' => $quantity,
                        'notes' => $catalogStock->notes,
                        'performed_by' => $catalogStock->created_by,
                    ]);
                $keptIds[] = $item->id;

                continue;
            }

            $created = $this->createItem($catalogStock, [
                'catalog_id' => $catalogId,
                'quantity' => $quantity,
            ]);
            $keptIds[] = $created->id;
        }

        $catalogStock->items()
            ->whereNotIn('id', $keptIds)
            ->get()
            ->each(function (CatalogBatch $item): void {
                if ($item->allocated_stock > 0) {
                    throw ValidationException::withMessages([
                        'items' => "Cannot remove {$item->catalog?->name} because allocated stock remains.",
                    ]);
                }

                $item->delete();
            });

        return $catalogStock->fresh(['items.catalog', 'branch', 'creator']);
    });
}
 public function delete(CatalogStock $catalogStock): void
{
    DB::transaction(function () use ($catalogStock): void {

        $items = $catalogStock->items()
            ->with('catalog:id,name,code')
            ->lockForUpdate()
            ->get();

        $allocatedItem = $items->first(
            fn (CatalogBatch $item) => (int) $item->allocated_stock > 0
        );

        if ($allocatedItem) {
            throw ValidationException::withMessages([
                'stock' => sprintf(
                    'Stock %s cannot be deleted because catalog "%s" has already been allocated.',
                    $catalogStock->stock_number,
                    $allocatedItem->catalog?->name ?? 'catalog'
                ),
            ]);
        }

        // Check whether any batch from this stock was transferred
        $batchIds = $items->pluck('id');

        $hasTransferredStock = StockMovement::query()
            ->whereIn('catalog_batch_id', $batchIds)
            ->where('movement_type', 'transfer')
            ->where('reference_type', CatalogStockTransfer::class)
            ->exists();

        if ($hasTransferredStock) {
            throw ValidationException::withMessages([
                'stock' => sprintf(
                    'Stock %s cannot be deleted because its catalog stock has already been transferred.',
                    $catalogStock->stock_number
                ),
            ]);
        }

        $catalogStock->delete();
    });
}
    /**
     * @param  array{catalog_id: int, quantity: int}  $item
     */
    private function createItem(CatalogStock $stock, array $item): CatalogBatch
    {

        $batch = $stock->items()->create([
            'catalog_id' => $item['catalog_id'],
            'batch_number' => $stock->stock_number,
            'branch_id' => $stock->branch_id,
            'distribution_date' => $stock->distribution_date,
            'available_stock' => (int) $item['quantity'],
            'allocated_stock' => 0,
            'notes' => $stock->notes,
            'created_by' => $stock->created_by,
        ]);

        StockMovement::create([
            'catalog_id' => $batch->catalog_id,
            'catalog_batch_id' => $batch->id,
            'movement_type' => 'incoming',
            'quantity' => (int) $item['quantity'],
            'reference_type' => CatalogStock::class,
            'reference_id' => $stock->id,
            'notes' => $stock->notes,
            'performed_by' => $stock->created_by,
        ]);

        return $batch;
    }

    /**
     * @return array<string, mixed>
     */    private function transform(CatalogStock $stock): array
    {
        $items = $stock->items;

        $batchIds = $items->pluck('id');

        $hasAllocatedStock = $items->contains(
            fn (CatalogBatch $item) => (int) $item->allocated_stock > 0
        );

        $hasTransferredStock = StockMovement::query()
            ->whereIn('catalog_batch_id', $batchIds)
            ->where('movement_type', 'transfer')
            ->where('reference_type', CatalogStockTransfer::class)
            ->exists();

        $editLocked = $hasAllocatedStock || $hasTransferredStock;

        return [
            'id' => $stock->id,
            'stock_number' => $stock->stock_number,
            'branch_id' => $stock->branch_id,
            'branch' => $stock->branch?->name,
            'branch_code' => $stock->branch?->code,
            'distribution_date' => optional($stock->distribution_date)->format('Y-m-d'),
            'notes' => $stock->notes,
            'edit_locked' => $editLocked,
            'catalogs_count' => $items->count(),
            'total_available' => (int) $items->sum(fn (CatalogBatch $item) => $this->originalQuantity($item)),
            'created_by' => $stock->creator?->name,
            'created_at' => $stock->created_at?->toDateString(),
            'items' => $items->map(fn(CatalogBatch $item) => [
                'id' => $item->id,
                'catalog_id' => $item->catalog_id,
                'catalog' => $item->catalog?->name,
                'catalog_code' => $item->catalog?->code,
                'quantity' => $this->originalQuantity($item),
                'allocated_stock' => (int) $item->allocated_stock,
            ])->values()->all(),
        ];
    }

    private function originalQuantity(CatalogBatch $item): int
    {
        $incomingQuantity = (int) $item->stockMovements->sum('quantity');

        return $incomingQuantity > 0 ? $incomingQuantity : (int) $item->available_stock;
    }
}
