<?php

use App\Http\Controllers\System\Customers\{CustomerComplaintController, CustomerController, CustomerExportController, CustomerHistoryController, CustomerNotificationController, CustomerSubscriptionController};
use Illuminate\Support\Facades\{Route};

$entity = "customers";

Route::get("", [CustomerController::class, "index"])->name("$entity.index");
Route::get("/init-params", [CustomerController::class, "initParams"])->name("$entity.initParams");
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
Route::get("/get-subscriptions/{id}", [CustomerController::class, "getSubscriptions"])->name("$entity.getSubscriptions");
Route::post("/register-biometric-fingerprint/{id}", [CustomerController::class, "registerBiometricFingerprint"])->name("$entity.registerBiometricFingerprint");
Route::get("/{id}/history", [CustomerHistoryController::class, "show"])->whereNumber("id")->name("$entity.history");
Route::get("/{id}/history-summary", [CustomerHistoryController::class, "summary"])->whereNumber("id")->name("$entity.historySummary");
Route::get("/{id}/notifications", [CustomerNotificationController::class, "index"])->whereNumber("id")->name("$entity.notifications");
Route::get("/{id}/notifications/{notification}", [CustomerNotificationController::class, "show"])->whereNumber("id")->whereNumber("notification")->name("$entity.notifications.show");
Route::patch("/{id}/notifications/{notification}/retry", [CustomerNotificationController::class, "retry"])->whereNumber("id")->whereNumber("notification")->name("$entity.retryNotification");
Route::get("/{id}/subscriptions", [CustomerSubscriptionController::class, "index"])->whereNumber("id")->name("$entity.subscriptions");
Route::get("/{id}/subscriptions/{subscription}", [CustomerSubscriptionController::class, "show"])->whereNumber("id")->whereNumber("subscription")->name("$entity.subscriptions.show");
Route::get("/{id}/complaints", [CustomerComplaintController::class, "index"])->whereNumber("id")->name("$entity.complaints");
Route::get("/{id}/complaints/{complaint}", [CustomerComplaintController::class, "show"])->whereNumber("id")->whereNumber("complaint")->name("$entity.complaints.show");
Route::get("/{id}/complaints/{complaint}/attachments/{attachment}/download", [CustomerComplaintController::class, "downloadAttachment"])->whereNumber("id")->whereNumber("complaint")->whereNumber("attachment")->name("$entity.complaints.attachments.download");
Route::get("/{id}", [CustomerController::class, "show"])->whereNumber("id")->name("$entity.show");
