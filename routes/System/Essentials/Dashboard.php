<?php

use App\Http\Controllers\System\Essentials\{DashboardController};
use Illuminate\Support\Facades\{Route};

$entity = "dashboard";

Route::get("", [DashboardController::class, "index"])->name("$entity.index");
Route::get("/init-params", [DashboardController::class, "initParams"])->name("$entity.initParams");
Route::get("/init-data", [DashboardController::class, "initData"])->name("$entity.initData");
