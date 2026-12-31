<?php

namespace App\Http\Controllers;

use App\Services\DirectorStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorStockController extends Controller
{
    public function __construct(
        private DirectorStockService $directorStockService
    ) {}

    public function currentStock(Request $request): JsonResponse
    {
        return response()->json(
            $this->directorStockService->currentStock($request)
        );
    }

    public function godownStock(Request $request): JsonResponse
    {
        return response()->json(
            $this->directorStockService->godownStock($request)
        );
    }

    public function todayDispatches(Request $request): JsonResponse
    {
        return response()->json(
            $this->directorStockService->todayDispatches($request)
        );
    }

    public function todaySalesmanDispatches(Request $request, int|string $salesmanId): JsonResponse
    {
        return response()->json(
            $this->directorStockService->todaySalesmanDispatches($request, (int) $salesmanId)
        );
    }
}
