<?php

namespace App\Http\Controllers;

use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class OpeningStockController extends Controller
{
    public function __construct(
        private CatalogService $catalogService,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id',],
            'items' => ['required', 'array', 'min:1',],
            'items.*.catalog_id' => ['required', 'integer', 'exists:catalogs,id',],
            'items.*.quantity' => ['required', 'integer', 'min:1',],
        ]);

        return response()->json(
            $this->catalogService->openingStock($validated)
        );
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'items' => ['nullable', 'array'],
            'items.*.catalog_id' => ['required', 'integer', 'exists:catalogs,id'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json(
            $this->catalogService->updateOpeningStock($validated)
        );
    }
}
