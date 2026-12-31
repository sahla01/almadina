<?php

namespace App\Http\Controllers;

use App\Services\DirectorVisitAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorVisitAnalysisController extends Controller
{
    public function __construct(
        private DirectorVisitAnalysisService $visitAnalysisService
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $this->visitAnalysisService->visitAnalysis($request)
        );
    }

    public function mostVisitedCustomers(Request $request): JsonResponse
    {
       return response()->json(
           $this->visitAnalysisService->mostVisitedCustomers($request)
       );
    }
    public function notVisited(Request $request): JsonResponse
    {
        return response()->json(
            $this->visitAnalysisService->notVisitedCustomers($request)
        );
    }
}
