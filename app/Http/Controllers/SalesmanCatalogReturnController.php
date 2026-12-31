<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalesmanCatalogReturnRequest;
use App\Services\SalesmanCatalogReturnService;
use Illuminate\Http\JsonResponse;

class SalesmanCatalogReturnController extends Controller
{
    public function __construct(
        private SalesmanCatalogReturnService $service
    ) {}

    public function store(
        SalesmanCatalogReturnRequest $request
    ): JsonResponse {

        $return = $this->service->returnToGodown(
            $request->validated()
        );

        return response()->json([
            'status' => true,
            'message' => 'Catalog returned to godown successfully.',
            'result' => $return->load([
                'salesman.user',
                'catalog',
                'batch',
                'allocation',
            ]),
        ], 201);
    }
}
