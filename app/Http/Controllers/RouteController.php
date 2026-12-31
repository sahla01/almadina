<?php

namespace App\Http\Controllers;

use App\Http\Requests\Route\StoreRouteRequest;
use App\Http\Requests\Route\UpdateRouteRequest;
use App\Http\Resources\RouteResource;
use App\Models\Customer;
use App\Models\Route;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RouteController extends Controller
{
    private const IMAGE_MAX_DIMENSION = 1000;

    public function index(): View
    {
        $branches = BranchAccess::options();

        return view('routes.index', compact('branches'));
    }

    public function data(Request $request): JsonResponse
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->toString(),
            'branch_id' => $request->integer('branch_id') ?: null,
            'coverage' => $request->string('coverage')->toString(),
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
        ];

        $allowedSorts = ['created_at', 'name', 'customers_count', 'is_active'];
        $sortBy = in_array($filters['sort_by'], $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortDir = $filters['sort_dir'] === 'asc' ? 'asc' : 'desc';

        $query = Route::query()
            ->with(['branch:id,name'])
            ->withCount('customers');

        BranchAccess::constrain(
            $query,
            'branch_id',
            $filters['branch_id'] ? (int) $filters['branch_id'] : null,
        );

        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhereHas('branch', function ($branchQuery) use ($search): void {
                        $branchQuery->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($filters['status'] !== '' && $filters['status'] !== 'all') {
            $query->where('is_active', $filters['status'] === 'active');
        }

        if ($filters['coverage'] === 'assigned') {
            $query->has('customers');
        } elseif ($filters['coverage'] === 'empty') {
            $query->doesntHave('customers');
        }

        $query->orderBy($sortBy, $sortDir);

        if ($sortBy !== 'name') {
            $query->orderBy('name');
        }

        $routes = $query->paginate($request->integer('per_page', 15));

        $statsBase = Route::query();
        BranchAccess::constrain($statsBase);
        $customersBase = Customer::query()->whereNotNull('route_id');
        BranchAccess::constrain($customersBase);

        $stats = [
            'total' => (clone $statsBase)->count(),
            'active' => (clone $statsBase)->where('is_active', true)->count(),
            'inactive' => (clone $statsBase)->where('is_active', false)->count(),
            'customers' => $customersBase->count(),
            'empty' => (clone $statsBase)->doesntHave('customers')->count(),
            'branches' => (int) (clone $statsBase)
                ->whereNotNull('branch_id')
                ->selectRaw('count(distinct branch_id) as aggregate')
                ->value('aggregate'),
        ];

        return RouteResource::collection($routes)->additional([
            'filters' => $filters,
            'stats' => $stats,
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
            ],
        ])->response();
    }

    public function store(StoreRouteRequest $request): JsonResponse
    {
        $attributes = [
            'branch_id' => $request->validated('branch_id'),
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'is_active' => $request->validated('is_active'),
        ];

        if ($request->file('image') instanceof UploadedFile) {
            $attributes['image_path'] = $this->storeImage($request->file('image'));
        }

        $route = Route::create($attributes);
        $route->load('branch:id,name')->loadCount('customers');

        return response()->json([
            'success' => true,
            'message' => 'Route created successfully.',
            'data' => RouteResource::make($route),
        ], 201);
    }

    public function update(UpdateRouteRequest $request, Route $route): JsonResponse
    {
        $attributes = [
            'branch_id' => $request->validated('branch_id'),
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'is_active' => $request->validated('is_active'),
        ];

        if ($request->file('image') instanceof UploadedFile) {
            $this->deleteImage($route->image_path);
            $attributes['image_path'] = $this->storeImage($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $this->deleteImage($route->image_path);
            $attributes['image_path'] = null;
        }

        $route->update($attributes);

        $route = $route->fresh()->load('branch:id,name')->loadCount('customers');

        return response()->json([
            'success' => true,
            'message' => 'Route updated successfully.',
            'data' => RouteResource::make($route),
        ]);
    }

    public function destroy(Route $route): JsonResponse
    {
        $this->deleteImage($route->image_path);
        $route->delete();

        return response()->json([
            'success' => true,
            'message' => 'Route deleted successfully.',
        ]);
    }

    public function show(Route $route): View
    {
        $route->load('branch:id,name');

        $customers = Customer::query()
            ->where('route_id', $route->id)
            ->where('status', 'active')
            ->with(['customerGroup:id,name'])
            ->orderBy('name')
            ->get([
                'id',
                'code',
                'name',
                'shop_name',
                'contact_person',
                'phone',
                'email',
                'address',
                'city',
                'latitude',
                'longitude',
                'customer_group_id',
                'status',
            ]);

        $inactiveCount = Customer::query()
            ->where('route_id', $route->id)
            ->where('status', 'inactive')
            ->count();

        $stats = [
            'total' => $customers->count() + $inactiveCount,
            'active' => $customers->count(),
            'inactive' => $inactiveCount,
            'mapped' => $customers->filter(
                fn (Customer $customer) => $customer->latitude !== null && $customer->longitude !== null
            )->count(),
        ];

        $customersPayload = $customers->map(function (Customer $customer) {
            $lat = $customer->latitude;
            $lng = $customer->longitude;

            return [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'shop_name' => $customer->shop_name,
                'contact_person' => $customer->contact_person,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'city' => $customer->city,
                'lat' => $lat !== null ? (float) $lat : null,
                'lng' => $lng !== null ? (float) $lng : null,
                'has_location' => $lat !== null && $lng !== null,
                'group' => $customer->customerGroup?->name,
                'status' => $customer->status,
                'show_url' => route('customers.show', $customer),
            ];
        })->values();

        return view('routes.show', [
            'routeModel' => $route,
            'stats' => $stats,
            'customersPayload' => $customersPayload,
        ]);
    }

    private function storeImage(UploadedFile $file): string
    {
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
        $path = 'routes/'.Str::uuid().'.'.$extension;

        Storage::disk('public')->makeDirectory('routes');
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

    private function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function getRoutes()
{
    $query = Route::query()
        ->select('id', 'name', 'branch_id')
        ->where('is_active', true);

    $user = auth()->user();

    if ($user && $user->salesman) {
        $branchId = $user->salesman->branch_id;

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
    } else {
        BranchAccess::constrain($query);
    }

    $routes = $query->orderBy('name')->get(['id', 'name', 'branch_id', 'is_active']);

    return response()->json([
        'status' => true,
        'data' => $routes,
    ]);
}

}
