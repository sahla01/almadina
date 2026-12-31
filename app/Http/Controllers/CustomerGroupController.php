<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerGroup\StoreCustomerGroupRequest;
use App\Http\Requests\CustomerGroup\UpdateCustomerGroupRequest;
use App\Http\Resources\CustomerGroupResource;
use App\Models\CustomerGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerGroupController extends Controller
{
    public function index(): View
    {
        return view('customer-group.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = [
            'search' => $request->string('search')->trim()->toString(),
            'status' => $request->string('status')->toString(),
        ];

        $query = CustomerGroup::query()->withCount('customers');

        if ($filters['search']) {
            $query->where('name', 'like', '%'.$filters['search'].'%');
        }

        if ($filters['status'] !== '') {
            $query->where('is_active', $filters['status'] === 'active');
        }

        $customerGroups = $query->latest()->paginate($request->integer('per_page', 15));

        $stats = [
            'total' => CustomerGroup::query()->count(),
            'active' => CustomerGroup::query()->where('is_active', true)->count(),
            'inactive' => CustomerGroup::query()->where('is_active', false)->count(),
        ];

        return CustomerGroupResource::collection($customerGroups)->additional([
            'filters' => $filters,
            'stats' => $stats,
            'statuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
            ],
        ])->response();
    }

    public function store(StoreCustomerGroupRequest $request): RedirectResponse|JsonResponse
    {
        CustomerGroup::create($request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Customer Group created successfully.',
            ]);
        }

        return redirect()
            ->route('customer-groups.index')
            ->with('success', 'Customer Group created successfully.');
    }

    public function update(UpdateCustomerGroupRequest $request, CustomerGroup $customerGroup): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $wasActive = $customerGroup->is_active;
        $deactivatedCustomers = 0;

        DB::transaction(function () use ($customerGroup, $data, $wasActive, &$deactivatedCustomers): void {
            $customerGroup->update($data);

            if ($wasActive && ! $data['is_active']) {
                $deactivatedCustomers = $customerGroup->customers()
                    ->where('status', '!=', 'inactive')
                    ->update(['status' => 'inactive']);
            }
        });

        $message = $deactivatedCustomers > 0
            ? "Customer group deactivated and {$deactivatedCustomers} customer(s) were also made inactive."
            : 'Customer Group updated successfully.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('customer-groups.index')
            ->with('success', $message);
    }

    public function destroy(Request $request, CustomerGroup $customerGroup): RedirectResponse|JsonResponse
    {
        if ($customerGroup->customers()->exists()) {
            $message = 'Cannot delete customer group because it has customers assigned. Transfer these customers to another group before deleting the group.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 422);
            }

            return redirect()
                ->route('customer-groups.index')
                ->withErrors(['customer_group' => $message]);
        }

        $customerGroup->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Customer Group deleted successfully.',
            ]);
        }

        return redirect()
            ->route('customer-groups.index')
            ->with('success', 'Customer Group deleted successfully.');
    }

    public function getCustomerGroups()
{
    $groups = CustomerGroup::query()
        ->where('is_active', true)
        ->orderBy('name')
        ->get(['id', 'name', 'is_active']);

    return response()->json([
        'status' => true,
        'data' => $groups,
    ]);
}
}
