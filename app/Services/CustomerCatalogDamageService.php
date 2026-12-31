<?php

namespace App\Services;

use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\SalesmanCatalogReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\BranchAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CustomerCatalogDamageService
{
    public function report(array $data): CustomerCatalogDamage
    {
        return DB::transaction(function () use ($data): CustomerCatalogDamage {
            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(403, 'This account is not registered as a salesman.');
            }

            $salesman = $user->salesman;
            $customer = Customer::query()
                ->accessibleBySalesman($salesman)
                ->whereKey($data['customer_id'])
                ->lockForUpdate()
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
                    'quantity' => "Damage/lost quantity cannot exceed this customer's balance. Available: {$totalCustomerBalance}.",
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
                            .'This request requires allocation-wise damage records.',
                    ]);
                }
            }

            $allocation = $selectedAllocation;

            if ($useOpeningStock) {
                return $this->recordOpeningStockDamage($data, $customer, $salesman->id, $user->id);
            }

            if ($allocation->source_type === 'opening_return') {
                return $this->recordOpeningReturnDamage($data, $customer, $allocation, $user->id);
            }

            $batch = CatalogBatch::query()
                ->whereKey($allocation->catalog_batch_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $batch->available_stock < $quantity || (int) $batch->allocated_stock < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'The catalog batch does not contain enough active stock to record this loss.',
                ]);
            }

            $allocation->decrement('consumed_quantity', $quantity);
            $allocation->increment('damaged_quantity', $quantity);
            $batch->decrement('available_stock', $quantity);
            $batch->decrement('allocated_stock', $quantity);

            $dispatchSalesmanId = ($allocation && $allocation->salesman_id)
                ? (int) $allocation->salesman_id
                : (int) $salesman->id;

            $damage = CustomerCatalogDamage::query()->create([
                'code' => $this->nextCode(),
                'customer_id' => $customer->id,
                'salesman_id' => $dispatchSalesmanId,
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $batch->id,
                'catalog_allocation_id' => $allocation->id,
                'type' => $data['type'],
                'quantity' => $quantity,
                'image_path' => null,
                'status' => 'handed_over',
                'reported_at' => now(),
                'handed_over_at' => now(),
                'handed_over_to' => $user->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            StockMovement::query()->create([
                'catalog_id' => $allocation->catalog_id,
                'catalog_batch_id' => $batch->id,
                'salesman_id' => $salesman->id,
                'movement_type' => 'damage',
                'quantity' => $quantity,
                'reference_type' => CustomerCatalogDamage::class,
                'reference_id' => $damage->id,
                'notes' => "Customer catalog {$data['type']}",
                'performed_by' => $user->id,
            ]);

            if (isset($data['image'])) {
                $damage->update([
                    'image_path' => $data['image']->store('customer-catalog-damages', 'public'),
                ]);
            }

            $customer->recordSalesmanEntry((int) $salesman->id);

            $catalogName = $damage->catalog()->value('name') ?? 'Catalog #'.$catalogId;
            $returnType = $data['type'] === 'lost' ? 'Loss' : 'Damage';
            $message = "{$user->name} recorded {$returnType}: {$quantity} × {$catalogName} for customer {$customer->shop_name}.";
            $notifications = app(NotificationService::class);
            $notifications->send($user, "Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);
            $notifications->notifyDirectors("Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);

            return $damage->fresh();
        });
    }

    public function paginateForManagement(Request $request): array
    {
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'catalog_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(['damaged', 'lost'])],
            'status' => ['nullable', Rule::in(['reported', 'handed_over'])],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $baseQuery = CustomerCatalogDamage::query()
            ->with([
                'customer:id,name,shop_name,branch_id',
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'recipient:id,name',
                'batch:id,batch_number',
            ])
            ->where(function (Builder $query) use ($branchId): void {
                $query->whereHas('customer', fn ($customerQuery) => BranchAccess::constrain($customerQuery, 'branch_id', $branchId))
                    ->orWhere(function (Builder $salesmanQuery) use ($branchId): void {
                        $salesmanQuery->whereNull('customer_id');
                        BranchAccess::constrainRelation($salesmanQuery, 'salesman', 'branch_id', $branchId);
                    });
            });

        $this->applyManagementFilters($baseQuery, $filters, 'reported_at');

        $totals = (clone $baseQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'damaged' THEN quantity ELSE 0 END), 0) AS damaged_quantity,
                COALESCE(SUM(CASE WHEN type = 'lost' THEN quantity ELSE 0 END), 0) AS lost_quantity,
                COALESCE(SUM(quantity), 0) AS total_quantity
            ")
            ->first();

        $query = clone $baseQuery;
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        /** @var LengthAwarePaginator $damages */
        $damages = $query
            ->latest('reported_at')
            ->paginate((int) ($filters['per_page'] ?? 15));

        return [
            'totals' => [
                'damaged_quantity' => (int) $totals->damaged_quantity,
                'lost_quantity' => (int) $totals->lost_quantity,
                'total_quantity' => (int) $totals->total_quantity,
            ],
            'data' => $damages,
        ];
    }

    public function paginateReturnsForManagement(Request $request): array
    {
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'catalog_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = CustomerCatalogReturn::query()
            ->with([
                'customer:id,name,shop_name,branch_id',
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'batch:id,batch_number',
            ])
            ->whereHas('customer', fn ($customerQuery) => BranchAccess::constrain($customerQuery, 'branch_id', $branchId));

        $this->applyManagementFilters($query, $filters, 'returned_at');

        $totals = (clone $query)
            ->selectRaw('COUNT(*) AS total_records, COALESCE(SUM(quantity), 0) AS total_quantity')
            ->first();

        return [
            'totals' => [
                'total_records' => (int) $totals->total_records,
                'total_quantity' => (int) $totals->total_quantity,
            ],
            'data' => $query
                ->latest('returned_at')
                ->paginate((int) ($filters['per_page'] ?? 15)),
        ];
    }

    public function paginateSalesmanReturnsForManagement(Request $request): array
    {
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'catalog_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = SalesmanCatalogReturn::query()
            ->with([
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'batch:id,batch_number',
            ]);

        BranchAccess::constrainRelation($query, 'salesman', 'branch_id', $branchId);
        $this->applyManagementFilters($query, $filters, 'returned_at', false);

        $totals = (clone $query)
            ->selectRaw('COUNT(*) AS total_records, COALESCE(SUM(quantity), 0) AS total_quantity')
            ->first();

        return [
            'totals' => [
                'total_records' => (int) $totals->total_records,
                'total_quantity' => (int) $totals->total_quantity,
            ],
            'data' => $query
                ->latest('returned_at')
                ->paginate((int) ($filters['per_page'] ?? 15)),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CustomerCatalogDamage>
     */
    public function getDamagesForExport(array $filters): Collection
    {
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = CustomerCatalogDamage::query()
            ->with([
                'customer:id,name,shop_name,branch_id',
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'recipient:id,name',
                'batch:id,batch_number',
            ])
            ->where(function (Builder $query) use ($branchId): void {
                $query->whereHas('customer', fn ($customerQuery) => BranchAccess::constrain($customerQuery, 'branch_id', $branchId))
                    ->orWhere(function (Builder $salesmanQuery) use ($branchId): void {
                        $salesmanQuery->whereNull('customer_id');
                        BranchAccess::constrainRelation($salesmanQuery, 'salesman', 'branch_id', $branchId);
                    });
            });

        $this->applyManagementFilters($query, $filters, 'reported_at');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest('reported_at')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CustomerCatalogReturn>
     */
    public function getReturnsForExport(array $filters): Collection
    {
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = CustomerCatalogReturn::query()
            ->with([
                'customer:id,name,shop_name,branch_id',
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'batch:id,batch_number',
            ])
            ->whereHas('customer', fn ($customerQuery) => BranchAccess::constrain($customerQuery, 'branch_id', $branchId));

        $this->applyManagementFilters($query, $filters, 'returned_at');

        return $query->latest('returned_at')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, SalesmanCatalogReturn>
     */
    public function getSalesmanReturnsForExport(array $filters): Collection
    {
        $branchId = ! empty($filters['branch_id']) ? (int) $filters['branch_id'] : null;

        $query = SalesmanCatalogReturn::query()
            ->with([
                'salesman.user:id,name',
                'catalog:id,name,code',
                'creator:id,name',
                'batch:id,batch_number',
            ]);

        BranchAccess::constrainRelation($query, 'salesman', 'branch_id', $branchId);
        $this->applyManagementFilters($query, $filters, 'returned_at', false);

        return $query->latest('returned_at')->get();
    }

    public function handover(CustomerCatalogDamage $damage, int $userId): CustomerCatalogDamage
    {
        return DB::transaction(function () use ($damage, $userId): CustomerCatalogDamage {
            $lockedDamage = CustomerCatalogDamage::query()
                ->whereKey($damage->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedDamage->loadMissing(['customer', 'salesman']);
            $branchId = $lockedDamage->customer?->branch_id ?? $lockedDamage->salesman?->branch_id;

            if (! $branchId || ! BranchAccess::allows((int) $branchId)) {
                abort(403, 'You are not authorized to receive this damage record.');
            }

            if ($lockedDamage->status !== 'reported' && $lockedDamage->status !== 'handed_over') {
                throw ValidationException::withMessages([
                    'status' => 'This damage record has already been handed over.',
                ]);
            }

            $lockedDamage->update([
                'status' => 'handed_over',
                'handed_over_at' => $lockedDamage->handed_over_at ?? now(),
                'handed_over_to' => $userId,
            ]);

            return $lockedDamage->fresh([
                'customer',
                'salesman.user',
                'catalog',
                'recipient',
            ]);
        });
    }

    private function recordOpeningStockDamage(array $data, Customer $customer, int $salesmanId, int $userId): CustomerCatalogDamage
    {
        $openingStockEntry = OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $data['catalog_id'])
            ->latest('id')
            ->first();

        $dispatchSalesmanId = $openingStockEntry?->addedBy?->salesman?->id
            ?? $customer->salesman_id
            ?? $salesmanId;

        $damage = CustomerCatalogDamage::query()->create([
            'code' => $this->nextCode(),
            'customer_id' => $customer->id,
            'salesman_id' => $dispatchSalesmanId,
            'catalog_id' => $data['catalog_id'],
            'catalog_batch_id' => null,
            'catalog_allocation_id' => null,
            'type' => $data['type'],
            'quantity' => $data['quantity'],
            'image_path' => null,
            'status' => 'handed_over',
            'reported_at' => now(),
            'handed_over_at' => now(),
            'handed_over_to' => $userId,
            'notes' => $data['notes'] ?? null,
            'created_by' => $userId,
        ]);

        if (isset($data['image'])) {
            $damage->update([
                'image_path' => $data['image']->store('customer-catalog-damages', 'public'),
            ]);
        }

        $user = User::query()->find($userId);
        if ($user) {
            $catalogName = $damage->catalog()->value('name') ?? 'Catalog #'.$data['catalog_id'];
            $returnType = $data['type'] === 'lost' ? 'Loss' : 'Damage';
            $message = "{$user->name} recorded {$returnType}: {$data['quantity']} × {$catalogName} for customer {$customer->shop_name}.";
            $notifications = app(NotificationService::class);
            $notifications->send($user, "Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);
            $notifications->notifyDirectors("Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);
        }

        return $damage->fresh();
    }

    private function recordOpeningReturnDamage(
        array $data,
        Customer $customer,
        CatalogAllocation $allocation,
        int $userId,
    ): CustomerCatalogDamage {
        $allocation->decrement('consumed_quantity', (int) $data['quantity']);
        $allocation->increment('damaged_quantity', (int) $data['quantity']);

        $damage = CustomerCatalogDamage::query()->create([
            'code' => $this->nextCode(),
            'customer_id' => $customer->id,
            'salesman_id' => $allocation->salesman_id,
            'catalog_id' => $allocation->catalog_id,
            'catalog_batch_id' => $allocation->catalog_batch_id,
            'catalog_allocation_id' => $allocation->id,
            'type' => $data['type'],
            'quantity' => $data['quantity'],
            'image_path' => null,
            'status' => 'handed_over',
            'reported_at' => now(),
            'handed_over_at' => now(),
            'handed_over_to' => $userId,
            'notes' => $data['notes'] ?? null,
            'created_by' => $userId,
        ]);

        if (isset($data['image'])) {
            $damage->update([
                'image_path' => $data['image']->store('customer-catalog-damages', 'public'),
            ]);
        }

        $user = User::query()->find($userId);
        if ($user) {
            $catalogName = $damage->catalog()->value('name') ?? 'Catalog #'.$allocation->catalog_id;
            $returnType = $data['type'] === 'lost' ? 'Loss' : 'Damage';
            $message = "{$user->name} recorded {$returnType}: {$data['quantity']} × {$catalogName} for customer {$customer->shop_name}.";
            $notifications = app(NotificationService::class);
            $notifications->send($user, "Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);
            $notifications->notifyDirectors("Customer Catalog {$returnType}", $message, 'customer_catalog_'.$data['type'], CustomerCatalogDamage::class, $damage->id);
        }

        return $damage->fresh();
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

        $damaged = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_allocation_id', $allocation->id)
            ->sum('quantity');

        return max(0, (int) $dispatched - (int) $returned - (int) $damaged);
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

    private function nextCode(): string
    {
        $max = CustomerCatalogDamage::query()
            ->where('code', 'like', 'CDMG-%')
            ->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 5))
            ->max();

        return 'CDMG-'.str_pad((string) (($max ?? 0) + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyManagementFilters(
        Builder $query,
        array $filters,
        string $dateColumn,
        bool $searchCustomer = true
    ): void {
        $query
            ->when(! empty($filters['catalog_id']), fn ($q) => $q->where('catalog_id', (int) $filters['catalog_id']))
            ->when(! empty($filters['search']), function ($query) use ($filters, $searchCustomer) {
                $search = $filters['search'];

                $query->where(function ($query) use ($search, $searchCustomer) {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhereHas('salesman.user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('catalog', function ($catalogQuery) use ($search) {
                            $catalogQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });

                    if ($searchCustomer) {
                        $query->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('shop_name', 'like', "%{$search}%");
                        });
                    }
                });
            })
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate($dateColumn, '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate($dateColumn, '<=', $filters['date_to']));
    }
}
