<?php

namespace App\Services;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Http\Requests\CustomerListRequest;
use App\Models\Area;
use App\Models\Catalog;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\OpeningStock;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Intervention\Image\ImageManagerStatic as Image;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CustomerService
{
    public function __construct(
        private CustomerRepositoryInterface $customerRepository,
        private NotificationService $notificationService
    ) {}

    public function list(array $params): LengthAwarePaginator
    {
        return $this->customerRepository->paginate($params);
    }

    public function stats(): array
    {
        return $this->customerRepository->stats();
    }

    public function create(array $data, int $registeredBy): Customer
    {
        $code = $this->customerRepository->generateCode();
        $isIndividual = ($data['customer_type'] ?? 'shop') === 'individual';

        $customer = $this->customerRepository->create([
            'code' => $code,
            'country_id' => $data['country_id'],
            'branch_id' => $data['branch_id'] ?? null,
            'area_id' => $data['area_id'] ?? null,
            'salesman_id' => $data['salesman_id'] ?? null,
            'customer_type' => $data['customer_type'] ?? 'shop',
            'name' => $data['name'] ?? null,
            'shop_name' => $data['shop_name'] ?? null,
            'contact_person' => $data['contact_person'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'latitude' => $isIndividual ? null : ($data['latitude'] ?? null),
            'longitude' => $isIndividual ? null : ($data['longitude'] ?? null),
            'customer_group_id' => $data['customer_group_id'],
            'route_id' => $data['route_id'] ?? null,
            'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
            'registered_by' => $registeredBy,
        ]);

        $this->storeImage($customer, $data['image'] ?? null);

        return $customer->fresh();
    }

    public function update(Customer $customer, array $data): Customer
    {
        $isIndividual = ($data['customer_type'] ?? $customer->customer_type) === 'individual';

        $customer = $this->customerRepository->update($customer, [
            'country_id' => $data['country_id'],
            'branch_id' => $data['branch_id'] ?? null,
            'area_id' => $data['area_id'] ?? null,
            'salesman_id' => $data['salesman_id'] ?? null,
            'customer_type' => $data['customer_type'] ?? 'shop',
            'name' => $data['name'] ?? null,
            'shop_name' => $data['shop_name'] ?? null,
            'contact_person' => $data['contact_person'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'latitude' => $isIndividual ? null : ($data['latitude'] ?? null),
            'longitude' => $isIndividual ? null : ($data['longitude'] ?? null),
            'customer_group_id' => $data['customer_group_id'],
            'route_id' => $data['route_id'] ?? null,
            'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
        ]);

        $this->storeImage($customer, $data['image'] ?? null);

        return $customer->fresh();
    }

    private function storeImage(Customer $customer, ?UploadedFile $image): void
    {
        if (! $image) {
            return;
        }

        if ($customer->image) {
            Storage::disk('public')->delete($customer->image);
        }

        $customer->update([
            'image' => $image->store("customers/{$customer->id}", 'public'),
        ]);
    }

    public function delete(Customer $customer): void
    {
        $this->customerRepository->delete($customer);
    }

    /**
     * Reassign active customers from one salesman to another.
     *
     * @param  list<int>  $customerIds
     */
    public function transferToSalesman(Salesman $from, Salesman $to, array $customerIds): int
    {
        if ($from->is($to)) {
            return 0;
        }

        $ids = array_values(array_unique(array_map('intval', $customerIds)));

        if ($ids === []) {
            return 0;
        }

        return (int) DB::transaction(function () use ($from, $to, $ids) {
            return Customer::query()
                ->where('salesman_id', $from->id)
                ->where('status', 'active')
                ->whereIn('id', $ids)
                ->update(['salesman_id' => $to->id]);
        });
    }

    public function customerAreas(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user() ?? $request->user();
        $salesman = null;

        if ($request->filled('salesman_id')) {
            $salesman = Salesman::query()
                ->where('id', $request->input('salesman_id'))
                ->orWhere('user_id', $request->input('salesman_id'))
                ->first();
        }

        if (! $salesman) {
            $salesman = $user?->salesman;
        }

        abort_if(
            $salesman === null,
            403,
            'This account is not registered as a salesman.'
        );

        $assignedAreaIds = $salesman->areas()
            ->where('is_active', true)
            ->pluck('areas.id')
            ->all();

        if (! empty($assignedAreaIds)) {
            $allAreaIds = $assignedAreaIds;
        } else {
            $allAreaIds = Customer::query()
                ->accessibleBySalesman($salesman)
                ->whereNotNull('area_id')
                ->distinct()
                ->pluck('area_id')
                ->all();
        }

        $areas = Area::query()
            ->whereIn('id', $allAreaIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        return [
            'status' => true,
            'data' => $areas,
        ];
    }

    public function customerList(CustomerListRequest $request): array
    {
        $salesman = $request->user()->salesman;

        abort_if(
            $salesman === null,
            403,
            'This account is not registered as a salesman.'
        );

        $filters = $request->filters();
        $assignedAreaIds = $salesman->areas()->pluck('areas.id')->map(fn ($id) => (int) $id)->all();

        $customers = Customer::query()
            ->with([
                'visits' => function ($query) {
                    $query->latest('visit_date');
                },
                'dispatches' => function ($query) {
                    $query->latest('dispatched_at');
                },
                'area',
            ]);

        $customers->accessibleBySalesman($salesman);

        if ($filters['area_id'] !== null) {
            $customers->where('area_id', $filters['area_id']);
        } elseif (! empty($filters['area'])) {
            $customers->whereHas('area', function ($areaQuery) use ($filters) {
                $areaQuery->where('name', 'like', "%{$filters['area']}%");
            });
        }

        $customers = $customers
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = $filters['search'];

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('shop_name', 'like', "%{$search}%")
                        ->orWhereHas('area', function ($areaQuery) use ($search) {
                            $areaQuery->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('name', 'desc')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $customers->getCollection()->transform(function ($customer) {

            $lastVisit = $customer->visits->first();
            $lastDispatch = $customer->dispatches->first();

            return [
                'customer_id' => $customer->id,

                'customer_code' => $customer->code,

                'customer_type' => $customer->customer_type,

                'area' => optional($customer->area)->name,

                'customer_name' => strtoupper($customer->name),

                'shop_name' => strtoupper($customer->shop_name ?? ''),

                'phone' => $customer->phone,
                'vat_number' => $customer->vat_number,
                'address' => $customer->address,

                'image_url' => $customer->image_url,

                'status' => ucfirst($customer->status),

                'last_visit' => $lastVisit
                    ? $lastVisit->visit_date->diffForHumans()
                    : null,

                'last_dispatch' => $lastDispatch
                    ? $lastDispatch->dispatched_at->diffForHumans()
                    : null,
            ];
        });

        return [
            'status' => true,

            'message' => 'Customer list fetched successfully.',

            'result' => [
                'total_customers' => $customers->total(),

                'current_page' => $customers->currentPage(),

                'last_page' => $customers->lastPage(),

                'customers' => $customers->items(),
            ],
        ];
    }

    public function customerDetails($id): array
    {
        $user = auth('api')->user();

        if (! $user->salesman) {
            return [
                'status' => false,
                'message' => 'This account is not registered as a salesman.',
            ];
            // throw new HttpException(
            //     403,
            //     'This account is not registered as a salesman.'
            // );
        }

        $customer = Customer::with([
            'visits' => function ($q) {
                $q->latest('visit_date');
            },
            'customerGroup',
            'route',
            'country',
            'area',
        ])
            ->accessibleBySalesman($user->salesman)
            ->where('id', $id)
            ->first();

        if (! $customer) {
            return [
                'status' => false,
                'message' => 'Customer not found.',
            ];
        }

        $lastVisit = $customer->visits->first();

        $totalVisits = $customer->visits()->count();

        $dispatchedCatalogues = (int) CatalogDispatch::where('customer_id', $customer->id)
            ->sum('quantity');
        $returnedCatalogues = (int) CustomerCatalogReturn::where('customer_id', $customer->id)
            ->sum('quantity');
        $damagedCatalogues = (int) CustomerCatalogDamage::where('customer_id', $customer->id)
            ->sum('quantity');
        $openingCatalogues = (int) OpeningStock::where('customer_id', $customer->id)
            ->sum('quantity');
        $totalCatalogues = max(
            0,
            $openingCatalogues + $dispatchedCatalogues - $returnedCatalogues - $damagedCatalogues
        );

        $lastDispatch = CatalogDispatch::where('customer_id', $customer->id)
            ->latest('dispatched_at')
            ->first();

        $openingStocks = OpeningStock::query()
            ->with('catalog')
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get();

        $openingReturns = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->where(function ($query) {
                $query->whereNull('catalog_allocation_id')
                    ->orWhereHas('allocation', fn ($allocationQuery) => $allocationQuery->where('source_type', 'opening_return'));
            })
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $openingDamages = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->whereNull('catalog_allocation_id')
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->pluck('quantity', 'catalog_id');

        $openingStocks = $openingStocks
            ->map(function (OpeningStock $stock) use ($openingReturns, $openingDamages): array {
                $quantity = max(
                    0,
                    (int) $stock->quantity
                        - (int) ($openingReturns->get($stock->catalog_id) ?? 0)
                        - (int) ($openingDamages->get($stock->catalog_id) ?? 0),
                );

                return [
                    'catalog_name' => $stock->catalog?->name,
                    'catalog_code' => $stock->catalog?->code,
                    'image' => $stock->catalog?->image_url
                        ? asset('storage/'.$stock->catalog->image_path)
                        : null,
                    'catalog_id' => $stock->catalog_id,
                    'quantity' => $quantity,
                ];
            })
            ->filter(fn (array $stock): bool => $stock['quantity'] > 0)
            ->values()
            ->all();

        return [

            'status' => true,

            'message' => 'Customer details fetched successfully.',

            'result' => [

                'customer_id' => $customer->id,
                'customer_code' => $customer->code,

                'customer_type' => $customer->customer_type,

                'shop_name' => strtoupper($customer->shop_name),
                'customer_name' => $customer->name,

                'contact_person' => $customer->contact_person,
                'phone' => $customer->phone,
                'vat_number' => $customer->vat_number,
                'alternate_phone' => $customer->alternate_phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'image_url' => $customer->image_url,

                'status' => ucfirst($customer->status),

                'customer_group' => optional($customer->customerGroup)->name,
                'route' => strtoupper(optional($customer->route)->name),

                'country' => optional($customer->country)->name,
                'area' => optional($customer->area)->name,
                'city' => $customer->city,
                'state' => $customer->state,
                'postal_code' => $customer->postal_code,

                'total_visits' => $totalVisits,
                'total_catalogues' => $totalCatalogues,

                'last_visit' => $lastVisit
                    ? $lastVisit->visit_date->diffForHumans()
                    : null,

                'last_dispatch' => $lastDispatch
                    ? Carbon::parse($lastDispatch->dispatched_at)->diffForHumans()
                    : null,

                'remarks' => $customer->notes,

                'latitude' => $customer->latitude,
                'longitude' => $customer->longitude,

                'opening_stocks' => $openingStocks,
            ],
        ];
    }

    public function customerStore($request)
    {
        $user = $request->user('api') ?? auth('api')->user() ?? auth()->user();
        $currentSalesman = $user?->salesman;

        $request->validate([
            'country_id' => 'required|exists:countries,id',
            'branch_id' => 'nullable|exists:branches,id',
            'area_id' => 'required_with:branch_id|nullable|exists:areas,id',
            'salesman_id' => 'nullable|integer',

            'customer_type' => 'nullable|string|in:shop,individual',
            'name' => 'nullable|string|max:255',
            'shop_name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:20|unique:customers,phone',
            'vat_number' => 'nullable|string|max:20',
            'alternate_phone' => 'nullable|string|max:20|different:phone',
            'email' => 'nullable|email|unique:customers,email',
            'address' => 'required|string|max:255',

            'route_id' => 'nullable|exists:routes,id',
            'customer_group_id' => 'required|exists:customer_groups,id',
            'latitude' => 'required_if:customer_type,shop|nullable|numeric',
            'longitude' => 'required_if:customer_type,shop|nullable|numeric',

            'remarks' => 'nullable|string',

            'image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
        ]);

        $salesmanId = null;
        if ($currentSalesman) {
            $salesmanId = $currentSalesman->id;

            $assignedAreaIds = $currentSalesman->areas()
                ->where('is_active', true)
                ->pluck('areas.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if (! empty($assignedAreaIds)) {
                $requestedAreaId = $request->filled('area_id') ? (int) $request->area_id : null;
                if ($requestedAreaId === null || ! in_array($requestedAreaId, $assignedAreaIds, true)) {
                    throw ValidationException::withMessages([
                        'area_id' => ['The selected area is not assigned to you.'],
                    ]);
                }
            }
        } elseif ($request->filled('salesman_id')) {
            $salesman = Salesman::where('id', $request->salesman_id)
                ->orWhere('user_id', $request->salesman_id)
                ->first();

            if (! $salesman) {
                return response()->json([
                    'status' => false,
                    'message' => 'The selected salesman is invalid.',
                ], 422);
            }
            $salesmanId = $salesman->id;

            $assignedAreaIds = $salesman->areas()
                ->where('is_active', true)
                ->pluck('areas.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if (! empty($assignedAreaIds)) {
                $requestedAreaId = $request->filled('area_id') ? (int) $request->area_id : null;
                if ($requestedAreaId === null || ! in_array($requestedAreaId, $assignedAreaIds, true)) {
                    throw ValidationException::withMessages([
                        'area_id' => ['The selected area is not assigned to the selected salesman.'],
                    ]);
                }
            }
        }

        $customer = Customer::create([
            'registered_by' => auth()->id(),

            'country_id' => $request->country_id,
            'branch_id' => strtoupper($request->branch_id),
            'area_id' => $request->area_id,
            'salesman_id' => $salesmanId,
            'last_entry_salesman_id' => $salesmanId,

            'code' => $this->customerRepository->generateCode(),
            'customer_type' => $request->input('customer_type', 'shop'),

            'name' => $request->name,

            'shop_name' => strtoupper($request->shop_name ?? $request->name),
            'contact_person' => $request->contact_person,

            'phone' => $request->phone,
            'vat_number' => $request->vat_number,
            'alternate_phone' => $request->alternate_phone,

            'email' => $request->email,
            'address' => $request->address,

            'customer_group_id' => $request->customer_group_id,
            'route_id' => $request->filled('route_id')
                          ? $request->route_id
                          : null,

            'latitude' => $request->customer_type === 'individual' ? null : $request->latitude,
            'longitude' => $request->customer_type === 'individual' ? null : $request->longitude,

            'notes' => $request->remarks,

            'status' => 'active',
        ]);

        if ($request->hasFile('image')) {
            $customer->update([
                'image' => $this->storeCompressedImage($request->file('image'), "customers/{$customer->id}"),
            ]);
        }

        $notificationService = app(NotificationService::class);
        $salesman = auth('api')->user();

        $notificationService->notifyDirectors(
            'New Customer Created',
            $salesman->name.' created customer '.$customer->shop_name,
            'customer_created',
            Customer::class,
            $customer->id
        );

        $notificationService->notifyDirectors(
            'New Customer Added',
            $salesman->name.' added customer '.$customer->shop_name,
            'customer_added',
            Customer::class,
            $customer->id
        );

        return [
            'status' => true,
            'message' => 'Customer created successfully.',
            'data' => $customer->fresh(),
        ];
    }

    public function customerUpdate(Request $request, $id)
    {
        $user = auth('api')->user();

        /*
        |--------------------------------------------------------------------------
        | Authentication Check
        |--------------------------------------------------------------------------
        */

        if (! $user) {
            throw new HttpException(
                401,
                'Unauthenticated.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Find Customer
        |--------------------------------------------------------------------------
        */

        $customer = Customer::find($id);

        if (! $customer) {
            throw new HttpException(
                404,
                'Customer not found.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Check User Type
        |--------------------------------------------------------------------------
        */

        $userRole = strtolower(trim((string) $user->role));

        $isDirector = in_array($userRole, [
            'director',
            'manager',
        ]);

        $isSalesman = $user->salesman !== null;
        if (! $isDirector && ! $isSalesman) {
            throw new HttpException(
                403,
                'You are not authorized to edit customers.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Salesman Access
        |--------------------------------------------------------------------------
        */

        if ($isSalesman && ! $isDirector) {
            if (! $customer->isAccessibleBySalesman($user->salesman)) {
                throw new HttpException(
                    403,
                    'You are not authorized to edit this customer.'
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validation
        |--------------------------------------------------------------------------
        |
        | "sometimes" means:
        |
        | name only       -> name will be updated
        | phone only      -> phone will be updated
        | address only    -> address will be updated
        |
        | Other fields are not required.
        |
        */

        $request->validate([

            'customer_type' => [
                'sometimes',
                'string',
                'in:shop,individual',
            ],

            'name' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],

            'shop_name' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],

            'contact_person' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],

            'phone' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('customers', 'phone')
                    ->ignore($customer->id),
            ],

            'vat_number' => [
                'sometimes',
                'nullable',
                'string',
                'min:8',
                'max:50',
                'regex:/^[A-Za-z0-9 ]+$/',
            ],

            'alternate_phone' => [
                'sometimes',
                'nullable',
                'string',
                'max:20',
                'different:phone',
            ],

            'email' => [
                'sometimes',
                'nullable',
                'email',
                Rule::unique('customers', 'email')
                    ->ignore($customer->id),
            ],

            'address' => [
                'sometimes',
                'string',
                'max:255',
            ],

            'route_id' => [
                'sometimes',
                'nullable',
                'exists:routes,id',
            ],

            'country_id' => [
                'sometimes',
                'nullable',
                'exists:countries,id',
            ],

            'branch_id' => [
                'sometimes',
                'nullable',
                'exists:branches,id',
            ],

            'area_id' => [
                'sometimes',
                'nullable',
                'exists:areas,id',
            ],

            'salesman_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:salesmen,id',
            ],

            'status' => [
                'sometimes',
                'in:active,inactive',
            ],

            'customer_group_id' => [
                'sometimes',
                'exists:customer_groups,id',
            ],

            'latitude' => [
                'sometimes',
                'required_if:customer_type,shop',
                'nullable',
                'numeric',
            ],

            'longitude' => [
                'sometimes',
                'required_if:customer_type,shop',
                'nullable',
                'numeric',
            ],

            'remarks' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'image' => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,gif,webp',
                'max:5120',
            ],
        ]);

        $targetSalesman = null;
        if ($request->has('salesman_id')) {
            $targetSalesman = Salesman::find($request->salesman_id);
        } elseif ($customer->salesman_id) {
            $targetSalesman = $customer->salesman;
        }

        if ($targetSalesman) {
            $assignedAreaIds = $targetSalesman->areas()
                ->where('is_active', true)
                ->pluck('areas.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if (! empty($assignedAreaIds) && $request->has('area_id')) {
                $requestedAreaId = $request->filled('area_id') ? (int) $request->area_id : null;
                if ($requestedAreaId === null || ! in_array($requestedAreaId, $assignedAreaIds, true)) {
                    throw ValidationException::withMessages([
                        'area_id' => ['The selected area is not assigned to the selected salesman.'],
                    ]);
                }
            }
        }

        $data = [];

        if ($request->has('customer_type')) {
            $data['customer_type'] = $request->customer_type;
        }

        if ($request->has('name')) {
            $data['name'] = strtoupper($request->name);
        }

        if ($request->has('shop_name')) {
            $data['shop_name'] = strtoupper($request->shop_name);
        }

        if ($request->has('contact_person')) {
            $data['contact_person'] = $request->contact_person;
        }

        if ($request->has('phone')) {
            $data['phone'] = $request->phone;
        }

        if ($request->has('vat_number')) {
            $data['vat_number'] = $request->filled('vat_number') ? (string) $request->vat_number : null;
        }

        if ($request->has('alternate_phone')) {
            $data['alternate_phone'] = $request->alternate_phone;
        }

        if ($request->has('email')) {
            $data['email'] = $request->email;
        }

        if ($request->has('address')) {
            $data['address'] = $request->address;
        }

        if ($request->has('route_id')) {
            $data['route_id'] = strtoupper($request->route_id);
        }

        if ($request->has('customer_group_id')) {
            $data['customer_group_id'] = $request->customer_group_id;
        }

        // Area can be updated by salesman and director
        if ($request->has('area_id')) {
            $data['area_id'] = $request->area_id;
        }

        // Directors may change assignment fields: country, branch, salesman and status
        if ($isDirector) {

            if ($request->has('country_id')) {
                $data['country_id'] = $request->country_id;
            }

            if ($request->has('branch_id')) {
                $data['branch_id'] = strtoupper($request->branch_id);
            }

            if ($request->has('salesman_id')) {
                $salesmanIdInput = $request->salesman_id;

                if ($salesmanIdInput === null || $salesmanIdInput === '') {
                    $data['salesman_id'] = null;
                } else {
                    $salesman = Salesman::where('id', $salesmanIdInput)
                        ->orWhere('user_id', $salesmanIdInput)
                        ->first();

                    if (! $salesman) {
                        return [
                            'status' => false,
                            'message' => 'The selected salesman is invalid.',
                        ];
                    }

                    $data['salesman_id'] = $salesman->id;
                }
            }

            if ($request->has('status')) {
                $data['status'] = $request->status;
            }
        }

        if ($request->has('latitude')) {
            $data['latitude'] = $request->latitude;
        }

        if ($request->has('longitude')) {
            $data['longitude'] = $request->longitude;
        }

        if ($request->has('remarks')) {
            $data['notes'] = $request->remarks;
        }

        if ($request->hasFile('image')) {
            if ($customer->image) {
                Storage::disk('public')->delete($customer->image);
            }

            $data['image'] = $this->storeCompressedImage($request->file('image'), "customers/{$customer->id}");
        }

        /*
        |--------------------------------------------------------------------------
        | Store who edited the customer
        |--------------------------------------------------------------------------
        */

        $data['updated_by'] = $user->id;

        /*
        |--------------------------------------------------------------------------
        | Save to Database
        |--------------------------------------------------------------------------
        */

        $customer->fill($data);

        if (($data['customer_type'] ?? $customer->customer_type) === 'individual') {
            $customer->latitude = null;
            $customer->longitude = null;
        }

        $customer->save();

        /*
        |--------------------------------------------------------------------------
        | Refresh from Database
        |--------------------------------------------------------------------------
        */

        $customer->refresh();

        return [
            'status' => true,
            'message' => 'Customer updated successfully.',
            'data' => $customer,
        ];
    }

    private function storeCompressedImage($file, string $directory): string
    {
        $directory = trim($directory, '/');

        try {
            @ini_set('memory_limit', '512M');

            $manager = ImageManager::usingDriver(Driver::class);

            $encoded = $manager->decodePath($file->getRealPath())
                ->scaleDown(width: 1200, height: 1200)
                ->encodeUsingFormat(
                    Format::JPEG,
                    quality: 75
                );

            $path = $directory.'/'.Str::uuid().'.jpg';
            Storage::disk('public')->put($path, (string) $encoded);

            return $path;

        } catch (\Throwable $e) {
            Log::error('Image compression failed: '.$e->getMessage());

            return $file->store($directory, 'public');
        }
    }

    public function customerHistory(Customer $customer): array
    {
        $history = collect();

        /*
        |--------------------------------------------------------------------------
        | Visits
        |--------------------------------------------------------------------------
        */

        $visits = Visit::where('customer_id', $customer->id)
            ->with('images')
            ->latest('visit_date')
            ->get();

        foreach ($visits as $visit) {

            $history->push([

                'id' => $visit->id,

                'type' => 'visit',

                'title' => 'Visit Completed',

                'remarks' => $visit->notes,

                'date' => optional($visit->visit_date)
                    ->format('d M Y '),

                'time' => optional($visit->visit_date)
                    ->format('h:i A'),

                // 'timestamp' => $visit->visit_date?->toJSON(),

                'badge' => 'Visit',

                'image_count' => $visit->images->count(),

            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Catalog Dispatches
        |--------------------------------------------------------------------------
        */

        $dispatches = CatalogDispatch::where(
            'customer_id',
            $customer->id
        )
            ->with([
                'catalog',
                'images',
            ])
            ->latest('dispatched_at')
            ->get();

        foreach ($dispatches as $dispatch) {

            $history->push([

                'id' => $dispatch->id,

                'dispatch_code' => sprintf('D%05d', $dispatch->id),

                'type' => 'dispatch',

                'title' => 'Catalog Dispatched',

                'remarks' => $dispatch->notes,

                'date' => optional($dispatch->dispatched_at)
                    ->format('d M Y'),

                'time' => optional($dispatch->dispatched_at)
                    ->format('h:i A'),

                // 'timestamp' => $dispatch->dispatched_at?->toJSON(),

                'badge' => 'Dispatch',

                'catalogs' => $dispatch->quantity,

                /*
                |------------------------------------------------------------------
                | Dispatch Image Count
                |------------------------------------------------------------------
                */

                'image_count' => $dispatch->images->count(),

            ]);
        }

        CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->with(['catalog:id,name,code', 'creator:id,name'])
            ->latest('returned_at')
            ->get()
            ->each(function (CustomerCatalogReturn $return) use ($history): void {
                $history->push([
                    'id' => $return->id,
                    'type' => 'return',
                    'title' => 'Catalog Returned',
                    'remarks' => $return->notes,
                    'date' => optional($return->returned_at)->format('d M Y'),
                    'time' => optional($return->returned_at)->format('h:i A'),
                    // 'timestamp' => $return->returned_at?->toJSON(),
                    'badge' => 'Return',
                    'catalog' => $return->catalog?->name,
                    'catalog_code' => $return->catalog?->code,
                    'quantity' => (int) $return->quantity,
                    'performed_by' => $return->creator?->name,
                ]);
            });

        CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->with(['catalog:id,name,code', 'creator:id,name'])
            ->latest('reported_at')
            ->get()
            ->each(function (CustomerCatalogDamage $damage) use ($history): void {
                $history->push([
                    'id' => $damage->id,
                    'type' => $damage->type,
                    'title' => $damage->type === 'lost' ? 'Catalog Lost' : 'Catalog Damaged',
                    'remarks' => $damage->notes,
                    'date' => optional($damage->reported_at)->format('d M Y'),
                    'time' => optional($damage->reported_at)->format('h:i A'),
                    // 'timestamp' => $damage->reported_at?->toJSON(),
                    'badge' => $damage->type === 'lost' ? 'Loss' : 'Damage',
                    'catalog' => $damage->catalog?->name,
                    'catalog_code' => $damage->catalog?->code,
                    'quantity' => (int) $damage->quantity,
                    'performed_by' => $damage->creator?->name,
                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | Sort History
        |--------------------------------------------------------------------------
        */

        $history = $history
            ->sortByDesc(function ($item) {

                return strtotime(
                    $item['date'].' '.$item['time']
                );

            })
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return [

            'status' => true,

            'message' => 'Customer history fetched successfully.',

            'result' => [

                'customer' => [

                    'id' => $customer->id,

                    'code' => $customer->code,

                    'name' => $customer->name,

                    'status' => ucfirst($customer->status),

                ],

                'total_history' => $history->count(),

                'history' => $history,

            ],

        ];
    }

    public function historyDetails($type, $id): array
    {
        switch ($type) {
            case 'visit':
                return $this->visitDetails(
                    Visit::findOrFail($id)
                );

            case 'dispatch':
                return $this->dispatchDetails(
                    CatalogDispatch::findOrFail($id)
                );

            case 'return':
                return $this->returnDetails(
                    CustomerCatalogReturn::findOrFail($id)
                );

            case 'damage':
            case 'damaged':
            case 'lost':
                return $this->damageDetails(
                    CustomerCatalogDamage::findOrFail($id)
                );

            default:
                return [
                    'status' => false,
                    'message' => 'History not found.',
                ];
        }
    }

    public function visitDetails(Visit $visit): array
    {
        $visit->load([
            'customer',
            'salesman.user',
            'images',
        ]);

        return [
            'status' => true,
            'message' => 'Visit details fetched successfully.',
            'result' => [
                'visit_id' => $visit->id,
                'visit_code' => $visit->code,

                'customer' => [
                    'id' => $visit->customer->id,
                    'code' => $visit->customer->code,
                    'name' => $visit->customer->name,
                ],

                'salesman' => [
                    'id' => $visit->salesman->id,
                    'employee_code' => $visit->salesman->employee_code,
                    'name' => optional($visit->salesman->user)->name,
                ],

                'visit_type' => ucfirst(str_replace('_', ' ', $visit->visit_type)),
                'visit_date' => optional($visit->visit_date)->format('d M Y '),
                'visit_time' => optional($visit->visit_date)->format('h:i A'),
                // 'timestamp' => $visit->visit_date?->toJSON(),
                'remarks' => $visit->notes,

                'latitude' => $visit->latitude,
                'longitude' => $visit->longitude,

                'photos' => $visit->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'type' => $image->file_type,
                        'image' => $image->file_path
                            ? asset('storage/'.$image->file_path)
                            : null,
                    ];
                })->values(),
            ],
        ];
    }

    public function dispatchDetails(CatalogDispatch $dispatch): array
    {
        $dispatch->load([
            'customer',
            'salesman.user',
            'catalog',
            'images',
        ]);

        return [
            'status' => true,
            'message' => 'Dispatch details fetched successfully.',
            'result' => [
                'dispatch_id' => $dispatch->id,

                'customer' => [
                    'id' => $dispatch->customer->id,
                    'code' => $dispatch->customer->code,
                    'name' => $dispatch->customer->name,
                ],

                'salesman' => [
                    'id' => $dispatch->salesman->id,
                    'employee_code' => $dispatch->salesman->employee_code,
                    'name' => optional($dispatch->salesman->user)->name,
                ],

                'catalog' => [
                    'id' => $dispatch->catalog->id,
                    'code' => $dispatch->catalog->code,
                    'name' => $dispatch->catalog->name,
                ],

                'catalog_allocation_id' => $dispatch->catalog_allocation_id,

                'quantity' => $dispatch->quantity,

                'dispatch_date' => optional($dispatch->dispatched_at)
                    ->format('d M Y'),

                'dispatch_time' => optional($dispatch->dispatched_at)
                    ->format('h:i A'),
                // 'timestamp' => $dispatch->dispatched_at?->toJSON(),

                'remarks' => $dispatch->notes,

                'latitude' => $dispatch->latitude,
                'longitude' => $dispatch->longitude,

                'photos' => $dispatch->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'type' => $image->file_type,
                        'image' => $image->file_path
                            ? asset('storage/'.$image->file_path)
                            : null,
                    ];
                })->values(),
            ],
        ];
    }

    public function returnDetails(CustomerCatalogReturn $return): array
    {
        $return->load([
            'customer',
            'salesman.user',
            'catalog',
            'batch',
            'creator',
        ]);

        return [
            'status' => true,
            'message' => 'Return details fetched successfully.',
            'result' => [
                'return_id' => $return->id,
                'return_code' => $return->code,
                'type' => 'return',
                'customer' => [
                    'id' => $return->customer?->id,
                    'code' => $return->customer?->code,
                    'name' => $return->customer?->name,
                ],
                'salesman' => [
                    'id' => $return->salesman?->id,
                    'employee_code' => $return->salesman?->employee_code,
                    'name' => optional($return->salesman?->user)->name,
                ],
                'catalog' => [
                    'id' => $return->catalog?->id,
                    'code' => $return->catalog?->code,
                    'name' => $return->catalog?->name,
                ],
                'catalog_batch_id' => $return->catalog_batch_id,
                'batch_number' => $return->batch?->batch_number,
                'catalog_allocation_id' => $return->catalog_allocation_id,
                'quantity' => (int) $return->quantity,
                'return_date' => optional($return->returned_at)->format('d M Y'),
                'return_time' => optional($return->returned_at)->format('h:i A'),
                // 'timestamp' => $return->returned_at?->toJSON(),
                'remarks' => $return->notes,
                'performed_by' => $return->creator?->name,
                'photos' => [],
            ],
        ];
    }

    public function damageDetails(CustomerCatalogDamage $damage): array
    {
        $damage->load([
            'customer',
            'salesman.user',
            'catalog',
            'batch',
            'creator',
        ]);

        $photos = [];
        if (! empty($damage->image_path)) {
            $photos[] = [
                'id' => 1,
                'image' => asset('storage/'.$damage->image_path),
            ];
        }

        return [
            'status' => true,
            'message' => ucfirst($damage->type).' details fetched successfully.',
            'result' => [
                'damage_id' => $damage->id,
                'damage_code' => $damage->code,
                'type' => $damage->type,
                'status' => $damage->status,
                'customer' => [
                    'id' => $damage->customer?->id,
                    'code' => $damage->customer?->code,
                    'name' => $damage->customer?->name,
                ],
                'salesman' => [
                    'id' => $damage->salesman?->id,
                    'employee_code' => $damage->salesman?->employee_code,
                    'name' => optional($damage->salesman?->user)->name,
                ],
                'catalog' => [
                    'id' => $damage->catalog?->id,
                    'code' => $damage->catalog?->code,
                    'name' => $damage->catalog?->name,
                ],
                'catalog_batch_id' => $damage->catalog_batch_id,
                'batch_number' => $damage->batch?->batch_number,
                'catalog_allocation_id' => $damage->catalog_allocation_id,
                'quantity' => (int) $damage->quantity,
                'damage_date' => optional($damage->reported_at)->format('d M Y'),
                'damage_time' => optional($damage->reported_at)->format('h:i A'),
                // 'timestamp' => $damage->reported_at?->toJSON(),
                'remarks' => $damage->notes,
                'performed_by' => $damage->creator?->name,
                'photos' => $photos,
            ],
        ];
    }

    public function customerCatalogStock(Customer $customer): array
    {
        $customerId = $customer->id;

        /*
        |--------------------------------------------------------------------------
        | Dispatches by Catalog
        |--------------------------------------------------------------------------
        */

        $dispatches = CatalogDispatch::query()
            ->where('customer_id', $customerId)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        /*
        |--------------------------------------------------------------------------
        | Opening Stocks by Catalog
        |--------------------------------------------------------------------------
        */

        $openingStocks = OpeningStock::query()
            ->where('customer_id', $customerId)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        /*
        |--------------------------------------------------------------------------
        | Customer Returns by Catalog
        |--------------------------------------------------------------------------
        */

        $returns = CustomerCatalogReturn::query()
            ->where('customer_id', $customerId)
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        /*
        |--------------------------------------------------------------------------
        | Customer Damages by Catalog
        |--------------------------------------------------------------------------
        */

        $damages = CustomerCatalogDamage::query()
            ->where('customer_id', $customerId)
            ->whereNotNull('customer_id')
            ->selectRaw('catalog_id, SUM(quantity) as quantity')
            ->groupBy('catalog_id')
            ->get()
            ->keyBy('catalog_id');

        /*
        |--------------------------------------------------------------------------
        | Merge Catalog IDs
        |--------------------------------------------------------------------------
        */

        $catalogIds = collect()
            ->merge($dispatches->keys())
            ->merge($openingStocks->keys())
            ->unique()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Catalog Details
        |--------------------------------------------------------------------------
        */

        $catalogs = Catalog::query()
            ->whereIn('id', $catalogIds)
            ->get()
            ->map(function (Catalog $catalog) use (
                $dispatches,
                $openingStocks,
                $returns,
                $damages
            ) {

                $catalogId = $catalog->id;

                $dispatched = (int) (
                    $dispatches->get($catalogId)?->quantity ?? 0
                );

                $opening = (int) (
                    $openingStocks->get($catalogId)?->quantity ?? 0
                );

                $returned = (int) (
                    $returns->get($catalogId)?->quantity ?? 0
                );

                $damaged = (int) (
                    $damages->get($catalogId)?->quantity ?? 0
                );

                $remaining = max(
                    0,
                    $opening + $dispatched - $returned - $damaged
                );

                return [
                    'catalog_id' => (int) $catalog->id,
                    'catalog_name' => $catalog->name,
                    'catalog_code' => $catalog->code,
                    'image' => $catalog->image_path
                        ? asset('storage/'.$catalog->image_path)
                        : null,

                    'opening_stock' => $opening,
                    'dispatched_stock' => $dispatched,
                    'returned_stock' => $returned,
                    'damaged_stock' => $damaged,
                    'current_stock' => $remaining,
                ];
            })
            ->filter(fn ($catalog) => $catalog['current_stock'] > 0)
            ->values();

        return [
            'status' => true,
            'message' => 'Customer catalog stock fetched successfully.',
            'result' => [
                'customer_id' => $customer->id,
                'customer_name' => $customer->shop_name ?: $customer->name,
                'total_catalogues' => (int) $catalogs->sum('current_stock'),
                'total_catalogue_types' => $catalogs->count(),
                'catalogues' => $catalogs,
            ],
        ];
    }
}
