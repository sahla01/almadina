<?php

namespace App\Services;

use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\StockMovement;
use App\Repositories\CatalogAllocationRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CustomerCatalogReturnService
{
    public function customerReturn(
        array $data
    ): CustomerCatalogReturn {

        return DB::transaction(function () use ($data) {

            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            $salesman = $user->salesman;

            $customer = Customer::query()
                ->accessibleBySalesman($salesman)
                ->whereKey($data['customer_id'])
                ->firstOrFail();

            $quantity = (int) $data['quantity'];
            $catalogId = (int) $data['catalog_id'];
            $requestedAllocationId = ! empty($data['catalog_allocation_id']) ? (int) $data['catalog_allocation_id'] : null;

            $dispatchedAllocationIds = CatalogDispatch::query()
                ->where('customer_id', $customer->id)
                ->where('catalog_id', $catalogId)
                ->whereNotNull('catalog_allocation_id')
                ->pluck('catalog_allocation_id')
                ->all();

            // Find all active allocations for this catalog and salesman, plus any allocations previously dispatched to this customer.
            $allocations = CatalogAllocation::query()
                ->where(function ($query) use ($salesman, $catalogId, $dispatchedAllocationIds) {
                    $query->where(function ($q) use ($salesman, $catalogId) {
                        $q->where('salesman_id', $salesman->id)
                            ->where('catalog_id', $catalogId);
                    });
                    if (! empty($dispatchedAllocationIds)) {
                        $query->orWhereIn('id', $dispatchedAllocationIds);
                    }
                })
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $totalCustomerBalance = 0;
            $selectedAllocation = null;
            $useOpeningStock = false;

            // If a specific allocation was requested, check if it has enough balance & consumed_quantity
            if ($requestedAllocationId) {
                $requested = $allocations->firstWhere('id', $requestedAllocationId);
                if ($requested) {
                    $reqBalance = $this->customerBalance($customer, $requested);
                    if ($reqBalance >= $quantity && (int) $requested->consumed_quantity >= $quantity) {
                        $selectedAllocation = $requested;
                    }
                }
            }

            foreach ($allocations as $allocation) {
                $available = $this->customerBalance($customer, $allocation);
                $totalCustomerBalance += $available;

                if (
                    $selectedAllocation === null
                    && $available >= $quantity
                    && (int) $allocation->consumed_quantity >= $quantity
                ) {
                    $selectedAllocation = $allocation;
                }
            }

            $openingBalance = $this->openingBalance($customer, $catalogId);
            $totalCustomerBalance += $openingBalance;

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Quantity must be greater than zero.',
                ]);
            }

            if ($quantity > $totalCustomerBalance) {
                throw ValidationException::withMessages([
                    'quantity' => "Return quantity cannot exceed this customer's balance. Available return quantity: {$totalCustomerBalance}.",
                ]);
            }

            if ($selectedAllocation === null && ! $requestedAllocationId && $openingBalance >= $quantity) {
                $useOpeningStock = true;
            }

            if ($selectedAllocation === null && ! $useOpeningStock) {
                if ($openingBalance >= $quantity) {
                    $useOpeningStock = true;
                } else {
                    throw ValidationException::withMessages([
                        'quantity' => 'The available stock is spread across multiple allocations. '
                            .'This request requires allocation-wise return records.',
                    ]);
                }
            }

            $allocation = $selectedAllocation;
            $batch = null;

            if ($useOpeningStock) {
                $batch = $this->createOpeningReturnBatch(
                    $catalogId,
                    $salesman->branch_id,
                    $quantity,
                    $user->id,
                    $data['notes'] ?? null,
                );
                $allocation = CatalogAllocation::query()->create([
                    'code' => app(CatalogAllocationRepository::class)->nextAllocationCode(),
                    'catalog_id' => $catalogId,
                    'catalog_batch_id' => $batch->id,
                    'source_type' => 'opening_return',
                    'salesman_id' => $salesman->id,
                    'quantity' => $quantity,
                    'returned_quantity' => 0,
                    'consumed_quantity' => 0,
                    'damaged_quantity' => 0,
                    'status' => 'active',
                    'notes' => $data['notes'] ?? 'Returned from customer opening stock',
                    'allocated_by' => $user->id,
                    'allocated_at' => now(),
                ]);
            } else {
                if ((int) $allocation->salesman_id === (int) $salesman->id) {
                    $allocation->decrement('consumed_quantity', $quantity);
                } else {
                    // Originally dispatched by another salesman ($allocation->salesman_id),
                    // but physically returned to the currently logged-in salesman ($salesman->id).
                    // 1. Adjust the original allocation so the original salesman's available van stock does not increase:
                    $allocation->decrement('quantity', $quantity);
                    $allocation->decrement('consumed_quantity', $quantity);

                    if ($allocation->quantity <= 0) {
                        $allocation->update(['status' => 'completed']);
                    }

                    // 2. Add the physical returned stock to the collecting salesman's van inventory:
                    CatalogAllocation::query()->create([
                        'code' => app(CatalogAllocationRepository::class)->nextAllocationCode(),
                        'catalog_id' => $catalogId,
                        'catalog_batch_id' => $allocation->catalog_batch_id,
                        'source_type' => 'customer_return',
                        'salesman_id' => $salesman->id,
                        'quantity' => $quantity,
                        'returned_quantity' => 0,
                        'consumed_quantity' => 0,
                        'damaged_quantity' => 0,
                        'status' => 'active',
                        'notes' => $data['notes'] ?? ('Returned from customer (originally dispatched by '.($allocation->salesman?->user?->name ?? 'Salesman #'.$allocation->salesman_id).')'),
                        'allocated_by' => $user->id,
                        'allocated_at' => now(),
                    ]);
                }
            }

            $dispatchSalesmanId = null;

            if ($useOpeningStock) {
                $openingStockEntry = OpeningStock::query()
                    ->where('customer_id', $customer->id)
                    ->where('catalog_id', $catalogId)
                    ->latest('id')
                    ->first();

                $dispatchSalesmanId = $openingStockEntry?->addedBy?->salesman?->id
                    ?? $customer->salesman_id
                    ?? $salesman->id;
            } else {
                $dispatchSalesmanId = ($allocation && $allocation->salesman_id)
                    ? (int) $allocation->salesman_id
                    : (int) $salesman->id;
            }

            $return = CustomerCatalogReturn::create([
                'code' => $this->nextCode(),
                'customer_id' => $customer->id,
                'salesman_id' => $dispatchSalesmanId,
                'catalog_id' => $data['catalog_id'],
                'catalog_batch_id' => $allocation->catalog_batch_id,
                'catalog_allocation_id' => $allocation->id,
                'quantity' => $quantity,
                'returned_at' => now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            StockMovement::create([
                'catalog_id' => $data['catalog_id'],
                'catalog_batch_id' => $useOpeningStock ? $batch->id : $allocation->catalog_batch_id,
                'salesman_id' => $salesman->id,
                'movement_type' => 'return',
                'quantity' => $quantity,
                'reference_type' => CustomerCatalogReturn::class,
                'reference_id' => $return->id,
                'notes' => $useOpeningStock
                    ? 'Catalog returned from customer opening stock'
                    : 'Catalog returned from customer to salesman',
                'performed_by' => $user->id,
            ]);

            $customer->recordSalesmanEntry((int) $salesman->id);

            $catalogName = $return->catalog()->value('name') ?? 'Catalog #'.$catalogId;
            $customerName = $customer->shop_name ?? $customer->name ?? 'Unknown Customer';
            $salesmanName = $user->name ?? 'Unknown Salesman';
            $message = "Customer {$customerName} returned {$quantity} × {$catalogName} to salesman {$salesmanName}.";
            $notifications = app(NotificationService::class);
            $notifications->send($user, 'Customer Catalog Return', $message, 'customer_catalog_return', CustomerCatalogReturn::class, $return->id);
            $notifications->notifyDirectors('Customer Catalog Return', $message, 'customer_catalog_return', CustomerCatalogReturn::class, $return->id);

            return $return;
        });
    }

    private function nextCode(): string
    {
        $max = CustomerCatalogReturn::query()
            ->where('code', 'like', 'CRET-%')
            ->pluck('code')
            ->map(function (string $code) {
                return (int) substr($code, 5);
            })
            ->max();

        return 'CRET-'.str_pad(
            (string) (($max ?? 0) + 1),
            5,
            '0',
            STR_PAD_LEFT
        );
    }

    private function customerBalance(Customer $customer, CatalogAllocation $allocation): int
    {
        $dispatched = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $allocation->catalog_id)
            ->where('catalog_allocation_id', $allocation->id)
            ->sum('quantity');

        $returned = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_allocation_id', $allocation->id)
            ->where(function ($query) {
                $query->whereHas('allocation', fn ($q) => $q->where('source_type', '!=', 'opening_return'))
                    ->orWhereHas('stockMovements', fn ($q) => $q->where('notes', 'Catalog returned from customer to salesman'));
            })
            ->sum('quantity');

        $damagedOrLost = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_allocation_id', $allocation->id)
            ->sum('quantity');

        return max(0, (int) $dispatched - (int) $returned - (int) $damagedOrLost);
    }

    private function createOpeningReturnBatch(
        int $catalogId,
        ?int $branchId,
        int $quantity,
        int $userId,
        ?string $notes = null,
    ): CatalogBatch {
        return CatalogBatch::query()->create([
            'catalog_id' => $catalogId,
            'batch_number' => $this->nextOpeningBatchNumber(),
            'branch_id' => $branchId,
            'distribution_date' => now()->toDateString(),
            'available_stock' => $quantity,
            'allocated_stock' => $quantity,
            'notes' => $notes ?: 'Customer opening stock return',
            'created_by' => $userId,
        ]);
    }

    private function nextOpeningBatchNumber(): string
    {
        $existing = CatalogBatch::query()
            ->where('batch_number', 'like', 'OPENING-RETURN-%')
            ->pluck('batch_number');

        $max = 0;
        foreach ($existing as $number) {
            if (preg_match('/^OPENING-RETURN-(\d+)$/', $number, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return 'OPENING-RETURN-'.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    private function openingBalance(Customer $customer, int $catalogId): int
    {
        $opening = (int) OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->sum('quantity');
        $returned = (int) CustomerCatalogReturn::query()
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
        $damaged = (int) CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->whereNull('catalog_allocation_id')
            ->sum('quantity');

        return max(0, $opening - $returned - $damaged);
    }
}
