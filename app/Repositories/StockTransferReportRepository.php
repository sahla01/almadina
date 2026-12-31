<?php

namespace App\Repositories;

use App\Contracts\Repositories\StockTransferReportRepositoryInterface;
use App\Models\CatalogStockTransfer;
use App\Models\CatalogStockTransferItem;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class StockTransferReportRepository implements StockTransferReportRepositoryInterface
{
    public function summary(array $filters): array
    {
        $transfers = $this->filteredTransfers($filters)
            ->with(['fromBranch:id,name,code', 'toBranch:id,name,code', 'items.catalog:id,name,code'])
            ->get();

        $items = $transfers->flatMap->items;

        $corridors = $transfers
            ->groupBy(fn (CatalogStockTransfer $transfer) => $transfer->from_branch_id.'-'.$transfer->to_branch_id)
            ->map(function (Collection $group) {
                /** @var CatalogStockTransfer $first */
                $first = $group->first();

                return [
                    'from_branch_id' => $first->from_branch_id,
                    'from_branch' => $first->fromBranch?->name,
                    'to_branch_id' => $first->to_branch_id,
                    'to_branch' => $first->toBranch?->name,
                    'transfers' => $group->count(),
                    'quantity' => (int) $group->sum(fn (CatalogStockTransfer $transfer) => $transfer->items->sum('quantity')),
                ];
            })
            ->sortByDesc('quantity')
            ->values()
            ->all();

        $catalogs = $items
            ->groupBy('catalog_id')
            ->map(function (Collection $group) {
                /** @var CatalogStockTransferItem $first */
                $first = $group->first();

                return [
                    'catalog_id' => $first->catalog_id,
                    'catalog' => $first->catalog?->name,
                    'catalog_code' => $first->catalog?->code,
                    'transfers' => $group->pluck('catalog_stock_transfer_id')->unique()->count(),
                    'quantity' => (int) $group->sum('quantity'),
                ];
            })
            ->sortByDesc('quantity')
            ->values()
            ->all();

        $branchIds = $transfers->pluck('from_branch_id')
            ->merge($transfers->pluck('to_branch_id'))
            ->unique()
            ->filter()
            ->values();

        return [
            'kpis' => [
                'total_transfers' => ['value' => $transfers->count()],
                'total_quantity' => ['value' => (int) $items->sum('quantity')],
                'catalogs_moved' => ['value' => $items->pluck('catalog_id')->unique()->count()],
                'branches_involved' => ['value' => $branchIds->count()],
            ],
            'corridors' => $corridors,
            'catalogs' => $catalogs,
        ];
    }

    public function details(array $filters): LengthAwarePaginator
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $transfersTable = (new CatalogStockTransfer)->getTable();
        $itemsTable = (new CatalogStockTransferItem)->getTable();

        $query = CatalogStockTransferItem::query()
            ->select("{$itemsTable}.*")
            ->join($transfersTable, "{$transfersTable}.id", '=', "{$itemsTable}.catalog_stock_transfer_id")
            ->with([
                'catalog:id,name,code',
                'destinationBatch:id,batch_number',
                'transfer.fromBranch:id,name,code',
                'transfer.toBranch:id,name,code',
                'transfer.creator:id,name',
            ])
            ->when(($filters['status'] ?? 'received') !== 'all', fn ($query) => $query
                ->where("{$transfersTable}.status", $filters['status']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate("{$transfersTable}.transfer_date", '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate("{$transfersTable}.transfer_date", '<=', $filters['date_to']))
            ->when(! empty($filters['from_branch_id']), fn ($query) => $query->where("{$transfersTable}.from_branch_id", $filters['from_branch_id']))
            ->when(! empty($filters['to_branch_id']), fn ($query) => $query->where("{$transfersTable}.to_branch_id", $filters['to_branch_id']))
            ->when(! empty($filters['catalog_id']), fn ($query) => $query->where("{$itemsTable}.catalog_id", $filters['catalog_id']));

        $this->constrainAccessibleBranches($query, $transfersTable);

        $paginator = $query
            ->orderByDesc("{$transfersTable}.transfer_date")
            ->orderByDesc("{$transfersTable}.id")
            ->paginate($perPage, ["{$itemsTable}.*"], 'page', $page);

        $paginator->getCollection()->transform(function (CatalogStockTransferItem $item) {
            $transfer = $item->transfer;

            return [
                'id' => $item->id,
                'transfer_id' => $item->catalog_stock_transfer_id,
                'transfer_number' => $transfer?->transfer_number,
                'transfer_date' => optional($transfer?->transfer_date)->format('Y-m-d'),
                'from_branch' => $transfer?->fromBranch?->name,
                'from_branch_code' => $transfer?->fromBranch?->code,
                'to_branch' => $transfer?->toBranch?->name,
                'to_branch_code' => $transfer?->toBranch?->code,
                'catalog' => $item->catalog?->name,
                'catalog_code' => $item->catalog?->code,
                'quantity' => $item->quantity,
                'destination_batch_number' => $item->destinationBatch?->batch_number,
                'created_by' => $transfer?->creator?->name,
            ];
        });

        return $paginator;
    }

    /**
     * @return Builder<CatalogStockTransfer>
     */
    private function filteredTransfers(array $filters): Builder
    {
        $query = CatalogStockTransfer::query()
            ->when(($filters['status'] ?? 'received') !== 'all', fn ($query) => $query
                ->where('status', $filters['status']))
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('transfer_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('transfer_date', '<=', $filters['date_to']))
            ->when(! empty($filters['from_branch_id']), fn ($query) => $query->where('from_branch_id', $filters['from_branch_id']))
            ->when(! empty($filters['to_branch_id']), fn ($query) => $query->where('to_branch_id', $filters['to_branch_id']))
            ->when(! empty($filters['catalog_id']), function ($query) use ($filters) {
                $query->whereHas('items', fn ($items) => $items->where('catalog_id', $filters['catalog_id']));
            });

        $this->constrainAccessibleBranches($query);

        return $query;
    }

    /**
     * @param  Builder<CatalogStockTransfer|CatalogStockTransferItem>  $query
     */
    private function constrainAccessibleBranches(Builder $query, ?string $transfersTable = null): void
    {
        $allowed = BranchAccess::ids();

        if ($allowed === null) {
            return;
        }

        $fromColumn = $transfersTable ? "{$transfersTable}.from_branch_id" : 'from_branch_id';
        $toColumn = $transfersTable ? "{$transfersTable}.to_branch_id" : 'to_branch_id';

        if ($allowed === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->where(function ($q) use ($allowed, $fromColumn, $toColumn) {
            $q->whereIn($fromColumn, $allowed)
                ->orWhereIn($toColumn, $allowed);
        });
    }
}
