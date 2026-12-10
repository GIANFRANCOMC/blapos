<?php

namespace App\Providers;

use App\Exceptions\{ErrorReference};
use App\Models\System\Finance\{CashRegister, PaymentMethod, PaymentMethodVariant, Tax};
use App\Models\System\Organizations\{Branch, CompanySetting, CompanySubSection, Role, RoleSubSection, User};
use App\Observers\System\Organizations\{BusinessAuditObserver, CompanySubSectionObserver, RoleObserver, RoleSubSectionObserver};
use App\Services\Security\{ErrorReferenceService};
use App\Services\System\Tenancy\{BranchContext, TenantCompanyContext, TenantContext, TenantExcelTransactionHandler};
use App\Support\System\{NavigationCacheRevision};
use App\View\Components\System\{SystemGuestLayout};
use Illuminate\Support\Facades\{Blade, View};
use Illuminate\Support\{ServiceProvider};
use Laravel\Sanctum\{Sanctum};
use Maatwebsite\Excel\Transactions\{TransactionManager};

class AppServiceProvider extends ServiceProvider {

    /**
     * Register any application services.
     */
    public function register(): void {

        // La migración inicial del tenant ya crea personal_access_tokens.
        Sanctum::ignoreMigrations();

        $this->app->singleton(TenantContext::class);
        $this->app->scoped(TenantCompanyContext::class);
        $this->app->scoped(BranchContext::class);
        $this->app->scoped(NavigationCacheRevision::class);
        $this->callAfterResolving(TransactionManager::class, static function(TransactionManager $manager): void {
            $manager->extend('db', static fn() => new TenantExcelTransactionHandler);
        });

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void {

        Blade::component("system-guest-layout", SystemGuestLayout::class);
        // Registered once, resolves the current Request; no View::share or captured tenant/request state.
        View::composer(["errors.*", "errors::*"], static function($view): void {

            $state = $view->getData()["_errorReferenceState"] ?? null;
            $reference = $state instanceof ErrorReference ? $state : app(ErrorReferenceService::class)->reference(request());
            $view->with("errorReference", $reference->id);

        });

        CompanySubSection::observe(CompanySubSectionObserver::class);
        Role::observe(RoleObserver::class);
        RoleSubSection::observe(RoleSubSectionObserver::class);

        foreach([
            Branch::class,
            CashRegister::class,
            CompanySetting::class,
            PaymentMethod::class,
            PaymentMethodVariant::class,
            Role::class,
            RoleSubSection::class,
            Tax::class,
            User::class,
        ] as $auditedModel) {

            $auditedModel::observe(BusinessAuditObserver::class);

        }

    }

}
