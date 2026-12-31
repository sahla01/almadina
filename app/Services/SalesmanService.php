<?php

namespace App\Services;

use App\Contracts\Repositories\SalesmanRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogAllocation;
use App\Models\CatalogDispatch;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\DailyStockOutUpdate;
use App\Models\Notification;
use App\Models\OpeningStock;
use App\Models\Role;
use App\Models\Salesman;
use App\Models\SalesmanCatalogReturn;
use App\Models\SalesmanWeeklyRoute;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use App\Support\BranchAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesmanService
{
    private const AVATAR_MAX_DIMENSION = 500;

    private function countryFilterIsAccessible(int $countryId): bool
    {
        $branchIds = BranchAccess::ids();

        return $branchIds === null || Branch::query()->whereIn('id', $branchIds)->where('country_id', $countryId)->exists();
    }

    public function __construct(
        private SalesmanRepositoryInterface $salesmanRepository,
        private UserRepositoryInterface $userRepository
    ) {}

    public function list(array $params): LengthAwarePaginator
    {
        return $this->salesmanRepository->paginate($params);
    }

    public function stats(): array
    {
        return $this->salesmanRepository->stats();
    }

    public function create(array $data): Salesman
    {
        try {
            return DB::transaction(function () use ($data) {
                $salesmenRole = Role::query()->where('name', 'SalesMen')->first();

                $userData = [
                    'name' => strtoupper($data['name']),
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => Hash::make($data['password']),
                    'role' => 'SalesMen',
                    'role_id' => $salesmenRole?->id,
                    'country_id' => $data['country_id'],
                    'branch_id' => $data['branch_id'],
                    'is_active' => $data['is_active'] ?? true,
                ];

                if (($data['avatar'] ?? null) instanceof UploadedFile) {
                    $userData['avatar_path'] = $this->storeAvatar($data['avatar']);
                }

                $user = $this->userRepository->create($userData);

                $employeeCode = $this->salesmanRepository->generateEmployeeCode();

                $salesman = $this->salesmanRepository->create([
                    'user_id' => $user->id,
                    'employee_code' => $employeeCode,
                    'country_id' => $data['country_id'],
                    'branch_id' => $data['branch_id'],
                    'hire_date' => $data['hire_date'] ?? now()->toDateString(),
                    'target_customers' => $data['target_customers'] ?? 0,
                    'target_catalogs' => $data['target_catalogs'] ?? 0,
                    'target_visits' => $data['target_visits'] ?? 0,
                    'is_active' => $data['is_active'] ?? true,
                ]);

                $this->syncWeeklyRoutes($salesman, $data['weekly_routes'] ?? []);

                $salesman->areas()->sync($data['area_ids'] ?? []);

                return $this->loadSalesmanRelations($salesman);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23000'
                && str_contains($exception->getMessage(), 'salesmen_employee_code_unique')) {
                throw ValidationException::withMessages([
                    'employee_code' => 'Unable to generate a unique employee code. Please try again.',
                ]);
            }

            throw $exception;
        }
    }

    public function update(Salesman $salesman, array $data): Salesman
    {
        return DB::transaction(function () use ($salesman, $data) {
            $userData = [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'country_id' => $data['country_id'],
                'branch_id' => $data['branch_id'],
                'is_active' => $data['is_active'] ?? true,
            ];

            if (! empty($data['password'])) {
                $userData['password'] = Hash::make($data['password']);
            }

            if (($data['avatar'] ?? null) instanceof UploadedFile) {
                $this->deleteAvatar($salesman->user->avatar_path);
                $userData['avatar_path'] = $this->storeAvatar($data['avatar']);
            } elseif (! empty($data['remove_avatar'])) {
                $this->deleteAvatar($salesman->user->avatar_path);
                $userData['avatar_path'] = null;
            }

            $this->userRepository->update($salesman->user, $userData);

            $salesman = $this->salesmanRepository->update($salesman, [
                'country_id' => $data['country_id'],
                'branch_id' => $data['branch_id'],
                'hire_date' => $data['hire_date'] ?? $salesman->hire_date,
                'target_customers' => $data['target_customers'] ?? 0,
                'target_catalogs' => $data['target_catalogs'] ?? 0,
                'target_visits' => $data['target_visits'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]);

            if (array_key_exists('weekly_routes', $data)) {
                $this->syncWeeklyRoutes($salesman, $data['weekly_routes'] ?? []);
            }

            if (array_key_exists('area_ids', $data)) {
                $salesman->areas()->sync($data['area_ids'] ?? []);
            }

            return $this->loadSalesmanRelations($salesman);
        });
    }

    private function loadSalesmanRelations(Salesman $salesman): Salesman
    {
        $relations = ['user', 'country', 'branch', 'weeklyRoutes.route'];

        if (method_exists($salesman, 'areas')) {
            $relations[] = 'areas';
        }

        return $salesman->load($relations);
    }

    /**
     * Replace the salesman's weekly day→route map.
     *
     * @param  array<int|string, int|string|null>  $weeklyRoutes  Keys 1–7 (Mon–Sun) → route id or null
     */
    public function syncWeeklyRoutes(Salesman $salesman, array $weeklyRoutes): Salesman
    {
        $salesman->weeklyRoutes()->delete();

        $rows = [];

        foreach ($weeklyRoutes as $day => $routeId) {
            $dayOfWeek = (int) $day;
            $routeId = $routeId === '' || $routeId === null ? null : (int) $routeId;

            if ($dayOfWeek < 1 || $dayOfWeek > 7 || $routeId === null) {
                continue;
            }

            $rows[] = [
                'salesman_id' => $salesman->id,
                'day_of_week' => $dayOfWeek,
                'route_id' => $routeId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            SalesmanWeeklyRoute::query()->insert($rows);
        }

        return $salesman->load(['weeklyRoutes.route']);
    }

    public function toggleActive(Salesman $salesman): Salesman
    {
        return DB::transaction(function () use ($salesman) {
            $updatedSalesman = $this->salesmanRepository->update($salesman, ['is_active' => ! $salesman->is_active]);
            $this->userRepository->update($salesman->user, ['is_active' => $updatedSalesman->is_active]);

            return $updatedSalesman;
        });
    }

    public function delete(Salesman $salesman): void
    {
        if ($salesman->customers()->exists()) {
            throw new \RuntimeException(
                'This salesman cannot be deleted because customers are assigned to them. Please reassign the customers before deleting the salesman.'
            );
        }

        $hasHistoricalRecords = $salesman->visits()->exists()
            || $salesman->dispatches()->exists()
            || $salesman->allocations()->exists()
            || StockMovement::query()->where('salesman_id', $salesman->id)->exists();

        if ($hasHistoricalRecords) {
            throw new \RuntimeException(
                'This salesman cannot be deleted because historical records exist. Please deactivate the salesman instead.'
            );
        }

        DB::transaction(function () use ($salesman) {
            $user = $salesman->user;

            $this->salesmanRepository->delete($salesman);
            $this->userRepository->delete($user);
        });
    }

    private function storeAvatar(UploadedFile $file): string
    {
        $isPng = $file->getMimeType() === 'image/png';

        $source = match ($file->getMimeType()) {
            'image/png' => imagecreatefrompng($file->getRealPath()),
            'image/webp' => imagecreatefromwebp($file->getRealPath()),
            default => imagecreatefromjpeg($file->getRealPath()),
        };

        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(self::AVATAR_MAX_DIMENSION / $width, self::AVATAR_MAX_DIMENSION / $height, 1);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);

        if ($isPng) {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
        }

        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        $extension = $isPng ? 'png' : 'jpg';
        $path = 'avatars/'.Str::uuid().'.'.$extension;

        Storage::disk('public')->makeDirectory('avatars');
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

    private function deleteAvatar(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function dashboard(User $user): array
    {
        $salesman = $user->salesman;

        if (! $salesman) {
            throw new \Exception('Salesman profile not found.');
        }

        $today = Carbon::today();
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();

        $baseOpeningStock = OpeningStock::query()
            ->where(function ($q) use ($salesman, $user) {
                $q->where('added_by', $user->id)
                    ->orWhere(function ($fallback) use ($salesman) {
                        $fallback->whereNull('added_by')
                            ->whereHas('customer', fn ($cq) => $cq->where('salesman_id', $salesman->id));
                    });
            });

        $todayOpeningStock = (int) (clone $baseOpeningStock)
            ->where(function ($q) use ($today) {
                $q->whereDate('added_at', $today)
                    ->orWhere(fn ($sq) => $sq->whereNull('added_at')->whereDate('created_at', $today));
            })
            ->sum('quantity');

        // Today's Overview
        $todayDispatch = (int) CatalogDispatch::where('salesman_id', $salesman->id)
            ->whereDate('created_at', $today)
            ->sum('quantity') + $todayOpeningStock;

        $totalCustomers = Customer::where('salesman_id', $salesman->id)
            ->where('status', 'active')
            ->count();

        // Monthly Overview
        $monthOpeningStock = (int) (clone $baseOpeningStock)
            ->where(function ($q) use ($monthStart, $monthEnd) {
                $q->whereBetween('added_at', [$monthStart, $monthEnd])
                    ->orWhere(fn ($sq) => $sq->whereNull('added_at')->whereBetween('created_at', [$monthStart, $monthEnd]));
            })
            ->sum('quantity');

        $monthDispatch = (int) CatalogDispatch::where('salesman_id', $salesman->id)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum('quantity') + $monthOpeningStock;

        $newCustomers = Customer::where('salesman_id', $salesman->id)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->count();

        // Previous Month
        $previousMonthStart = Carbon::now()->subMonth()->startOfMonth();
        $previousMonthEnd = Carbon::now()->subMonth()->endOfMonth();

        $previousMonthOpeningStock = (int) (clone $baseOpeningStock)
            ->where(function ($q) use ($previousMonthStart, $previousMonthEnd) {
                $q->whereBetween('added_at', [$previousMonthStart, $previousMonthEnd])
                    ->orWhere(fn ($sq) => $sq->whereNull('added_at')->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd]));
            })
            ->sum('quantity');

        $previousDispatch = (int) CatalogDispatch::where('salesman_id', $salesman->id)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->sum('quantity') + $previousMonthOpeningStock;

        $previousCustomers = Customer::where('salesman_id', $salesman->id)
            ->whereBetween('created_at', [$previousMonthStart, $previousMonthEnd])
            ->count();

        $dispatchGrowth = $previousDispatch > 0
            ? round(
                (($monthDispatch - $previousDispatch) / $previousDispatch) * 100,
                1
            )
            : 100;

        $customerGrowth = $previousCustomers > 0
            ? round(
                (($newCustomers - $previousCustomers) / $previousCustomers) * 100,
                1
            )
            : 100;

        /*
        |--------------------------------------------------------------------------
        | Recent Activities
        |--------------------------------------------------------------------------
        */

        $activities = collect();

        /*
        |--------------------------------------------------------------------------
        | Visits
        |--------------------------------------------------------------------------
        */

        Visit::where('salesman_id', $salesman->id)
            ->with('customer:id,name,shop_name')
            ->latest('created_at')
            ->take(5)
            ->get()
            ->each(function ($visit) use ($activities) {

                $activityDateTime = $visit->created_at
                    ? $visit->created_at->copy()->timezone(config('app.timezone'))
                    : null;

                $activities->push([
                    'title' => 'Visit to '.($visit->customer?->shop_name ?? ''),
                    'subtitle' => $visit->code,

                    // Actual datetime for sorting
                    'datetime' => $activityDateTime,

                    // Display time
                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'visit',
                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | Catalog Dispatch
        |--------------------------------------------------------------------------
        */

        CatalogDispatch::where('salesman_id', $salesman->id)
            ->with('customer:id,name,shop_name')
            ->latest('created_at')
            ->take(5)
            ->get()
            ->each(function ($dispatch) use ($activities) {

                $activityDateTime = $dispatch->created_at
                    ? $dispatch->created_at->copy()->timezone(config('app.timezone'))
                    : null;

                $activities->push([
                    'title' => 'Catalog Dispatch to '.
                        ($dispatch->customer?->shop_name ?? ''),

                    'subtitle' => $dispatch->quantity.' Catalogs',

                    // Actual datetime for sorting
                    'datetime' => $activityDateTime,

                    // Display time
                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'dispatch',
                ]);
            });

        CustomerCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->with(['catalog:id,name', 'customer:id,shop_name,name'])
            ->latest('returned_at')
            ->take(5)
            ->get()
            ->each(function (CustomerCatalogReturn $return) use ($activities): void {
                $date = $return->returned_at?->copy()->timezone(config('app.timezone'));
                $activities->push([
                    'title' => 'Customer Catalog Return from '.($return->customer?->shop_name ?? $return->customer?->name ?? 'Customer'),
                    'subtitle' => $return->quantity.' × '.($return->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => 'return',
                ]);
            });

        CustomerCatalogDamage::query()
            ->where('salesman_id', $salesman->id)
            ->with(['catalog:id,name', 'customer:id,shop_name,name'])
            ->latest('reported_at')
            ->take(5)
            ->get()
            ->each(function (CustomerCatalogDamage $damage) use ($activities): void {
                $date = $damage->reported_at?->copy()->timezone(config('app.timezone'));
                $title = match (true) {
                    $damage->customer_id === null && $damage->type === 'lost' => 'Salesman Catalog Loss',
                    $damage->customer_id === null => 'Salesman Catalog Damage',
                    $damage->type === 'lost' => 'Customer Catalog Loss',
                    default => 'Customer Catalog Damage',
                };
                $activities->push([
                    'title' => $title,
                    'subtitle' => $damage->quantity.' × '.($damage->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => $damage->type,
                ]);
            });

        SalesmanCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->with('catalog:id,name')
            ->latest('returned_at')
            ->take(5)
            ->get()
            ->each(function (SalesmanCatalogReturn $return) use ($activities): void {
                $date = $return->returned_at?->copy()->timezone(config('app.timezone'));
                $activities->push([
                    'title' => 'Salesman Catalog Return',
                    'subtitle' => $return->quantity.' × '.($return->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => 'return',
                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | New Customers
        |--------------------------------------------------------------------------
        */

        Customer::where('salesman_id', $salesman->id)
            ->latest('created_at')
            ->take(5)
            ->get()
            ->each(function ($customer) use ($activities) {

                $activityDateTime = $customer->created_at
                    ? $customer->created_at->copy()->timezone(config('app.timezone'))
                    : null;

                $activities->push([
                    'title' => 'New Customer Added',

                    'subtitle' => $customer->shop_name,

                    // Actual datetime for sorting
                    'datetime' => $activityDateTime,

                    // Display time
                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'customer',
                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | Sort by Actual Datetime
        |--------------------------------------------------------------------------
        */

        $recentActivities = $activities
            ->sortByDesc('datetime')
            ->take(5)
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        $salesmanStock = CatalogAllocation::query()
            ->where('salesman_id', $salesman->id)
            ->where('status', 'active')
            ->get()
            ->sum(function ($allocation) {
                return max(
                    0,
                    (int) $allocation->quantity
                    - (int) $allocation->consumed_quantity
                    - (int) $allocation->returned_quantity
                    - (int) $allocation->damaged_quantity
                );
            });

        return [
            'status' => true,

            'message' => 'Dashboard fetched successfully.',

            'result' => [

                'user' => [
                    'name' => $user->name,
                    'designation' => $user->role,
                    'avatar' => $user->avatar_url,
                ],

                'today_overview' => [
                    'catalog_dispatch' => $todayDispatch,
                    'total_customers' => $totalCustomers,
                    'stock' => $salesmanStock,
                ],

                'overview' => [

                    'catalog_dispatch' => [
                        'value' => $monthDispatch,
                        'growth' => $dispatchGrowth,
                    ],

                    'new_customers' => [
                        'value' => $newCustomers,
                        'growth' => $customerGrowth,
                    ],

                ],

                'recent_activities' => $recentActivities,

                'notification_count' => Notification::where('user_id', $user->id)
                    ->where('is_read', false)
                    ->count(),
            ],
        ];
    }

    public function profile(): array
    {
        $user = auth('api')->user();

        $salesman = $user->salesman;

        $country = null;
        $branch = null;

        if ($salesman) {

            $country = Country::find($salesman->country_id);

            $branch = Branch::find(
                $salesman->branch_id
            );
        }

        return [

            'status' => true,

            'message' => 'Profile fetched successfully.',

            'result' => [

                'user_id' => $user->id,

                'employee_code' => $salesman?->employee_code,

                'name' => strtoupper($user->name),

                'designation' => $user->role,

                'status' => $user->is_active
                    ? 'Active'
                    : 'Inactive',

                'phone' => $user->phone,

                'email' => $user->email,

                'hire_date' => optional(
                    $user->created_at
                )->format('d M Y'),

                'profile_image' => $user->avatar_path
                    ? asset(
                        'storage/'.$user->avatar_path
                    )
                    : null,

                /*
            |--------------------------------------------------------------------------
            | Country
            |--------------------------------------------------------------------------
            */

                'country' => [

                    'id' => $country?->id,

                    'name' => $country?->name,

                    'iso_code' => $country?->code,

                ],

                /*
            |--------------------------------------------------------------------------
            | Branch
            |--------------------------------------------------------------------------
            */

                'branch' => [

                    'id' => $branch?->id,

                    'name' => $branch?->name,

                ],

            ],
        ];
    }

    public function changePassword($request): array
    {
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $user = auth('api')->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return [
                'status' => false,
                'message' => 'Current password is incorrect.',
            ];
        }

        $user->update([
            'password' => Hash::make($request->new_password),
        ]);

        return [
            'status' => true,
            'message' => 'Password changed successfully.',
        ];
    }

   
public function topSalesmen($request): array
{
    $query = Salesman::query()

        ->join(
            'users',
            'users.id',
            '=',
            'salesmen.user_id'
        )

        ->leftJoin(
            'catalog_dispatches',
            'catalog_dispatches.salesman_id',
            '=',
            'salesmen.id'
        )

        ->leftJoin(
            'branches',
            'branches.id',
            '=',
            'salesmen.branch_id'
        )

        ->leftJoin(
            'countries',
            'countries.id',
            '=',
            'branches.country_id'
        );

    BranchAccess::constrain($query, 'salesmen.branch_id');

    /*
    |--------------------------------------------------------------------------
    | Country Filter
    |--------------------------------------------------------------------------
    */

    if (
        $request->filled('country_id') &&
        $this->countryFilterIsAccessible((int) $request->country_id)
    ) {
        $query->where(
            'countries.id',
            $request->country_id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Existing Top Salesmen Dispatch Query
    |--------------------------------------------------------------------------
    */

    $salesmen = $query

        ->selectRaw('
            salesmen.id,
            users.name,
            users.avatar_path,
            salesmen.employee_code,

            countries.id as country_id,
            countries.name as country_name,
            countries.code as iso_code,

            COALESCE(
                SUM(catalog_dispatches.quantity),
                0
            ) as catalogs
        ')

        ->groupBy(
            'salesmen.id',
            'users.name',
            'users.avatar_path',
            'salesmen.employee_code',
            'countries.id',
            'countries.name',
            'countries.code'
        )

        ->orderByDesc('catalogs')

        ->get();


    /*
    |--------------------------------------------------------------------------
    | Current Month Opening Stock
    |--------------------------------------------------------------------------
    */

    $start = now()->copy()->startOfMonth();
    $end = now()->copy()->endOfMonth();

    $allowed = BranchAccess::ids();

    $openingQuery = OpeningStock::query()

        ->where(function ($query) use ($start, $end) {

            $query->whereBetween('added_at', [$start, $end])

                ->orWhere(function ($query) use ($start, $end) {

                    $query->whereNull('added_at')
                        ->whereBetween('created_at', [$start, $end]);

                });

        })

        ->with('customer:id,salesman_id,last_entry_salesman_id');

    $this->applyOpeningBranchScope(
        $openingQuery,
        null,
        $allowed
    );

    $openingsList = $openingQuery->get([
        'id',
        'customer_id',
        'added_by',
        'quantity',
    ]);

    /*
    |--------------------------------------------------------------------------
    | Map Opening Stock Added By User to Salesman
    |--------------------------------------------------------------------------
    */

    $openUserIds = $openingsList
        ->pluck('added_by')
        ->filter()
        ->unique()
        ->values()
        ->all();

    $userSalesmanMap = ! empty($openUserIds)

        ? Salesman::query()
            ->whereIn('user_id', $openUserIds)
            ->pluck('id', 'user_id')
            ->all()

        : [];

    /*
    |--------------------------------------------------------------------------
    | Opening Stock Quantity By Salesman
    |--------------------------------------------------------------------------
    */

    $openingCounts = [];

    foreach ($openingsList as $opening) {

        $salesmanId = (
            $opening->added_by &&
            isset($userSalesmanMap[$opening->added_by])
        )
            ? $userSalesmanMap[$opening->added_by]
            : (
                $opening->customer?->last_entry_salesman_id
                ?: $opening->customer?->salesman_id
            );

        if ($salesmanId) {

            $openingCounts[$salesmanId] =
                ($openingCounts[$salesmanId] ?? 0)
                + (int) $opening->quantity;

        }
    }


    /*
    |--------------------------------------------------------------------------
    | Add Opening Stock to Existing Dispatch Count
    |--------------------------------------------------------------------------
    */

    return [

        'status' => true,

        'message' => 'Top salesmen fetched successfully.',

        'result' => $salesmen

            ->map(function ($salesman) use ($openingCounts) {

                $dispatchCount = (int) $salesman->catalogs;

                $openingCount = (int) (
                    $openingCounts[$salesman->id] ?? 0
                );

                return [

                    'salesman_id' => $salesman->id,

                    'name' => $salesman->name,

                    'image' => $salesman->avatar_path
                        ? asset(
                            'storage/'.$salesman->avatar_path
                        )
                        : null,

                    'employee_code' => $salesman->employee_code,

                    'country_id' => $salesman->country_id,

                    'country' => $salesman->country_name,

                    'iso_code' => $salesman->iso_code,

                    'catalogs' => $dispatchCount + $openingCount,

                ];

            })

            ->sortByDesc('catalogs')
            ->values(),

    ];
}

 protected function applyOpeningBranchScope($query, ?int $branchId, ?array $allowed): void
    {
        if ($branchId !== null) {
            if ($allowed !== null && ! in_array($branchId, $allowed, true)) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($branchId) {
                    $q->whereHas('customer', fn ($cq) => $cq->where('branch_id', $branchId))
                        ->orWhereHas('addedBy', fn ($uq) => $uq->where('branch_id', $branchId))
                        ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->where('branch_id', $branchId));
                });
            }
        } elseif ($allowed !== null) {
            if ($allowed === []) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where(function ($q) use ($allowed) {
                    $q->whereHas('customer', fn ($cq) => $cq->whereIn('branch_id', $allowed))
                        ->orWhereHas('addedBy', fn ($uq) => $uq->whereIn('branch_id', $allowed))
                        ->orWhereHas('addedBy.salesman', fn ($sq) => $sq->whereIn('branch_id', $allowed));
                });
            }
        }
    }


    public function salesmanList($request): array
    {
        $search = trim($request->search ?? '');

        $user = auth('api')->user();

        $branchId = $request->filled('branch_id')
            ? (int) $request->branch_id
            : null;

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        $query = Salesman::query()
            ->with([
                'user:id,name,avatar_path',
                'country:id,name,code',
            ])
            ->where('is_active', true);

        BranchAccess::constrain(
            $query,
            'branch_id',
            $branchId,
            $user
        );

        /*
        |--------------------------------------------------------------------------
        | Country Filter
        |--------------------------------------------------------------------------
        */

        if ($request->filled('country_id') && $this->countryFilterIsAccessible((int) $request->country_id)) {
            $query->where(
                'country_id',
                $request->country_id
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Search
        |--------------------------------------------------------------------------
        */

        if ($search) {

            $query->where(function ($q) use ($search) {

                $q->whereHas('user', function ($user) use ($search) {

                    $user->where(
                        'name',
                        'like',
                        "%{$search}%"
                    );

                })->orWhere(
                    'employee_code',
                    'like',
                    "%{$search}%"
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Pagination
        |--------------------------------------------------------------------------
        */

        $salesmen = $query
            ->orderBy('employee_code')
            ->paginate(
                $request->per_page ?? 10
            );

        /*
        |--------------------------------------------------------------------------
        | Salesman List
        |--------------------------------------------------------------------------
        */

        $salesmen->getCollection()->transform(
            function ($salesman) {

                return [

                    'salesman_id' => $salesman->id,

                    'employee_code' => $salesman->employee_code,

                    'name' => optional(
                        $salesman->user
                    )->name,

                    'image' => optional($salesman->user)->avatar_path
                        ? asset('storage/'.optional($salesman->user)->avatar_path)
                        : null,

                    'status' => $salesman->is_active
                        ? 'Active'
                        : 'Inactive',

                    'country_id' => $salesman->country_id,

                    'country' => optional(
                        $salesman->country
                    )->name,

                    'iso_code' => optional(
                        $salesman->country
                    )->code,

                    'customer_count' => Customer::where(
                        'salesman_id',
                        $salesman->id
                    )->count(),

                ];
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return [

            'status' => true,

            'message' => 'Salesman list fetched successfully.',

            'result' => [

                /*
                |--------------------------------------------------------------------------
                | Summary
                |--------------------------------------------------------------------------
                */

                'summary' => [

                    'total_salesmen' => (clone $query)->count(),

                ],

                /*
            |--------------------------------------------------------------------------
            | Countries
            |--------------------------------------------------------------------------
            */

                'countries' => Country::query()
                    ->select(
                        'id',
                        'name',
                        'code'
                    )
                    ->where(
                        'is_active',
                        true
                    )
                    ->whereHas('branches', function ($branchQuery) {
                        BranchAccess::constrain($branchQuery, 'id');
                    })

                    ->orderBy('name')
                    ->get()
                    ->map(function ($country) {

                        return [

                            'id' => $country->id,

                            'name' => $country->name,

                            'iso_code' => $country->code,

                        ];
                    })
                    ->values(),

                /*
            |--------------------------------------------------------------------------
            | Pagination
            |--------------------------------------------------------------------------
            */

                'current_page' => $salesmen->currentPage(),

                'last_page' => $salesmen->lastPage(),

                'per_page' => $salesmen->perPage(),

                'total' => $salesmen->total(),

                /*
            |--------------------------------------------------------------------------
            | Salesmen
            |--------------------------------------------------------------------------
            */

                'salesmen' => $salesmen->items(),

            ],

        ];
    }

    public function salesmanDetails(Request $request, $id): array
    {
        // Validate selected date. Default to today.
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();

        $salesmanQuery = Salesman::query();

        BranchAccess::constrain($salesmanQuery);

        $salesman = $salesmanQuery->with([
            'user',
            'country',
            'branch',
        ])->find($id);

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman not found.',
                'result' => [],
            ];
        }

        $type = $request->input('type', 'all');

        /*
        |--------------------------------------------------------------------------
        | Date-wise Summary
        |--------------------------------------------------------------------------
        */

        // 1. Catalog Dispatch
        $dispatchQuantity = (int) CatalogDispatch::query()
            ->where('salesman_id', $salesman->id)
            ->whereDate('dispatched_at', $date)
            ->sum('quantity');

        // 2. Opening Stock
        // Same logic used in the existing dashboard.
        $baseOpeningStock = OpeningStock::query()
            ->where(function ($q) use ($salesman) {
                $q->where('added_by', $salesman->user_id)
                    ->orWhere(function ($fallback) use ($salesman) {
                        $fallback->whereNull('added_by')
                            ->whereHas('customer', function ($cq) use ($salesman) {
                                $cq->where('salesman_id', $salesman->id);
                            });
                    });
            });

        $openingStockQuantity = (int) (clone $baseOpeningStock)
            ->where(function ($q) use ($date) {
                $q->whereDate('added_at', $date)
                    ->orWhere(function ($sq) use ($date) {
                        $sq->whereNull('added_at')
                            ->whereDate('created_at', $date);
                    });
            })
            ->sum('quantity');

        // 3. Customer Catalog Returns
        $customerReturnQuantity = (int) CustomerCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->whereDate('returned_at', $date)
            ->sum('quantity');

        // 4. Salesman Catalog Returns
        $salesmanReturnQuantity = (int) SalesmanCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->whereDate('returned_at', $date)
            ->sum('quantity');

        // 5. Total dispatched and opened catalog quantity, excluding returns.
        $catalogDispatch = $dispatchQuantity + $openingStockQuantity;

        // 6. Customer Visits
        $customerVisits = Visit::query()
            ->where('salesman_id', $salesman->id)
            ->whereDate('visit_date', $date)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Visit Activities
        |--------------------------------------------------------------------------
        */

        $visitActivities = collect();

        if ($type == 'all' || $type == 'visit') {

            $visitActivities = Visit::query()
                ->where('salesman_id', $salesman->id)
                ->whereDate('visit_date', $date)
                ->with('customer:id,name,code,shop_name')
                ->latest('visit_date')
                ->get()
                ->map(function ($visit) {

                    return [
                        'type' => 'visit',

                        'catalog_name' => optional($visit->catalog)->name,

                        'customer_name' => optional($visit->customer)->name,

                        'shop_name' => optional($visit->customer)->shop_name,

                        'customer_code' => optional($visit->customer)->code,

                        'quantity' => null,

                        'date' => $visit->visit_date,
                    ];
                });
        }

        /*
        |--------------------------------------------------------------------------
        | Dispatch Activities
        |--------------------------------------------------------------------------
        */

        $dispatchActivities = collect();

        if ($type == 'all' || $type == 'dispatch') {

            $dispatchActivities = CatalogDispatch::query()
                ->where('salesman_id', $salesman->id)
                ->whereDate('dispatched_at', $date)
                ->with([
                    'customer:id,name,code,shop_name',
                    'catalog:id,name,code',
                ])
                ->latest('dispatched_at')
                ->get()
                ->map(function ($dispatch) {

                    return [
                        'type' => 'dispatch',

                        'customer_name' => optional($dispatch->customer)->name,

                        'shop_name' => optional($dispatch->customer)->shop_name,

                        'customer_code' => optional($dispatch->customer)->code,

                        'catalog_id' => $dispatch->catalog_id,

                        'catalog_name' => optional($dispatch->catalog)->name,

                        'catalog_code' => optional($dispatch->catalog)->code,

                        'quantity' => $dispatch->quantity,

                        'date' => $dispatch->dispatched_at,
                    ];
                });
        }

        /*
        |--------------------------------------------------------------------------
        | Merge Activities
        |--------------------------------------------------------------------------
        */

        $activities = $visitActivities
            ->toBase()
            ->merge($dispatchActivities->toBase())
            ->sortByDesc('date')
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return [

            'status' => true,

            'message' => 'Salesman details fetched successfully.',

            'result' => [

                'selected_date' => $date,

                'salesman' => [

                    'salesman_id' => $salesman->id,

                    'employee_code' => $salesman->employee_code,

                    'name' => optional($salesman->user)->name,

                    'status' => $salesman->is_active
                        ? 'Active'
                        : 'Inactive',

                    'country' => optional($salesman->country)->name,

                    'branch' => optional($salesman->branch)->name,

                    'customer_visits' => $customerVisits,

                    'catalog_dispatches' => $catalogDispatch,

                    'dispatch_quantity' => $dispatchQuantity,

                    'opening_stock_quantity' => $openingStockQuantity,

                    'customer_return_quantity' => $customerReturnQuantity,

                    'salesman_return_quantity' => $salesmanReturnQuantity,

                    'iso_code' => optional($salesman->country)->code,

                ],

                'contact_information' => [

                    'phone' => optional($salesman->user)->phone,

                    'email' => optional($salesman->user)->email,

                    'address' => optional($salesman->branch)->address,

                    'hire_date' => optional($salesman->hire_date)
                        ? $salesman->hire_date->format('d M Y')
                        : null,

                ],

                'activity_history' => $activities,

            ],

        ];
    }

    public function salesmanCustomers(Request $request, mixed $id): array
    {
        if (empty($id)) {
            return [
                'status' => false,
                'message' => 'Salesman ID is required.',
                'result' => [],
            ];
        }

        $salesmanQuery = Salesman::query();
        BranchAccess::constrain($salesmanQuery);

        $salesman = (clone $salesmanQuery)
            ->with([
                'user:id,name,avatar_path,email,phone',
                'country:id,name,code',
                'branch:id,name,country_id',
            ])
            ->find($id);

        if (! $salesman) {
            $salesman = (clone $salesmanQuery)
                ->with([
                    'user:id,name,avatar_path,email,phone',
                    'country:id,name,code',
                    'branch:id,name,country_id',
                ])
                ->where(function ($q) use ($id) {
                    $q->where('employee_code', $id)
                        ->orWhere('user_id', $id);
                })
                ->first();
        }

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman not found.',
                'result' => [],
            ];
        }

        $assignedAreaIds = $salesman->areas()->pluck('areas.id')->map(fn ($id) => (int) $id)->all();

        $query = Customer::query();

        BranchAccess::constrain($query);

        // Status filter (optional: active, inactive, all)
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Search filter
        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('shop_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhereHas('area', function ($areaQuery) use ($search) {
                        $areaQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // Area filter
        if ($request->filled('area_id')) {
            $query->where('area_id', $request->integer('area_id'));
        } elseif ($assignedAreaIds !== []) {
            $query->where(function ($q) use ($salesman, $assignedAreaIds) {
                $q->whereIn('area_id', $assignedAreaIds)
                    ->orWhere('salesman_id', $salesman->id);
            });
        } else {
            $query->where('salesman_id', $salesman->id);
        }

        // Route filter
        if ($request->filled('route_id')) {
            $query->where('route_id', $request->integer('route_id'));
        }

        // Group filter
        if ($request->filled('customer_group_id')) {
            $query->where('customer_group_id', $request->integer('customer_group_id'));
        }

        $perPage = max(1, min((int) $request->input('per_page', 10), 100));

        $customers = $query
            ->with([
                'area:id,name',
                'route:id,name',
                'customerGroup:id,name',
                'branch:id,name,country_id',
                'branch.country:id,name,code',
                'visits' => function ($q) {
                    $q->latest('visit_date');
                },
                'dispatches' => function ($q) {
                    $q->latest('dispatched_at');
                },
            ])
            ->orderBy('name')
            ->paginate($perPage);

        $customers->getCollection()->transform(function ($customer) {
            $lastVisit = $customer->visits->first();
            $lastDispatch = $customer->dispatches->first();

            return [
                'customer_id' => $customer->id,
                'id' => $customer->id,
                'customer_code' => $customer->code,
                'code' => $customer->code,
                'customer_name' => $customer->name,
                'name' => $customer->name,
                'shop_name' => strtoupper($customer->shop_name ?? ''),
                'contact_person' => $customer->contact_person,
                'phone' => $customer->phone,
                'alternate_phone' => $customer->alternate_phone,
                'email' => $customer->email,
                'vat_number' => $customer->vat_number,
                'address' => $customer->address,
                'city' => $customer->city,
                'state' => $customer->state,
                'postal_code' => $customer->postal_code,
                'customer_type' => $customer->customer_type,
                'area_id' => $customer->area_id,
                'area' => optional($customer->area)->name,
                'route_id' => $customer->route_id,
                'route' => optional($customer->route)->name,
                'customer_group_id' => $customer->customer_group_id,
                'customer_group' => optional($customer->customerGroup)->name,
                'group' => optional($customer->customerGroup)->name,
                'image_url' => $customer->image_url,
                'status' => ucfirst($customer->status),
                'latitude' => $customer->latitude !== null ? (float) $customer->latitude : null,
                'longitude' => $customer->longitude !== null ? (float) $customer->longitude : null,
                'last_visit' => $lastVisit
                    ? Carbon::parse($lastVisit->visit_date)->diffForHumans()
                    : null,
                'last_visit_date' => $lastVisit?->visit_date
                    ? Carbon::parse($lastVisit->visit_date)->toDateString()
                    : null,
                'last_dispatch' => $lastDispatch
                    ? Carbon::parse($lastDispatch->dispatched_at)->diffForHumans()
                    : null,
                'last_dispatch_date' => $lastDispatch?->dispatched_at
                    ? Carbon::parse($lastDispatch->dispatched_at)->toDateString()
                    : null,
                'branch' => [
                    'id' => optional($customer->branch)->id,
                    'name' => optional($customer->branch)->name,
                    'country_id' => optional($customer->branch?->country)->id,
                    'country' => optional($customer->branch?->country)->name,
                    'code' => optional($customer->branch?->country)->code,
                ],
            ];
        });

        $totalCustomers = Customer::where('salesman_id', $salesman->id)->count();
        $activeCustomers = Customer::where('salesman_id', $salesman->id)->where('status', 'active')->count();
        $inactiveCustomers = Customer::where('salesman_id', $salesman->id)->where('status', '!=', 'active')->count();

        return [
            'status' => true,
            'message' => 'Salesman customers fetched successfully.',
            'result' => [
                'salesman' => [
                    'salesman_id' => $salesman->id,
                    'employee_code' => $salesman->employee_code,
                    'name' => optional($salesman->user)->name,
                    'image' => optional($salesman->user)->avatar_path
                        ? asset('storage/'.optional($salesman->user)->avatar_path)
                        : null,
                    'status' => $salesman->is_active ? 'Active' : 'Inactive',
                    'branch' => optional($salesman->branch)->name,
                    'branch_id' => $salesman->branch_id,
                    'country' => optional($salesman->country)->name,
                    'country_id' => $salesman->country_id,
                    'iso_code' => optional($salesman->country)->code,
                    'total_customers' => $totalCustomers,
                ],
                'summary' => [
                    'total_customers' => $totalCustomers,
                    'active_customers' => $activeCustomers,
                    'inactive_customers' => $inactiveCustomers,
                ],
                'current_page' => $customers->currentPage(),
                'last_page' => $customers->lastPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'customers' => $customers->items(),
                'data' => $customers->items(),
            ],
        ];
    }

    public function recentActivities(User $user): array
    {
        $salesman = $user->salesman;

        if (! $salesman) {
            throw new \Exception('Salesman profile not found.');
        }

        $activities = collect();

        /*
        |--------------------------------------------------------------------------
        | Pagination
        |--------------------------------------------------------------------------
        */

        $perPage = (int) request()->get('per_page', 10);
        $page = (int) request()->get('page', 1);

        // Prevent invalid values
        $perPage = max(1, min($perPage, 100));
        $page = max(1, $page);

        /*
        |--------------------------------------------------------------------------
        | Visits
        |--------------------------------------------------------------------------
        */

        Visit::where('salesman_id', $salesman->id)
            ->with('customer:id,name,shop_name')
            ->latest('created_at')
            ->get()
            ->each(function ($visit) use ($activities) {

                $activityDateTime = $visit->created_at
                    ? $visit->created_at
                        ->copy()
                        ->timezone(config('app.timezone'))
                    : null;

                $activities->push([

                    'id' => $visit->id,

                    'title' => 'Visit to '.
                        ($visit->customer?->shop_name ?? ''),

                    'subtitle' => $visit->code,

                    'datetime' => $activityDateTime,

                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'visit',

                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | Catalog Dispatch
        |--------------------------------------------------------------------------
        */

        CatalogDispatch::where('salesman_id', $salesman->id)
            ->with('customer:id,name,shop_name')
            ->latest('created_at')
            ->get()
            ->each(function ($dispatch) use ($activities) {

                $activityDateTime = $dispatch->created_at
                    ? $dispatch->created_at
                        ->copy()
                        ->timezone(config('app.timezone'))
                    : null;

                $activities->push([

                    'id' => $dispatch->id,

                    'title' => 'Catalog Dispatch to '.
                        ($dispatch->customer?->shop_name ?? ''),

                    'subtitle' => $dispatch->quantity.' Catalogs',

                    'datetime' => $activityDateTime,

                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'dispatch',

                ]);
            });

        CustomerCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->with(['catalog:id,name', 'customer:id,shop_name,name'])
            ->latest('returned_at')
            ->get()
            ->each(function (CustomerCatalogReturn $return) use ($activities): void {
                $date = $return->returned_at?->copy()->timezone(config('app.timezone'));
                $activities->push([
                    'id' => $return->id,
                    'title' => 'Customer Catalog Return from '.($return->customer?->shop_name ?? $return->customer?->name ?? 'Customer'),
                    'subtitle' => $return->quantity.' × '.($return->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => 'return',
                ]);
            });

        CustomerCatalogDamage::query()
            ->where('salesman_id', $salesman->id)
            ->with(['catalog:id,name', 'customer:id,shop_name,name'])
            ->latest('reported_at')
            ->get()
            ->each(function (CustomerCatalogDamage $damage) use ($activities): void {
                $date = $damage->reported_at?->copy()->timezone(config('app.timezone'));
                $title = match (true) {
                    $damage->customer_id === null && $damage->type === 'lost' => 'Salesman Catalog Loss',
                    $damage->customer_id === null => 'Salesman Catalog Damage',
                    $damage->type === 'lost' => 'Customer Catalog Loss',
                    default => 'Customer Catalog Damage',
                };
                $activities->push([
                    'id' => $damage->id,
                    'title' => $title,
                    'subtitle' => $damage->quantity.' × '.($damage->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => $damage->type,
                ]);
            });

        SalesmanCatalogReturn::query()
            ->where('salesman_id', $salesman->id)
            ->with('catalog:id,name')
            ->latest('returned_at')
            ->get()
            ->each(function (SalesmanCatalogReturn $return) use ($activities): void {
                $date = $return->returned_at?->copy()->timezone(config('app.timezone'));
                $activities->push([
                    'id' => $return->id,
                    'title' => 'Salesman Catalog Return',
                    'subtitle' => $return->quantity.' × '.($return->catalog?->name ?? 'Catalog'),
                    'datetime' => $date,
                    'time' => $date?->format('d M Y • h:i A'),
                    'type' => 'return',
                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | New Customers
        |--------------------------------------------------------------------------
        */

        Customer::where('salesman_id', $salesman->id)
            ->latest('created_at')
            ->get()
            ->each(function ($customer) use ($activities) {

                $activityDateTime = $customer->created_at
                    ? $customer->created_at
                        ->copy()
                        ->timezone(config('app.timezone'))
                    : null;

                $activities->push([

                    'id' => $customer->id,

                    'title' => 'New Customer Added',

                    'subtitle' => $customer->shop_name,

                    'datetime' => $activityDateTime,

                    'time' => $activityDateTime
                        ? $activityDateTime->format('d M Y • h:i A')
                        : null,

                    'type' => 'customer',

                ]);
            });

        /*
        |--------------------------------------------------------------------------
        | Sort All Activities
        |--------------------------------------------------------------------------
        */

        $activities = $activities
            ->sortByDesc('datetime')
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Total
        |--------------------------------------------------------------------------
        */

        $total = $activities->count();

        /*
        |--------------------------------------------------------------------------
        | Pagination
        |--------------------------------------------------------------------------
        */

        $paginatedActivities = $activities
            ->slice(($page - 1) * $perPage, $perPage)
            ->values();

        $lastPage = $total > 0
            ? (int) ceil($total / $perPage)
            : 1;

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return [

            'status' => true,

            'message' => 'Recent activities fetched successfully.',

            'result' => [

                'current_page' => $page,

                'data' => $paginatedActivities,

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

    public function stockDetails(User $user): array
    {
        $salesman = $user->salesman;

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman profile not found.',
                'result' => [],
            ];
        }

        $products = CatalogAllocation::query()
            ->where('salesman_id', $salesman->id)
            ->where('status', 'active')
            ->with('catalog:id,name,code,image_path')
            ->get()
            ->groupBy('catalog_id')
            ->map(function ($allocations) {

                $availableStock = $allocations->sum(function ($allocation) {
                    return max(
                        0,
                        (int) $allocation->quantity
                        - (int) $allocation->consumed_quantity
                        - (int) $allocation->returned_quantity
                        - (int) $allocation->damaged_quantity
                    );
                });

                $catalog = $allocations->first()?->catalog;

                return [
                    'catalog_id' => $catalog?->id,
                    'catalog' => $catalog?->name,
                    'catalog_code' => $catalog?->code,
                    'catalog_image' => $catalog?->image_path
                        ? asset('storage/'.$catalog->image_path)
                        : null,
                    'available_stock' => $availableStock,
                    'allocations' => $allocations
                        ->map(fn (CatalogAllocation $allocation): array => [
                            'catalog_allocation_id' => $allocation->id,
                            'catalog_batch_id' => $allocation->catalog_batch_id,
                            'available_stock' => max(
                                0,
                                (int) $allocation->quantity
                                    - (int) $allocation->consumed_quantity
                                    - (int) $allocation->returned_quantity
                                    - (int) $allocation->damaged_quantity
                            ),
                        ])
                        ->values(),
                ];
            })
            // Only catalogs having available stock greater than zero
            ->filter(fn ($product) => $product['available_stock'] > 0)
            ->sortBy('catalog')
            ->values();

        $totalStock = (int) $products->sum('available_stock');

        return [
            'status' => true,
            'message' => 'Stock details fetched successfully.',
            'result' => [
                'total_stock' => $totalStock,
                'products' => $products,
            ],
        ];
    }

    public function salesmanRemainingStock(int $salesmanId): array
    {
        // Get salesman with branch access restriction
        $salesmanQuery = Salesman::query();

        BranchAccess::constrain($salesmanQuery);

        $salesman = $salesmanQuery
            ->with('user')
            ->find($salesmanId);

        if (! $salesman) {
            return [
                'status' => false,
                'message' => 'Salesman not found',
            ];
        }

        // Get active allocations of the salesman
        $allocations = CatalogAllocation::query()
            ->with('catalog')
            ->where('salesman_id', $salesman->id)
            ->where('status', 'active')
            ->get();

        // Group allocations catalog-wise
        $catalogStocks = $allocations
            ->groupBy('catalog_id')
            ->map(function ($items, $catalogId) {

                $firstAllocation = $items->first();
                $catalog = $firstAllocation->catalog;

                $remainingQuantity = (int) $items->sum(function ($allocation) {
                    return max(
                        0,
                        (int) $allocation->quantity
                        - (int) $allocation->consumed_quantity
                        - (int) $allocation->returned_quantity
                        - (int) $allocation->damaged_quantity
                    );
                });

                return [
                    'catalog_id' => (int) $catalogId,
                    'catalog_name' => $catalog->name ?? null,
                    'catalog_image' => $catalog->image
                        ? asset('storage/'.$catalog->image)
                        : null,
                    'remaining_quantity' => $remainingQuantity,
                ];
            })
    // Hide catalogs with zero remaining stock
            ->filter(fn ($catalog) => $catalog['remaining_quantity'] > 0)
            ->values();

        // Total remaining stock
        $totalRemaining = (int) $catalogStocks->sum('remaining_quantity');

        return [
            'status' => true,
            'result' => [
                'salesman' => [
                    'salesman_id' => $salesman->id,
                    'name' => $salesman->user->name ?? null,
                ],

                'summary' => [
                    'total_remaining' => $totalRemaining,
                    'catalog_count' => $catalogStocks->count(),
                ],

                'catalogs' => $catalogStocks->toArray(),
            ],
        ];
    }

    // public function salesmanTodayStockOuts(int $salesmanId): array
    // {
    //     $salesman = User::find($salesmanId);

    //     if (! $salesman) {
    //         return [
    //             'status' => 404,
    //             'response' => [
    //                 'success' => false,
    //                 'message' => 'Salesman not found.',
    //             ],
    //         ];
    //     }

    //     // $branchId = $salesman->branch_id;
    //     $branchId = $salesman->branch_id;

    //     $branch = Branch::find($branchId);
    //     // dd($branch?->name);

    //     if (! $branchId) {
    //         return [
    //             'status' => 422,
    //             'response' => [
    //                 'success' => false,
    //                 'message' => 'No branch is assigned to this salesman.',
    //             ],
    //         ];
    //     }

    //     $today = Carbon::today()->toDateString();

    //     // Get all active catalogs.
    //     $catalogs = Catalog::query()
    //         ->where('status', 'active')
    //         ->orderBy('name')
    //         ->get();

    //     // Get all updates for this branch dated today or earlier.
    //     // The first update per catalog will be its latest applicable update.
    //     $latestUpdates = DailyStockOutUpdate::query()
    //         ->where('branch_id', $branchId)
    //         ->whereDate('update_date', '<=', $today)
    //         ->orderByDesc('update_date')
    //         ->orderByDesc('updated_at')
    //         ->orderByDesc('id')
    //         ->get()
    //         ->groupBy('catalog_id')
    //         ->map(fn ($updates) => $updates->first());

    //     // Prepare stock-out information for every active catalog.
    //     $results = $catalogs->map(function ($catalog) use (
    //         $latestUpdates,
    //         $today,
    //         $branchId,
    //         $branch
    //     ) {
    //         $update = $latestUpdates->get($catalog->id);

    //         $codes = $update?->out_of_stock_codes ?? [];

    //         if (is_string($codes)) {
    //             $decoded = json_decode($codes, true);
    //             $codes = is_array($decoded) ? $decoded : [];
    //         }

    //         if (! is_array($codes)) {
    //             $codes = [];
    //         }

    //         $codes = array_values(array_unique(array_map(
    //             'strval',
    //             $codes
    //         )));

    //         $updateDate = $update?->update_date;

    //         $updateDate = $updateDate
    //             ? Carbon::parse($updateDate)->toDateString()
    //             : null;

    //         $updatedToday = $updateDate === $today;

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'total_colour_count' => (int) (
    //                 $catalog->total_colour_count ?? 0
    //             ),
    //             'out_of_stock_codes' => $codes,
    //             'out_of_stock_count' => count($codes),
    //             'update_date' => $updateDate,
    //             'updated_today' => $updatedToday,
    //             'branch_id' => $branchId,
    //             'branch_name' => $branch?->name,
    //             'notes' => $update?->notes,
    //             'published_at' => $update?->published_at
    //                 ? Carbon::parse($update->published_at)
    //                     ->toDateTimeString()
    //                 : null,
    //         ];
    //     });

    //     // Include only catalogs that currently have stock-out codes.
    //     $stockOuts = $results
    //         ->filter(
    //             fn ($catalog) => $catalog['out_of_stock_count'] > 0
    //         )
    //         ->values();

    //     return [
    //         'status' => 200,
    //         'response' => [
    //             'success' => true,
    //             'message' => 'Salesman branch stock-outs retrieved successfully.',
    //             'date' => $today,

    //             'salesman' => [
    //                 'salesman_id' => $salesman->id,
    //                 'branch_id' => $branchId,
    //             ],

    //             'summary' => [
    //                 'total_active_catalogs' => $catalogs->count(),

    //                 'catalogs_with_stockouts' => $stockOuts->count(),

    //                 'catalogs_updated_today' => $results
    //                     ->where('updated_today', true)
    //                     ->count(),

    //                 'catalogs_using_previous_updates' => $results
    //                     ->filter(
    //                         fn ($catalog) => $catalog['update_date'] !== null
    //                             && ! $catalog['updated_today']
    //                     )
    //                     ->count(),
    //             ],

    //             'data' => $stockOuts,
    //         ],
    //     ];
    // }
    public function salesmanTodayStockOuts(int $salesmanId): array
    {
        $salesman = User::find($salesmanId);

        if (! $salesman) {
            return [
                'status' => 404,
                'response' => [
                    'success' => false,
                    'message' => 'Salesman not found.',
                ],
            ];
        }

        // $branchId = $salesman->branch_id;
        $branchId = $salesman->branch_id;

        $branch = Branch::find($branchId);
        // dd($branch?->name);

        if (! $branchId) {
            return [
                'status' => 422,
                'response' => [
                    'success' => false,
                    'message' => 'No branch is assigned to this salesman.',
                ],
            ];
        }

        $today = Carbon::today()->toDateString();

        // Get all active catalogs.
        $catalogs = Catalog::query()
            ->with('colours:id,catalog_id,colour_code')
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        // Get all updates for this branch dated today or earlier.
        // The first update per catalog will be its latest applicable update.
        $latestUpdates = DailyStockOutUpdate::query()
            ->where('branch_id', $branchId)
            ->whereDate('update_date', '<=', $today)
            ->orderByDesc('update_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('catalog_id')
            ->map(fn ($updates) => $updates->first());

        // Prepare stock-out information for every active catalog.
        $results = $catalogs->map(function ($catalog) use (
            $latestUpdates,
            $today,
            $branchId,
            $branch
        ) {
            $update = $latestUpdates->get($catalog->id);

            $codes = $update?->out_of_stock_codes ?? [];

            if (is_string($codes)) {
                $decoded = json_decode($codes, true);
                $codes = is_array($decoded) ? $decoded : [];
            }

            if (! is_array($codes)) {
                $codes = [];
            }

            $codes = array_values(array_unique(array_map(
                'strval',
                $codes
            )));

            $updateDate = $update?->update_date;

            $updateDate = $updateDate
                ? Carbon::parse($updateDate)->toDateString()
                : null;

            $updatedToday = $updateDate === $today;

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'colour_code_type' => $catalog->colour_code_type ?? 'numeric',
                'total_colour_count' => count($catalog->colourCodes()),
                'out_of_stock_codes' => $codes,
                'out_of_stock_count' => count($codes),
                'update_date' => $updateDate,
                'updated_today' => $updatedToday,
                'branch_id' => $branchId,
                'branch_name' => $branch?->name,
                'notes' => $update?->notes,
                'published_at' => $update?->published_at?->toISOString(),
            ];
        });

        // Include only catalogs that currently have stock-out codes.
        $stockOuts = $results
            ->filter(
                fn ($catalog) => $catalog['out_of_stock_count'] > 0
            )
            ->values();

        return [
            'status' => 200,
            'response' => [
                'success' => true,
                'message' => 'Salesman branch stock-outs retrieved successfully.',
                'date' => $today,

                'salesman' => [
                    'salesman_id' => $salesman->id,
                    'branch_id' => $branchId,
                ],

                'summary' => [
                    'total_active_catalogs' => $catalogs->count(),

                    'catalogs_with_stockouts' => $stockOuts->count(),

                    'catalogs_updated_today' => $results
                        ->where('updated_today', true)
                        ->count(),

                    'catalogs_using_previous_updates' => $results
                        ->filter(
                            fn ($catalog) => $catalog['update_date'] !== null
                                && ! $catalog['updated_today']
                        )
                        ->count(),
                ],

                'data' => $stockOuts,
            ],
        ];
    }

    public function salesmanDispatchReport(Request $request): array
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

        $timezone = $this->resolveDispatchReportTimezone($user, $salesman);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'area_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim($filters['search'] ?? '');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));

        /*
        |--------------------------------------------------------------------------
        | Customer Query
        |--------------------------------------------------------------------------
        */

        $customerQuery = Customer::query()
            ->accessibleBySalesman($salesman)
            ->whereHas('dispatches', function ($dq) use ($filters) {

                $dq->where('quantity', '>', 0)

                    ->when(
                        ! empty($filters['date_from']),
                        fn ($query) => $query->whereDate(
                            'dispatched_at',
                            '>=',
                            $filters['date_from']
                        )
                    )

                    ->when(
                        ! empty($filters['date_to']),
                        fn ($query) => $query->whereDate(
                            'dispatched_at',
                            '<=',
                            $filters['date_to']
                        )
                    );
            })
            ->when(
                ! empty($filters['area_id']),
                fn ($q) => $q->where('area_id', $filters['area_id'])
            )
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('shop_name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            });

        $paginator = $customerQuery
            ->with('area:id,name')
            ->orderBy('shop_name')
            ->orderBy('name')
            ->paginate($perPage, ['*'], 'page', $page);

        $customerIds = $paginator->getCollection()
            ->pluck('id')
            ->filter()
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Dispatches by Customer and Catalog
        |--------------------------------------------------------------------------
        */

        $dispatches = CatalogDispatch::query()
            ->whereIn('customer_id', $customerIds)

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate(
                    'dispatched_at',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate(
                    'dispatched_at',
                    '<=',
                    $filters['date_to']
                )
            )

            ->selectRaw('customer_id, catalog_id, SUM(quantity) as total_dispatched')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Opening Stocks by Customer and Catalog
        |--------------------------------------------------------------------------
        */

        $openingStocks = OpeningStock::query()
            ->whereIn('customer_id', $customerIds)

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereRaw(
                    'DATE(COALESCE(added_at, created_at)) >= ?',
                    [$filters['date_from']]
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereRaw(
                    'DATE(COALESCE(added_at, created_at)) <= ?',
                    [$filters['date_to']]
                )
            )

            ->selectRaw('customer_id, catalog_id, SUM(quantity) as total_opening')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Customer Returns by Customer and Catalog
        |--------------------------------------------------------------------------
        */

        $returns = CustomerCatalogReturn::query()
            ->whereIn('customer_id', $customerIds)

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate(
                    'returned_at',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate(
                    'returned_at',
                    '<=',
                    $filters['date_to']
                )
            )

            ->selectRaw('customer_id, catalog_id, SUM(quantity) as total_returned')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Customer Damages / Losses by Customer and Catalog
        |--------------------------------------------------------------------------
        */

        $damages = CustomerCatalogDamage::query()
            ->whereIn('customer_id', $customerIds)
            ->whereNotNull('customer_id')

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate(
                    'reported_at',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate(
                    'reported_at',
                    '<=',
                    $filters['date_to']
                )
            )

            ->selectRaw('customer_id, catalog_id, SUM(quantity) as total_damaged')
            ->groupBy('customer_id', 'catalog_id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | Dispatch Meta: Count and Last Dispatch Date
        |--------------------------------------------------------------------------
        */

        $dispatchMeta = CatalogDispatch::query()
            ->whereIn('customer_id', $customerIds)

            ->when(
                ! empty($filters['date_from']),
                fn ($q) => $q->whereDate(
                    'dispatched_at',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($q) => $q->whereDate(
                    'dispatched_at',
                    '<=',
                    $filters['date_to']
                )
            )

            ->selectRaw(
                'customer_id, COUNT(*) as dispatches_count, MAX(dispatched_at) as last_dispatched_at'
            )
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        /*
        |--------------------------------------------------------------------------
        | Group Data by Customer
        |--------------------------------------------------------------------------
        */

        $dispatchesByCustomer = $dispatches->groupBy('customer_id');
        $openingByCustomer = $openingStocks->groupBy('customer_id');
        $returnsByCustomer = $returns->groupBy('customer_id');
        $damagesByCustomer = $damages->groupBy('customer_id');

        /*
        |--------------------------------------------------------------------------
        | Build Customer Report
        |--------------------------------------------------------------------------
        */

        $items = $paginator->getCollection()->map(function (Customer $customer) use (
            $dispatchesByCustomer,
            $openingByCustomer,
            $returnsByCustomer,
            $damagesByCustomer,
            $dispatchMeta,
            $timezone
        ): array {

            $customerId = $customer->id;

            $custDispatches = ($dispatchesByCustomer->get($customerId) ?? collect())
                ->keyBy('catalog_id');

            $custOpenings = ($openingByCustomer->get($customerId) ?? collect())
                ->keyBy('catalog_id');

            $custReturns = ($returnsByCustomer->get($customerId) ?? collect())
                ->keyBy('catalog_id');

            $custDamages = ($damagesByCustomer->get($customerId) ?? collect())
                ->keyBy('catalog_id');

            $catalogIds = collect()
                ->merge($custDispatches->keys())
                ->merge($custOpenings->keys())
                ->unique();

            $totalCatalogsCount = 0;
            $distinctCatalogsCount = 0;

            foreach ($catalogIds as $catId) {

                $dispQty = (int) ($custDispatches->get($catId)->total_dispatched ?? 0);
                $openQty = (int) ($custOpenings->get($catId)->total_opening ?? 0);
                $retQty = (int) ($custReturns->get($catId)->total_returned ?? 0);
                $damQty = (int) ($custDamages->get($catId)->total_damaged ?? 0);

                $netHolding = max(
                    0,
                    ($dispQty + $openQty) - $retQty - $damQty
                );

                $totalCatalogsCount += $netHolding;

                if ($dispQty > 0 && $netHolding > 0) {
                    $distinctCatalogsCount++;
                }
            }

            $meta = $dispatchMeta->get($customerId);

            $lastDispatchedAt = $meta?->last_dispatched_at
                ? Carbon::parse($meta->last_dispatched_at, config('app.timezone'))->timezone($timezone)
                : null;

            return [
                'customer_id' => (int) $customer->id,
                'customer_name' => $customer->name,
                'shop_name' => $customer->shop_name ?: $customer->name,
                'customer_code' => $customer->code,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'area' => $customer->area?->name,

                'total_catalogs_count' => $totalCatalogsCount,
                'distinct_catalogs_count' => $distinctCatalogsCount,

                'total_dispatches_count' => (int) ($meta?->dispatches_count ?? 0),

                'last_dispatched_at' => $lastDispatchedAt
                    ? $lastDispatchedAt->format('d M Y, h:i A')
                    : null,

                'last_dispatched_at_raw' => $lastDispatchedAt
                    ? $lastDispatchedAt->toIso8601String()
                    : null,
            ];

        })->values();

        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return [
            'status' => true,
            'message' => 'Salesman dispatch history report fetched successfully.',

            'result' => [
                'summary' => [
                    'total_shops' => $paginator->total(),
                    'page_catalogs_count' => (int) $items->sum('total_catalogs_count'),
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

    private function resolveDispatchReportTimezone(?User $user, Salesman $salesman): string
    {
        $timezone = $salesman->country?->settings['timezone']
            ?? $salesman->branch?->country?->settings['timezone']
            ?? $user?->branch?->country?->settings['timezone']
            ?? $user?->country?->settings['timezone']
            ?? null;

        return $timezone ?: config('app.display_timezone', 'Asia/Kolkata');
    }

    public function salesmanCustomerDispatchCatalogs(Request $request, int $customerId): array
    {
        $user = $request->user('api') ?? auth('api')->user();
        $salesman = $user?->salesman;

        if (! $salesman && ($user?->isDirector() || $user?->isAdmin() || $user?->isSuperAdmin()) && $request->filled('salesman_id')) {
            $salesman = Salesman::find($request->integer('salesman_id'));
        }

        if (! $salesman) {
            abort(403, 'This account is not registered as a salesman.');
        }

        $timezone = $this->resolveDispatchReportTimezone($user, $salesman);

        if ($customerId <= 0) {
            abort(404, 'Customer not specified or invalid.');
        }

        $customer = Customer::with('area:id,name')->findOrFail($customerId);

        if (
            $user?->salesman
            && ! $customer->isAccessibleBySalesman($salesman)
            && $customer->branch_id !== $salesman->branch_id
            && ! CatalogDispatch::where('customer_id', $customer->id)->where('salesman_id', $salesman->id)->exists()
        ) {
            abort(403, 'You do not have access to this customer.');
        }

        // Dispatches for this customer grouped by catalog
        $dispatches = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as total_dispatched')
            ->groupBy('catalog_id')
            ->pluck('total_dispatched', 'catalog_id');

        // Opening stocks for this customer grouped by catalog
        $openingStocks = OpeningStock::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as total_opening')
            ->groupBy('catalog_id')
            ->pluck('total_opening', 'catalog_id');

        // Returns from this customer grouped by catalog
        $returns = CustomerCatalogReturn::query()
            ->where('customer_id', $customer->id)
            ->selectRaw('catalog_id, SUM(quantity) as total_returned')
            ->groupBy('catalog_id')
            ->pluck('total_returned', 'catalog_id');

        // Damages/Losses from this customer grouped by catalog
        $damages = CustomerCatalogDamage::query()
            ->where('customer_id', $customer->id)
            ->whereNotNull('customer_id')
            ->selectRaw('catalog_id, SUM(quantity) as total_damaged')
            ->groupBy('catalog_id')
            ->pluck('total_damaged', 'catalog_id');

        $catalogIds = collect()
            ->merge($dispatches->keys())
            ->merge($openingStocks->keys())
            ->unique()
            ->values();

        $catalogs = Catalog::query()
            ->whereIn('id', $catalogIds)
            ->get(['id', 'name', 'code', 'image_path'])
            ->keyBy('id');

        $catalogItems = $catalogIds->map(function ($catId) use (
            $catalogs,
            $dispatches,
            $openingStocks,
            $returns,
            $damages
        ): ?array {
            $catalog = $catalogs->get($catId);
            if (! $catalog) {
                return null;
            }

            $dispQty = (int) ($dispatches->get($catId) ?? 0);
            $openQty = (int) ($openingStocks->get($catId) ?? 0);
            $retQty = (int) ($returns->get($catId) ?? 0);
            $damQty = (int) ($damages->get($catId) ?? 0);
            $netHolding = max(0, ($dispQty + $openQty) - $retQty - $damQty);

            $imageUrl = $catalog->image_path ? Storage::disk('public')->url($catalog->image_path) : null;

            return [
                'catalog_id' => (int) $catalog->id,
                'catalog_name' => $catalog->name,
                'catalog_code' => $catalog->code,
                'image_url' => $imageUrl,
                'image' => $imageUrl,
                'count' => $netHolding,
                'quantity' => $netHolding,
                'holding_quantity' => $netHolding,
                'available_quantity' => $netHolding,
                'dispatched_quantity' => $dispQty,
                'opening_stock_quantity' => $openQty,
                'returned_quantity' => $retQty,
                'damaged_quantity' => $damQty,
            ];
        })->filter()->sortByDesc('count')->values();

        // Recent dispatches to this customer
        $recentDispatches = CatalogDispatch::query()
            ->where('customer_id', $customer->id)
            ->with([
                'catalog:id,name,code,image_path',
                'salesman.user:id,name',
                'images:id,catalog_dispatch_id,file_path,file_type',
            ])
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(function (CatalogDispatch $dispatch) use ($timezone): array {
                $dispatchDateTime = $dispatch->dispatched_at
                    ? Carbon::parse($dispatch->dispatched_at, config('app.timezone'))->timezone($timezone)
                    : null;

                $photos = $dispatch->images->map(function ($img): array {
                    $url = $img->file_path ? asset('storage/'.$img->file_path) : null;

                    return [
                        'id' => (int) $img->id,
                        'file_type' => $img->file_type,
                        'url' => $url,
                        'image' => $url,
                    ];
                })->values();

                $catalogImageUrl = $dispatch->catalog?->image_path
                    ? Storage::disk('public')->url($dispatch->catalog->image_path)
                    : null;

                return [
                    'id' => (int) $dispatch->id,
                    'code' => $dispatch->code,
                    'catalog_id' => (int) $dispatch->catalog_id,
                    'catalog_name' => $dispatch->catalog?->name,
                    'catalog_code' => $dispatch->catalog?->code,
                    'catalog_image' => $catalogImageUrl,
                    'quantity' => (int) $dispatch->quantity,
                    'dispatched_at' => $dispatchDateTime ? $dispatchDateTime->format('d M Y, h:i A') : null,
                    'dispatched_date' => $dispatchDateTime ? $dispatchDateTime->format('d M Y') : null,
                    'dispatched_time' => $dispatchDateTime ? $dispatchDateTime->format('h:i A') : null,
                    'dispatched_at_raw' => $dispatch->dispatched_at?->toISOString() ?? ($dispatchDateTime ? $dispatchDateTime->toIso8601String() : null),
                    'notes' => $dispatch->notes,
                    'salesman_name' => $dispatch->salesman?->user?->name,
                    'photos' => $photos,
                ];
            })->values();

        return [
            'status' => true,
            'message' => 'Shop dispatch catalog details fetched successfully.',
            'result' => [
                'customer' => [
                    'customer_id' => (int) $customer->id,
                    'customer_name' => $customer->name,
                    'shop_name' => $customer->shop_name ?: $customer->name,
                    'customer_code' => $customer->code,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                    'area' => $customer->area?->name,
                    'total_catalogs_count' => (int) $catalogItems->sum('count'),
                    'distinct_catalogs_count' => $catalogItems->where('count', '>', 0)->count(),
                ],
                'catalogs' => $catalogItems,
                'recent_dispatches' => $recentDispatches,
            ],
        ];
    }
}
