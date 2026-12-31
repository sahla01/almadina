<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogStockTransfer\StoreCatalogStockTransferRequest;
use App\Http\Requests\CatalogStockTransfer\UpdateCatalogStockTransferRequest;
use App\Models\Branch;
use App\Models\Catalog;
use App\Models\CatalogStockTransfer;
use App\Services\CatalogStockTransferService;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogStockTransferController extends Controller
{
    public function __construct(
        private CatalogStockTransferService $catalogStockTransferService,
    ) {}

    public function index(): View
    {
        $catalogs = Catalog::query()->orderBy('name')->get(['id', 'name', 'code']);
        $branches = BranchAccess::options(['id', 'name', 'code'], activeOnly: true);
        $allBranches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);

        return view('catalog-stock-transfers.index', compact('catalogs', 'branches', 'allBranches'));
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->catalogStockTransferService->paginate([
            'search' => $request->string('search')->toString(),
            'catalog_id' => $request->integer('catalog_id') ?: null,
            'from_branch_id' => $request->integer('from_branch_id') ?: null,
            'to_branch_id' => $request->integer('to_branch_id') ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $user = $request->user();
        $canUpdateTransfers = $user?->isSuperAdmin()
            || $user?->hasPermission('catalog_stock_transfers.update');
        $canDeleteTransfers = $user?->isSuperAdmin()
            || $user?->hasPermission('catalog_stock_transfers.delete');

        foreach ($payload['data'] as &$transfer) {
            $isInTransit = ($transfer['status'] ?? null) === 'in_transit';

            $transfer['can_receive'] = $canUpdateTransfers
                && $isInTransit
                && BranchAccess::allows((int) $transfer['to_branch_id'], $user);

            $transfer['can_reject'] = $canUpdateTransfers
                && $isInTransit
                && BranchAccess::allows((int) $transfer['to_branch_id'], $user);

            $transfer['can_edit'] = $canUpdateTransfers
                && $isInTransit
                && BranchAccess::allows((int) $transfer['from_branch_id'], $user);

            $transfer['can_delete'] = $canDeleteTransfers
                && $isInTransit
                && BranchAccess::allows((int) $transfer['from_branch_id'], $user);
        }
        unset($transfer);

        $payload['stats'] = $this->catalogStockTransferService->stats();

        return response()->json($payload);
    }

    public function available(Request $request): JsonResponse
    {
        $branchId = $request->integer('from_branch_id');

        if (! $branchId || ! BranchAccess::allows($branchId)) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => $this->catalogStockTransferService->availableForBranch($branchId),
        ]);
    }

    public function show(CatalogStockTransfer $catalogStockTransfer, Request $request): JsonResponse
    {
        $data = $this->catalogStockTransferService->find($catalogStockTransfer);
        $user = $request->user();
        $canUpdate = $user?->isSuperAdmin()
            || $user?->hasPermission('catalog_stock_transfers.update');
        $canDelete = $user?->isSuperAdmin()
            || $user?->hasPermission('catalog_stock_transfers.delete');

        $isInTransit = ($data['status'] ?? null) === 'in_transit';
        $fromBranchId = (int) ($data['from_branch_id'] ?? $catalogStockTransfer->from_branch_id);
        $toBranchId = (int) ($data['to_branch_id'] ?? $catalogStockTransfer->to_branch_id);

        $data['can_receive'] = $canUpdate && $isInTransit && BranchAccess::allows($toBranchId, $user);
        $data['can_reject'] = $canUpdate && $isInTransit && BranchAccess::allows($toBranchId, $user);
        $data['can_edit'] = $canUpdate && $isInTransit && BranchAccess::allows($fromBranchId, $user);
        $data['can_delete'] = $canDelete && $isInTransit && BranchAccess::allows($fromBranchId, $user);

        return response()->json([
            'data' => $data,
        ]);
    }

    public function store(StoreCatalogStockTransferRequest $request): JsonResponse
    {
        $transfer = $this->catalogStockTransferService->create($request->validated());

        return response()->json([
            'message' => 'Stock transfer '.$transfer->transfer_number.' was created successfully.',
            'data' => $this->catalogStockTransferService->find($transfer),
        ], 201);
    }

    public function update(UpdateCatalogStockTransferRequest $request, CatalogStockTransfer $catalogStockTransfer): JsonResponse
    {
        $transfer = $this->catalogStockTransferService->update($catalogStockTransfer, $request->validated());

        return response()->json([
            'message' => 'Stock transfer '.$transfer->transfer_number.' was updated successfully.',
            'data' => $this->catalogStockTransferService->find($transfer),
        ]);
    }

    public function destroy(CatalogStockTransfer $catalogStockTransfer): JsonResponse
    {
        $transferNumber = $catalogStockTransfer->transfer_number;
        $this->catalogStockTransferService->delete($catalogStockTransfer);

        return response()->json([
            'message' => 'Stock transfer '.$transferNumber.' was deleted successfully and stock was restored.',
        ]);
    }

    public function receive(CatalogStockTransfer $catalogStockTransfer): JsonResponse
    {
        $transfer = $this->catalogStockTransferService->receive($catalogStockTransfer);

        return response()->json([
            'message' => 'Stock transfer '.$transfer->transfer_number.' was received successfully.',
            'data' => $this->catalogStockTransferService->find($transfer),
        ]);
    }

    public function reject(CatalogStockTransfer $catalogStockTransfer): JsonResponse
    {
        $transfer = $this->catalogStockTransferService->reject($catalogStockTransfer);

        return response()->json([
            'message' => 'Stock transfer '.$transfer->transfer_number.' was rejected successfully.',
            'data' => $this->catalogStockTransferService->find($transfer),
        ]);
    }
}
