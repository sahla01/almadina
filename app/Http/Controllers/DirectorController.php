<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Container;
use App\Models\ContainerAttachment;
use App\Models\Customer;
use App\Models\DailyStockOutUpdate;
use App\Services\DirectorService;
use App\Support\BranchAccess;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DirectorController extends Controller
{
    public function __construct(
        private DirectorService $directorService
    ) {}

    public function dashboard(Request $request)
    {
        return response()->json(
            $this->directorService->dashboard($request)
        );
    }

    public function directorsCustomerList(Request $request)
    {
        return response()->json(
            $this->directorService->directorsCustomerList($request)
        );
    }

    public function directorsCustomerDetails($customerId)
    {
        return response()->json(
            $this->directorService->directorsCustomerDetails($customerId)
        );
    }

    public function directorsCustomerHistory(Request $request, Customer $customer)
    {
        abort_unless($customer->branch_id === null || BranchAccess::allows((int) $customer->branch_id), 404);

        return response()->json(
            $this->directorService->directorsCustomerHistory($customer, $request)
        );
    }

    public function customerVisits(Request $request)
    {
        return response()->json(
            $this->directorService->customerVisits($request)
        );
    }

    public function catalogDispatchDashboard(Request $request)
    {
        if ($request->has('branch_id') && in_array($request->query('branch_id'), ['null', 'all', '', '0', 0], true)) {
            $request->merge(['branch_id' => null]);
        }

        $validated = $request->validate([
            'period' => [
                'nullable',
                'in:today,week,month,year',
            ],
            'branch_id' => [
                'nullable',
                'integer',
                'exists:branches,id',
            ],
            'salesman_id' => [
                'nullable',
                'integer',
                'exists:salesmen,id',
            ],
        ]);

        $user = $request->user('api') ?? auth('api')->user();

        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        $salesmanId = ! empty($validated['salesman_id'])
            ? (int) $validated['salesman_id']
            : null;

        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        if ($salesmanId !== null) {
            $this->directorService->validateSalesmanAccess($salesmanId, $branchId, $user);
        }

        $result = $this->directorService->catalogDispatchDashboard(
            $validated['period'] ?? 'month',
            $branchId,
            $salesmanId
        );

        return response()->json(
            $result,
            $result['status'] ? 200 : 500
        );
    }

    public function stockoutCatalogs(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $user = $request->user('api') ?? auth('api')->user();

        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        // Validate access before passing the selected branch to the service.
        if ($branchId !== null && ! BranchAccess::allows($branchId, $user)) {
            abort(403, 'You do not have access to this branch.');
        }

        return response()->json(
            $this->directorService->stockoutCatalogs($branchId, $user)
        );
    }

    public function stockIncoming(Request $request)
    {
        $validated = $request->validate([
            'tab' => ['nullable', 'in:incoming,out_of_stock'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $tab = $validated['tab'] ?? 'incoming';
        $search = trim($validated['search'] ?? '');

        if ($tab === 'out_of_stock') {
            return $this->outOfStockList($search);
        }

        $containers = Container::query()
            ->with(['items.catalog', 'attachments', 'branchDetails'])
            ->where('is_active', true)
            ->whereIn('status', [
                'ordered',
                'loading',
                'at_sea',
                'at_port',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('container_no', 'like', "%{$search}%")
                        ->orWhereHas('items.catalog', function ($catalogQuery) use ($search) {
                            $catalogQuery->where('name', 'like', "%{$search}%");

                            if (ctype_digit($search)) {
                                $catalogQuery->orWhere('id', (int) $search);
                            }
                        });
                });
            })
            ->orderBy('ETC_date')
            ->get();

        $data = $containers->map(function ($container) {
            $items = $container->items;

            return [
                'container_id' => $container->id,
                'container_no' => $container->container_no,
                'status' => $container->status,
                'ETC_date' => $container->ETC_date,
                'branch_name' => $container->branchDetails?->name,
                'note' => $container->notes,
                'catalog_count' => $items
                    ->pluck('catalog_id')
                    ->unique()
                    ->count(),
                'total_rolls' => (int) $items->sum('rolls'),
                // 'total_meter' => (float) $items->sum('meter'),
                // 'items' => $items->map(function ($item) {
                //     $codes = $item->colour_codes;

                //     if (!is_array($codes)) {
                //         $codes = json_decode($codes ?? '[]', true) ?: [];
                //     }

                //     return [
                //         'catalog_id' => $item->catalog_id,
                //         'catalog_name' => $item->catalog?->name,
                //         'colour_codes' => array_map('intval', $codes),
                //         'rolls' => (int) $item->rolls,
                //     ];
                // })->values(),

                'attachments' => $container->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'original_name' => $attachment->original_name,
                        'file_type' => $attachment->file_type,
                        'file_path' => $attachment->file_path,
                        'url' => asset('storage/'.$attachment->file_path),
                    ];
                })->values(),
                // 'items' => $items->map(function ($item) {
                //     $codes = $item->colour_codes;

                //     // Decode JSON if the value is stored as a string.
                //     if (is_string($codes)) {
                //         $decoded = json_decode($codes, true);

                //         $codes = json_last_error() === JSON_ERROR_NONE
                //             ? $decoded
                //             : [];
                //     }

                //     if (! is_array($codes)) {
                //         $codes = [];
                //     }

                //     // Split hyphen-separated codes such as "4-5-10".
                //     $colourCodes = [];

                //     foreach ($codes as $code) {
                //         if (is_numeric($code)) {
                //             $colourCodes[] = (int) $code;

                //             continue;
                //         }

                //         if (is_string($code)) {
                //             $parts = preg_split('/[-,]+/', trim($code));

                //             foreach ($parts as $part) {
                //                 if ($part !== '' && ctype_digit($part)) {
                //                     $colourCodes[] = (int) $part;
                //                 }
                //             }
                //         }
                //     }

                //     return [
                //         'catalog_id' => $item->catalog_id,
                //         'catalog_name' => $item->catalog?->name,
                //         'colour_codes' => array_values(array_unique($colourCodes)),
                //         'rolls' => (int) $item->rolls,
                //     ];
                // })->values(),

                'items' => $items->map(function ($item) {
                    // Decode colour codes.
                    $codes = $item->colour_codes;

                    if (is_string($codes)) {
                        $codes = json_decode($codes, true) ?? [];
                    }

                    if (! is_array($codes)) {
                        $codes = [];
                    }

                    // Decode per-colour meter and roll details.
                    $colourDetails = $item->colour_details;

                    if (is_string($colourDetails)) {
                        $colourDetails = json_decode($colourDetails, true) ?? [];
                    }

                    if (! is_array($colourDetails)) {
                        $colourDetails = [];
                    }

                    // Normalize colour codes.
                    $colourCodes = [];

                    foreach ($codes as $code) {
                        if (is_numeric($code)) {
                            $colourCodes[] = (int) $code;
                        } elseif (is_string($code)) {
                            foreach (preg_split('/[-,]+/', trim($code)) as $part) {
                                if ($part !== '' && ctype_digit($part)) {
                                    $colourCodes[] = (int) $part;
                                }
                            }
                        }
                    }

                    // Return meter and rolls for each colour.
                    $colours = collect($colourDetails)->map(function ($detail) {
                        return [
                            'colour_code' => (string) ($detail['colour_code'] ?? ''),
                            'meter' => (float) ($detail['meter'] ?? 0),
                            'rolls' => (int) ($detail['rolls'] ?? 0),
                        ];
                    })->values();

                    return [
                        'container_item_id' => (int) $item->id,
                        'catalog_id' => (int) $item->catalog_id,
                        'catalog_name' => $item->catalog?->name,
                        'colour_codes' => array_values(array_unique($colourCodes)),
                        'meter' => (float) $colours->sum('meter'),
                        'rolls' => (int) $item->rolls,
                        'colour_details' => $colours,
                    ];
                })->values(),

            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Incoming stock retrieved successfully.',
            'data' => $data,
        ]);
    }

    /**
     * Out-of-stock tab data.
     */
    private function outOfStockList(string $search)
    {
        $catalogs = Catalog::query()
            ->where('status', 'active')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $subQuery->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderBy('name')
            ->get();

        $data = $catalogs->map(function ($catalog) {
            $update = DailyStockOutUpdate::where('catalog_id', $catalog->id)
                ->orderByDesc('update_date')
                ->orderByDesc('updated_at')
                ->first();

            $codes = collect($update?->out_of_stock_codes ?? [])
                ->map(fn ($code) => (int) $code)
                ->unique()
                ->sort()
                ->values();

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'out_of_stock_colour_codes' => $codes,
                'out_of_stock_count' => $codes->count(),
                'updated_date' => $update?->update_date?->format('Y-m-d'),
                'updated_at' => $update?->updated_at,
            ];
        })
            ->filter(fn ($item) => $item['out_of_stock_count'] > 0)
            ->sortByDesc('out_of_stock_count')
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Out-of-stock stock retrieved successfully.',
            'data' => $data,
        ]);
    }

    // public function todayStockOuts()
    // {
    //     $user = auth()->user();

    //     if (! $user) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Unauthenticated.',
    //         ], 401);
    //     }

    //     $result = $this->directorService->todayStockOuts($user);

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Branch-wise stock-outs retrieved successfully.',
    //         'date' => Carbon::today()->toDateString(),

    //         'summary' => [
    //             'total_branches' => $result['total_branches'],
    //             'total_active_catalogs' => $result['total_active_catalogs'],
    //             'total_catalogs_with_stockouts' => $result['total_catalogs_with_stockouts'],
    //         ],

    //         'data' => $result['data'],
    //     ]);
    // }

    public function todayStockOuts(Request $request)
    {
        $user = auth()->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $result = $this->directorService->todayStockOuts(
            $user,
            $validated['branch_id'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Branch-wise stock-outs retrieved successfully.',
            'date' => Carbon::today()->toDateString(),

            'summary' => [
                'total_branches' => $result['total_branches'],
                'total_active_catalogs' => $result['total_active_catalogs'],
                'total_catalogs_with_stockouts' => $result['total_catalogs_with_stockouts'],
            ],

            'data' => $result['data'],
        ]);
    }

    public function customerCatalogStock($customerId): JsonResponse
    {
        return response()->json(
            $this->directorService->customerCatalogStock($customerId)
        );
    }

    // public function customerCatalogSummary(Request $request): JsonResponse
    // {
    //     $user = $request->user('api') ?? auth('api')->user();

    //     if (! $user) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Unauthenticated.',
    //         ], 401);
    //     }

    //     $validated = $request->validate([
    //         'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
    //         'search' => ['nullable', 'string', 'max:100'],
    //         'q' => ['nullable', 'string', 'max:100'],
    //     ]);

    //     $branchId = ! empty($validated['branch_id'])
    //         ? (int) $validated['branch_id']
    //         : null;

    //     $search = trim((string) ($validated['search'] ?? ''));

    //     if ($search === '') {
    //         $search = trim((string) ($validated['q'] ?? ''));
    //     }

    //     return response()->json(
    //         $this->directorService->customerCatalogSummary(
    //             $branchId,
    //             $user,
    //             $search
    //         )
    //     );
    // }

    public function customerCatalogSummary(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        // Get only branches allocated to this director.
        $branchesQuery = Branch::query();

        BranchAccess::constrain($branchesQuery, 'id', null, $user);

        $allowedBranchIds = $branchesQuery->pluck('id');

        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        // Prevent access to branches not allocated to this director.
        if ($branchId !== null && ! $allowedBranchIds->contains($branchId)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this branch.',
            ], 403);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search === '') {
            $search = trim((string) ($validated['q'] ?? ''));
        }

        return response()->json(
            $this->directorService->customerCatalogSummary(
                $branchId,
                $user,
                $search
            )
        );
    }

    // public function customerWithoutCatalog(Request $request): JsonResponse
    // {
    //     $user = $request->user('api') ?? auth('api')->user();

    //     if (! $user) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Unauthenticated.',
    //         ], 401);
    //     }

    //     $validated = $request->validate([
    //         'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
    //         'search' => ['nullable', 'string', 'max:100'],
    //         'q' => ['nullable', 'string', 'max:100'],
    //     ]);

    //     $branchId = ! empty($validated['branch_id'])
    //         ? (int) $validated['branch_id']
    //         : null;

    //     $search = trim((string) ($validated['search'] ?? ''));

    //     if ($search === '') {
    //         $search = trim((string) ($validated['q'] ?? ''));
    //     }

    //     return response()->json(
    //         $this->directorService->customerWithoutCatalog(
    //             $branchId,
    //             $user,
    //             $search
    //         )
    //     );
    // }

    public function customerWithoutCatalog(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        // Get branches allocated to this director.
        $branchesQuery = Branch::query();

        BranchAccess::constrain($branchesQuery, 'id', null, $user);

        $allowedBranchIds = $branchesQuery->pluck('id');

        $branchId = ! empty($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        // Check whether the requested branch is allocated to this director.
        if ($branchId !== null && ! $allowedBranchIds->contains($branchId)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this branch.',
            ], 403);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search === '') {
            $search = trim((string) ($validated['q'] ?? ''));
        }

        return response()->json(
            $this->directorService->customerWithoutCatalog(
                $branchId,
                $user,
                $search
            )
        );
    }

    public function uploadDocument(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'container_id' => ['required', 'exists:containers,id'],
            'documents' => ['required', 'array', 'min:1'],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:1023'],
            'description' => ['nullable', 'string', 'max:255'],
        ],
            [
                'documents.*.mimes' => 'Each document must be a file of type: pdf, jpg, jpeg, png.',
                'documents.*.max' => 'Each document must not exceed 1MB in size.',
            ]);

        $uploadedFiles = [];

        try {

            DB::beginTransaction();

            foreach ($validated['documents'] as $file) {

                $filePath = $file->store('containers/attachments', 'public');

                $attachment = ContainerAttachment::create([
                    'container_id' => $validated['container_id'],
                    'file_path' => $filePath,
                    'original_name' => $file->getClientOriginalName(),
                    'file_type' => $file->getClientOriginalExtension(),
                    'description' => $validated['description'] ?? null,
                    'uploaded_by_type' => $user->role,
                ]);

                $uploadedFiles[] = $attachment;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Documents uploaded successfully.',
                'data' => $uploadedFiles,
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();
            foreach ($uploadedFiles as $attachment) {
                Storage::disk('public')->delete($attachment->file_path);
            }
            Log::error('Container document upload failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Document upload failed.',
            ], 500);
        }

    }

    public function documents(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'container_id' => ['required', 'exists:containers,id'],
        ]);

        $documents = ContainerAttachment::where('container_id', $validated['container_id'])
            // ->where('uploaded_by_type', 'Director')
            ->get()
            ->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'file_type' => $attachment->file_type,
                    'file_path' => $attachment->file_path,
                    'description' => $attachment->description,
                    'uploaded_by_type' => $attachment->uploaded_by_type,
                    'url' => asset('storage/'.$attachment->file_path),
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Documents retrieved successfully.',
            'data' => $documents,
        ]);
    }

    public function updateShipmentStatus(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'container_id' => ['required', 'exists:containers,id'],
        ]);

        $container = Container::findOrFail($validated['container_id']);

        // At least one field must be provided for updating.
        if (! $request->has('status') && ! $request->has('ETC_date')) {
            return response()->json([
                'success' => false,
                'message' => 'Please provide shipment status or arrival date.',
            ], 422);
        }

        $dateRules = ['sometimes', 'required', 'date'];

        if ($container->loading_date) {
            $dateRules[] = 'after_or_equal:'.$container->loading_date;
        }

        $updateData = $request->validate([
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(['ordered', 'loading', 'at_sea', 'at_port', 'arrived']),
            ],
            'ETC_date' => $dateRules,
        ]);

        $container->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Shipment details updated successfully.',
            'data' => [
                'container_id' => $container->id,
                'container_no' => $container->container_no,
                'status' => $container->status,
                'ETC_date' => $container->ETC_date,
            ],
        ]);
    }

    public function deleteDocument(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? auth('api')->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $validated = $request->validate([
            'document_id' => ['required', 'integer'],
            'container_id' => ['required', 'integer', 'exists:containers,id'],
        ]);

        $document = ContainerAttachment::where('id', $validated['document_id'])
            ->where('container_id', $validated['container_id'])
            ->first();

        if (! $document) {
            return response()->json([
                'success' => false,
                'message' => 'Document not found for the selected container.',
            ], 404);
        }

        // Soft delete any document, regardless of uploaded_by_type.
        $document->delete();

        return response()->json([
            'success' => true,
            'message' => 'Document deleted successfully.',
            'data' => [
                'document_id' => $document->id,
                'container_id' => $document->container_id,
                'uploaded_by_type' => $document->uploaded_by_type,
            ],
        ]);
    }
}
