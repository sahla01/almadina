<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Country;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function index(): View
    {
        $countries = Country::query()
    ->where('is_active', true)
    ->orderBy('name')
    ->get(['id', 'name']);
        $branches = BranchAccess::options(['id', 'name', 'country_id']);
        $roles = Role::query()->exists()
            ? Role::assignableRoleNames()
            : UserRole::assignableRoles();

        return view('users.index', compact('countries', 'branches', 'roles'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->userService->list([
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'role' => $request->string('role', 'all')->toString(),
            'sort_by' => $request->string('sort_by', 'id')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->userService->stats();

        return response()->json($payload);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userService->create($request->validated());

        return response()->json(['data' => $user], 201);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $user = $this->userService->update($user, $request->validated());

        return response()->json(['data' => $user]);
    }

    public function toggle(User $user): JsonResponse
    {
        $user = $this->userService->toggleActive($user);

        return response()->json(['data' => $user]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->userService->delete($user);

        return response()->json(['message' => 'User deleted successfully.']);
    }
}
