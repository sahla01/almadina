<?php

namespace App\Services;

use App\Models\Catalog;
use App\Models\CatalogActivity;
use App\Models\CatalogActivityItem;
use App\Models\CatalogAllocation;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\SalesmanCatalogReturn;
use App\Support\BranchAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class CatalogActivityService
{
    /*
    |--------------------------------------------------------------------------
    | Store return / damage / loss  (one submit = one catalog_activities row)
    |--------------------------------------------------------------------------
    */

    public function returnDamageRecord(array $data): array
    {
        $user = auth('api')->user();

        if (! $user?->salesman) {
            throw new HttpException(403, 'This account is not registered as a salesman.');
        }

        $customer = null;

        if ($data['source'] === 'customer') {
            $customer = Customer::query()
                ->accessibleBySalesman($user->salesman)
                ->whereKey($data['customer_id'])
                ->firstOrFail();
        }

        $imagePaths = [];

        try {
            return DB::transaction(function () use ($data, $customer, $user, &$imagePaths): array {
                // One header row for the whole submit
                $activity = CatalogActivity::create([
                    'salesman_id' => $user->salesman->id,
                    'customer_id' => $customer?->id,
                    'source' => $data['source'],
                    'activity_at' => now(),
                ]);

                $result = [
                    'activity_id' => $activity->id,
                    'activity_code' => $activity->code,
                    'return' => [],
                    'damage' => [],
                    'loss' => [],
                ];

                /* ---------------- Returns ---------------- */
                foreach ($data['return'] ?? [] as $index => $item) {
                    foreach ($this->splitItem($item, $customer, "return.{$index}") as $part) {
                        Log::info('RETURN PART', $part);
                        $attributes = $this->itemAttributes($part, $customer);

                        $record = $data['source'] === 'customer'
                            ? app(CustomerCatalogReturnService::class)->customerReturn($attributes)
                            : app(SalesmanCatalogReturnService::class)->returnToGodown($attributes);

                        $this->logItem($activity, $record, 'return');

                        $result['return'][] = $record->load(
                            $data['source'] === 'customer'
                                ? ['customer', 'salesman.user', 'catalog', 'batch', 'allocation']
                                : ['salesman.user', 'catalog', 'batch', 'allocation'],
                        );
                    }
                }

                /* ---------------- Damages ---------------- */
                foreach ($data['damage'] ?? [] as $index => $item) {
                    $images = $this->extractImages($item);

                    foreach ($this->splitItem($item, $customer, "damage.{$index}") as $partIndex => $part) {
                        // photos belong to the first part only
                        $partImages = $partIndex === 0 ? $images : [];

                        $attributes = $this->itemAttributes($part, $customer, $customer !== null) + [
                            'type' => 'damaged',
                            'image' => $partImages[0] ?? null,
                        ];

                        $record = $data['source'] === 'customer'
                            ? app(CustomerCatalogDamageService::class)->report($attributes)
                            : app(SalesmanCatalogDamageService::class)->report($attributes);

                        $paths = [];

                        if ($record->image_path) {
                            $paths[] = $record->image_path;
                            $imagePaths[] = $record->image_path;
                        }

                        foreach (array_slice($partImages, 1) as $file) {
                            $path = $file->store('catalog-damages', 'public');
                            $paths[] = $path;
                            $imagePaths[] = $path;
                        }

                        $this->logItem($activity, $record, 'damage', $paths);

                        $result['damage'][] = $record->load([
                            'customer', 'salesman.user', 'catalog', 'batch', 'allocation', 'creator',
                        ]);
                    }
                }

                /* ---------------- Loss ---------------- */
                foreach ($data['loss'] ?? [] as $index => $item) {
                    foreach ($this->splitItem($item, $customer, "loss.{$index}") as $part) {
                        $attributes = $this->itemAttributes($part, $customer, $customer !== null) + [
                            'type' => 'lost',
                        ];

                        $record = $data['source'] === 'customer'
                            ? app(CustomerCatalogDamageService::class)->report($attributes)
                            : app(SalesmanCatalogDamageService::class)->report($attributes);

                        $this->logItem($activity, $record, 'loss');

                        $result['loss'][] = $record->load([
                            'customer', 'salesman.user', 'catalog', 'batch', 'allocation', 'creator',
                        ]);
                    }
                }

                if ($activity->items()->doesntExist()) {
                    throw ValidationException::withMessages([
                        'return' => 'Add at least one return, damage or loss item.',
                    ]);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            if ($imagePaths !== []) {
                Storage::disk('public')->delete($imagePaths);
            }

            throw $exception;
        }
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function extractImages(array $item): array
    {
        $files = [];

        foreach (['images', 'image'] as $key) {
            if (empty($item[$key])) {
                continue;
            }

            $value = $item[$key];
            $files = array_merge($files, is_array($value) ? $value : [$value]);
        }

        return array_values(array_filter(
            $files,
            fn ($file) => $file instanceof UploadedFile
        ));
    }

    private function itemAttributes(
        array $item,
        ?Customer $customer,
        bool $includeAllocation = true
    ): array {
        $attributes = [
            'customer_id' => $customer?->id,
            'catalog_id' => (int) $item['catalog_id'],
            'quantity' => (int) $item['quantity'],
            'notes' => $item['notes'] ?? null,
        ];

        if ($includeAllocation) {
            $attributes['catalog_allocation_id'] = ! empty($item['catalog_allocation_id'])
                ? (int) $item['catalog_allocation_id']
                : null;
        }

        return $attributes;
    }

    /**
     * One request item -> one or more items, each bound to a real allocation.
     */
    private function splitItem(array $item, ?Customer $customer, string $field): array
    {
        if (! $customer) {
            // My Stock: ignore app-sent allocation id, pick from salesman's own allocations (oldest first)
            $allocations = $this->allocateSalesmanStock(
                (int) $item['catalog_id'],
                (int) $item['quantity'],
                $field,
            );

            return array_map(
                fn (array $allocation): array => array_merge($item, [
                    'catalog_allocation_id' => $allocation['allocation_id'],
                    'quantity' => $allocation['quantity'],
                ]),
                $allocations,
            );
        }

        $allocations = $this->allocateCustomerStock(
            $customer,
            (int) $item['catalog_id'],
            (int) $item['quantity'],
            ! empty($item['catalog_allocation_id']) ? (int) $item['catalog_allocation_id'] : null,
            $field,
        );

        return array_map(
            fn (array $allocation): array => array_merge($item, [
                'catalog_allocation_id' => $allocation['allocation_id'],
                'quantity' => $allocation['quantity'],
            ]),
            $allocations,
        );
    }

    private function allocateSalesmanStock(int $catalogId, int $quantity, string $field): array
    {
        $salesmanId = (int) auth('api')->user()?->salesman?->id;

        $allocations = CatalogAllocation::query()
            ->where('salesman_id', $salesmanId)
            ->where('catalog_id', $catalogId)
            ->where('status', 'active')
            ->orderBy('id')
            ->get();

        $remaining = $quantity;
        $totalAvailable = 0;
        $parts = [];

        foreach ($allocations as $allocation) {
            $available = max(0,
                (int) $allocation->quantity
                - (int) $allocation->returned_quantity
                - (int) $allocation->consumed_quantity
                - (int) $allocation->damaged_quantity
            );

            $totalAvailable += $available;

            if ($remaining <= 0 || $available === 0) {
                continue;
            }

            $take = min($available, $remaining);
            $parts[] = ['allocation_id' => (int) $allocation->id, 'quantity' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                $field => "Insufficient salesman stock. Requested: {$quantity}, available: {$totalAvailable}.",
            ]);
        }

        return $parts;
    }

    /**
     * Pick allocations from what the customer actually received (oldest first).
     *
     * @return array<int, array{allocation_id:int, quantity:int}>
     */
    private function allocateCustomerStock(
        Customer $customer,
        int $catalogId,
        int $quantity,
        ?int $allocationId,
        string $field
    ): array {
        $dispatched = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->whereNotNull('catalog_allocation_id')
            ->selectRaw('catalog_allocation_id, SUM(quantity) as total')
            ->groupBy('catalog_allocation_id')
            ->orderBy('catalog_allocation_id')
            ->pluck('total', 'catalog_allocation_id');

        $ids = $dispatched->keys();

        $returned = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->whereIn('catalog_allocation_id', $ids)
            ->where(function ($query) {
                $query->whereHas('allocation', fn ($q) => $q->where('source_type', '!=', 'opening_return'))
                    ->orWhereHas('stockMovements', fn ($q) => $q->where('notes', 'Catalog returned from customer to salesman'));
            })
            ->selectRaw('catalog_allocation_id, SUM(quantity) as total')
            ->groupBy('catalog_allocation_id')
            ->pluck('total', 'catalog_allocation_id');

        $damaged = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->whereIn('catalog_allocation_id', $ids)
            ->selectRaw('catalog_allocation_id, SUM(quantity) as total')
            ->groupBy('catalog_allocation_id')
            ->pluck('total', 'catalog_allocation_id');

        $remaining = $quantity;
        $totalAvailable = 0;
        $parts = [];

        // If a specific allocation was requested, prioritize taking from it first up to its available quantity
        if ($allocationId && $dispatched->has($allocationId)) {
            $total = (int) $dispatched->get($allocationId);
            $available = max(
                0,
                $total - (int) ($returned[$allocationId] ?? 0) - (int) ($damaged[$allocationId] ?? 0)
            );
            $totalAvailable += $available;

            if ($available > 0 && $remaining > 0) {
                $take = min($available, $remaining);
                $parts[] = ['allocation_id' => (int) $allocationId, 'quantity' => $take];
                $remaining -= $take;
            }
        }

        foreach ($dispatched as $id => $total) {
            if ($allocationId && (int) $id === (int) $allocationId) {
                continue;
            }

            $available = max(
                0,
                (int) $total - (int) ($returned[$id] ?? 0) - (int) ($damaged[$id] ?? 0)
            );

            $totalAvailable += $available;

            if ($remaining <= 0 || $available === 0) {
                continue;
            }

            $take = min($available, $remaining);

            $parts[] = ['allocation_id' => (int) $id, 'quantity' => $take];
            $remaining -= $take;
        }

        $openingQuantity = (int) OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->where('catalog_id', $catalogId)
            ->sum('quantity');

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

        $openingAvailable = max(0, $openingQuantity - $openingReturned - $openingDamaged);
        $totalAvailable += $openingAvailable;

        if ($remaining > 0 && $openingAvailable > 0) {
            $take = min($openingAvailable, $remaining);

            $parts[] = ['allocation_id' => null, 'quantity' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$totalAvailable} quantity available for this catalog.",
                "{$field}.quantity" => "Only {$totalAvailable} quantity available for this catalog.",
            ]);
        }

        return $parts;
    }

    /**
     * Add one catalog line to the submit.
     */
    private function logItem(
        CatalogActivity $activity,
        Model $record,
        string $activityType,
        array $images = []
    ): CatalogActivityItem {
        $singleImage = $record->getAttribute('image_path');
        $paths = $images !== [] ? $images : ($singleImage ? [$singleImage] : []);

        return $activity->items()->create([
            'catalog_id' => $record->getAttribute('catalog_id'),
            'catalog_allocation_id' => $record->getAttribute('catalog_allocation_id'),
            'activity_type' => $activityType,
            'quantity' => (int) $record->getAttribute('quantity'),
            'images' => $paths !== [] ? $paths : null,
            'notes' => $record->getAttribute('notes'),
            'recordable_type' => $record::class,
            'recordable_id' => $record->getKey(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | List (one row per submit)
    |--------------------------------------------------------------------------
    */

    public function activityReport($request): array
    {
        $user = auth('api')->user();

        if (! $user?->salesman) {
            abort(403, 'This account is not registered as a salesman.');
        }

        $salesmanId = (int) $user->salesman->id;

        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['all', 'customer', 'my_stock'])],
            'search' => ['nullable', 'string', 'max:255'],
            'activity_type' => ['nullable', Rule::in(['all', 'return', 'damage', 'loss'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $sourceType = $filters['type'] ?? 'all';
        $activityType = $filters['activity_type'] ?? 'all';
        $search = trim($filters['search'] ?? '');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        $query = CatalogActivity::query()
            ->where('salesman_id', $salesmanId)
            ->when($sourceType !== 'all', fn ($q) => $q->where('source', $sourceType))
            ->when(
                $activityType !== 'all',
                fn ($q) => $q->whereHas('items', fn ($i) => $i->where('activity_type', $activityType))
            )
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('shop_name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        })
                        ->orWhereHas('items.catalog', function ($catalogQuery) use ($search) {
                            $catalogQuery
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate('activity_at', '>=', $filters['date_from'])
            )
            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate('activity_at', '<=', $filters['date_to'])
            );

        // Summary over all filtered submits (not only current page)
        $totals = CatalogActivityItem::query()
            ->whereIn('catalog_activity_id', (clone $query)->select('catalog_activities.id'))
            ->when($activityType !== 'all', fn ($q) => $q->where('activity_type', $activityType))
            ->selectRaw('activity_type, SUM(quantity) as total')
            ->groupBy('activity_type')
            ->pluck('total', 'activity_type');

        $summary = [
            'total_return' => (int) ($totals['return'] ?? 0),
            'total_loss' => (int) ($totals['loss'] ?? 0),
            'total_damage' => (int) ($totals['damage'] ?? 0),
        ];

        $paginator = $query
            ->with([
                'customer:id,name,shop_name,phone',
                'items:id,catalog_activity_id,catalog_id,activity_type,quantity,images',
            ])
            ->orderByDesc('activity_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $rows = $paginator->getCollection()
            ->map(function (CatalogActivity $activity): array {
                $isCustomer = $activity->source === 'customer';
                $items = $activity->items;

                $return = (int) $items->where('activity_type', 'return')->sum('quantity');
                $damage = (int) $items->where('activity_type', 'damage')->sum('quantity');
                $loss = (int) $items->where('activity_type', 'loss')->sum('quantity');
                $photoCount = (int) $items->sum(fn ($item) => count($item->images ?? []));

                return [
                    'id' => (int) $activity->id,
                    'code' => $activity->code,
                    'source' => $activity->source,

                    'customer_id' => $activity->customer_id,
                    'customer_name' => $isCustomer ? $activity->customer?->name : 'My Stock',
                    'shop_name' => $isCustomer ? $activity->customer?->shop_name : null,
                    'phone' => $isCustomer ? $activity->customer?->phone : null,

                    'catalog_count' => $items->pluck('catalog_id')->unique()->count(),
                    'return_quantity' => $return,
                    'damage_quantity' => $damage,
                    'loss_quantity' => $loss,
                    'total_quantity' => $return + $damage + $loss,

                    'has_photo' => $photoCount > 0,
                    'photo_count' => $photoCount,
                    'last_activity_at' => $activity->activity_at,
                ];
            })
            ->values();

        return [
            'status' => true,
            'message' => 'Return and damage activities fetched successfully.',
            'result' => [
                'summary' => $summary,
                'data' => $rows,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => max(1, $paginator->lastPage()),
                ],
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Details (only id needed) - catalog-wise breakup of one submit
    |--------------------------------------------------------------------------
    */

    public function activityDetails($request): array
    {
        $user = auth('api')->user();

        if (! $user?->salesman) {
            abort(403, 'This account is not registered as a salesman.');
        }

        $salesmanId = (int) $user->salesman->id;

        if ($request->filled('id') && ! $request->filled('return_id') && ! $request->filled('damage_id') && ! $request->filled('customer_id')) {
            $id = (int) $request->input('id');
            $source = $request->input('source');

            $activityQuery = CatalogActivity::query()
                ->with([
                    'customer:id,name,shop_name,phone',
                    'items.catalog:id,name,code',
                ])
                ->where('salesman_id', $salesmanId)
                ->where('id', $id);

            if (! empty($source) && in_array($source, ['customer', 'my_stock'], true)) {
                $activityQuery->where('source', $source);
            }

            $activity = $activityQuery->first();

            if (! $activity && empty($source)) {
                $activity = CatalogActivity::query()
                    ->with([
                        'customer:id,name,shop_name,phone',
                        'items.catalog:id,name,code',
                    ])
                    ->where('salesman_id', $salesmanId)
                    ->where('id', $id)
                    ->first();
            }

            if ($activity) {
                $isCustomer = $activity->source === 'customer';

                $catalogs = $activity->items
                    ->groupBy('catalog_id')
                    ->map(function ($rows): array {
                        $catalog = $rows->first()->catalog;

                        $photos = $rows
                            ->flatMap(fn ($row) => $row->images ?? [])
                            ->values()
                            ->map(fn ($path, $index) => [
                                'id' => $index + 1,
                                'url' => Storage::disk('public')->url($path),
                            ])
                            ->all();

                        return [
                            'catalog_id' => (int) $rows->first()->catalog_id,
                            'catalog_name' => $catalog?->name,
                            'catalog_code' => $catalog?->code,
                            'return_quantity' => (int) $rows->where('activity_type', 'return')->sum('quantity'),
                            'damage_quantity' => (int) $rows->where('activity_type', 'damage')->sum('quantity'),
                            'loss_quantity' => (int) $rows->where('activity_type', 'loss')->sum('quantity'),
                            'damage_photo_count' => count($photos),
                            'damage_photos' => $photos,
                            'remark' => $rows->pluck('notes')->filter()->last(),
                        ];
                    })
                    ->values();

                return [
                    'status' => true,
                    'message' => 'Activity details fetched successfully.',
                    'result' => [
                        'id' => (int) $activity->id,
                        'code' => $activity->code,
                        'return_id' => (int) $activity->id,
                        'return_code' => $activity->code,
                        'damage_id' => (int) $activity->id,
                        'damage_code' => $activity->code,
                        'source' => $activity->source,
                        'date' => $activity->activity_at,
                        'returned_at' => $activity->activity_at?->toISOString() ?? (string) $activity->activity_at,
                        'reported_at' => $activity->activity_at?->toISOString() ?? (string) $activity->activity_at,

                        'customer' => $isCustomer
                            ? [
                                'id' => $activity->customer?->id,
                                'name' => $activity->customer?->name,
                                'shop_name' => $activity->customer?->shop_name,
                                'phone' => $activity->customer?->phone,
                            ]
                            : [
                                'id' => null,
                                'name' => 'My Stock',
                                'shop_name' => null,
                                'phone' => null,
                            ],

                        'catalogs' => $catalogs,

                        'summary' => [
                            'catalogs' => $catalogs->count(),
                            'return' => (int) $catalogs->sum('return_quantity'),
                            'loss' => (int) $catalogs->sum('loss_quantity'),
                            'damage' => (int) $catalogs->sum('damage_quantity'),
                        ],
                    ],
                ];
            }

            // Fallback for legacy ID interpretation if no CatalogActivity matched
            if ($source === 'customer') {
                if (CustomerCatalogReturn::query()->where('salesman_id', $salesmanId)->where('id', $id)->exists()) {
                    $request->merge(['return_id' => $id]);
                } elseif (CustomerCatalogDamage::query()->where('salesman_id', $salesmanId)->where('id', $id)->exists()) {
                    $request->merge(['damage_id' => $id]);
                } elseif (Customer::query()->where('id', $id)->exists()) {
                    $request->merge(['customer_id' => $id]);
                } else {
                    abort(404, 'Catalog activity not found.');
                }
            } elseif ($source === 'my_stock') {
                if (SalesmanCatalogReturn::query()->where('salesman_id', $salesmanId)->where('id', $id)->exists()) {
                    $request->merge(['return_id' => $id]);
                } elseif (CustomerCatalogDamage::query()->where('salesman_id', $salesmanId)->whereNull('customer_id')->where('id', $id)->exists()) {
                    $request->merge(['damage_id' => $id]);
                } else {
                    abort(404, 'Catalog activity not found.');
                }
            } else {
                abort(404, 'Catalog activity not found.');
            }
        }

        $filters = $request->validate([
            'source' => [
                'required',
                Rule::in(['customer', 'my_stock']),
            ],
            'customer_id' => [
                'nullable',
                'integer',
                'exists:customers,id',
            ],
            'catalog_id' => [
                'nullable',
                'integer',
                'exists:catalogs,id',
            ],
            'return_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'damage_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'date_from' => [
                'nullable',
                'date',
            ],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
        ]);

        $source = $filters['source'];
        $customer = null;
        $returnRecord = null;
        $damageRecord = null;

        if ($source === 'customer') {
            if (! empty($filters['return_id'])) {
                $returnRecord = CustomerCatalogReturn::query()
                    ->where('id', $filters['return_id'])
                    ->where('salesman_id', $salesmanId)
                    ->firstOrFail();

                $customer = Customer::query()
                    ->whereKey($returnRecord->customer_id)
                    ->firstOrFail();
            } elseif (! empty($filters['damage_id'])) {
                $damageRecord = CustomerCatalogDamage::query()
                    ->where('id', $filters['damage_id'])
                    ->where('salesman_id', $salesmanId)
                    ->firstOrFail();

                $customer = Customer::query()
                    ->whereKey($damageRecord->customer_id)
                    ->firstOrFail();
            } elseif (! empty($filters['customer_id'])) {
                $customer = Customer::query()
                    ->accessibleBySalesman($user->salesman)
                    ->whereKey($filters['customer_id'])
                    ->firstOrFail();
            } else {
                abort(422, 'return_id, damage_id or customer_id is required when source is customer.');
            }
        } elseif ($source === 'my_stock') {
            if (! empty($filters['return_id'])) {
                $returnRecord = SalesmanCatalogReturn::query()
                    ->where('id', $filters['return_id'])
                    ->where('salesman_id', $salesmanId)
                    ->firstOrFail();
            } elseif (! empty($filters['damage_id'])) {
                $damageRecord = CustomerCatalogDamage::query()
                    ->where('id', $filters['damage_id'])
                    ->where('salesman_id', $salesmanId)
                    ->whereNull('customer_id')
                    ->firstOrFail();
            }
        }

        $returns = collect();

        if ($source === 'customer' && empty($filters['damage_id'])) {
            $returnQuery = CustomerCatalogReturn::query()
                ->with(['catalog:id,name,code'])
                ->where('salesman_id', $salesmanId)
                ->where('customer_id', $customer->id);

            if (! empty($filters['return_id'])) {
                $returnQuery->where('id', $filters['return_id']);
            }

            $returnQuery
                ->when(
                    ! empty($filters['catalog_id']),
                    fn ($query) => $query->where('catalog_id', $filters['catalog_id'])
                )
                ->when(
                    ! empty($filters['date_from']),
                    fn ($query) => $query->whereDate('returned_at', '>=', $filters['date_from'])
                )
                ->when(
                    ! empty($filters['date_to']),
                    fn ($query) => $query->whereDate('returned_at', '<=', $filters['date_to'])
                );

            $returns = $returnQuery->get();
        }

        $myStockReturns = collect();

        if ($source === 'my_stock' && empty($filters['damage_id'])) {
            $myStockReturnQuery = SalesmanCatalogReturn::query()
                ->with(['catalog:id,name,code'])
                ->where('salesman_id', $salesmanId);

            if (! empty($filters['return_id'])) {
                $myStockReturnQuery->where('id', $filters['return_id']);
            }

            $myStockReturnQuery
                ->when(
                    ! empty($filters['catalog_id']),
                    fn ($query) => $query->where('catalog_id', $filters['catalog_id'])
                )
                ->when(
                    ! empty($filters['date_from']),
                    fn ($query) => $query->whereDate('returned_at', '>=', $filters['date_from'])
                )
                ->when(
                    ! empty($filters['date_to']),
                    fn ($query) => $query->whereDate('returned_at', '<=', $filters['date_to'])
                );

            $myStockReturns = $myStockReturnQuery->get();
        }

        $damages = collect();

        if (empty($filters['return_id'])) {
            $damageQuery = CustomerCatalogDamage::query()
                ->with(['catalog:id,name,code'])
                ->where('salesman_id', $salesmanId);

            if ($source === 'customer') {
                $damageQuery->where('customer_id', $customer->id);
            } else {
                $damageQuery->whereNull('customer_id');
            }

            if (! empty($filters['damage_id'])) {
                $damageQuery->where('id', $filters['damage_id']);
            }

            $damageQuery
                ->when(
                    ! empty($filters['catalog_id']),
                    fn ($query) => $query->where('catalog_id', $filters['catalog_id'])
                )
                ->when(
                    ! empty($filters['date_from']),
                    fn ($query) => $query->whereDate('reported_at', '>=', $filters['date_from'])
                )
                ->when(
                    ! empty($filters['date_to']),
                    fn ($query) => $query->whereDate('reported_at', '<=', $filters['date_to'])
                );

            $damages = $damageQuery->get();
        }

        $catalogIds = collect()
            ->merge($returns->pluck('catalog_id'))
            ->merge($damages->pluck('catalog_id'))
            ->merge($myStockReturns->pluck('catalog_id'))
            ->unique()
            ->values();

        $catalogs = Catalog::query()
            ->whereIn('id', $catalogIds)
            ->get(['id', 'name', 'code'])
            ->keyBy('id');

        $items = $catalogIds
            ->map(function ($catalogId) use ($catalogs, $returns, $damages, $myStockReturns) {
                $catalog = $catalogs->get($catalogId);

                if (! $catalog) {
                    return null;
                }

                $catalogReturns = $returns->where('catalog_id', $catalogId);
                $catalogMyStockReturns = $myStockReturns->where('catalog_id', $catalogId);
                $catalogDamages = $damages->where('catalog_id', $catalogId);

                $returnQuantity = (int) $catalogReturns->sum('quantity') + (int) $catalogMyStockReturns->sum('quantity');
                $damageQuantity = (int) $catalogDamages->where('type', 'damaged')->sum('quantity');
                $lossQuantity = (int) $catalogDamages->where('type', 'lost')->sum('quantity');

                $damagePhotos = $catalogDamages
                    ->filter(fn ($damage) => ! empty($damage->image_path))
                    ->map(fn ($damage) => [
                        'id' => $damage->id,
                        'url' => Storage::disk('public')->url($damage->image_path),
                    ])
                    ->values()
                    ->toArray();

                $remark = $catalogDamages
                    ->filter(fn ($damage) => ! empty($damage->notes))
                    ->sortByDesc('reported_at')
                    ->first()?->notes
                    ?? $catalogReturns
                        ->filter(fn ($ret) => ! empty($ret->notes))
                        ->sortByDesc('returned_at')
                        ->first()?->notes
                    ?? $catalogMyStockReturns
                        ->filter(fn ($ret) => ! empty($ret->notes))
                        ->sortByDesc('returned_at')
                        ->first()?->notes;

                return [
                    'catalog_id' => (int) $catalog->id,
                    'catalog_name' => $catalog->name,
                    'catalog_code' => $catalog->code,
                    'return_quantity' => $returnQuantity,
                    'loss_quantity' => $lossQuantity,
                    'damage_quantity' => $damageQuantity,
                    'damage_photo_count' => count($damagePhotos),
                    'damage_photos' => $damagePhotos,
                    'remark' => $remark,
                ];
            })
            ->filter()
            ->values();

        $summary = [
            'catalogs' => $items->count(),
            'return' => (int) $items->sum('return_quantity'),
            'loss' => (int) $items->sum('loss_quantity'),
            'damage' => (int) $items->sum('damage_quantity'),
        ];

        return [
            'status' => true,
            'message' => $damageRecord ? 'Damage details fetched successfully.' : 'Return details fetched successfully.',
            'result' => [
                'source' => $source,
                'return_id' => $returnRecord?->id,
                'return_code' => $returnRecord?->code,
                'damage_id' => $damageRecord?->id,
                'damage_code' => $damageRecord?->code,
                'returned_at' => $returnRecord?->returned_at?->toISOString()
                    ?? ($returns->first()?->returned_at?->toISOString() ?? $myStockReturns->first()?->returned_at?->toISOString()),
                'reported_at' => $damageRecord?->reported_at?->toISOString()
                    ?? $damages->first()?->reported_at?->toISOString(),
                'customer' => $source === 'customer'
                    ? [
                        'id' => $customer?->id,
                        'name' => $customer?->name,
                        'shop_name' => $customer?->shop_name,
                        'phone' => $customer?->phone,
                    ]
                    : [
                        'id' => null,
                        'name' => 'My Stock',
                        'shop_name' => null,
                        'phone' => null,
                    ],
                'catalogs' => $items,
                'summary' => $summary,
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Customer catalogs available for return / damage
    |--------------------------------------------------------------------------
    */

    public function customerCatalogsList($request): array
    {
        $user = auth('api')->user();

        $filters = $request->validate([
            'customer_id' => ['required', 'integer'],
        ]);

        $customerQuery = Customer::query()->whereKey($filters['customer_id']);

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

        $data = $allCatalogIds->map(function ($catalogId) use (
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
                            'damaged_quantity' => $damQty,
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
                        'damaged_quantity' => $openingDamaged,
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
                'damaged_quantity' => $dispatchDamagedSum + $openingDamaged,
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

        return [
            'status' => true,
            'message' => 'Customer catalogs retrieved successfully.',
            'data' => $data,
        ];
    }
}
