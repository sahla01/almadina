<?php

namespace App\Services;

use App\Contracts\Repositories\VisitRepositoryInterface;
use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\Salesman;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitImage;
use App\Support\BranchAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VisitService
{
    public function __construct(
        private VisitRepositoryInterface $visitRepository,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->visitRepository->paginate($filters);
    }

    public function stats(): array
    {
        return $this->visitRepository->stats();
    }

    public function storeVisit($request): array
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

        $customer = Customer::accessibleBySalesman($user->salesman)
            ->where('id', $request->customer_id)
            ->first();

        if (! $customer) {
            return [
                'status' => false,
                'message' => 'Customer not found.',
            ];

            // throw new HttpException(
            //     404,
            //     'Customer not found.'
            // );
        }

        // Check whether this salesman has already visited this customer today.
        $existingVisit = Visit::where('customer_id', $customer->id)
            ->where('salesman_id', $user->salesman->id)
            ->whereDate('visit_date', today())
            ->exists();

        if ($existingVisit) {
            return [
                'status' => false,
                'message' => 'You have already visited this customer today.',
            ];
        }

        if ($customer->customer_type !== 'individual') {
            $customerLatitude = (float) $customer->latitude;
            $customerLongitude = (float) $customer->longitude;
            $visitLatitude = (float) $request->latitude;
            $visitLongitude = (float) $request->longitude;
            $allowedRadius = 25;
            $earthRadius = 6371000;

            $lat1 = deg2rad($customerLatitude);
            $lat2 = deg2rad($visitLatitude);
            $deltaLat = deg2rad($visitLatitude - $customerLatitude);
            $deltaLon = deg2rad($visitLongitude - $customerLongitude);
            $a = sin($deltaLat / 2) ** 2
                + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;
            $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
            $distance = $earthRadius * $c;

            Log::info('Visit Location Debug', [
                'customer_latitude' => $customerLatitude,
                'customer_longitude' => $customerLongitude,
                'visit_latitude' => $visitLatitude,
                'visit_longitude' => $visitLongitude,
                'distance' => $distance,
            ]);

            if ($distance > $allowedRadius) {
                return [
                    'status' => false,
                    'message' => 'Out of range: You are: '
                        .number_format($distance, 2).'m away. ',
                    'distance' => round($distance, 2),
                    'allowed_radius' => $allowedRadius,
                ];
            }
        }

        DB::beginTransaction();

        try {

            $visit = Visit::create([

                'code' => 'V'.str_pad((Visit::max('id') + 1), 5, '0', STR_PAD_LEFT),

                'customer_id' => $customer->id,

                'salesman_id' => $user->salesman->id,

                'visit_date' => now(),

                'visit_type' => $request->has('visit_type') && $request->visit_type
                    ? $request->visit_type
                    : 'follow_up',

                'notes' => $request->remarks,

                'latitude' => $request->latitude,

                'longitude' => $request->longitude,

            ]);

            $customer->recordSalesmanEntry((int) $user->salesman->id);

            $notificationService = app(NotificationService::class);

            $salesman = auth('api')->user();

            // Salesman notification
            $notificationService->send(
                $salesman,
                'Visit Completed Successfully',
                'You have successfully completed a customer visit.',
                'visit_completed',
                Visit::class,
                $visit->id
            );

            // Director notification
            $notificationService->notifyDirectors(
                'Visit Completed Successfully',
                $salesman->name.' visited '.$customer->shop_name,
                'visit_completed',
                Visit::class,
                $visit->id
            );

            if ($request->hasFile('images')) {

                foreach ($request->file('images') as $image) {

                    $path = $image->store('visit-images', 'public');

                    VisitImage::create([

                        'visit_id' => $visit->id,

                        'uploaded_by' => $user->id,

                        'file_path' => $path,

                        'file_type' => $image->getClientMimeType(),

                        'image_type' => 'visit',

                    ]);
                }
            }

            DB::commit();

            return [

                'status' => true,

                'message' => 'Visit submitted successfully.',

                'result' => [

                    'visit_id' => $visit->id,

                    'visit_code' => $visit->code,

                ],
            ];

        } catch (\Exception $e) {

            DB::rollBack();

            throw $e;
        }
    }

    // public function customerVisitTimeline(
    //     $request,
    //     int $salesmanId,
    //     ?int $branchId = null
    // ): array {
    //     $validated = $request->validate([
    //         'date' => ['nullable', 'date_format:Y-m-d'],
    //     ]);

    //     $date = $validated['date'] ?? now()->toDateString();
    //     $user = $request->user('api') ?? auth('api')->user();

    //     $salesmanQuery = Salesman::query()
    //         ->with('user')
    //         ->whereKey($salesmanId);

    //     BranchAccess::constrain($salesmanQuery, 'branch_id', $branchId, $user);

    //     $salesman = $salesmanQuery->first();

    //     if (! $salesman) {
    //         return [
    //             'status' => false,
    //             'message' => 'Salesman not found or access denied.',
    //         ];
    //     }

    //     $query = Visit::query()
    //         ->with([
    //             'customer.area',
    //             'dispatches',
    //             'salesman.user',
    //         ])
    //         ->where('salesman_id', $salesmanId)
    //         ->whereDate('visit_date', $date);

    //     BranchAccess::constrainRelation(
    //         $query,
    //         'salesman',
    //         'branch_id',
    //         $branchId,
    //         $user
    //     );

    //     $visits = $query
    //         ->orderBy('visit_date')
    //         ->get();

    //     $timeline = $visits->map(function ($visit) {
    //         $customer = $visit->customer;
    //         $dispatchCount = $visit->dispatches->count();

    //         $visitDateTime = Carbon::parse($visit->visit_date)
    //             ->timezone(config('app.timezone'));

    //         return [
    //             'visit_id' => $visit->id,
    //             'customer_id' => $visit->customer_id,
    //             'customer_name' => $customer?->shop_name
    //                 ?: $customer?->name
    //                 ?: 'Unknown customer',
    //             'visit_time' => $visitDateTime->format('h:i A'),
    //             'visit_date' => $visitDateTime->format('Y-m-d H:i:s'),
    //             'location' => $customer?->area?->name,
    //             'latitude' => $visit->latitude,
    //             'longitude' => $visit->longitude,
    //             'status' => $dispatchCount > 0 ? 'order' : 'visit',
    //             'dispatches_count' => $dispatchCount,
    //             'duration_minutes' => null,
    //         ];
    //     })->values();

    //     return [
    //         'status' => true,
    //         'message' => 'Visit timeline fetched successfully.',
    //         'result' => [
    //             'date' => $date,
    //             'salesman_id' => $salesman->id,
    //             'salesman_name' => $salesman->user?->name,
    //             'total_visits' => $visits->count(),
    //             'timeline' => $timeline,
    //         ],
    //     ];
    // }

    public function customerVisitTimeline(
        Request $request,
        int $salesmanId,
        ?int $branchId = null
    ): array {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();
        $user = $request->user('api') ?? auth('api')->user();

        // Check salesman and branch access.
        $salesmanQuery = Salesman::query()
            ->with('user')
            ->whereKey($salesmanId);

        BranchAccess::constrain(
            $salesmanQuery,
            'branch_id',
            $branchId,
            $user
        );

        $salesman = $salesmanQuery->first();

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman not found or access denied.',
            ];
        }

        // Get customers who have visits on the selected date.
        $visitQuery = Visit::query()
            ->with('customer.area')
            ->where('salesman_id', $salesmanId)
            ->whereDate('visit_date', $date);

        BranchAccess::constrainRelation(
            $visitQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        $visits = $visitQuery
            ->orderBy('visit_date')
            ->get();

        // Get customers who have dispatches on the selected date.
        // This also includes dispatches without a visit_id.
        $dispatchQuery = CatalogDispatch::query()
            ->with('customer.area')
            ->where('salesman_id', $salesmanId)
            ->whereDate('dispatched_at', $date);

        BranchAccess::constrainRelation(
            $dispatchQuery,
            'salesman',
            'branch_id',
            $branchId,
            $user
        );

        $dispatches = $dispatchQuery
            ->orderBy('dispatched_at')
            ->get();

        // Group visits and dispatches by customer.
        $visitsByCustomer = $visits->groupBy('customer_id');

        $dispatchesByCustomer = $dispatches->groupBy('customer_id');

        // Combine customer IDs from both collections.
        $customerIds = $visitsByCustomer->keys()
            ->merge($dispatchesByCustomer->keys())
            ->unique()
            ->values();

        // Create one timeline entry per customer.
        $timeline = $customerIds->map(function ($customerId) use (
            $visitsByCustomer,
            $dispatchesByCustomer
        ) {
            $customerVisits = $visitsByCustomer->get(
                $customerId,
                collect()
            );

            $customerDispatches = $dispatchesByCustomer->get(
                $customerId,
                collect()
            );

            // Prefer the visit record when available.
            $visit = $customerVisits->first();

            // Get the first dispatch record.
            $dispatch = $customerDispatches->first();

            $customer = $visit?->customer ?? $dispatch?->customer;

            // Use visit details if a visit exists.
            // Otherwise, use dispatch details.
            $dateTime = $visit
                ? $visit->visit_date
                : $dispatch?->dispatched_at;

            $visitDateTime = Carbon::parse($dateTime)
                ->timezone(config('app.timezone'));

            $dispatchCount = $customerDispatches->count();
            $latitude = $visit ? $visit->latitude : $dispatch?->latitude;
            $longitude = $visit ? $visit->longitude : $dispatch?->longitude;

            return [
                'visit_id' => $visit?->id,
                'dispatch_id' => $dispatch?->id,
                'customer_id' => $customerId,
                'customer_name' => $customer?->shop_name
                    ?: $customer?->name
                    ?: 'Unknown customer',
                'visit_time' => $visitDateTime->format('h:i A'),
                'visit_date' => $visitDateTime->format('Y-m-d H:i:s'),
                'location' => $customer?->area?->name,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'status' => $dispatchCount > 0 ? 'dispatch' : 'visit',
                'dispatches_count' => $dispatchCount,
                'duration_minutes' => null,
            ];
        })
            ->sortBy('visit_date')
            ->values();

        return [
            'status' => true,
            'message' => 'Visit timeline fetched successfully.',
            'result' => [
                'date' => $date,
                'salesman_id' => $salesman->id,
                'salesman_name' => $salesman->user?->name,
                'total_visits' => $timeline->count(),
                'timeline' => $timeline,
            ],
        ];
    }

    public function salesmanVisitReport(Request $request): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $salesman = $user?->salesman;

        if (
            ! $salesman &&
            ($user?->isDirector() || $user?->isAdmin() || $user?->isSuperAdmin()) &&
            $request->filled('salesman_id')
        ) {
            $salesman = Salesman::find($request->integer('salesman_id'));
        }

        if (! $salesman) {
            abort(403, 'This account is not registered as a salesman.');
        }

        $salesmanId = (int) $salesman->id;
        $timezone = $this->resolveDisplayTimezone($user, $salesman);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'customer_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim($filters['search'] ?? '');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        $query = Visit::query()
            ->where('salesman_id', $salesmanId)

            ->when(
                ! empty($filters['customer_id']),
                fn ($q) => $q->where('customer_id', $filters['customer_id'])
            )

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate('visit_date', '>=', $filters['date_from'])
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate('visit_date', '<=', $filters['date_to'])
            )

            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                                ->orWhere('shop_name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            });

        $totalVisits = (clone $query)->count();

        $totalShopsVisited = (clone $query)
            ->distinct('customer_id')
            ->count('customer_id');

        $paginator = $query
            ->with([
                'customer:id,name,shop_name,code,phone,address,area_id',
                'customer.area:id,name',
                'images:id,visit_id,file_path,file_type,description',
                'dispatches:id,visit_id,catalog_id,quantity',
                'dispatches.catalog:id,name,code',
            ])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (Visit $visit) use ($timezone): array {

            $customer = $visit->customer;

            $visitDateTime = $visit->visit_date
                ? Carbon::parse($visit->visit_date, config('app.timezone'))->timezone($timezone)
                : null;

            $photos = $visit->images->map(function ($image): array {

                $url = $image->file_path
                    ? asset('storage/'.$image->file_path)
                    : null;

                return [
                    'id' => (int) $image->id,
                    'file_type' => $image->file_type,
                    'type' => $image->file_type,
                    'file_path' => $image->file_path,
                    'url' => $url,
                    'image' => $url,
                    'description' => $image->description,
                ];

            })->values();

            $dispatches = $visit->dispatches->map(function ($dispatch): array {

                return [
                    'id' => (int) $dispatch->id,
                    'catalog_id' => (int) $dispatch->catalog_id,
                    'catalog_name' => $dispatch->catalog?->name,
                    'catalog_code' => $dispatch->catalog?->code,
                    'quantity' => (int) $dispatch->quantity,
                ];

            })->values();

            return [
                'id' => (int) $visit->id,
                'code' => $visit->code,

                'customer_id' => (int) $visit->customer_id,
                'customer_name' => $customer?->name,
                'shop_name' => $customer?->shop_name ?: $customer?->name,
                'customer_code' => $customer?->code,
                'phone' => $customer?->phone,
                'address' => $customer?->address,
                'area' => $customer?->area?->name,

                'visit_date' => $visitDateTime
                    ? $visitDateTime->format('d M Y')
                    : null,

                'visit_time' => $visitDateTime
                    ? $visitDateTime->format('h:i A')
                    : null,

                'visit_date_formatted' => $visitDateTime
                    ? $visitDateTime->format('d M Y, h:i A')
                    : null,

                // 'visit_date_raw' => $visit->visit_date?->toISOString() ?? ($visitDateTime ? $visitDateTime->toIso8601String() : null),
                // 'visited_at' => $visitDateTime ? $visitDateTime->format('d M Y, h:i A') : null,
                // 'visited_at_raw' => $visit->visit_date?->toISOString() ?? ($visitDateTime ? $visitDateTime->toIso8601String() : null),
                // 'created_at' => $visit->visit_date?->toISOString() ?? $visit->created_at?->toISOString(),
                // 'time' => $visitDateTime ? $visitDateTime->format('h:i A') : null,

                'visit_type' => $visit->visit_type,
                'notes' => $visit->notes,
                'remarks' => $visit->notes,
                'latitude' => $visit->latitude,
                'longitude' => $visit->longitude,

                'photos_count' => $photos->count(),
                'photos' => $photos,
            ];

        })->values();

        return [
            'status' => true,
            'message' => 'Salesman visit history report fetched successfully.',

            'result' => [
                'summary' => [
                    'total_visits' => $totalVisits,
                    'total_shops_visited' => $totalShopsVisited,
                ],

                'data' => $items,

                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => max(1, $paginator->lastPage()),
                ],
            ],
        ];
    }

    private function resolveDisplayTimezone(?User $user = null, ?Salesman $salesman = null): string
    {
        $user = $user ?? auth('api')->user() ?? auth()->user();
        $salesman = $salesman ?? $user?->salesman;

        $tz = $salesman?->country?->settings['timezone']
            ?? $salesman?->branch?->country?->settings['timezone']
            ?? $user?->branch?->country?->settings['timezone']
            ?? $user?->country?->settings['timezone']
            ?? null;

        if ($tz) {
            return $tz;
        }

        return config('app.display_timezone', 'Asia/Kolkata');
    }
}
