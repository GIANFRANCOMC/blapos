<?php

use App\Http\Controllers\System\Customers\{CustomerController, CustomerExportController, CustomerHistoryController};
use Illuminate\Support\Facades\{Route};

$entity = "customers";

Route::get("", [CustomerController::class, "index"])->name("$entity.index");
Route::get("/initParams", [CustomerController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [CustomerController::class, "list"])->name("$entity.list");
Route::get("/export", [CustomerController::class, "export"])->name("$entity.export");
Route::post("/exports", [CustomerExportController::class, "store"])->name("$entity.export.store");
Route::get("/exports/{uuid}", [CustomerExportController::class, "show"])->whereUuid("uuid")->name("$entity.export.show");
Route::post("/exports/{uuid}/advance", [CustomerExportController::class, "advance"])->whereUuid("uuid")->name("$entity.export.advance");
Route::delete("/exports/{uuid}", [CustomerExportController::class, "destroy"])->whereUuid("uuid")->name("$entity.export.destroy");
Route::get("/exports/{uuid}/download", [CustomerExportController::class, "download"])->whereUuid("uuid")->name("$entity.export.download");
Route::get("/import", [CustomerController::class, "importTemplate"])->name("$entity.import.template");
Route::post("/import", [CustomerController::class, "import"])->name("$entity.import");
Route::post("", [CustomerController::class, "store"])->name("$entity.store");
Route::patch("/{id}", [CustomerController::class, "update"])->name("$entity.update");
Route::get("/getSubscriptions/{id}", [CustomerController::class, "getSubscriptions"])->name("$entity.getSubscriptions");
Route::post("/registerBiometricFingerprint/{id}", [CustomerController::class, "registerBiometricFingerprint"])->name("$entity.registerBiometricFingerprint");
Route::get("/{id}/history", [CustomerHistoryController::class, "show"])->whereNumber("id")->name("$entity.history");
Route::get("/{id}/historySummary", [CustomerHistoryController::class, "summary"])->whereNumber("id")->name("$entity.historySummary");
Route::get("/{id}", [CustomerController::class, "show"])->whereNumber("id")->name("$entity.show");
