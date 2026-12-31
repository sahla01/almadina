<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $dashboardService,
    ) {}

    public function index(): View
    {
        return view('dashboard', $this->dashboardService->summary(auth()->user()));
    }

    public function activeSalesmen(Request $request)
    {
        $period = $request->input('period', 'day');

        if (! in_array($period, ['day', 'week', 'month'], true)) {
            $period = 'day';
        }
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $branchId = $request->integer('branch_id') ?: null;
        Log::info('Active Salesmen Date Range1', [
            'period' => $period,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'branch_id' => $branchId,
        ]);

        return response()->json(
            $this->dashboardService->activeSalesmen($period, $startDate, $endDate, $branchId)
        );
    }

    public function visitsTrend(Request $request)
    {
        $salesmanId = $request->input('salesman_id');

        return response()->json(
            $this->dashboardService->visitsTrend(
                $salesmanId ? (int) $salesmanId : null
            )
        );
    }
}
