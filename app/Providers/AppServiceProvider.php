<?php

namespace App\Providers;

use App\Contracts\Repositories\ActivityLogRepositoryInterface;
use App\Contracts\Repositories\BeatPlannerRepositoryInterface;
use App\Contracts\Repositories\BranchRepositoryInterface;
use App\Contracts\Repositories\CatalogAllocationRepositoryInterface;
use App\Contracts\Repositories\CatalogBatchRepositoryInterface;
use App\Contracts\Repositories\CatalogCategoryRepositoryInterface;
use App\Contracts\Repositories\CatalogDispatchRepositoryInterface;
use App\Contracts\Repositories\CatalogPerformanceReportRepositoryInterface;
use App\Contracts\Repositories\CatalogRepositoryInterface;
use App\Contracts\Repositories\CatalogStockReportRepositoryInterface;
use App\Contracts\Repositories\CatalogStockRepositoryInterface;
use App\Contracts\Repositories\CatalogStockTransferRepositoryInterface;
use App\Contracts\Repositories\CountryRepositoryInterface;
use App\Contracts\Repositories\CustomerPerformanceReportRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DashboardRepositoryInterface;
use App\Contracts\Repositories\RoleRepositoryInterface;
use App\Contracts\Repositories\SalesmanPerformanceReportRepositoryInterface;
use App\Contracts\Repositories\SalesmanRepositoryInterface;
use App\Contracts\Repositories\StockMovementRepositoryInterface;
use App\Contracts\Repositories\StockTransferReportRepositoryInterface;
use App\Contracts\Repositories\UserRepositoryInterface;
use App\Contracts\Repositories\VisitDispatchReportRepositoryInterface;
use App\Contracts\Repositories\VisitRepositoryInterface;
use App\Repositories\ActivityLogRepository;
use App\Repositories\BeatPlannerRepository;
use App\Repositories\BranchRepository;
use App\Repositories\CatalogAllocationRepository;
use App\Repositories\CatalogBatchRepository;
use App\Repositories\CatalogCategoryRepository;
use App\Repositories\CatalogDispatchRepository;
use App\Repositories\CatalogPerformanceReportRepository;
use App\Repositories\CatalogRepository;
use App\Repositories\CatalogStockReportRepository;
use App\Repositories\CatalogStockRepository;
use App\Repositories\CatalogStockTransferRepository;
use App\Repositories\CountryRepository;
use App\Repositories\CustomerPerformanceReportRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\RoleRepository;
use App\Repositories\SalesmanPerformanceReportRepository;
use App\Repositories\SalesmanRepository;
use App\Repositories\StockMovementRepository;
use App\Repositories\StockTransferReportRepository;
use App\Repositories\UserRepository;
use App\Repositories\VisitDispatchReportRepository;
use App\Repositories\VisitRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(CountryRepositoryInterface::class, CountryRepository::class);
        $this->app->bind(CatalogCategoryRepositoryInterface::class, CatalogCategoryRepository::class);
        $this->app->bind(BranchRepositoryInterface::class, BranchRepository::class);
        $this->app->bind(SalesmanRepositoryInterface::class, SalesmanRepository::class);
        $this->app->bind(CustomerRepositoryInterface::class, CustomerRepository::class);
        $this->app->bind(CatalogRepositoryInterface::class, CatalogRepository::class);
        $this->app->bind(CatalogBatchRepositoryInterface::class, CatalogBatchRepository::class);
        $this->app->bind(CatalogStockRepositoryInterface::class, CatalogStockRepository::class);
        $this->app->bind(CatalogAllocationRepositoryInterface::class, CatalogAllocationRepository::class);
        $this->app->bind(CatalogStockTransferRepositoryInterface::class, CatalogStockTransferRepository::class);
        $this->app->bind(StockMovementRepositoryInterface::class, StockMovementRepository::class);
        $this->app->bind(StockTransferReportRepositoryInterface::class, StockTransferReportRepository::class);
        $this->app->bind(CatalogStockReportRepositoryInterface::class, CatalogStockReportRepository::class);
        $this->app->bind(VisitRepositoryInterface::class, VisitRepository::class);
        $this->app->bind(CatalogDispatchRepositoryInterface::class, CatalogDispatchRepository::class);
        $this->app->bind(VisitDispatchReportRepositoryInterface::class, VisitDispatchReportRepository::class);
        $this->app->bind(CustomerPerformanceReportRepositoryInterface::class, CustomerPerformanceReportRepository::class);
        $this->app->bind(SalesmanPerformanceReportRepositoryInterface::class, SalesmanPerformanceReportRepository::class);
        $this->app->bind(CatalogPerformanceReportRepositoryInterface::class, CatalogPerformanceReportRepository::class);
        $this->app->bind(DashboardRepositoryInterface::class, DashboardRepository::class);
        $this->app->bind(BeatPlannerRepositoryInterface::class, BeatPlannerRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(ActivityLogRepositoryInterface::class, ActivityLogRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });
    }
}
