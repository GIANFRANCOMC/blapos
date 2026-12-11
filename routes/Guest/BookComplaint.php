<?php

use App\Http\Controllers\Guest\{BookComplaintController};
use Illuminate\Support\Facades\{Route};

$entity = "guest.book_complaints";

Route::get("", [BookComplaintController::class, "index"])->name("$entity.index");
Route::get("/init-params", [BookComplaintController::class, "initParams"])->name("$entity.initParams");
Route::post("", [BookComplaintController::class, "store"])
    ->middleware("throttle:guest-complaints")
    ->name("$entity.store");
Route::get("/status/{trackingCode}", [BookComplaintController::class, "status"])
    ->middleware("throttle:guest-status")
    ->name("$entity.status");
