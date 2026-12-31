<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerCatalogReturnRequest;
use App\Services\CustomerCatalogReturnService;
use Illuminate\Http\JsonResponse;

class CustomerCatalogReturnController extends Controller
{
    public function __construct(
        private CustomerCatalogReturnService $service
    ) {}

    public function store(
        CustomerCatalogReturnRequest $request
    ): JsonResponse {

        $return = $this->service->customerReturn(
            $request->validated()
        );

        return response()->json([
            'status' => true,
            'message' => 'Catalog returned from customer successfully.',
            'result' => $return->load([
                'customer',
                'salesman.user',
                'catalog',
                'batch',
                'allocation',
            ]),
        ], 201);
    }
}
