<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CatalogAllocationController;
use App\Http\Controllers\CatalogCategoryController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CatalogStockController;
use App\Http\Controllers\CatalogStockTransferController;
use App\Http\Controllers\ContainerController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CustomerCatalogDamageController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\DailyStockOutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\SalesmanController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware(['auth', 'permission'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/active-salesmen', [DashboardController::class, 'activeSalesmen'])->name('dashboard.active-salesmen');
    Route::get('/dashboard/visits-trend', [DashboardController::class, 'visitsTrend'])->name('dashboard.visits-trend');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::prefix('visits')->name('visits.')->group(function () {
        Route::get('/', [VisitController::class, 'index'])->name('index');
        Route::get('/data', [VisitController::class, 'data'])->name('data');
        Route::get('/dispatches/data', [VisitController::class, 'dispatchesData'])->name('dispatches.data');
        Route::get('/overview', [VisitController::class, 'overview'])->name('overview');
    });

    Route::prefix('countries')->name('countries.')->group(function () {
        Route::get('/', [CountryController::class, 'index'])->name('index');
        Route::get('/data', [CountryController::class, 'data'])->name('data');
        Route::post('/', [CountryController::class, 'store'])->name('store');
        Route::put('/{country}', [CountryController::class, 'update'])->name('update');
        Route::patch('/{country}/toggle', [CountryController::class, 'toggle'])->name('toggle');
        Route::delete('/{country}', [CountryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('catalog-categories')->name('catalog-categories.')->group(function () {
        Route::get('/', [CatalogCategoryController::class, 'index'])->name('index');
        Route::get('/data', [CatalogCategoryController::class, 'data'])->name('data');
        Route::post('/', [CatalogCategoryController::class, 'store'])->name('store');
        Route::put('/{catalogCategory}', [CatalogCategoryController::class, 'update'])->name('update');
        Route::patch('/{catalogCategory}/toggle', [CatalogCategoryController::class, 'toggle'])->name('toggle');
        Route::delete('/{catalogCategory}', [CatalogCategoryController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('branches')->name('branches.')->group(function () {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::get('/data', [BranchController::class, 'data'])->name('data');
        Route::post('/', [BranchController::class, 'store'])->name('store');
        Route::put('/{branch}', [BranchController::class, 'update'])->name('update');
        Route::patch('/{branch}/toggle', [BranchController::class, 'toggle'])->name('toggle');
        Route::delete('/{branch}', [BranchController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('areas')->name('areas.')->group(function () {
        Route::get('/', [AreaController::class, 'index'])->name('index');
        Route::get('/data', [AreaController::class, 'data'])->name('data');
        Route::post('/', [AreaController::class, 'store'])->name('store');
        Route::get('/by-branch', [AreaController::class, 'byBranch'])->name('by-branch');
        Route::put('/{area}', [AreaController::class, 'update'])->name('update');
        Route::patch('/{area}/toggle', [AreaController::class, 'toggle'])->name('toggle');
        Route::delete('/{area}', [AreaController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/data', [UserController::class, 'data'])->name('data');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::patch('/{user}/toggle', [UserController::class, 'toggle'])->name('toggle');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/data', [RoleController::class, 'data'])->name('data');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        Route::patch('/{role}/toggle', [RoleController::class, 'toggle'])->name('toggle');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('salesmen')->name('salesmen.')->group(function () {
        Route::get('/', [SalesmanController::class, 'index'])->name('index');
        Route::get('/data', [SalesmanController::class, 'data'])->name('data');
        Route::post('/', [SalesmanController::class, 'store'])->name('store');
        Route::put('/{salesman}', [SalesmanController::class, 'update'])->name('update');
        Route::put('/{salesman}/weekly-routes', [SalesmanController::class, 'updateWeeklyRoutes'])->name('weekly-routes.update');
        Route::patch('/{salesman}/toggle', [SalesmanController::class, 'toggle'])->name('toggle');
        Route::delete('/{salesman}', [SalesmanController::class, 'destroy'])->name('destroy');
        Route::get('/{salesman}', [SalesmanController::class, 'show'])->name('show');
        Route::get('/{salesman}/visits/data', [SalesmanController::class, 'visitsData'])->name('visits.data');
        Route::get('/{salesman}/visits/pdf', [SalesmanController::class, 'visitsPdf'])->name('visits.pdf');
        Route::get('/{salesman}/history/pdf', [SalesmanController::class, 'historyPdf'])->name('history.pdf');
        Route::get('/{salesman}/customers/data', [SalesmanController::class, 'customersData'])->name('customers.data');
        Route::post('/{salesman}/customers/transfer', [SalesmanController::class, 'transferCustomers'])->name('customers.transfer');
        Route::get('/{salesman}/dispatches/data', [SalesmanController::class, 'dispatchesData'])->name('dispatches.data');
    });

    Route::prefix('customer-groups')->name('customer-groups.')->group(function () {
        Route::get('/', [CustomerGroupController::class, 'index'])->name('index');
        Route::get('/data', [CustomerGroupController::class, 'data'])->name('data');
        Route::post('/', [CustomerGroupController::class, 'store'])->name('store');
        Route::put('/{customerGroup}', [CustomerGroupController::class, 'update'])->name('update');
        Route::delete('/{customerGroup}', [CustomerGroupController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('routes')->name('routes.')->group(function () {
        Route::get('/', [RouteController::class, 'index'])->name('index');
        Route::get('/data', [RouteController::class, 'data'])->name('data');
        Route::post('/', [RouteController::class, 'store'])->name('store');
        Route::get('/{route}', [RouteController::class, 'show'])->name('show');
        Route::put('/{route}', [RouteController::class, 'update'])->name('update');
        Route::delete('/{route}', [RouteController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/data', [CustomerController::class, 'data'])->name('data');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
        Route::delete('/{customer}', [CustomerController::class, 'destroy'])->name('destroy');
        Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
        Route::patch('/{customer}/location', [CustomerController::class, 'updateLocation'])->name('update-location');
        Route::get('/{customer}/visits/data', [CustomerController::class, 'visitsData'])->name('visits.data');
        Route::get('/{customer}/dispatches-data', [CustomerController::class, 'dispatchesData'])->name('dispatches.data');
    });

    Route::prefix('catalogs')->name('catalogs.')->group(function () {
        Route::get('/', [CatalogController::class, 'index'])->name('index');
        Route::get('/data', [CatalogController::class, 'data'])->name('data');
        Route::get('/next-code', [CatalogController::class, 'nextCode'])->name('next-code');
        Route::post('/', [CatalogController::class, 'store'])->name('store');
        Route::get('/{catalog}', [CatalogController::class, 'show'])->name('show');
        Route::get('/{catalog}/export-customer-summary', [CatalogController::class, 'exportCustomerSummary'])->name('export-customer-summary');
        Route::get('/{catalog}/export-customers-without-catalog', [CatalogController::class, 'exportCustomersWithoutCatalog'])->name('export-customers-without-catalog');
        Route::put('/{catalog}', [CatalogController::class, 'update'])->name('update');
        Route::patch('/{catalog}/toggle', [CatalogController::class, 'toggle'])->name('toggle');
        Route::delete('/{catalog}', [CatalogController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('catalog-stocks')->name('catalog-stocks.')->group(function () {
        Route::get('/', [CatalogStockController::class, 'index'])->name('index');
        Route::get('/data', [CatalogStockController::class, 'data'])->name('data');
        Route::post('/', [CatalogStockController::class, 'store'])->name('store');
        Route::put('/{catalogStock}', [CatalogStockController::class, 'update'])->name('update');
        Route::delete('/{catalogStock}', [CatalogStockController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('stock-movements')->name('stock-movements.')->group(function () {
        Route::get('/', [StockMovementController::class, 'index'])->name('index');
        Route::get('/data', [StockMovementController::class, 'data'])->name('data');
    });

    Route::prefix('activity-logs')->name('activity-logs.')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('/data', [ActivityLogController::class, 'data'])->name('data');
        Route::delete('/purge', [ActivityLogController::class, 'purge'])->name('purge');
        Route::get('/{activityLog}', [ActivityLogController::class, 'show'])->name('show')->whereNumber('activityLog');
        Route::delete('/{activityLog}', [ActivityLogController::class, 'destroy'])->name('destroy')->whereNumber('activityLog');
    });

    Route::prefix('catalog-allocations')->name('catalog-allocations.')->group(function () {
        Route::get('/', [CatalogAllocationController::class, 'index'])->name('index');
        Route::get('/data', [CatalogAllocationController::class, 'data'])->name('data');
        Route::get('/assign', [CatalogAllocationController::class, 'assign'])->name('assign');
        Route::get('/available-batches', [CatalogAllocationController::class, 'availableBatches'])->name('available-batches');
        Route::get('/salesmen/{salesman}/allocations', [CatalogAllocationController::class, 'salesmanAllocations'])->name('salesman-allocations');
        Route::post('/assign', [CatalogAllocationController::class, 'storeForSalesman'])->name('store-for-salesman');
        Route::get('/batches/{catalogBatch}/allocate', [CatalogAllocationController::class, 'allocate'])->name('allocate');
        Route::get('/batches/{catalogBatch}/allocations', [CatalogAllocationController::class, 'allocations'])->name('batch-allocations');
        Route::get('/batches/{catalogBatch}', [CatalogAllocationController::class, 'show'])->name('show');
        Route::post('/', [CatalogAllocationController::class, 'store'])->name('store');
        Route::delete('/{catalogAllocation}', [CatalogAllocationController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('catalog-stock-transfers')->name('catalog-stock-transfers.')->group(function () {
        Route::get('/', [CatalogStockTransferController::class, 'index'])->name('index');
        Route::get('/data', [CatalogStockTransferController::class, 'data'])->name('data');
        Route::get('/available', [CatalogStockTransferController::class, 'available'])->name('available');
        Route::post('/{catalogStockTransfer}/receive', [CatalogStockTransferController::class, 'receive'])->name('receive');
        Route::post('/{catalogStockTransfer}/reject', [CatalogStockTransferController::class, 'reject'])->name('reject');
        Route::get('/{catalogStockTransfer}', [CatalogStockTransferController::class, 'show'])->name('show');
        Route::put('/{catalogStockTransfer}', [CatalogStockTransferController::class, 'update'])->name('update');
        Route::delete('/{catalogStockTransfer}', [CatalogStockTransferController::class, 'destroy'])->name('destroy');
        Route::post('/', [CatalogStockTransferController::class, 'store'])->name('store');
    });

    Route::prefix('reports')->group(function () {
        Route::get('/visit-dispatch', [ReportController::class, 'visitDispatch'])->name('report-visit-dispatch');
        Route::get('/visit-dispatch/data', [ReportController::class, 'visitDispatchData'])->name('report-visit-dispatch-data');
        Route::get('/visit-dispatch/details', [ReportController::class, 'visitDispatchDetails'])->name('report-visit-dispatch-details');
        Route::get('/visit-dispatch/dispatch-details', [ReportController::class, 'visitDispatchDispatchDetails'])->name('report-visit-dispatch-dispatch-details');
        Route::get('/customer-performance', [ReportController::class, 'customerPerformance'])->name('report-customer-performance');
        Route::get('/customer-performance/data', [ReportController::class, 'customerPerformanceData'])->name('report-customer-performance-data');
        Route::get('/customer-performance/details', [ReportController::class, 'customerPerformanceDetails'])->name('report-customer-performance-details');
        Route::get('/salesman-performance', [ReportController::class, 'salesmanPerformance'])->name('report-salesman-performance');
        Route::get('/salesman-performance/data', [ReportController::class, 'salesmanPerformanceData'])->name('report-salesman-performance-data');
        Route::get('/salesman-performance/details', [ReportController::class, 'salesmanPerformanceDetails'])->name('report-salesman-performance-details');
        Route::get('/catalog-performance', [ReportController::class, 'catalogPerformance'])->name('report-catalog-performance');
        Route::get('/catalog-performance/data', [ReportController::class, 'catalogPerformanceData'])->name('report-catalog-performance-data');
        Route::get('/catalog-performance/details', [ReportController::class, 'catalogPerformanceDetails'])->name('report-catalog-performance-details');
        Route::get('/beat-planner', [ReportController::class, 'beatPlanner'])->name('report-beat-planner');
        Route::get('/beat-planner/data', [ReportController::class, 'beatPlannerData'])->name('report-beat-planner-data');
        Route::get('/stock-transfer', [ReportController::class, 'stockTransfer'])->name('report-stock-transfer');
        Route::get('/stock-transfer/data', [ReportController::class, 'stockTransferData'])->name('report-stock-transfer-data');
        Route::get('/stock-transfer/details', [ReportController::class, 'stockTransferDetails'])->name('report-stock-transfer-details');
        Route::get('/catalog-stock', [ReportController::class, 'catalogStock'])->name('report-catalog-stock');
        Route::get('/catalog-stock/data', [ReportController::class, 'catalogStockData'])->name('report-catalog-stock-data');
        Route::get('/catalog-stock/details', [ReportController::class, 'catalogStockDetails'])->name('report-catalog-stock-details');
        Route::get('/customer-catalog-activity', [CustomerCatalogDamageController::class, 'reportPage'])->name('report-customer-catalog-activity');
        Route::get('/customer-catalog-damage', [CustomerCatalogDamageController::class, 'reportPage'])->name('report-customer-catalog-damage');
        Route::get('/customer-catalog-returns', [CustomerCatalogDamageController::class, 'returnsReportPage'])->name('report-customer-catalog-returns');
        Route::get('/customer-catalog-activity/data', [CustomerCatalogDamageController::class, 'reportData'])->name('report-customer-catalog-activity-data');
        Route::get('/customer-catalog-returns/data', [CustomerCatalogDamageController::class, 'reportData'])->name('report-customer-catalog-returns-data');
        Route::post('/customer-catalog-activity/damages/{damage}/handover', [CustomerCatalogDamageController::class, 'reportHandover'])->name('report-customer-catalog-activity-handover');
    });

    Route::prefix('web/notifications')->name('web.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'webIndex'])->name('index');
        Route::post('/{id}/read', [NotificationController::class, 'webRead'])->whereNumber('id')->name('read');
        Route::post('/read-all', [NotificationController::class, 'webReadAll'])->name('read-all');
    });

    Route::prefix('stock-out')->name('daily-stock-out.')->group(function () {
        Route::get('/daily-stock-out', [DailyStockOutController::class, 'index'])->name('index');
        Route::post('/daily-stock-out', [DailyStockOutController::class, 'store'])->name('store');
    });

    Route::prefix('admin/containers')->name('admin.containers.')->group(function () {
        Route::get('/index', [ContainerController::class, 'index'])->name('index');
        Route::get('/create', [ContainerController::class, 'create'])->name('create');
        Route::post('/', [ContainerController::class, 'store'])->name('store');
        Route::get('/{container}/edit', [ContainerController::class, 'edit'])->name('edit');
        Route::put('/{container}', [ContainerController::class, 'update'])->name('update');
        Route::delete('/{container}', [ContainerController::class, 'destroy'])->name('destroy');
        Route::post('/{container}/arrive', [ContainerController::class, 'markArrived'])->name('arrive');
        Route::post('/parse-excel', [ContainerController::class, 'parseExcel'])->name('parse-excel');
        Route::get('/export-pdf', [ContainerController::class, 'exportPdf'])->name('export-pdf');
    });

});
