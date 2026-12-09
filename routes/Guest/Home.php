<?php

use App\Http\Controllers\Guest\{HomeController};
use Illuminate\Support\Facades\{Route};

$entity = "guest.home";

Route::get("", [HomeController::class, "index"])->name("$entity.index");
Route::get("/init-params", [HomeController::class, "initParams"])->name("$entity.initParams");
Route::get("/init-data", [HomeController::class, "initData"])->name("$entity.initData");
