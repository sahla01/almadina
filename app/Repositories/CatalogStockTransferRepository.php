<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogBatchRepositoryInterface;
use App\Contracts\Repositories\CatalogStockRepositoryInterface;
use App\Contracts\Repositories\CatalogStockTransferRepositoryInterface;
use App\Models\Branch;
use App\Models\CatalogBatch;
use App\Models\CatalogStockTransfer;
use App\Models\CatalogStockTransferItem;
use App\Models\StockMovement;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogStockTransferRepository implements CatalogStockTransferRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['created_at', 'transfer_date', 'transfer_number'];

    public function __construct(
        private CatalogBatchRepositoryInterface $catalogBatchRepository,
        private CatalogStockRepositoryInterface $catalogStockRepository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = CatalogStockTransfer::query()
            ->with(['fromBranch:id,name,code', 'toBranch:id,name,code', 'creator:id,name', 'items.catalog:id,name,code'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(transfer_number) LIKE ?', ["%{$search}%"])
                        ->orWhereHas('fromBranch', fn ($b) => $b->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]))
                        ->orWhereHas('toBranch', fn ($b) => $b->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]))
                        ->orWhereHas('items.catalog', fn ($c) => $c->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]));
                });
            })
            ->when(! empty($filters['catalog_id']), function ($query) use ($filters) {
                $query->whereHas('items', fn ($items) => $items->where('catalog_id', $filters['catalog_id']));
            })
            ->when(! empty($filters['from_branch_id']), fn ($query) => $query->where('from_branch_id', $filters['from_branch_id']))
            ->when(! empty($filters['to_branch_id']), fn ($query) => $query->where('to_branch_id', $filters['to_branch_id']))
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('transfer_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('transfer_date', '<=', $filters['date_to']));

        $this->constrainAccessibleBranches($query);

        $paginator = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (CatalogStockTransfer $transfer) => $this->transform($transfer));

        return $paginator;
    }

    public function find(CatalogStockTransfer $transfer): array
    {
        $transfer->loadMissing([
            'fromBranch:id,name,code',
            'toBranch:id,name,code',
            'creator:id,name',
            'items.catalog:id,name,code',
            'items.destinationBatch:id,batch_number,available_stock',
        ]);

        return $this->transform($transfer, withItems: true);
    }

    public function stats(): array
    {
        $query = CatalogStockTransfer::query();
        $this->constrainAccessibleBranches($query);

        $transfersTable = (new CatalogStockTransfer)->getTable();
        $itemsTable = (new CatalogStockTransferItem)->getTable();

        $totalTransfers = (clone $query)->count();

        $totalQuantity = (int) (clone $query)
            ->join($itemsTable, "{$itemsTable}.catalog_stock_transfer_id", '=', "{$transfersTable}.id")
            ->sum("{$itemsTable}.quantity");

        $catalogsMoved = (clone $query)
            ->join($itemsTable, "{$itemsTable}.catalog_stock_transfer_id", '=', "{$transfersTable}.id")
            ->distinct()
            ->count("{$itemsTable}.catalog_id");

        $thisMonth = (clone $query)
            ->whereMonth('transfer_date', now()->month)
            ->whereYear('transfer_date', now()->year)
            ->count();

        return [
            'total_transfers' => (int) $totalTransfers,
            'total_quantity' => $totalQuantity,
            'catalogs_moved' => (int) $catalogsMoved,
            'this_month' => (int) $thisMonth,
        ];
    }

    public function availableForBranch(int $branchId): Collection
    {
        if (! BranchAccess::allows($branchId)) {
            return collect();
        }

        return CatalogBatch::query()
            ->select('catalog_id')
            ->selectRaw(
                'COALESCE(SUM(
            CASE
                WHEN available_stock >= allocated_stock
                THEN available_stock - allocated_stock
                ELSE 0
            END
        ), 0) as remaining'
            )
            ->where('branch_id', $branchId)
            ->groupBy('catalog_id')
            ->havingRaw(
                'COALESCE(SUM(
            CASE
                WHEN available_stock >= allocated_stock
                THEN available_stock - allocated_stock
                ELSE 0
            END
        ), 0) > 0'
            )
            ->with('catalog:id,name,code')
            ->orderBy('catalog_id')
            ->get()
            ->map(fn (CatalogBatch $row) => [
                'catalog_id' => (int) $row->catalog_id,
                'catalog' => $row->catalog?->name,
                'catalog_code' => $row->catalog?->code,
                'remaining' => (int) $row->remaining,
            ])
            ->values();
    }

    public function create(array $data, ?int $createdBy): CatalogStockTransfer
    {
        return DB::transaction(function () use ($data, $createdBy) {
            $fromBranch = Branch::query()->findOrFail($data['from_branch_id']);
            $toBranch = Branch::query()->findOrFail($data['to_branch_id']);

            if ($fromBranch->id === $toBranch->id) {
                throw ValidationException::withMessages([
                    'to_branch_id' => 'The destination branch must be different from the source branch.',
                ]);
            }

            $transfer = CatalogStockTransfer::query()->create([
                'transfer_number' => $this->nextTransferNumber(),
                'from_branch_id' => $fromBranch->id,
                'to_branch_id' => $toBranch->id,
                'transfer_date' => $data['transfer_date'],
                'status' => 'in_transit',
                'notes' => $data['notes'] ?? null,
                'created_by' => $createdBy,
            ]);

            foreach ($data['items'] as $index => $item) {
                $this->transferCatalogLine(
                    $transfer,
                    $fromBranch,
                    $toBranch,
                    $item,
                    $index,
                    $createdBy
                );
            }

            return $transfer->fresh([
                'items',
                'fromBranch',
                'toBranch',
            ]);
        });
    }

    public function receive(CatalogStockTransfer $transfer, ?int $receivedBy): CatalogStockTransfer
    {
        return DB::transaction(function () use ($transfer, $receivedBy) {
            /** @var CatalogStockTransfer $lockedTransfer */
            $lockedTransfer = CatalogStockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if (! BranchAccess::allows((int) $lockedTransfer->to_branch_id)) {
                abort(403, 'You are not authorized to receive stock for the destination branch.');
            }

            if ($lockedTransfer->status !== 'in_transit') {
                throw ValidationException::withMessages([
                    'status' => 'Only an in-transit stock transfer can be received.',
                ]);
            }

            $lockedTransfer->loadMissing(['items.destinationBatch', 'fromBranch']);

            foreach ($lockedTransfer->items as $item) {
                $destBatch = $item->destinationBatch;
                if (! $destBatch) {
                    $destBatch = $this->catalogBatchRepository->create([
                        'catalog_stock_id' => null,
                        'catalog_id' => $item->catalog_id,
                        'batch_number' => $lockedTransfer->transfer_number,
                        'branch_id' => $lockedTransfer->to_branch_id,
                        'distribution_date' => $lockedTransfer->transfer_date,
                        'available_stock' => $item->quantity,
                        'allocated_stock' => 0,
                        'notes' => "Transferred from {$lockedTransfer->fromBranch?->name} via {$lockedTransfer->transfer_number}",
                        'created_by' => $receivedBy,
                    ]);

                    $item->update([
                        'destination_catalog_batch_id' => $destBatch->id,
                    ]);
                } else {
                    $destBatch->increment('available_stock', $item->quantity);
                }

                StockMovement::query()->create([
                    'catalog_id' => $item->catalog_id,
                    'catalog_batch_id' => $destBatch->id,
                    'salesman_id' => null,
                    'movement_type' => 'incoming',
                    'quantity' => $item->quantity,
                    'reference_type' => CatalogStockTransfer::class,
                    'reference_id' => $lockedTransfer->id,
                    'notes' => "Transfer {$lockedTransfer->transfer_number} received from {$lockedTransfer->fromBranch?->name}",
                    'performed_by' => $receivedBy,
                ]);
            }

            $lockedTransfer->update([
                'status' => 'received',
                'received_by' => $receivedBy,
                'received_at' => now(),
            ]);

            return $lockedTransfer->fresh(['items', 'fromBranch', 'toBranch', 'receiver']);
        });
    }

    /**
     * Reject an in-transit stock transfer and restore the transferred quantity to the source branch.
     */
    public function reject(CatalogStockTransfer $transfer, ?int $rejectedBy): CatalogStockTransfer
    {
        return DB::transaction(function () use ($transfer, $rejectedBy) {
            /** @var CatalogStockTransfer $lockedTransfer */
            $lockedTransfer = CatalogStockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Ensure the user can act on the receiver (destination) branch.
            if (! BranchAccess::allows((int) $lockedTransfer->to_branch_id)) {
                abort(403, 'You are not authorized to reject stock for the destination branch.');
            }

            // Only in-transit transfers can be rejected.
            if ($lockedTransfer->status !== 'in_transit') {
                throw ValidationException::withMessages([
                    'status' => 'Only an in-transit stock transfer can be rejected.',
                ]);
            }

            $lockedTransfer->loadMissing(['items.destinationBatch', 'fromBranch', 'toBranch']);

            foreach ($lockedTransfer->items as $item) {
                // Restore the quantity to the source branch batch.
                $sourceBatch = CatalogBatch::query()
                    ->where('catalog_id', $item->catalog_id)
                    ->where('branch_id', $lockedTransfer->from_branch_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($sourceBatch) {
                    $sourceBatch->increment('available_stock', $item->quantity);
                } else {
                    $sourceBatch = CatalogBatch::query()->create([
                        'catalog_id' => $item->catalog_id,
                        'branch_id' => $lockedTransfer->from_branch_id,
                        'batch_number' => 'REJ-'.$lockedTransfer->transfer_number,
                        'distribution_date' => null,
                        'available_stock' => $item->quantity,
                        'allocated_stock' => 0,
                        'notes' => "Restored from rejected transfer {$lockedTransfer->transfer_number}",
                        'created_by' => $rejectedBy,
                    ]);
                }

                // Record stock movement for the returned inventory.
                StockMovement::query()->create([
                    'catalog_id' => $item->catalog_id,
                    'catalog_batch_id' => $sourceBatch->id,
                    'salesman_id' => null,
                    'movement_type' => 'incoming',
                    'quantity' => $item->quantity,
                    'reference_type' => CatalogStockTransfer::class,
                    'reference_id' => $lockedTransfer->id,
                    'notes' => "Transfer {$lockedTransfer->transfer_number} rejected by {$lockedTransfer->toBranch?->name}; stock restored to source branch",
                    'performed_by' => $rejectedBy,
                ]);

                // Remove the unreceived destination batch.
                if ($item->destinationBatch) {
                    $destBatch = $item->destinationBatch;
                    $item->update(['destination_catalog_batch_id' => null]);
                    $destBatch->delete();
                }
            }

            $lockedTransfer->update([
                'status' => 'rejected',
                'received_by' => null,
                'received_at' => null,
            ]);

            return $lockedTransfer->fresh(['items', 'fromBranch', 'toBranch', 'receiver']);
        });
    }

    /**
     * Update an in-transit stock transfer.
     *
     * @param  array{to_branch_id: int, transfer_date: string, notes?: ?string, items: array<int, array{catalog_id: int, quantity: int}>}  $data
     */
    public function update(CatalogStockTransfer $transfer, array $data, ?int $updatedBy): CatalogStockTransfer
    {
        return DB::transaction(function () use ($transfer, $data, $updatedBy) {
            /** @var CatalogStockTransfer $lockedTransfer */
            $lockedTransfer = CatalogStockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! BranchAccess::allows((int) $lockedTransfer->from_branch_id)) {
                abort(403, 'You are not authorized to update transfers for the source branch.');
            }

            if ($lockedTransfer->status !== 'in_transit') {
                throw ValidationException::withMessages([
                    'status' => 'Only an in-transit stock transfer can be edited. Transfers that are received or rejected cannot be edited.',
                ]);
            }

            $toBranch = Branch::query()->findOrFail($data['to_branch_id']);
            $fromBranch = Branch::query()->findOrFail($lockedTransfer->from_branch_id);

            if ($fromBranch->id === $toBranch->id) {
                throw ValidationException::withMessages([
                    'to_branch_id' => 'The destination branch must be different from the source branch.',
                ]);
            }

            $lockedTransfer->loadMissing(['items.destinationBatch']);

            // 1. Revert previous stock deductions from source branch batches
            foreach ($lockedTransfer->items as $oldItem) {
                $sourceBatch = CatalogBatch::query()
                    ->where('catalog_id', $oldItem->catalog_id)
                    ->where('branch_id', $lockedTransfer->from_branch_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($sourceBatch) {
                    $sourceBatch->increment('available_stock', $oldItem->quantity);
                }

                if ($oldItem->destinationBatch) {
                    $destBatch = $oldItem->destinationBatch;
                    $oldItem->update(['destination_catalog_batch_id' => null]);
                    $destBatch->delete();
                }
            }

            // Remove old stock movements and items for this transfer
            $lockedTransfer->stockMovements()->delete();
            $lockedTransfer->items()->delete();

            // 2. Re-apply the new items and deduct stock
            foreach ($data['items'] as $index => $item) {
                $this->transferCatalogLine(
                    $lockedTransfer,
                    $fromBranch,
                    $toBranch,
                    $item,
                    $index,
                    $updatedBy
                );
            }

            // 3. Update transfer header
            $lockedTransfer->update([
                'to_branch_id' => $toBranch->id,
                'transfer_date' => $data['transfer_date'],
                'notes' => $data['notes'] ?? null,
            ]);

            return $lockedTransfer->fresh(['items', 'fromBranch', 'toBranch', 'creator']);
        });
    }

    /**
     * Delete an in-transit stock transfer and restore all deducted stock to the source branch.
     */
    public function delete(CatalogStockTransfer $transfer, ?int $deletedBy): void
    {
        DB::transaction(function () use ($transfer, $deletedBy) {
            /** @var CatalogStockTransfer $lockedTransfer */
            $lockedTransfer = CatalogStockTransfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! BranchAccess::allows((int) $lockedTransfer->from_branch_id)) {
                abort(403, 'You are not authorized to delete transfers for the source branch.');
            }

            if ($lockedTransfer->status !== 'in_transit') {
                throw ValidationException::withMessages([
                    'status' => 'Only an in-transit stock transfer can be deleted. Transfers that are received or rejected cannot be deleted.',
                ]);
            }

            $lockedTransfer->loadMissing(['items.destinationBatch', 'fromBranch']);

            // Restore all items back to source branch
            foreach ($lockedTransfer->items as $item) {
                $sourceBatch = CatalogBatch::query()
                    ->where('catalog_id', $item->catalog_id)
                    ->where('branch_id', $lockedTransfer->from_branch_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($sourceBatch) {
                    $sourceBatch->increment('available_stock', $item->quantity);
                } else {
                    $sourceBatch = CatalogBatch::query()->create([
                        'catalog_id' => $item->catalog_id,
                        'branch_id' => $lockedTransfer->from_branch_id,
                        'batch_number' => 'DEL-'.$lockedTransfer->transfer_number,
                        'distribution_date' => null,
                        'available_stock' => $item->quantity,
                        'allocated_stock' => 0,
                        'notes' => "Restored from deleted transfer {$lockedTransfer->transfer_number}",
                        'created_by' => $deletedBy,
                    ]);
                }

                StockMovement::query()->create([
                    'catalog_id' => $item->catalog_id,
                    'catalog_batch_id' => $sourceBatch->id,
                    'salesman_id' => null,
                    'movement_type' => 'incoming',
                    'quantity' => $item->quantity,
                    'reference_type' => CatalogStockTransfer::class,
                    'reference_id' => $lockedTransfer->id,
                    'notes' => "Transfer {$lockedTransfer->transfer_number} deleted; stock restored to source branch",
                    'performed_by' => $deletedBy,
                ]);

                if ($item->destinationBatch) {
                    $destBatch = $item->destinationBatch;
                    $item->update(['destination_catalog_batch_id' => null]);
                    $destBatch->delete();
                }
            }

            // Remove stock transfer items and the transfer
            $lockedTransfer->items()->delete();
            $lockedTransfer->delete();
        });
    }

    public function nextTransferNumber(): string
    {
        $max = CatalogStockTransfer::query()
            ->where('transfer_number', 'like', 'TRF-%')
            ->pluck('transfer_number')
            ->map(fn (string $number) => (int) substr($number, 4))
            ->max();

        return 'TRF-'.str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array{catalog_id: int, quantity: int}  $item
     */
    private function transferCatalogLine(
        CatalogStockTransfer $transfer,
        Branch $fromBranch,
        Branch $toBranch,
        array $item,
        int $index,
        ?int $createdBy,
    ): void {
        $catalogId = (int) $item['catalog_id'];
        $needed = (int) $item['quantity'];

        $sourceBatches = CatalogBatch::query()
            ->where('catalog_id', $catalogId)
            ->where('branch_id', $fromBranch->id)
            ->whereRaw('available_stock > allocated_stock')
            ->orderByRaw('CASE WHEN distribution_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('distribution_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = (int) $sourceBatches->sum(
            fn (CatalogBatch $batch) => $batch->available_stock - $batch->allocated_stock
        );

        if ($needed > $remaining) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => "Requested quantity ({$needed}) exceeds remaining unallocated stock ({$remaining}) at the source branch.",
            ]);
        }

        $left = $needed;

        foreach ($sourceBatches as $sourceBatch) {
            if ($left <= 0) {
                break;
            }

            $take = min(
                $left,
                $sourceBatch->available_stock - $sourceBatch->allocated_stock
            );

            if ($take <= 0) {
                continue;
            }

            $sourceBatch->decrement('available_stock', $take);

            StockMovement::query()->create([
                'catalog_id' => $catalogId,
                'catalog_batch_id' => $sourceBatch->id,
                'salesman_id' => null,
                'movement_type' => 'transfer',
                'quantity' => $take,
                'reference_type' => CatalogStockTransfer::class,
                'reference_id' => $transfer->id,
                'notes' => "Transfer {$transfer->transfer_number} to {$toBranch->name} (In Transit)",
                'performed_by' => $createdBy,
            ]);

            $left -= $take;
        }

        $transfer->items()->create([
            'catalog_id' => $catalogId,
            'quantity' => $needed,
            'destination_catalog_batch_id' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(CatalogStockTransfer $transfer, bool $withItems = false): array
    {
        $items = $transfer->items;

        $payload = [
            'id' => $transfer->id,
            'transfer_number' => $transfer->transfer_number,
            'from_branch_id' => $transfer->from_branch_id,
            'from_branch' => $transfer->fromBranch?->name,
            'from_branch_code' => $transfer->fromBranch?->code,
            'to_branch_id' => $transfer->to_branch_id,
            'to_branch' => $transfer->toBranch?->name,
            'to_branch_code' => $transfer->toBranch?->code,
            'transfer_date' => optional($transfer->transfer_date)->format('Y-m-d'),
            'status' => $transfer->status ?? 'in_transit',
            'notes' => $transfer->notes,
            'catalogs_count' => $items->count(),
            'total_quantity' => (int) $items->sum('quantity'),
            'created_by' => $transfer->creator?->name,
            'created_at' => $transfer->created_at?->toDateString(),
            'received_by' => $transfer->receiver?->name,
            'received_at' => optional($transfer->received_at)->toDateTimeString(),
        ];

        if ($withItems || $items->isNotEmpty()) {
            $payload['items'] = $items->map(fn ($item) => [
                'id' => $item->id,
                'catalog_id' => $item->catalog_id,
                'catalog' => $item->catalog?->name,
                'catalog_code' => $item->catalog?->code,
                'quantity' => $item->quantity,
                'destination_batch_number' => $item->destinationBatch?->batch_number,
            ])->values()->all();
        }

        return $payload;
    }

    /**
     * @param  Builder<CatalogStockTransfer>  $query
     */
    private function constrainAccessibleBranches($query): void
    {
        $allowed = BranchAccess::ids();

        if ($allowed === null) {
            return;
        }

        if ($allowed === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->where(function ($q) use ($allowed) {
            $q->whereIn('from_branch_id', $allowed)
                ->orWhereIn('to_branch_id', $allowed);
        });
    }
}
