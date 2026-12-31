<?php

namespace App\Services;

use App\Contracts\Repositories\BranchRepositoryInterface;
use App\Exceptions\DeletionRestrictedException;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\Salesman;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class BranchService
{
    public function __construct(
        private BranchRepositoryInterface $branchRepository,
    ) {}

    public function paginate(string $search, string $status, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->branchRepository->paginate($search, $status, $page, $perPage);
    }

    public function stats(): array
    {
        return $this->branchRepository->stats();
    }

    public function create(array $data): Branch
    {
        if (! empty($data['parent_id'])) {
            $parent = Branch::find($data['parent_id']);

            if (! $parent) {
                throw new \InvalidArgumentException('Parent branch not found.');
            }

            if (! $parent->is_active) {
                throw new \InvalidArgumentException(
                    'Cannot create a branch under an inactive parent branch.'
                );
            }

            if ((int) $parent->country_id !== (int) $data['country_id']) {
                throw new \InvalidArgumentException(
                    'Parent branch must belong to the selected country.'
                );
            }
        }

        return $this->branchRepository->create([
            'code' => $this->branchRepository->nextCode(),
            'country_id' => $data['country_id'],
            'parent_id' => $data['parent_id'] ?? null,
            'name' => strtoupper($data['name']),
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function update(Branch $branch, array $data): Branch
    {
        return $this->branchRepository->update($branch, [
            'country_id' => $data['country_id'],
            'parent_id' => $data['parent_id'] ?? null,
            'name' => strtoupper($data['name']),
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function toggleActive(Branch $branch): Branch
    {
        return $this->branchRepository->update($branch, ['is_active' => ! $branch->is_active]);
    }

    public function delete(Branch $branch): void
    {
        if ($branch->outgoingStockTransfers()->exists() || $branch->incomingStockTransfers()->exists()) {
            throw new DeletionRestrictedException(
                'Cannot delete branch because it has existing stock transfers attached.'
            );
        }

        if ($branch->children()->exists()) {
            throw new DeletionRestrictedException(
                'Cannot delete branch because it has sub-branches attached. Delete or archive the sub-branches first.'
            );
        }

        $this->branchRepository->delete($branch);
    }

    public function branchStockDetail($branchId): array
    {
        $branch = Branch::with('country')->find($branchId);

        if (! $branch) {
            return [
                'status' => false,
                'message' => 'Branch not found.',
                'result' => [],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Total Stock
        |--------------------------------------------------------------------------
        |
        | Same as Catalog Details:
        | Total Stock = sum of actual batch available stock.
        |
        */

        $totalStock = (int) CatalogBatch::where('branch_id', $branchId)
            ->sum('available_stock');

        /*
        |--------------------------------------------------------------------------
        | Allocated Stock
        |--------------------------------------------------------------------------
        |
        | Same as Catalog Details:
        | Allocated = sum of batch allocated_stock.
        |
        | NOTE:
        | This is intentionally different from Salesman Remaining.
        |
        */

        $allocatedStock = (int) CatalogBatch::where('branch_id', $branchId)
            ->sum('allocated_stock');

        /*
        |--------------------------------------------------------------------------
        | Salesman Remaining
        |--------------------------------------------------------------------------
        |
        | Same as Catalog Details salesman remaining:
        |
        | quantity - consumed_quantity - returned_quantity - damaged_quantity
        |
        */

        $allocationRows = CatalogAllocation::query()
            ->whereHas('batch', fn ($query) => $query->where('branch_id', $branchId))
            ->get([
                'catalog_id',
                'salesman_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ]);

        $remainingByCatalog = $allocationRows
            ->groupBy('catalog_id')
            ->map(fn (Collection $catalogAllocations): Collection => $catalogAllocations
                ->groupBy('salesman_id')
                ->map(fn (Collection $salesmanAllocations): int => $this->remainingForAllocations($salesmanAllocations)));

        $salesmanRemaining = (int) $remainingByCatalog
            ->sum(fn (Collection $salesmanAllocations): int => (int) $salesmanAllocations->sum());

        /*
        |--------------------------------------------------------------------------
        | Dispatched Stock
        |--------------------------------------------------------------------------
        |
        | Same as Catalog Details:
        | Dispatched = sum of dispatch quantity.
        |
        */

        $dispatchedStock = (int) CatalogDispatch::whereHas(
            'batch',
            function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            }
        )->sum('quantity');

        $openingStock = (int) OpeningStock::query()
            ->where(function ($q) use ($branchId) {
                $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                    ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId));
            })->sum('quantity');

        $dispatchedStock = $dispatchedStock + $openingStock;

        $godownStock = (int) CatalogBatch::query()
            ->where('branch_id', $branchId)
            ->selectRaw('catalog_id, SUM(available_stock) as total_stock, SUM(allocated_stock) as allocated_stock')
            ->groupBy('catalog_id')
            ->get()
            ->sum(fn ($catalogStock): int => max(
                0,
                (int) $catalogStock->total_stock - (int) $catalogStock->allocated_stock
            ));

        /*
        |--------------------------------------------------------------------------
        | Current Stock
        |--------------------------------------------------------------------------
        |
        | Same as Catalog Details:
        |
        | Current Stock = Godown Stock + Salesman Remaining
        |
        */

        $currentStock = $godownStock + $salesmanRemaining;

        /*
        |--------------------------------------------------------------------------
        | Sales Executives Count
        |--------------------------------------------------------------------------
        */

        $salesExecCount = Salesman::where('branch_id', $branchId)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Top 4 Stock Categories
        |--------------------------------------------------------------------------
        */

        $catalogIds = $this->branchCatalogIds($branchId);

        $stockCategories = $catalogIds->isEmpty()
            ? collect()
            : Catalog::query()
                ->whereIn('catalogs.id', $catalogIds)
                ->leftJoin('catalog_batches', function ($join) use ($branchId) {
                    $join->on('catalog_batches.catalog_id', '=', 'catalogs.id')
                        ->where('catalog_batches.branch_id', '=', $branchId);
                })
                ->selectRaw('
                    catalogs.id as catalog_id,
                    catalogs.name as catalog_name,
                    catalogs.image_path as catalog_image,
                    COALESCE(SUM(catalog_batches.available_stock), 0) as stock
                ')
                ->groupBy(
                    'catalogs.id',
                    'catalogs.name',
                    'catalogs.image_path'
                )
                ->orderByDesc('stock')
                ->orderBy('catalogs.name')
                ->limit(4)
                ->get()
                ->map(function ($catalog) use ($branchId, $remainingByCatalog) {

                    /*
                    |--------------------------------------------------------------------------
                    | Category Total Stock
                    |--------------------------------------------------------------------------
                    */

                    $totalCategoryStock = (int) $catalog->stock;

                    /*
                    |--------------------------------------------------------------------------
                    | Category Allocated Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    | SUM(batch.allocated_stock)
                    |
                    */

                    $allocatedCategoryStock = (int) CatalogBatch::query()
                        ->where('branch_id', $branchId)
                        ->where('catalog_id', $catalog->catalog_id)
                        ->sum('allocated_stock');

                    /*
                    |--------------------------------------------------------------------------
                    | Category Salesman Remaining
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    | allocation quantity - returned - consumed
                    |
                    */

                    $salesmanRemaining = (int) ($remainingByCatalog->get($catalog->catalog_id)?->sum() ?? 0);

                    /*
                    |--------------------------------------------------------------------------
                    | Category Dispatched Stock
                    |--------------------------------------------------------------------------
                    */

                    $dispatchedCategoryStock = (int) CatalogDispatch::whereHas(
                        'batch',
                        function ($q) use ($branchId, $catalog) {
                            $q->where('branch_id', $branchId)
                                ->where('catalog_id', $catalog->catalog_id);
                        }
                    )->sum('quantity');

                    $openingCategoryStock = (int) OpeningStock::where('catalog_id', $catalog->catalog_id)
                        ->where(function ($q) use ($branchId) {
                            $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                                ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId));
                        })->sum('quantity');

                    $dispatchedCategoryStock = $dispatchedCategoryStock + $openingCategoryStock;

                    /*
                    |--------------------------------------------------------------------------
                    | Category Current Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    |
                    | Current Stock = Godown Stock + Salesman Remaining
                    |
                    */

                    /*
                    |--------------------------------------------------------------------------
                    | Category Godown Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    |
                    | Godown Stock = Total Stock - Allocated Stock
                    |
                    */

                    $godownCategoryStock = max(
                        0,
                        $totalCategoryStock - $allocatedCategoryStock
                    );

                    $currentCategoryStock = $godownCategoryStock + $salesmanRemaining;

                    return [

                        'catalog_id' => $catalog->catalog_id,

                        'catalog_name' => $catalog->catalog_name,

                        'image' => $catalog->catalog_image
                            ? asset('storage/'.$catalog->catalog_image)
                            : null,

                        'stock' => $totalCategoryStock,

                        'allocated_stock' => $allocatedCategoryStock,

                        'salesman_remaining' => $salesmanRemaining,

                        'dispatched_stock' => $dispatchedCategoryStock,

                        'current_stock' => $currentCategoryStock,

                        'godown_stock' => $godownCategoryStock,

                    ];
                })
                ->values();

        /*
        |--------------------------------------------------------------------------
        | Top 4 Sales Executive Allocation
        |--------------------------------------------------------------------------
        |
        | IMPORTANT:
        | This now returns salesman remaining instead of raw allocated quantity.
        |
        */

        $remainingBySalesman = $allocationRows
            ->groupBy('salesman_id')
            ->map(fn (Collection $salesmanAllocations): int => (int) $salesmanAllocations
                ->groupBy('catalog_id')
                ->sum(fn (Collection $catalogAllocations): int => $this->remainingForAllocations($catalogAllocations)));

        $salesExecutives = Salesman::query()
            ->with('user:id,name,avatar_path')
            ->where('branch_id', $branchId)
            ->get()
            ->map(function (Salesman $salesman) use ($remainingBySalesman) {
                $remaining = (int) ($remainingBySalesman[$salesman->id] ?? 0);

                return [

                    'id' => $salesman->id,

                    'name' => $salesman->user?->name,

                    'employee_code' => $salesman->employee_code,

                    'image' => $salesman->user?->avatar_path
                        ? asset(
                            'storage/'.$salesman->user->avatar_path
                        )
                        : null,

                    'salesman_remaining' => $remaining,

                ];
            })
            ->sortByDesc('salesman_remaining')
            ->take(4)
            ->values();

        return [

            'status' => true,

            'message' => 'Branch stock details fetched successfully.',

            'result' => [

                'branch' => [

                    'id' => $branch->id,

                    'country' => optional($branch->country)->name,

                    'ISO_code' => optional($branch->country)->code,

                    'branch_name' => $branch->name,

                    'total_stock' => (int) $totalStock,

                    'allocated_stock' => (int) $allocatedStock,

                    'salesman_remaining' => (int) $salesmanRemaining,

                    'current_stock' => (int) $currentStock,

                    'dispatched_stock' => (int) $dispatchedStock,

                    'sales_exec_count' => (int) $salesExecCount,

                    'godown_stock' => (int) $godownStock,

                ],

                /*
                |--------------------------------------------------------------------------
                | Only 4 shown in dashboard
                |--------------------------------------------------------------------------
                */

                'stock_categories' => $stockCategories,

                'sales_exec_allocation' => $salesExecutives,

            ],

        ];
    }

    private function remainingForAllocations(Collection $allocations): int
    {
        return max(
            0,
            (int) $allocations->sum('quantity')
                - (int) $allocations->sum('consumed_quantity')
                - (int) $allocations->sum('returned_quantity')
                - (int) $allocations->sum('damaged_quantity')
        );
    }

    /**
     * Get IDs of all catalogs associated with a branch (via batches, opening stock, allocations, dispatches, returns, or damages).
     *
     * @return Collection<int, int>
     */
    private function branchCatalogIds(int $branchId): Collection
    {
        $batchCatalogIds = CatalogBatch::query()
            ->where('branch_id', $branchId)
            ->pluck('catalog_id');

        $openingCatalogIds = OpeningStock::query()
            ->where(function ($q) use ($branchId) {
                $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                    ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId));
            })
            ->pluck('catalog_id');

        $allocationCatalogIds = CatalogAllocation::query()
            ->whereHas('batch', fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('catalog_id');

        $dispatchCatalogIds = CatalogDispatch::query()
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->pluck('catalog_id');

        $returnCatalogIds = CustomerCatalogReturn::query()
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->pluck('catalog_id');

        $damageCatalogIds = CustomerCatalogDamage::query()
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->pluck('catalog_id');

        return $batchCatalogIds
            ->merge($openingCatalogIds)
            ->merge($allocationCatalogIds)
            ->merge($dispatchCatalogIds)
            ->merge($returnCatalogIds)
            ->merge($damageCatalogIds)
            ->unique()
            ->filter()
            ->values();
    }

    public function branchCatalogStockDetail($branchId, $catalogId, $request = null): array
    {
        $branch = Branch::with('country')->find($branchId);

        if (! $branch) {
            return [
                'status' => false,
                'message' => 'Branch not found.',
                'result' => [],
            ];
        }

        $catalog = Catalog::find($catalogId);

        if (! $catalog) {
            return [
                'status' => false,
                'message' => 'Catalog not found.',
                'result' => [],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Total Stock & Allocated Stock in this Branch
        |--------------------------------------------------------------------------
        */
        $totalCategoryStock = (int) CatalogBatch::query()
            ->where('branch_id', $branchId)
            ->where('catalog_id', $catalogId)
            ->sum('available_stock');

        /*
        |--------------------------------------------------------------------------
        | Allocations in this Branch
        |--------------------------------------------------------------------------
        */
        $allocationRows = CatalogAllocation::query()
            ->where('catalog_id', $catalogId)
            ->where('status', 'active')
            ->whereHas('batch', fn ($query) => $query->where('branch_id', $branchId))
            ->get([
                'id',
                'catalog_id',
                'salesman_id',
                'quantity',
                'consumed_quantity',
                'returned_quantity',
                'damaged_quantity',
            ]);

        $allocatedCategoryStock = $allocationRows->isNotEmpty()
            ? (int) $allocationRows->sum(
                fn ($a) => max(0, (int) $a->quantity - (int) $a->returned_quantity - (int) $a->damaged_quantity)
            )
            : (int) CatalogBatch::query()
                ->where('branch_id', $branchId)
                ->where('catalog_id', $catalogId)
                ->sum('allocated_stock');

        $godownCategoryStock = max(
            0,
            $totalCategoryStock - $allocatedCategoryStock
        );

        $totalSalesmanRemaining = $this->remainingForAllocations($allocationRows);
        $currentCategoryStock = $godownCategoryStock + $totalSalesmanRemaining;

        /*
        |--------------------------------------------------------------------------
        | Dispatched Stock in this Branch
        |--------------------------------------------------------------------------
        */
        $dispatchedCategoryStock = (int) CatalogDispatch::whereHas(
            'batch',
            function ($q) use ($branchId, $catalogId) {
                $q->where('branch_id', $branchId)
                    ->where('catalog_id', $catalogId);
            }
        )->sum('quantity');

        $openingCategoryStock = (int) OpeningStock::where('catalog_id', $catalogId)
            ->whereHas(
                'customer',
                function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                }
            )->sum('quantity');

        $dispatchedCategoryStock = $dispatchedCategoryStock + $openingCategoryStock;

        // Salesmen having dispatch activity
        $dispatchSalesmanIds = CatalogDispatch::query()
            ->where('catalog_id', $catalogId)
            ->whereHas('batch', fn ($q) => $q->where('branch_id', $branchId))
            ->whereNotNull('salesman_id')
            ->pluck('salesman_id');

        // Opening stock activity
        $openingRows = OpeningStock::query()
            ->where('catalog_id', $catalogId)
            ->whereHas('customer', fn ($q) => $q->where('branch_id', $branchId))
            ->with('customer:id,salesman_id,last_entry_salesman_id')
            ->get(['customer_id', 'added_by']);

        $openingSalesmanIds = $openingRows->flatMap(function ($row) {
            return [
                $row->customer?->last_entry_salesman_id,
                $row->customer?->salesman_id,
            ];
        });

        $openingAddedByUserIds = $openingRows
            ->pluck('added_by')
            ->filter()
            ->unique();

        $openingAddedBySalesmanIds = Salesman::query()
            ->whereIn('user_id', $openingAddedByUserIds)
            ->pluck('id');

        // Return activity
        $returnRows = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalogId)
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->get(['salesman_id', 'customer_id']);

        // Damage / Loss activity
        $damageRows = CustomerCatalogDamage::query()
            ->where('catalog_id', $catalogId)
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                    ->orWhereIn(
                        'salesman_id',
                        Salesman::query()
                            ->where('branch_id', $branchId)
                            ->select('id')
                    );
            })
            ->get(['salesman_id', 'customer_id']);

        // Get salesman IDs linked to return/damage customers
        $activityCustomerIds = $returnRows->pluck('customer_id')
            ->merge($damageRows->pluck('customer_id'))
            ->filter()
            ->unique();

        $customerSalesmanIds = Customer::query()
            ->where('branch_id', $branchId)
            ->whereIn('id', $activityCustomerIds)
            ->get(['salesman_id', 'last_entry_salesman_id'])
            ->flatMap(fn ($customer) => [
                $customer->last_entry_salesman_id,
                $customer->salesman_id,
            ]);

        $returnSalesmanIds = $returnRows->pluck('salesman_id');
        $damageSalesmanIds = $damageRows->pluck('salesman_id');

        // Combine all activity salesman IDs
        $activitySalesmanIds = collect()
            ->merge($dispatchSalesmanIds)
            ->merge($openingSalesmanIds)
            ->merge($openingAddedBySalesmanIds)
            ->merge($returnSalesmanIds)
            ->merge($damageSalesmanIds)
            ->merge($customerSalesmanIds)
            ->merge($allocationRows->pluck('salesman_id'))
            ->filter()
            ->unique()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Salesmen breakdown for this catalog
        |--------------------------------------------------------------------------
        */
        $salesmen = Salesman::query()
            ->with('user:id,name,avatar_path')
            ->where(function ($q) use ($branchId, $activitySalesmanIds) {
                $q->where('branch_id', $branchId)
                    ->orWhereIn('id', $activitySalesmanIds);
            })
            ->get()
            ->map(function (Salesman $salesman) use ($branchId, $catalogId, $allocationRows) {
                $salesmanAllocations = $allocationRows->where('salesman_id', $salesman->id);
                $allocated = (int) $salesmanAllocations->sum(
                    fn ($a) => max(0, (int) $a->quantity - (int) $a->returned_quantity - (int) $a->damaged_quantity)
                );
                $remaining = $this->remainingForAllocations($salesmanAllocations);

                $salesmanDispatches = (int) CatalogDispatch::query()
                    ->where('catalog_id', $catalogId)
                    ->where('salesman_id', $salesman->id)
                    ->whereHas('batch', fn ($q) => $q->where('branch_id', $branchId))
                    ->sum('quantity');

                $salesmanOpeningStock = (int) OpeningStock::query()
                    ->where('catalog_id', $catalogId)
                    ->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                    ->where(function ($q) use ($salesman) {
                        if ($salesman->user_id) {
                            $q->where('opening_stocks.added_by', $salesman->user_id);
                        }
                        $q->orWhere(function ($fallback) use ($salesman) {
                            $fallback->whereNull('opening_stocks.added_by')
                                ->whereHas('customer', function ($cq) use ($salesman) {
                                    $cq->where('last_entry_salesman_id', $salesman->id)
                                        ->orWhere(function ($nested) use ($salesman) {
                                            $nested->whereNull('last_entry_salesman_id')
                                                ->where('salesman_id', $salesman->id);
                                        });
                                });
                        });
                    })
                    ->sum('quantity');

                $salesmanReturns = (int) CustomerCatalogReturn::query()
                    ->where('catalog_id', $catalogId)
                    ->where(function ($q) use ($branchId) {
                        $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                            ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
                    })
                    ->where(function ($q) use ($salesman) {
                        $q->where('salesman_id', $salesman->id)
                            ->orWhereHas('customer', function ($cq) use ($salesman) {
                                $cq->where('last_entry_salesman_id', $salesman->id)
                                    ->orWhere(function ($nested) use ($salesman) {
                                        $nested->whereNull('last_entry_salesman_id')
                                            ->where('salesman_id', $salesman->id);
                                    });
                            });
                    })
                    ->sum('quantity');

                $salesmanDamages = (int) CustomerCatalogDamage::query()
                    ->where('catalog_id', $catalogId)
                    ->whereNotNull('customer_id')
                    ->where(function ($q) use ($branchId) {
                        $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                            ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
                    })
                    ->where(function ($q) use ($salesman) {
                        $q->where('salesman_id', $salesman->id)
                            ->orWhereHas('customer', function ($cq) use ($salesman) {
                                $cq->where('last_entry_salesman_id', $salesman->id)
                                    ->orWhere(function ($nested) use ($salesman) {
                                        $nested->whereNull('last_entry_salesman_id')
                                            ->where('salesman_id', $salesman->id);
                                    });
                            });
                    })
                    ->sum('quantity');

                $dispatched = $salesmanDispatches + $salesmanOpeningStock;

                return [
                    'id' => $salesman->id,
                    'salesman_id' => $salesman->id,
                    'name' => $salesman->user?->name,
                    'employee_code' => $salesman->employee_code,
                    'image' => $salesman->user?->avatar_path
                        ? asset('storage/'.$salesman->user->avatar_path)
                        : null,
                    'allocated_stock' => $allocated,
                    'allocated' => $allocated,
                    'salesman_remaining' => $remaining,
                    'remaining' => $remaining,
                    'dispatched_stock' => $dispatched,
                    'dispatched' => $dispatched,
                    'customer_returns' => $salesmanReturns,
                    'customer_damages' => $salesmanDamages,
                ];
            })
            ->sortByDesc('salesman_remaining')
            ->values();

        // Keep branch dispatched total consistent with salesman dispatched totals
        $dispatchedCategoryStock = (int) $salesmen->sum('dispatched');

        /*
        |--------------------------------------------------------------------------
        | Specific Metric Breakdowns by Salesman
        |--------------------------------------------------------------------------
        | Only salesmen who have positive quantity for that metric are listed.
        */
        $remainingSalesmen = $salesmen
            ->filter(fn ($s) => $s['remaining'] > 0)
            ->map(fn ($s) => [
                'id' => $s['id'],
                'salesman_id' => $s['id'],
                'name' => $s['name'],
                'employee_code' => $s['employee_code'],
                'image' => $s['image'],
                'quantity' => $s['remaining'],
                'salesman_remaining' => $s['remaining'],
                'remaining' => $s['remaining'],
            ])
            ->sortByDesc('quantity')
            ->values();

        $allocatedSalesmen = $salesmen
            ->filter(fn ($s) => $s['allocated'] > 0)
            ->map(fn ($s) => [
                'id' => $s['id'],
                'salesman_id' => $s['id'],
                'name' => $s['name'],
                'employee_code' => $s['employee_code'],
                'image' => $s['image'],
                'quantity' => $s['allocated'],
                'allocated_stock' => $s['allocated'],
                'allocated' => $s['allocated'],
            ])
            ->sortByDesc('quantity')
            ->values();

        $dispatchedSalesmen = $salesmen
            ->filter(fn ($s) => $s['dispatched'] > 0)
            ->map(fn ($s) => [
                'id' => $s['id'],
                'salesman_id' => $s['id'],
                'name' => $s['name'],
                'employee_code' => $s['employee_code'],
                'image' => $s['image'],
                'quantity' => $s['dispatched'],
                'dispatched_stock' => $s['dispatched'],
                'dispatched' => $s['dispatched'],
            ])
            ->sortByDesc('quantity')
            ->values();

        $type = $request && method_exists($request, 'get') ? strtolower((string) $request->get('type')) : null;
        $filteredData = match ($type) {
            'salesman_remaining', 'remaining' => $remainingSalesmen,
            'allocated', 'allocations', 'allocated_stock' => $allocatedSalesmen,
            'dispatched', 'dispatches', 'dispatched_stock' => $dispatchedSalesmen,
            default => null,
        };

        $result = [
            'branch' => [
                'id' => $branch->id,
                'branch_name' => $branch->name,
                'country' => optional($branch->country)->name,
                'ISO_code' => optional($branch->country)->code,
            ],
            'catalog' => [
                'id' => $catalog->id,
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'catalog_code' => $catalog->code,
                'image' => $catalog->image_path
                    ? asset('storage/'.$catalog->image_path)
                    : null,
                'stock' => $totalCategoryStock,
                'total_stock' => $totalCategoryStock,
                'allocated_stock' => $allocatedCategoryStock,
                'salesman_remaining' => $totalSalesmanRemaining,
                'dispatched_stock' => $dispatchedCategoryStock,
                'current_stock' => $currentCategoryStock,
                'godown_stock' => $godownCategoryStock,
            ],
            'salesman_remaining' => [
                'total' => $totalSalesmanRemaining,
                'salesmen' => $remainingSalesmen,
            ],
            'allocated' => [
                'total' => $allocatedCategoryStock,
                'salesmen' => $allocatedSalesmen,
            ],
            'dispatched' => [
                'total' => $dispatchedCategoryStock,
                'salesmen' => $dispatchedSalesmen,
            ],
            'breakdown' => [
                'salesman_remaining' => $remainingSalesmen,
                'allocated' => $allocatedSalesmen,
                'dispatched' => $dispatchedSalesmen,
            ],
            'salesman_remaining_breakdown' => $remainingSalesmen,
            'allocated_breakdown' => $allocatedSalesmen,
            'dispatched_breakdown' => $dispatchedSalesmen,
            'salesmen' => $salesmen,
            'sales_exec_allocation' => $remainingSalesmen,
        ];

        if ($filteredData !== null) {
            $result['type'] = $type;
            $result['data'] = $filteredData;
        }

        return [
            'status' => true,
            'message' => 'Branch catalog stock details fetched successfully.',
            'result' => $result,
        ];
    }

    public function branchStockViewAll($branchId, $request): array
    {
        $branch = Branch::find($branchId);

        if (! $branch) {
            return [
                'status' => false,
                'message' => 'Branch not found.',
                'result' => [],
            ];
        }

        if ($request->filled('catalog_id')) {
            return $this->branchCatalogStockDetail($branchId, (int) $request->get('catalog_id'), $request);
        }

        $type = $request->get('type');

        /*
        |--------------------------------------------------------------------------
        | Pagination
        |--------------------------------------------------------------------------
        */

        $page = max(
            1,
            (int) $request->get('page', 1)
        );

        $perPage = max(
            1,
            min(
                (int) $request->get('per_page', 10),
                100
            )
        );

        /*
        |--------------------------------------------------------------------------
        | All Stock Categories
        |--------------------------------------------------------------------------
        */

        if ($type === 'categories') {

            $catalogIds = $this->branchCatalogIds($branchId);

            if ($catalogIds->isEmpty()) {
                return [
                    'status' => true,
                    'message' => 'All stock categories fetched successfully.',
                    'result' => [
                        'branch_id' => $branch->id,
                        'branch_name' => $branch->name,
                        'current_page' => $page,
                        'data' => [],
                        'first_page' => 1,
                        'last_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                        'from' => null,
                        'to' => 0,
                        'has_more_pages' => false,
                    ],
                ];
            }

            $query = Catalog::query()
                ->whereIn('catalogs.id', $catalogIds)
                ->leftJoin('catalog_batches', function ($join) use ($branchId) {
                    $join->on('catalog_batches.catalog_id', '=', 'catalogs.id')
                        ->where('catalog_batches.branch_id', '=', $branchId);
                })
                ->selectRaw('
                    catalogs.id as catalog_id,
                    catalogs.name as catalog_name,
                    catalogs.image_path as catalog_image,
                    COALESCE(SUM(catalog_batches.available_stock), 0) as stock
                ')
                ->groupBy(
                    'catalogs.id',
                    'catalogs.name',
                    'catalogs.image_path'
                )
                ->orderByDesc('stock')
                ->orderBy('catalogs.name');

            $total = $catalogIds->count();

            $stockCategories = $query
                ->forPage($page, $perPage)
                ->get()
                ->map(function ($catalog) use ($branchId) {

                    /*
                    |--------------------------------------------------------------------------
                    | Total Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details.
                    |
                    */

                    $totalStock = (int) $catalog->stock;

                    /*
                    |--------------------------------------------------------------------------
                    | Allocated Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    | SUM(batch.allocated_stock)
                    |
                    */

                    $allocatedStock = (int) CatalogBatch::query()
                        ->where('branch_id', $branchId)
                        ->where('catalog_id', $catalog->catalog_id)
                        ->sum('allocated_stock');

                    /*
                    |--------------------------------------------------------------------------
                    | Salesman Remaining
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details:
                    |
                    | quantity - returned - consumed
                    |
                    */

                    $salesmanRemaining = CatalogAllocation::whereHas(
                        'catalogBatch',
                        function ($q) use ($branchId, $catalog) {
                            $q->where('branch_id', $branchId)
                                ->where('catalog_id', $catalog->catalog_id);
                        }
                    )
                        ->selectRaw('
                        SUM(
                            CAST(quantity AS SIGNED)
                            - CAST(returned_quantity AS SIGNED)
                            - CAST(consumed_quantity AS SIGNED)
                            - CAST(damaged_quantity AS SIGNED)
                        ) as remaining
                    ')
                        ->value('remaining');

                    $salesmanRemaining = max(
                        0,
                        (int) $salesmanRemaining
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Dispatched Stock
                    |--------------------------------------------------------------------------
                    */

                    $dispatchedStock = (int) CatalogDispatch::whereHas(
                        'batch',
                        function ($q) use ($branchId, $catalog) {
                            $q->where('branch_id', $branchId)
                                ->where('catalog_id', $catalog->catalog_id);
                        }
                    )->sum('quantity');

                    $openingStock = (int) OpeningStock::where('catalog_id', $catalog->catalog_id)
                        ->where(function ($q) use ($branchId) {
                            $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                                ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId));
                        })->sum('quantity');

                    $dispatchedStock = $dispatchedStock + $openingStock;

                    /*
                    |--------------------------------------------------------------------------
                    | Current Stock & Godown Stock
                    |--------------------------------------------------------------------------
                    |
                    | Same as Catalog Details and branchStockDetail:
                    |
                    | Godown Stock = Total Stock - Allocated Stock
                    | Current Stock = Godown Stock + Salesman Remaining
                    |
                    */

                    $godownStock = max(
                        0,
                        $totalStock - $allocatedStock
                    );

                    $currentStock = $godownStock + $salesmanRemaining;

                    return [

                        'catalog_id' => $catalog->catalog_id,

                        'catalog_name' => $catalog->catalog_name,

                        'image' => $catalog->catalog_image
                            ? asset('storage/'.$catalog->catalog_image)
                            : null,

                        'stock' => $totalStock,

                        'allocated_stock' => $allocatedStock,

                        'salesman_remaining' => $salesmanRemaining,

                        'dispatched_stock' => $dispatchedStock,

                        'current_stock' => $currentStock,

                        'godown_stock' => $godownStock,

                    ];
                })
                ->values();

            $lastPage = $total > 0
                ? (int) ceil($total / $perPage)
                : 1;

            return [

                'status' => true,

                'message' => 'All stock categories fetched successfully.',

                'result' => [

                    'branch_id' => $branch->id,

                    'branch_name' => $branch->name,

                    'current_page' => $page,

                    'data' => $stockCategories,

                    'first_page' => 1,

                    'last_page' => $lastPage,

                    'per_page' => $perPage,

                    'total' => $total,

                    'from' => $total > 0
                        ? (($page - 1) * $perPage) + 1
                        : null,

                    'to' => min(
                        $page * $perPage,
                        $total
                    ),

                    'has_more_pages' => $page < $lastPage,

                ],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | All Sales Executive Allocations
        |--------------------------------------------------------------------------
        */

        if ($type === 'sales_executives') {

            $query = Salesman::query()
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'salesmen.user_id'
                )
                ->leftJoin(
                    'catalog_allocations',
                    'catalog_allocations.salesman_id',
                    '=',
                    'salesmen.id'
                )
                ->where(
                    'salesmen.branch_id',
                    $branchId
                )
                ->selectRaw('
                salesmen.id,
                users.name,
                salesmen.employee_code,
                COALESCE(
                    SUM(
                        CAST(catalog_allocations.quantity AS SIGNED)
                        - CAST(catalog_allocations.returned_quantity AS SIGNED)
                        - CAST(catalog_allocations.consumed_quantity AS SIGNED)
                    ),
                    0
                ) as salesman_remaining
            ')
                ->groupBy(
                    'salesmen.id',
                    'users.name',
                    'salesmen.employee_code'
                )
                ->orderByDesc('salesman_remaining');

            $total = $query->get()->count();

            $salesExecutives = $query
                ->forPage($page, $perPage)
                ->get()
                ->map(function ($salesman) {

                    return [

                        'id' => $salesman->id,

                        'name' => $salesman->name,

                        'employee_code' => $salesman->employee_code,

                        'salesman_remaining' => max(
                            0,
                            (int) $salesman->salesman_remaining
                        ),

                    ];
                })
                ->values();

            $lastPage = $total > 0
                ? (int) ceil($total / $perPage)
                : 1;

            return [

                'status' => true,

                'message' => 'All sales executive allocations fetched successfully.',

                'result' => [

                    'branch_id' => $branch->id,

                    'branch_name' => $branch->name,

                    'current_page' => $page,

                    'data' => $salesExecutives,

                    'first_page' => 1,

                    'last_page' => $lastPage,

                    'per_page' => $perPage,

                    'total' => $total,

                    'from' => $total > 0
                        ? (($page - 1) * $perPage) + 1
                        : null,

                    'to' => min(
                        $page * $perPage,
                        $total
                    ),

                    'has_more_pages' => $page < $lastPage,

                ],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Invalid Type
        |--------------------------------------------------------------------------
        */

        return [
            'status' => false,
            'message' => 'Invalid type. Use categories or sales_executives.',
            'result' => [],
        ];
    }

    public function salesmanCatalogCustomers(
        int $branchId,
        int $catalogId,
        int $salesmanId
    ): array {
        $salesman = Salesman::with('user:id,name')
            ->find($salesmanId);

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman not found.',
                'result' => [],
            ];
        }

        // Dispatch quantity by customer
        $dispatches = CatalogDispatch::query()
            ->where('catalog_id', $catalogId)
            ->where('salesman_id', $salesmanId)
            ->whereHas('batch', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Opening stock by customer
        $openingStocks = OpeningStock::query()
            ->where('catalog_id', $catalogId)
            ->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->where(function ($q) use ($salesman) {
                if ($salesman->user_id) {
                    $q->where('opening_stocks.added_by', $salesman->user_id);
                }

                $q->orWhereHas('customer', function ($cq) use ($salesman) {
                    $cq->where(function ($nested) use ($salesman) {
                        $nested->where('last_entry_salesman_id', $salesman->id)
                            ->orWhere(function ($sub) use ($salesman) {
                                $sub->whereNull('last_entry_salesman_id')
                                    ->where('salesman_id', $salesman->id);
                            });
                    });
                });
            })
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Total Customer returns
        $returns = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalogId)
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->where(function ($q) use ($salesman) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('last_entry_salesman_id', $salesman->id)
                            ->orWhere(function ($sub) use ($salesman) {
                                $sub->whereNull('last_entry_salesman_id')
                                    ->where('salesman_id', $salesman->id);
                            });
                    });
            })
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Total Customer damages / losses
        $damages = CustomerCatalogDamage::query()
            ->where('catalog_id', $catalogId)
            ->whereNotNull('customer_id')
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->where(function ($q) use ($salesman) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('last_entry_salesman_id', $salesman->id)
                            ->orWhere(function ($sub) use ($salesman) {
                                $sub->whereNull('last_entry_salesman_id')
                                    ->where('salesman_id', $salesman->id);
                            });
                    });
            })
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Opening-specific returns (where allocation is opening_return or null)
        $openingReturns = CustomerCatalogReturn::query()
            ->where('catalog_id', $catalogId)
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->where(function ($q) use ($salesman) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('last_entry_salesman_id', $salesman->id)
                            ->orWhere(function ($sub) use ($salesman) {
                                $sub->whereNull('last_entry_salesman_id')
                                    ->where('salesman_id', $salesman->id);
                            });
                    });
            })
            ->where(function ($query) {
                $query->whereNull('catalog_allocation_id')
                    ->orWhereHas('allocation', fn ($allocationQuery) => $allocationQuery->where('source_type', 'opening_return'));
            })
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Opening-specific damages (where catalog_allocation_id is null)
        $openingDamages = CustomerCatalogDamage::query()
            ->where('catalog_id', $catalogId)
            ->whereNotNull('customer_id')
            ->where(function ($q) use ($branchId) {
                $q->whereHas('batch', fn ($bq) => $bq->where('branch_id', $branchId))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId));
            })
            ->where(function ($q) use ($salesman) {
                $q->where('salesman_id', $salesman->id)
                    ->orWhereHas('customer', function ($cq) use ($salesman) {
                        $cq->where('last_entry_salesman_id', $salesman->id)
                            ->orWhere(function ($sub) use ($salesman) {
                                $sub->whereNull('last_entry_salesman_id')
                                    ->where('salesman_id', $salesman->id);
                            });
                    });
            })
            ->whereNull('catalog_allocation_id')
            ->selectRaw('customer_id, SUM(quantity) as total')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // Collect all customer IDs
        $customerIds = collect()
            ->merge($dispatches->keys())
            ->merge($openingStocks->keys())
            ->merge($returns->keys())
            ->merge($damages->keys())
            ->filter()
            ->unique()
            ->values();

        $customers = Customer::query()
            ->where('branch_id', $branchId)
            ->whereIn('id', $customerIds)
            ->get(['id', 'name', 'shop_name', 'code']);

        $items = $customers->map(function ($customer) use (
            $dispatches,
            $openingStocks,
            $returns,
            $damages,
            $openingReturns,
            $openingDamages
        ) {
            $rawDispatched = (int) ($dispatches[$customer->id]->total ?? 0);
            $rawOpening = (int) ($openingStocks[$customer->id]->total ?? 0);
            $totalReturned = (int) ($returns[$customer->id]->total ?? 0);
            $totalDamaged = (int) ($damages[$customer->id]->total ?? 0);

            $custOpeningReturned = (int) ($openingReturns[$customer->id]->total ?? 0);
            $custOpeningDamaged = (int) ($openingDamages[$customer->id]->total ?? 0);

            // If customer has no regular dispatches, all returns and damages reduce opening stock
            if ($rawDispatched === 0) {
                $custOpeningReturned = max($custOpeningReturned, $totalReturned);
                $custOpeningDamaged = max($custOpeningDamaged, $totalDamaged);
            }

            // If customer has no opening stock, all returns and damages reduce dispatched stock
            if ($rawOpening === 0) {
                $custOpeningReturned = 0;
                $custOpeningDamaged = 0;
            }

            // Calculate remaining opening stock
            $openingStockRemaining = max(0, $rawOpening - $custOpeningReturned - $custOpeningDamaged);

            // Calculate remaining dispatched stock
            $custDispatchReturned = max(0, $totalReturned - $custOpeningReturned);
            $custDispatchDamaged = max(0, $totalDamaged - $custOpeningDamaged);
            $dispatchedRemaining = max(0, $rawDispatched - $custDispatchReturned - $custDispatchDamaged);

            // Overflow absorption: If opening returns/damages exceeded raw opening, reduce remaining dispatch
            if ($custOpeningReturned + $custOpeningDamaged > $rawOpening && $rawOpening > 0) {
                $excessOpeningReduction = ($custOpeningReturned + $custOpeningDamaged) - $rawOpening;
                $dispatchedRemaining = max(0, $dispatchedRemaining - $excessOpeningReduction);
            }

            // Overflow absorption: If dispatch returns/damages exceeded raw dispatch, reduce remaining opening
            if ($custDispatchReturned + $custDispatchDamaged > $rawDispatched && $rawDispatched > 0) {
                $excessDispatchReduction = ($custDispatchReturned + $custDispatchDamaged) - $rawDispatched;
                $openingStockRemaining = max(0, $openingStockRemaining - $excessDispatchReduction);
            }

            $currentStock = max(0, $dispatchedRemaining + $openingStockRemaining);

            return [
                'customer_id' => $customer->id,
                'customer_code' => $customer->code,
                'customer_name' => $customer->name,
                'shop_name' => $customer->shop_name ?: $customer->name,

                'dispatched_quantity' => $rawDispatched,
                'opening_stock' => $rawOpening,
                'opening_stock_remaining' => $openingStockRemaining,
                'initial_dispatched_quantity' => $rawDispatched,
                'initial_opening_stock' => $rawOpening,
                'returned_quantity' => $totalReturned,
                'damaged_quantity' => $totalDamaged,

                'current_stock' => $currentStock,
            ];
        })
            // ->filter(fn ($item) => $item['current_stock'] > 0)
            ->filter(fn ($item) => $item['current_stock'] > 0 ||
                $item['dispatched_quantity'] > 0 ||
                $item['opening_stock'] > 0
            )
            ->sortByDesc('current_stock')
            ->values();

        return [
            'status' => true,
            'message' => 'Salesman customer stock details fetched successfully.',

            'result' => [
                'branch_id' => $branchId,
                'catalog_id' => $catalogId,

                'salesman' => [
                    'id' => $salesman->id,
                    'name' => $salesman->user?->name,
                    'employee_code' => $salesman->employee_code,
                ],

                'total_customers' => $items->count(),

                'total_customer_stock' => $items->sum('current_stock'),

                'customers' => $items,
            ],
        ];
    }
}
