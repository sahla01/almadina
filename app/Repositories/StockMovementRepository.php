<?php

namespace App\Repositories;

use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class StockMovementRepository implements StockMovementRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['created_at', 'quantity'];

    private const STOCK_IN_TYPES = ['incoming', 'return'];

    private const STOCK_OUT_TYPES = ['outgoing', 'damage'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array($filters['sort_by'] ?? null, self::SORTABLE_COLUMNS, true)
            ? $filters['sort_by']
            : 'created_at';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $paginator = StockMovement::query()
            ->with([
                'catalog:id,name,code',
                'batch:id,batch_number,branch_id,available_stock,allocated_stock',
                'batch.stockMovements.reference',
                'batch.branch:id,name,code',
                'salesman.user:id,name',
                'performer:id,name',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('catalog', fn ($c) => $c->whereRaw('LOWER(name) LIKE ? OR LOWER(code) LIKE ?', ["%{$search}%", "%{$search}%"]))
                        ->orWhereHas('batch', fn ($b) => $b->whereRaw('LOWER(batch_number) LIKE ?', ["%{$search}%"]))
                        ->orWhereRaw('LOWER(notes) LIKE ?', ["%{$search}%"]);
                });
            })
            ->when(! empty($filters['catalog_id']), fn ($query) => $query->where('catalog_id', $filters['catalog_id']))
            ->when(! empty($filters['movement_type']), fn ($query) => $query->where('movement_type', $filters['movement_type']))
            ->when(! empty($filters['salesman_id']), fn ($query) => $query->where('salesman_id', $filters['salesman_id']))
            ->tap(fn ($query) => BranchAccess::constrainRelation(
                $query,
                'batch',
                'branch_id',
                ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null,
            ))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']))
            ->when(isset($filters['quantity_min']), fn ($query) => $query->where('quantity', '>=', $filters['quantity_min']))
            ->when(isset($filters['quantity_max']), fn ($query) => $query->where('quantity', '<=', $filters['quantity_max']))
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (StockMovement $movement) => [
            'id' => $movement->id,
            'catalog' => $movement->catalog?->name,
            'catalog_code' => $movement->catalog?->code,
            'batch_number' => $movement->batch?->batch_number,
            'branch' => $movement->batch?->branch?->name,
            'branch_code' => $movement->batch?->branch?->code,
            'salesman' => $movement->salesman?->user?->name,
            'movement_type' => $movement->movement_type,
            'quantity' => $movement->quantity,
            'direction' => in_array($movement->movement_type, self::STOCK_IN_TYPES, true) ? 'in' : 'out',
            'reference_label' => $movement->reference_type ? Str::headline(class_basename($movement->reference_type)) : null,
            'reference_id' => $movement->reference_id,
            'notes' => $movement->notes,
            'performed_by' => $movement->performer?->name,
            'created_at' => $movement->created_at?->timezone('Asia/Kolkata')->toDateString(),
            'godown_stock' => $this->godownStockAtMovement($movement),
            'available_stock' => $this->availableStockAtMovement($movement),
        ]);

        return $paginator;
    }

    public function stats(): array
    {
        $base = StockMovement::query();
        BranchAccess::constrainRelation($base, 'batch');

        return [
            'total_movements' => (clone $base)->count(),
            'total_in' => (int) (clone $base)->whereIn('movement_type', self::STOCK_IN_TYPES)->sum('quantity'),
            'total_out' => (int) (clone $base)->whereIn('movement_type', self::STOCK_OUT_TYPES)->sum('quantity'),
            'total_transferred' => (int) (clone $base)->where('movement_type', 'transfer')->sum('quantity'),
        ];
    }

    private function godownStockAtMovement(StockMovement $movement): int
    {
        $batch = $movement->batch;

        if (! $batch || ! $batch->relationLoaded('stockMovements')) {
            return max(0, (int) ($batch?->available_stock ?? 0) - (int) ($batch?->allocated_stock ?? 0));
        }

        $balance = 0;
        $movements = $batch->stockMovements
            ->sortBy(fn (StockMovement $item) => [$item->created_at?->timestamp ?? 0, $item->id]);

        foreach ($movements as $item) {
            if ($item->movement_type === 'incoming') {
                $balance += (int) $item->quantity;
            } elseif ($item->movement_type === 'return') {
                if ($this->isSalesmanReturn($item)) {
                    $balance += (int) $item->quantity;
                }
            } elseif ($item->movement_type === 'allocated') {
                $balance -= (int) $item->quantity;
            } elseif ($item->movement_type === 'outgoing') {
                if ($item->reference_type === 'App\\Models\\SalesmanCatalogReturn' || $item->reference instanceof SalesmanCatalogReturn) {
                    // Do not reduce godown stock on salesman return
                } elseif (! $item->salesman_id || $item->reference_type === 'App\\Models\\CatalogStockTransfer') {
                    $balance -= (int) $item->quantity;
                }
            } elseif ($item->movement_type === 'transfer') {
                $balance -= (int) $item->quantity;
            } elseif ($item->movement_type === 'damage') {
                if (! $item->salesman_id && ! $this->isCustomerDamage($item)) {
                    $balance -= (int) $item->quantity;
                }
            }

            if ((int) $item->id === (int) $movement->id) {
                break;
            }
        }

        return max(0, $balance);
    }

    private function availableStockAtMovement(StockMovement $movement): int
    {
        $batch = $movement->batch;

        if (! $batch || ! $batch->relationLoaded('stockMovements')) {
            return (int) ($batch?->available_stock ?? 0);
        }

        $balance = 0;
        $movements = $batch->stockMovements
            ->sortBy(fn (StockMovement $item) => [$item->created_at?->timestamp ?? 0, $item->id]);

        foreach ($movements as $item) {
            if ($item->movement_type === 'allocated') {
                // Allocation moves stock from godown to salesman;
                // it remains in the batch until dispatched or damaged.
            } elseif ($item->movement_type === 'incoming') {
                $balance += (int) $item->quantity;
            } elseif ($item->movement_type === 'return') {
                if ($this->isCustomerReturn($item)) {
                    $balance += (int) $item->quantity;
                }
            } elseif ($item->movement_type === 'outgoing') {
                if ($item->reference_type === 'App\\Models\\SalesmanCatalogReturn' || $item->reference instanceof SalesmanCatalogReturn) {
                    // Do not reduce available stock on salesman return
                } else {
                    $balance -= (int) $item->quantity;
                }
            } elseif ($item->movement_type === 'transfer') {
                $balance -= (int) $item->quantity;
            } elseif ($item->movement_type === 'damage') {
                if (! $this->isCustomerDamage($item)) {
                    $balance -= (int) $item->quantity;
                }
            } else {
                $balance -= (int) $item->quantity;
            }

            if ((int) $item->id === (int) $movement->id) {
                break;
            }
        }

        return max(0, $balance);
    }

    private function isCustomerDamage(StockMovement $item): bool
    {
        if ($item->movement_type !== 'damage') {
            return false;
        }

        if ($item->reference instanceof CustomerCatalogDamage) {
            return $item->reference->customer_id !== null;
        }

        return str_contains(mb_strtolower($item->notes ?? ''), 'customer');
    }

    private function isCustomerReturn(StockMovement $item): bool
    {
        if ($item->movement_type !== 'return') {
            return false;
        }

        if ($item->reference_type === 'App\\Models\\CustomerCatalogReturn' || $item->reference instanceof CustomerCatalogReturn) {
            return true;
        }

        return str_contains(mb_strtolower($item->notes ?? ''), 'customer');
    }

    private function isSalesmanReturn(StockMovement $item): bool
    {
        if ($item->movement_type !== 'return') {
            return false;
        }

        if ($item->reference_type === 'App\\Models\\SalesmanCatalogReturn' || $item->reference instanceof SalesmanCatalogReturn) {
            return true;
        }

        return ! $this->isCustomerReturn($item);
    }
}
