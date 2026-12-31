<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Api\CatalogStockStatusController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CatalogActivityController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerCatalogDamageController;
use App\Http\Controllers\CustomerCatalogReturnController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\DirectorController;
use App\Http\Controllers\DirectorStockController;
use App\Http\Controllers\DirectorVisitAnalysisController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OpeningStockController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\SalesmanCatalogReturnController;
use App\Http\Controllers\SalesmanController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\VisitController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:api');

Route::post('/forgot-password', [ForgotPasswordController::class, 'forgotPassword'])->name('api.forgot-password');
Route::post('/verify-otp', [ForgotPasswordController::class, 'verifyOtp'])->name('api.verify-otp');
Route::post('/resend-otp', [ForgotPasswordController::class, 'resendOtp'])->name('api.resend-otp');
Route::post('/reset-password', [ForgotPasswordController::class, 'resetPassword'])->name('api.reset-password');

Route::post('/login', [AuthController::class, 'login']);
Route::middleware('auth:api')->group(function () {
    Route::get('/salesman/dashboard', [SalesmanController::class, 'dashboard']);
    Route::get('/salesman/stock', [SalesmanController::class, 'stockDetails']);
    Route::get('/salesman/recent-activities', [SalesmanController::class, 'recentActivities']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/salesman/customer-areas', [CustomerController::class, 'customerAreas']);
    Route::post('/salesman/customers/store', [CustomerController::class, 'customerStore']);
    Route::get('/salesman/customers', [CustomerController::class, 'customerList']);
    Route::get('/salesman/customers/{id}', [CustomerController::class, 'customerDetails']);
    Route::put('/customers/{id}', [CustomerController::class, 'customerUpdate']);
    Route::post('/salesman/visits', [VisitController::class, 'store']);
    Route::get('/catalog-batches', [CatalogController::class, 'catalogBatches']);
    Route::post('/catalog-dispatch', [CatalogController::class, 'dispatchCatalog']);
    Route::post('/opening-stock', [OpeningStockController::class, 'store']);
    Route::put('/opening-stock', [OpeningStockController::class, 'update']);
    Route::get('/catalogList', [CatalogController::class, 'catalogList']);
    Route::get('/dashboard/customer/list', [CustomerController::class, 'dashboardCustomerList']);
    Route::post('salesman/catalog-return', [SalesmanCatalogReturnController::class, 'store']);
    Route::post('customer/catalog-return', [CustomerCatalogReturnController::class, 'store']);
    Route::post('customer/catalog-damage', [CustomerCatalogDamageController::class, 'store']);
    Route::post('return-damage-store', [CatalogActivityController::class, 'store']);
    Route::get('customer/{customerId}/catalogs', [CatalogActivityController::class, 'customerCatalogs']);
    // ------------- App api -------------------------
    Route::get('salesman/return-damage-report', [CatalogActivityController::class, 'list']);
    Route::get('salesman/return-damage/details', [CatalogActivityController::class, 'details']);
    Route::get('customer/{customerId}/catalogs', [CatalogActivityController::class, 'customerCatalogs']);
    Route::get('customer/{customer}/catalog-stock',[CustomerController::class, 'customerCatalogStock']);

    // Salesman Reports: Visit History & Dispatch History

    Route::get('salesman/visit-report', [VisitController::class, 'salesmanVisitReport']);
    Route::get('salesman/dispatch-report', [SalesmanController::class, 'salesmanDispatchReport']);
    Route::get('salesman/dispatch-report/{customer}', [SalesmanController::class, 'salesmanCustomerDispatchCatalogs']);

    Route::middleware('auth:api')->get('/profile', [SalesmanController::class, 'profile']);
    Route::middleware('auth:api')->put('/salesman/change-password', [SalesmanController::class, 'changePassword']);

    Route::get('/routes', [RouteController::class, 'getRoutes']);
    Route::get('/customer-groups', [CustomerGroupController::class, 'getCustomerGroups']);
    Route::get('/branches', [BranchController::class, 'getBranches']);
    Route::get('/areas', [AreaController::class, 'byBranch']);
    Route::get('customer-history/{customer}', [CustomerController::class, 'customerHistory']);
    Route::get('/customer/history-details/{type}/{id}', [CustomerController::class, 'historyDetails']);
    // Route::get('customer/dispatch-details/{dispatch}', [CustomerController::class, 'dispatchDetails']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::get('/notifications/{id}', [NotificationController::class, 'show'])->whereNumber('id');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');

    Route::middleware('director.country')->group(function () {
        Route::get('director/dashboard', [DirectorController::class, 'dashboard']);
        Route::get('director/stock-summary', [StockMovementController::class, 'stockSummary']);
        Route::get('branch-stock-detail/{branch}', [BranchController::class, 'branchStockDetail']);
        Route::get('branch-stock-detail/{branch}/view-all', [BranchController::class, 'branchStockViewAll']);
        Route::get('branch-stock-detail/{branch}/catalog/{catalog?}', [BranchController::class, 'branchCatalogStockDetail']);
        Route::get('branch-stock-detail/{branch}/catalog/{catalog}/salesman/{salesman}/customers', [BranchController::class, 'salesmanCatalogCustomers']);
        Route::get('branch-stock-detail/{branch}/catalogs/{catalog}', [BranchController::class, 'branchCatalogStockDetail']);
        Route::get('branch-stock-detail/{branch}/category/{catalog?}', [BranchController::class, 'branchCatalogStockDetail']);
        Route::get('branch-stock-detail/{branch}/categories/{catalog}', [BranchController::class, 'branchCatalogStockDetail']);
        Route::get('branch-stock-detail/{branch}/stock-categories/{catalog}', [BranchController::class, 'branchCatalogStockDetail']);
        Route::get('director/top-salesmen', [SalesmanController::class, 'topSalesmen']);
        Route::get('director/customers', [DirectorController::class, 'directorsCustomerList']);
        Route::get('director/customer-details/{customerId}', [DirectorController::class, 'directorsCustomerDetails']);
        Route::get('director/customer-history/{customer}', [DirectorController::class, 'directorsCustomerHistory']);
        Route::get('director/customer-catalog-damages', [CustomerCatalogDamageController::class, 'index']);
        Route::post('director/customer-catalog-damages/{damage}/handover', [CustomerCatalogDamageController::class, 'handover']);

        // ------------- Director App - Stock / Dispatch Section -------------
        Route::get('director/current-stock', [DirectorStockController::class, 'currentStock']);
        Route::get('director/godown-stock', [DirectorStockController::class, 'godownStock']);
        Route::get('director/customer-visits', [DirectorController::class, 'customerVisits']);
        Route::get('director/customer-visit-timeline/{salesmanId}', [VisitController::class, 'customerVisitTimeline']);
        Route::get('director/today-dispatches', [DirectorStockController::class, 'todayDispatches']);
        Route::get('director/today-dispatches/{salesmanId}', [DirectorStockController::class, 'todaySalesmanDispatches']);
        Route::get('director/visit-analysis', [DirectorVisitAnalysisController::class, 'index']);
        Route::get('director/visit-analysis/most-visited-customers', [DirectorVisitAnalysisController::class, 'mostVisitedCustomers']);
        Route::get('director/visit-analysis/not-visited', [DirectorVisitAnalysisController::class, 'notVisited']);
        Route::get('director/catalog-dispatch', [DirectorController::class, 'catalogDispatchDashboard']);
        Route::get('director/stockout-catalog', [DirectorController::class, 'stockoutCatalogs']);
        Route::get('director/stock-incoming', [DirectorController::class, 'stockIncoming']);
        Route::get('director/today-stock-outs',[DirectorController::class, 'todayStockOuts']);
        Route::get('director/salesman/{id}/customers', [SalesmanController::class, 'salesmanCustomers']);
        Route::get('director/salesman-customers/{id?}', [SalesmanController::class, 'salesmanCustomers']);
        Route::get('director/customer/{customerId}/catalog-stock', [DirectorController::class, 'customerCatalogStock']);
        Route::get('director/customer-catalog-summary', [DirectorController::class, 'customerCatalogSummary']);
        Route::get('director/customer-without-catalog', [DirectorController::class, 'customerWithoutCatalog']);
        Route::post('director/upload-document', [DirectorController::class, 'uploadDocument']);
        Route::get('director/documents', [DirectorController::class, 'documents']);
        Route::put('director/container-status', [DirectorController::class,'updateShipmentStatus']);
        Route::delete('director/document-delete', [DirectorController::class,'deleteDocument']);

        });

    Route::get('salesman-list', [SalesmanController::class, 'salesmanList']);
    Route::get('salesman-details/{id}', [SalesmanController::class, 'salesmanDetails']);
    Route::get('salesman-customers/{id?}', [SalesmanController::class, 'salesmanCustomers']);
    Route::get('salesman-details/{id}/customers', [SalesmanController::class, 'salesmanCustomers']);
    Route::get('salesman/{id}/customers', [SalesmanController::class, 'salesmanCustomers']);
    Route::get('salesmen/{salesman}/customers', [SalesmanController::class, 'salesmanCustomers']);
    Route::get('salesmen/{salesmanId}/remaining-stock', [SalesmanController::class, 'salesmanRemainingStock'])->whereNumber('salesmanId');
    Route::get('salesmen/{salesmanId}/today-stock-outs', [SalesmanController::class, 'salesmanTodayStockOuts'])->whereNumber('salesmanId');

    Route::get('/activity-logs', [ActivityLogController::class, 'apiIndex']);
    Route::get('/activity-logs/{id}', [ActivityLogController::class, 'apiShow'])->whereNumber('id');

    Route::get('/catalog-stock-status', [CatalogStockStatusController::class, 'catalogStockStatus']);
    Route::get('/stock-incoming', [CatalogStockStatusController::class, 'stockIncoming']);

});
//  Route::get('/catalog-stock-status',[CatalogStockStatusController::class, 'catalogStockStatus']);
// Route::get('/stock-incoming', [CatalogStockStatusController::class, 'stockIncoming']);
