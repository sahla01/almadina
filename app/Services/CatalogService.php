<?php

namespace App\Services;

use App\Contracts\Repositories\CatalogRepositoryInterface;
use App\Exceptions\DeletionRestrictedException;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogBatch;
use App\Models\CatalogDispatch;
use App\Models\CatalogDispatchImage;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\OpeningStockHistory;
use App\Models\StockMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CatalogService
{
    private const IMAGE_MAX_DIMENSION = 1000;

    public function __construct(
        private CatalogRepositoryInterface $catalogRepository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->catalogRepository->paginate($filters);
    }

    public function stats(): array
    {
        return $this->catalogRepository->stats();
    }

    public function nextCode(): string
    {
        return $this->catalogRepository->generateCode();
    }

    /**
     * @return array{
     *     stats: array<string, int|float>,
     *     batches: list<array<string, mixed>>,
     *     salesmen: list<array<string, mixed>>,
     *     allocations: list<array<string, mixed>>
     * }
     */
    public function detail(Catalog $catalog, ?int $branchId = null): array
    {
        return $this->catalogRepository->detail($catalog, $branchId);
    }

    public function create(array $data): Catalog
    {
        $colourCodeType = $data['colour_code_type'] ?? 'numeric';
        $attributes = [
            'catalog_category_id' => $data['catalog_category_id'],
            'name' => $data['name'],
            'code' => $this->catalogRepository->generateCode(),
            'description' => $data['description'] ?? null,
            'version' => $data['version'] ?? null,
            'status' => $data['status'] ?? 'active',
            'total_colour_count' => $data['total_colour_count'] ?? 25,
            'colour_code_type' => $colourCodeType,
            'priority' => (int) ($data['priority'] ?? 0),
        ];

        if (($data['image'] ?? null) instanceof UploadedFile) {
            $attributes['image_path'] = $this->storeImage($data['image']);
        }

        return DB::transaction(function () use ($attributes, $data): Catalog {
            $catalog = $this->catalogRepository->create($attributes);
            $this->saveColourCodes($catalog, $data['colour_codes'] ?? []);

            return $catalog;
        });
    }

    public function update(Catalog $catalog, array $data): Catalog
    {
        $colourCodeType = $data['colour_code_type'] ?? $catalog->colour_code_type ?? 'numeric';
        $totalColourCount = $data['total_colour_count'] ?? $catalog->total_colour_count ?? 25;

        if ($colourCodeType === 'numeric' && (int) $totalColourCount < 1) {
            $totalColourCount = 25;
        }

        $attributes = [
            'catalog_category_id' => $data['catalog_category_id'],
            'name' => $data['name'],
            'code' => $data['code'],
            'description' => $data['description'] ?? null,
            'version' => $data['version'] ?? null,
            'status' => $data['status'] ?? 'active',
            'total_colour_count' => $totalColourCount,
            'colour_code_type' => $colourCodeType,
            'priority' => (int) ($data['priority'] ?? 0),
        ];

        if (($data['image'] ?? null) instanceof UploadedFile) {
            $this->deleteImage($catalog->image_path);
            $attributes['image_path'] = $this->storeImage($data['image']);
        } elseif (! empty($data['remove_image'])) {
            $this->deleteImage($catalog->image_path);
            $attributes['image_path'] = null;
        }

        return DB::transaction(function () use ($catalog, $attributes, $data): Catalog {
            $catalog = $this->catalogRepository->update($catalog, $attributes);

            if (array_key_exists('colour_code_type', $data) || array_key_exists('colour_codes', $data)) {
                $this->saveColourCodes($catalog, $data['colour_codes'] ?? []);
            }

            return $catalog;
        });
    }

    public function toggleStatus(Catalog $catalog): Catalog
    {
        return $this->catalogRepository->update($catalog, [
            'status' => $catalog->status === 'active' ? 'inactive' : 'active',
        ]);
    }

    public function delete(Catalog $catalog): void
    {
        if ($catalog->stockTransferItems()->exists()) {
            throw new DeletionRestrictedException(
                'This catalog cannot be deleted because it is linked to existing stock transfer records.'
            );
        }

        $this->catalogRepository->delete($catalog);
    }

    private function storeImage(UploadedFile $file): string
    {
        // if ($this->isPdf($file)) {
        //     $path = 'catalogs/'.Str::uuid().'.pdf';

        //     Storage::disk('public')->put($path, $file->get());

        //     return $path;
        // }

        $isPng = $file->getMimeType() === 'image/png';

        $source = match ($file->getMimeType()) {
            'image/png' => imagecreatefrompng($file->getRealPath()),
            'image/webp' => imagecreatefromwebp($file->getRealPath()),
            default => imagecreatefromjpeg($file->getRealPath()),
        };

        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(self::IMAGE_MAX_DIMENSION / $width, self::IMAGE_MAX_DIMENSION / $height, 1);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);

        if ($isPng) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }

        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $extension = $isPng ? 'png' : 'jpg';
        $path = 'catalogs/'.Str::uuid().'.'.$extension;

        Storage::disk('public')->makeDirectory('catalogs');
        $fullPath = Storage::disk('public')->path($path);

        if ($isPng) {
            imagepng($resized, $fullPath);
        } else {
            imagejpeg($resized, $fullPath, 85);
        }

        imagedestroy($source);
        imagedestroy($resized);

        return $path;
    }

    // private function isPdf(UploadedFile $file): bool
    // {
    //     return $file->getMimeType() === 'application/pdf'
    //         || strtolower($file->getClientOriginalExtension()) === 'pdf';
    // }

    private function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function catalogBatches($request)
    {
        $user = auth('api')->user();

        if (! $user?->salesman) {
            throw new HttpException(
                403,
                'This account is not registered as a salesman.'
            );
        }

        $search = trim($request->search ?? '');
        $salesmanId = $user->salesman->id;
        $remainingQtySql = '(CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(consumed_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED))';

        $allocations = CatalogAllocation::query()
            ->with(['batch.catalog'])
            ->where('salesman_id', $salesmanId)
            ->where('status', 'active')
            ->whereRaw("{$remainingQtySql} > 0")
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('batch', function ($batch) use ($search) {
                        $batch->where('batch_number', 'like', "%{$search}%");
                    })->orWhereHas('catalog', function ($catalog) use ($search) {
                        $catalog->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                });
            })
            ->orderByDesc(
                CatalogBatch::query()
                    ->select('distribution_date')
                    ->whereColumn('catalog_batches.id', 'catalog_allocations.catalog_batch_id')
                    ->limit(1)
            )
            ->get();

        $result = $allocations
            ->groupBy(fn (CatalogAllocation $allocation): int => (int) ($allocation->batch?->catalog_id ?? $allocation->catalog_id))
            ->map(function ($catalogAllocations) {
                /** @var CatalogAllocation $allocation */
                $allocation = $catalogAllocations->first();
                $catalog = $allocation->batch?->catalog ?? $allocation->catalog;

                $batches = $catalogAllocations
                    ->groupBy('catalog_batch_id')
                    ->map(function ($batchAllocations) {
                        /** @var CatalogAllocation $batchAllocation */
                        $batchAllocation = $batchAllocations->first();
                        $batch = $batchAllocation->batch;

                        return [
                            'catalog_batch_id' => $batch?->id,
                            'batch_number' => $batch?->batch_number,
                            'available_stock' => (int) $batchAllocations->sum(
                                fn (CatalogAllocation $item): int => $this->remainingAllocationQuantity($item)
                            ),
                            'allocations' => $batchAllocations
                                ->map(fn (CatalogAllocation $item): array => [
                                    'catalog_allocation_id' => $item->id,
                                    'allocation_code' => $item->code,
                                    'available_stock' => $this->remainingAllocationQuantity($item),
                                ])
                                ->values(),
                            'distribution_date' => optional($batch?->distribution_date)->format('d M Y'),
                            'sort_date' => optional($batch?->distribution_date)->timestamp ?? 0,
                            'sort_id' => $batch?->id ?? 0,
                        ];
                    })
                    ->sortBy([
                        ['sort_date', 'desc'],
                        ['sort_id', 'desc'],
                    ])
                    ->map(fn (array $batch): array => [
                        'catalog_batch_id' => $batch['catalog_batch_id'],
                        'batch_number' => $batch['batch_number'],
                        'available_stock' => $batch['available_stock'],
                        'allocations' => $batch['allocations'],
                        'distribution_date' => $batch['distribution_date'],
                    ])
                    ->values();

                return [
                    'catalog_id' => $catalog?->id,
                    'catalog_name' => $catalog?->name,
                    'catalog_code' => $catalog?->code,
                    'catalog_image' => ! empty($catalog?->image_path)
                        ? asset('storage/'.$catalog->image_path)
                        : null,
                    'available_stock' => (int) $batches->sum('available_stock'),
                    'batches' => $batches,
                ];
            })
            ->values();

        return [
            'status' => true,
            'message' => 'Catalog batches fetched successfully.',
            'result' => $result,
        ];
    }

    public function dispatchCatalog($request)
    {
        return DB::transaction(function () use ($request) {
            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            $salesmanId = $user->salesman->id;

            $customer = Customer::query()
                ->accessibleBySalesman($user->salesman)
                ->findOrFail($request->customer_id);

            if ($customer->customer_type !== 'individual') {

                $customerLatitude = (float) $customer->latitude;
                $customerLongitude = (float) $customer->longitude;

                $dispatchLatitude = (float) $request->latitude;
                $dispatchLongitude = (float) $request->longitude;

                // Allowed distance from customer location
                $allowedRadius = 25; // meters

                $earthRadius = 6371000; // meters

                $lat1 = deg2rad($customerLatitude);
                $lat2 = deg2rad($dispatchLatitude);

                $deltaLat = deg2rad($dispatchLatitude - $customerLatitude);
                $deltaLon = deg2rad($dispatchLongitude - $customerLongitude);

                $a = sin($deltaLat / 2) ** 2
                    + cos($lat1)
                    * cos($lat2)
                    * sin($deltaLon / 2) ** 2;

                $c = 2 * atan2(
                    sqrt($a),
                    sqrt(1 - $a)
                );

                $distance = $earthRadius * $c;

                Log::info('Dispatch Location Debug', [
                    'customer_id' => $customer->id,
                    'customer_type' => $customer->customer_type,
                    'customer_latitude' => $customerLatitude,
                    'customer_longitude' => $customerLongitude,
                    'dispatch_latitude' => $dispatchLatitude,
                    'dispatch_longitude' => $dispatchLongitude,
                    'distance' => $distance,
                    'allowed_radius' => $allowedRadius,
                ]);

                if ($distance > $allowedRadius) {
                    throw ValidationException::withMessages([
                        'location' => 'Out of range: You are: '
                            .round($distance, 2).'m away.',
                    ]);
                }
            }
            $items = $request->input('items', []);
            $remainingQtySql = '(CAST(quantity AS SIGNED) - CAST(returned_quantity AS SIGNED) - CAST(consumed_quantity AS SIGNED) - CAST(damaged_quantity AS SIGNED))';
            $allDispatches = [];
            $primaryDispatch = null;
            $catalogNames = [];

            foreach ($items as $item) {
                $catalogId = (int) $item['catalog_id'];
                $quantity = (int) $item['quantity'];

                $catalog = Catalog::query()->findOrFail($catalogId);
                $catalogNames[] = $catalog->name ?? 'Catalog #'.$catalog->id;

                $allocations = $this->fifoAllocationsForCatalog($salesmanId, $catalogId, $remainingQtySql);

                $allocatedRemaining = (int) $allocations->sum(
                    fn (CatalogAllocation $allocation): int => $this->remainingAllocationQuantity($allocation)
                );

                if ($allocatedRemaining < $quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => "Insufficient allocated stock for catalog {$catalog->name}. Available: {$allocatedRemaining}.",
                    ]);
                }

                $remainingToDispatch = $quantity;
                $allocationTakes = [];

                foreach ($allocations as $allocation) {
                    if ($remainingToDispatch <= 0) {
                        break;
                    }

                    $available = $this->remainingAllocationQuantity($allocation);

                    if ($available <= 0) {
                        continue;
                    }

                    $take = min($available, $remainingToDispatch);
                    $allocation->increment('consumed_quantity', $take);

                    if (! isset($allocationTakes[$allocation->id])) {
                        $allocationTakes[$allocation->id] = [
                            'catalog_batch_id' => (int) $allocation->catalog_batch_id,
                            'quantity' => 0,
                        ];
                    }
                    $allocationTakes[$allocation->id]['quantity'] += $take;
                    $remainingToDispatch -= $take;
                }

                if ($remainingToDispatch > 0 || $allocationTakes === []) {
                    throw ValidationException::withMessages([
                        'quantity' => "Insufficient allocated stock for catalog {$catalog->name}.",
                    ]);
                }

                $batchIds = array_values(array_unique(array_column($allocationTakes, 'catalog_batch_id')));
                $batches = CatalogBatch::query()
                    ->with('catalog')
                    ->whereIn('id', $batchIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($allocationTakes as $allocationId => $take) {
                    /** @var CatalogBatch|null $batch */
                    $batch = $batches->get($take['catalog_batch_id']);

                    if (! $batch instanceof CatalogBatch) {
                        throw ValidationException::withMessages([
                            'quantity' => "Insufficient allocated stock for catalog {$catalog->name}.",
                        ]);
                    }

                    $dispatch = CatalogDispatch::query()->create([
                        'customer_id' => $request->customer_id,
                        'salesman_id' => $salesmanId,
                        'catalog_id' => $catalog->id,
                        'catalog_batch_id' => $batch->id,
                        'catalog_allocation_id' => $allocationId,
                        'quantity' => $take['quantity'],
                        'dispatched_at' => now(),
                        'notes' => $request->remarks,
                        'latitude' => $request->latitude,
                        'longitude' => $request->longitude,
                    ]);

                    StockMovement::query()->create([
                        'catalog_id' => $catalog->id,
                        'catalog_batch_id' => $batch->id,
                        'salesman_id' => $salesmanId,
                        'movement_type' => 'outgoing',
                        'quantity' => $take['quantity'],
                        'reference_type' => CatalogDispatch::class,
                        'reference_id' => $dispatch->id,
                        'notes' => $request->remarks ?: 'Catalog dispatched to customer',
                        'performed_by' => $user->id,
                    ]);

                    $primaryDispatch ??= $dispatch;
                    $allDispatches[] = $dispatch;
                }
            }

            if ($allDispatches !== []) {
                Customer::query()->whereKey($request->customer_id)->first()?->recordSalesmanEntry((int) $salesmanId);
            }

            if ($primaryDispatch instanceof CatalogDispatch) {
                $notificationService = app(NotificationService::class);
                $salesman = auth('api')->user();
                $catalogSummary = implode(', ', array_unique($catalogNames));

                $notificationService->send(
                    $salesman,
                    'Catalog Dispatched',
                    $catalogSummary,
                    'catalog_dispatch',
                    CatalogDispatch::class,
                    $primaryDispatch->id
                );

                $notificationService->notifyDirectors(
                    'Catalog Dispatched',
                    $salesman->name.' dispatched catalog '.$catalogSummary,
                    'catalog_dispatch',
                    CatalogDispatch::class,
                    $primaryDispatch->id
                );

                if ($request->hasFile('images')) {
                    foreach ($request->file('images') as $image) {
                        $path = $image->store('catalog-dispatch-images', 'public');

                        CatalogDispatchImage::query()->create([
                            'catalog_dispatch_id' => $primaryDispatch->id,
                            'uploaded_by' => $user->id,
                            'file_path' => $path,
                            'file_type' => $image->getClientMimeType(),
                        ]);
                    }
                }
            }

            return [
                'status' => true,
                'message' => 'Catalog dispatched successfully.',
                'result' => [
                    'dispatch_id' => $primaryDispatch?->id,
                    'dispatch_ids' => array_column($allDispatches, 'id'),
                ],
            ];
        });
    }

    /**
     * @return Collection<int, CatalogAllocation>
     */
    private function fifoAllocationsForCatalog(int $salesmanId, int $catalogId, string $remainingQtySql): Collection
    {
        return CatalogAllocation::query()
            ->with(['batch.catalog'])
            ->where('salesman_id', $salesmanId)
            ->where('catalog_id', $catalogId)
            ->where('status', 'active')
            ->whereRaw("{$remainingQtySql} > 0")
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->sortBy(function (CatalogAllocation $allocation): string {
                $distributionDate = $allocation->batch?->distribution_date;
                $distributionKey = $distributionDate
                    ? $distributionDate->format('Y-m-d')
                    : '9999-12-31';
                $allocatedAt = optional($allocation->allocated_at)->format('Y-m-d H:i:s')
                    ?? '1970-01-01 00:00:00';

                return sprintf('%s-%s-%015d', $distributionKey, $allocatedAt, $allocation->id);
            })
            ->values();
    }

    private function remainingAllocationQuantity(CatalogAllocation $allocation): int
    {
        return max(
            0,
            (int) $allocation->quantity
            - (int) $allocation->returned_quantity
            - (int) $allocation->consumed_quantity
            - (int) $allocation->damaged_quantity
        );
    }

    public function openingStock(array $data)
    {
        try {
            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            $customerId = $data['customer_id'];
            $items = $data['items'];

            Customer::query()
                ->accessibleBySalesman($user->salesman)
                ->whereKey($customerId)
                ->firstOrFail();

            DB::transaction(function () use ($items, $customerId, $user) {
                foreach ($items as $item) {

                    $catalogId = $item['catalog_id'];
                    $quantity = $item['quantity'];

                    // Check existing opening stock
                    $exists = OpeningStock::query()
                        ->where('catalog_id', $catalogId)
                        ->where('customer_id', $customerId)
                        ->exists();

                    if ($exists) {
                        $catalogName = Catalog::query()
                            ->whereKey($catalogId)
                            ->value('name') ?? 'Unknown Catalog';

                        throw new HttpException(
                            403,
                            "Please dispatch the catalog {$catalogName} before adding it as opening stock again."
                        );
                    }

                    OpeningStock::create([
                        'code' => 'OS-'.strtoupper(Str::random(8)),
                        'catalog_id' => $catalogId,
                        'customer_id' => $customerId,
                        'quantity' => $quantity,
                        'added_by' => $user->id,
                        'added_at' => now(),
                    ]);
                }
            });

            return [
                'success' => true,
                'message' => 'Opening stock processed successfully.',
            ];
        } catch (\Throwable $e) {
            return [
                'status' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function updateOpeningStock(array $data)
    {
        try {
            $user = auth('api')->user();

            if (! $user?->salesman) {
                throw new HttpException(
                    403,
                    'This account is not registered as a salesman.'
                );
            }

            $customerId = $data['customer_id'];
            $items = $data['items'];

            Customer::query()
                ->accessibleBySalesman($user->salesman)
                ->whereKey($customerId)
                ->firstOrFail();

            DB::transaction(function () use ($items, $customerId, $user) {

                $existingStocks = OpeningStock::query()
                    ->where('customer_id', $customerId)
                    ->get();

                $existingCatalogIds = $existingStocks->pluck('catalog_id')->unique();

                $openingReturns = CustomerCatalogReturn::query()
                    ->where('customer_id', $customerId)
                    ->whereIn('catalog_id', $existingCatalogIds)
                    ->where(function ($query) {
                        $query->whereNull('catalog_allocation_id')
                            ->orWhereHas('allocation', fn ($allocationQuery) => $allocationQuery->where('source_type', 'opening_return'));
                    })
                    ->whereDoesntHave('stockMovements', function ($query) {
                        $query->where('notes', 'Catalog returned from customer to salesman');
                    })
                    ->selectRaw('catalog_id, SUM(quantity) as quantity')
                    ->groupBy('catalog_id')
                    ->pluck('quantity', 'catalog_id');

                $openingDamages = CustomerCatalogDamage::query()
                    ->where('customer_id', $customerId)
                    ->whereIn('catalog_id', $existingCatalogIds)
                    ->whereNull('catalog_allocation_id')
                    ->selectRaw('catalog_id, SUM(quantity) as quantity')
                    ->groupBy('catalog_id')
                    ->pluck('quantity', 'catalog_id');

                foreach ($existingStocks as $openingStock) {
                    OpeningStockHistory::create([
                        'opening_stock_id' => $openingStock->id,
                        'customer_id' => $openingStock->customer_id,
                        'catalog_id' => $openingStock->catalog_id,
                        'quantity' => $openingStock->quantity,
                        'updated_by' => $user->id,
                    ]);
                }

                OpeningStock::query()
                    ->where('customer_id', $customerId)
                    ->delete();

                foreach ($items as $item) {
                    $catalogId = (int) $item['catalog_id'];
                    $quantity = (int) $item['quantity'];

                    if ($existingCatalogIds->contains($catalogId)) {
                        $quantity += (int) ($openingReturns->get($catalogId) ?? 0)
                            + (int) ($openingDamages->get($catalogId) ?? 0);
                    }

                    OpeningStock::create([
                        'code' => 'OS-'.strtoupper(Str::random(8)),
                        'catalog_id' => $catalogId,
                        'customer_id' => $customerId,
                        'quantity' => $quantity,
                        'added_by' => $user->id,
                        'added_at' => now(),
                    ]);
                }
            });

            return [
                'success' => true,
                'message' => 'Opening stock updated successfully.',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function getColourCodes(Catalog $catalog): array
    {
        return $catalog->colourCodes();
    }

    /**
     * @param  list<string>  $colourCodes
     */
    public function saveColourCodes(Catalog $catalog, array $colourCodes): void
    {
        if ($catalog->colour_code_type === 'numeric') {
            $catalog->colours()->delete();
            $catalog->unsetRelation('colours');

            return;
        }

        $colourCodes = collect($colourCodes)
            ->map(fn ($code): string => strtoupper(trim((string) $code)))
            ->filter(fn (string $code): bool => $code !== '')
            ->unique()
            ->values();

        if ($colourCodes->isEmpty()) {
            throw ValidationException::withMessages([
                'colour_codes' => 'Please enter at least one colour code.',
            ]);
        }

        $catalog->colours()->delete();
        $catalog->colours()->createMany(
            $colourCodes->map(fn (string $code): array => ['colour_code' => $code])->all()
        );
        $catalog->unsetRelation('colours');

        $catalog->update(['total_colour_count' => $colourCodes->count()]);
    }
}
