<?php

declare(strict_types=1);

use App\Http\Controllers\System\Organizations\{BranchCashRegisterController, BranchController, BranchRestaurantLayoutController};
use Illuminate\Support\Facades\{Route};

$entity = "branches";

Route::get("/{branchId}/restaurantLayout", [BranchRestaurantLayoutController::class, "list"])->whereNumber("branchId")->name("$entity.restaurantLayout");
Route::post("/{branchId}/restaurantLayout/floors", [BranchRestaurantLayoutController::class, "storeFloor"])->whereNumber("branchId")->name("$entity.restaurantLayout.floors.store");
Route::patch("/{branchId}/restaurantLayout/floors/{floorId}", [BranchRestaurantLayoutController::class, "updateFloor"])->whereNumber(["branchId", "floorId"])->name("$entity.restaurantLayout.floors.update");
Route::post("/{branchId}/restaurantLayout/tables", [BranchRestaurantLayoutController::class, "storeTable"])->whereNumber("branchId")->name("$entity.restaurantLayout.tables.store");
Route::patch("/{branchId}/restaurantLayout/tables/{tableId}", [BranchRestaurantLayoutController::class, "updateTable"])->whereNumber(["branchId", "tableId"])->name("$entity.restaurantLayout.tables.update");
Route::patch("/{branchId}/restaurantLayout/tables/{tableId}/layout", [BranchRestaurantLayoutController::class, "updateTableLayout"])->whereNumber(["branchId", "tableId"])->name("$entity.restaurantLayout.tables.layout");

Route::get("/{branchId}/cashRegisters", [BranchCashRegisterController::class, "list"])->whereNumber("branchId")->name("$entity.cashRegisters");
Route::post("/{branchId}/cashRegisters", [BranchCashRegisterController::class, "store"])->whereNumber("branchId")->name("$entity.cashRegisters.store");
Route::patch("/{branchId}/cashRegisters/{registerId}", [BranchCashRegisterController::class, "update"])->whereNumber(["branchId", "registerId"])->name("$entity.cashRegisters.update");

Route::get("/series/audit", [BranchController::class, "seriesAudit"])->name("$entity.series.audit");
Route::get("/series/audit/export", [BranchController::class, "exportSeriesAudit"])->name("$entity.series.audit.export");
Route::get("/{id}/public-attendance-link", [BranchController::class, "publicAttendanceLink"])->name("$entity.public-attendance-link");

Route::get("", [BranchController::class, "index"])->name("$entity.index");
Route::get("/initParams", [BranchController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [BranchController::class, "list"])->name("$entity.list");
Route::post("", [BranchController::class, "store"])->name("$entity.store");
Route::patch("/{id}", [BranchController::class, "update"])->name("$entity.update");
