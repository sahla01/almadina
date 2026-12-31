<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogActivityRequest;
use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Services\CatalogActivityService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogActivityController extends Controller
{
    public function __construct(
        private CatalogActivityService $service,
    ) {}

    public function store(CatalogActivityRequest $request): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => 'Catalog activity recorded successfully.',
            'result' => $this->service->returnDamageRecord($request->validated()),
        ], 201);
    }

    /**
     * Catalogs still available for return/damage for one customer.
     */
    public function customerCatalogs(Request $request, int $customerId): JsonResponse
    {
        $user = auth('api')->user();

        $customerQuery = Customer::query()->whereKey($customerId);

        if ($user?->salesman) {
            $customerQuery->accessibleBySalesman($user->salesman);
        } elseif ($user?->isDirector() || $user?->isAdmin() || $user?->isSuperAdmin()) {
            BranchAccess::constrain($customerQuery);
        } else {
            abort(403, 'This account is not registered as a salesman.');
        }

        $customer = $customerQuery->firstOrFail();

        $dispatches = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->whereNotNull('catalog_allocation_id')
            ->selectRaw('catalog_id, catalog_allocation_id, SUM(quantity) as dispatched_quantity')
            ->groupBy('catalog_id', 'catalog_allocation_id')
            ->get();

        $allocationIds = $dispatches->pluck('catalog_allocation_id')->map(fn ($id): int => (int) $id);

        $returned = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->whereIn('catalog_allocation_id', $allocationIds)
            ->where(function ($query) {
                $query->whereHas('allocation', fn ($q) => $q->where('source_type', '!=', 'opening_return'))
                    ->orWhereHas('stockMovements', fn ($q) => $q->where('notes', 'Catalog returned from customer to salesman'));
            })
            ->selectRaw('catalog_allocation_id, SUM(quantity) as quantity')
            ->groupBy('catalog_allocation_id')
            ->pluck('quantity', 'catalog_allocation_id');

        $damagedOrLost = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->whereIn('catalog_allocation_id', $allocationIds)
            ->selectRaw('catalog_allocation_id, SUM(quantity) as quantity')
            ->groupBy('catalog_allocation_id')
            ->pluck('quantity', 'catalog_allocation_id');

        $openingStocks = OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->get();

        $allCatalogIds = $dispatches->pluck('catalog_id')
            ->concat($openingStocks->pluck('catalog_id'))
            ->unique()
            ->values();

        $catalogs = Catalog::query()
            ->whereIn('id', $allCatalogIds)
            ->get(['id', 'name', 'code'])
            ->keyBy('id');

        $dispatchesByCatalog = $dispatches->groupBy('catalog_id');
        $openingStocksByCatalog = $openingStocks->groupBy('catalog_id');

        $items = $allCatalogIds->map(function ($catalogId) use (
            $catalogs,
            $dispatchesByCatalog,
            $openingStocksByCatalog,
            $returned,
            $damagedOrLost,
            $customer
        ): ?array {
            $catalog = $catalogs->get($catalogId);
            if (! $catalog) {
                return null;
            }

            $allocations = collect();
            $dispatchSum = 0;
            $dispatchReturnedSum = 0;
            $dispatchDamagedSum = 0;
            $dispatchAvailableSum = 0;

            if ($dispatchesByCatalog->has($catalogId)) {
                foreach ($dispatchesByCatalog->get($catalogId) as $dispatch) {
                    $allocationId = (int) $dispatch->catalog_allocation_id;
                    $dispQty = (int) $dispatch->dispatched_quantity;
                    $retQty = (int) ($returned[$allocationId] ?? 0);
                    $damQty = (int) ($damagedOrLost[$allocationId] ?? 0);
                    $availQty = max(0, $dispQty - $retQty - $damQty);

                    $dispatchSum += $dispQty;
                    $dispatchReturnedSum += $retQty;
                    $dispatchDamagedSum += $damQty;
                    $dispatchAvailableSum += $availQty;

                    if ($availQty > 0) {
                        $allocations->push([
                            'catalog_allocation_id' => $allocationId,
                            'dispatched_quantity' => $dispQty,
                            'returned_quantity' => $retQty,
                            'damaged_or_lost_quantity' => $damQty,
                            'available_quantity' => $availQty,
                        ]);
                    }
                }
            }

            $hasOpeningStock = $openingStocksByCatalog->has($catalogId);
            $openingStockQuantity = 0;
            $openingReturned = 0;
            $openingDamaged = 0;
            $openingAvailable = 0;

            if ($hasOpeningStock) {
                $openingStockQuantity = (int) $openingStocksByCatalog->get($catalogId)->sum('quantity');

                $openingReturned = (int) CustomerCatalogReturn::query()
                    ->where('customer_id', $customer->id)
                    ->where('catalog_id', $catalogId)
                    ->where(function ($query) {
                        $query->whereNull('catalog_allocation_id')
                            ->orWhereHas('allocation', fn ($allocationQuery) => $allocationQuery->where('source_type', 'opening_return'));
                    })
                    ->whereDoesntHave('stockMovements', function ($q) {
                        $q->where('notes', 'Catalog returned from customer to salesman');
                    })
                    ->sum('quantity');

                $openingDamaged = (int) CustomerCatalogDamage::query()
                    ->where('customer_id', $customer->id)
                    ->where('catalog_id', $catalogId)
                    ->whereNull('catalog_allocation_id')
                    ->sum('quantity');

                $openingAvailable = max(0, $openingStockQuantity - $openingReturned - $openingDamaged);

                if ($openingAvailable > 0) {
                    $allocations->push([
                        'catalog_allocation_id' => null,
                        'dispatched_quantity' => $openingStockQuantity,
                        'opening_stock_quantity' => $openingStockQuantity,
                        'returned_quantity' => $openingReturned,
                        'damaged_or_lost_quantity' => $openingDamaged,
                        'available_quantity' => $openingAvailable,
                        'is_opening_stock' => true,
                    ]);
                }
            }

            $totalAvailable = $dispatchAvailableSum + $openingAvailable;

            if ($totalAvailable === 0) {
                return null;
            }

            $primaryAllocation = $allocations->firstWhere('catalog_allocation_id', '!==', null);

            $item = [
                'catalog_id' => (int) $catalog->id,
                'catalog_allocation_id' => $primaryAllocation['catalog_allocation_id'] ?? null,
                'catalog_code' => $catalog->code,
                'catalog_name' => $catalog->name,
                'dispatched_quantity' => $dispatchSum + $openingStockQuantity,
                'returned_quantity' => $dispatchReturnedSum + $openingReturned,
                'damaged_or_lost_quantity' => $dispatchDamagedSum + $openingDamaged,
                'available_quantity' => $totalAvailable,
                'allocations' => $allocations->values(),
            ];

            if ($hasOpeningStock) {
                $item['opening_stock_quantity'] = $openingStockQuantity;
                $item['is_opening_stock'] = true;
            }

            return $item;
        })->filter()->values();

        return response()->json([
            'customer_id' => $customer->id,
            'data' => $items,
        ]);
    }

    /**
     * Return & Damage listing for salesman app.
     */
    public function list(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->activityReport($request)
        );
    }

    /**
     * Single return / damage / loss details (only ?id= needed).
     */
    public function details(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->activityDetails($request)
        );
    }

    /**
     * Same as customerCatalogs but with ?customer_id= query param.
     */
    public function customerCatalogsList(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->customerCatalogsList($request)
        );
    }
}
