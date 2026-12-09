<?php

use App\Http\Controllers\Platform\{HttpErrorController, HttpErrorExportController, PlatformAuthController, PlatformProfileController, PlatformShellController, TenantController};
use Illuminate\Support\Facades\{Route};

Route::get("/login", [PlatformAuthController::class, "create"])->name("platform.login");
Route::post("/login", [PlatformAuthController::class, "store"])->middleware("throttle:platform-login")->name("platform.login.store");

Route::middleware("platform.auth")->group(function(): void {

    Route::get("/", fn() => redirect()->route("platform.tenants.index"))->name("platform.home");
    Route::post("/logout", [PlatformAuthController::class, "destroy"])->name("platform.logout");
    Route::patch("/api/profile", [PlatformProfileController::class, "update"])
        ->middleware("throttle:platform-write")
        ->name("platform.api.profile.update");

    Route::get("/tenants", PlatformShellController::class)->name("platform.tenants.index");
    Route::get("/tenants/{tenant}", PlatformShellController::class)->name("platform.tenants.show");
    Route::get("/http-errors", PlatformShellController::class)->name("platform.httpErrors.index");

    Route::get("/api/http-errors/tenant-options", [HttpErrorController::class, "tenantOptions"])->name("platform.api.httpErrors.tenantOptions");
    Route::get("/api/http-errors", [HttpErrorController::class, "index"])->name("platform.api.httpErrors.index");
    Route::post("/api/http-errors/exports", [HttpErrorExportController::class, "store"])->middleware("throttle:platform-write")->name("platform.api.httpErrors.exports.store");
    Route::get("/api/http-errors/exports/{uuid}", [HttpErrorExportController::class, "show"])->whereUuid("uuid")->name("platform.api.httpErrors.exports.show");
    Route::post("/api/http-errors/exports/{uuid}/advance", [HttpErrorExportController::class, "advance"])->whereUuid("uuid")->middleware("throttle:platform-export-advance")->name("platform.api.httpErrors.exports.advance");
    Route::post("/api/http-errors/exports/{uuid}/cancel", [HttpErrorExportController::class, "cancel"])->whereUuid("uuid")->middleware("throttle:platform-write")->name("platform.api.httpErrors.exports.cancel");
    Route::get("/api/http-errors/exports/{uuid}/download", [HttpErrorExportController::class, "download"])->whereUuid("uuid")->name("platform.api.httpErrors.exports.download");
    Route::get("/api/http-errors/{uuid}", [HttpErrorController::class, "show"])->whereUuid("uuid")->name("platform.api.httpErrors.show");

    Route::prefix("/api/tenants")->name("platform.api.tenants.")->group(function(): void {

        Route::get("/", [TenantController::class, "index"])->name("index");
        Route::post("/", [TenantController::class, "store"])->middleware("throttle:platform-provision")->name("store");
        Route::get("/{tenant}", [TenantController::class, "show"])->name("show");
        Route::get("/{tenant}/http-errors", [HttpErrorController::class, "tenantIndex"])->whereUuid("tenant")->name("httpErrors.index");
        Route::post("/{tenant}/http-errors/exports", [HttpErrorExportController::class, "tenantStore"])->whereUuid("tenant")->middleware("throttle:platform-write")->name("httpErrors.exports.store");
        Route::get("/{tenant}/http-errors/{uuid}", [HttpErrorController::class, "tenantShow"])->whereUuid("tenant")->whereUuid("uuid")->name("httpErrors.show");
        Route::patch("/{tenant}/status", [TenantController::class, "status"])->middleware("throttle:platform-write")->name("status");
        Route::put("/{tenant}/modules", [TenantController::class, "modules"])->middleware("throttle:platform-write")->name("modules");
        Route::post("/{tenant}/announcements", [TenantController::class, "announcement"])->middleware("throttle:platform-write")->name("announcements.store");
        Route::patch("/{tenant}/announcements/{announcement}", [TenantController::class, "announcementStatus"])
            ->middleware("throttle:platform-write")
            ->name("announcements.status");

    });

});

Route::fallback(fn() => abort(404));
