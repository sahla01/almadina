<?php

namespace App\Services;

use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Support\BranchAccess;
use App\Models\CatalogBatch;
use Illuminate\Pagination\LengthAwarePaginator;

class StockMovementService
{
    public function __construct(
        private StockMovementRepositoryInterface $repository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    public function stats(): array
    {
        return $this->repository->stats();
    }

   public function stockSummary(): array
{
   $branchesQuery = BranchAccess::branchesQuery()
    ->with([
        'country:id,name,code',
        'salesmen',
        'catalogBatches'
    ])
    ->withCount('customers')
    ->where('is_active', 1);

    $branches = $branchesQuery->get();

    $branchData = [];

    foreach ($branches as $branch) {

        $totalStock = $branch->catalogBatches->sum('available_stock');

        $allocatedStock = $branch->catalogBatches->sum('allocated_stock');

        // Godown stock = total stock - allocated stock
        // $godownStock = max(
        //     0,
        //     $totalStock - $allocatedStock
        // );

        $salesExecutives = $branch->salesmen()
            ->where('is_active', 1)
            ->count();

        $branchData[] = [

            'branch_id' => $branch->id,

            'branch_name' => $branch->name,

            'country_id' => optional($branch->country)->id,

            'country' => optional($branch->country)->name,

            'ISO_code' => optional($branch->country)->code,

            'total_stock' => (int) $totalStock,

            'allocated_stock' => (int) $allocatedStock,

            // NEW
            // 'godown_stock' => (int) $godownStock,

            'sales_executives' => (int) $salesExecutives,
            'customers' => (int) $branch->customers_count,
        ];
    }

    $stockQuery = CatalogBatch::query();

    BranchAccess::constrain($stockQuery);

    $totalStock = (int) (clone $stockQuery)->sum('available_stock');

    $totalAllocatedStock = (int) (clone $stockQuery)->sum('allocated_stock');

    // // Total godown stock
    // $totalGodownStock = max(
    //     0,
    //     $totalStock - $totalAllocatedStock
    // );

    return [

        'status' => true,

        'message' => 'Stock summary loaded successfully.',

        'result' => [

            'total_stock' => $totalStock,

            'total_allocated_stock' => $totalAllocatedStock,

           
            // 'godown_stock' => $totalGodownStock,

            'total_branches' => BranchAccess::branchesQuery()
                ->where('is_active', 1)
                ->count(),

            'branches' => $branchData,
        ],
    ];
}
}
