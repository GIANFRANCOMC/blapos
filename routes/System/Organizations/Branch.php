<?php

declare(strict_types=1);

use App\Http\Controllers\System\Organizations\{BranchCashRegisterController, BranchController, BranchRestaurantLayoutController};
use Illuminate\Support\Facades\{Route};

$entity = "branches";

Route::get("/{branchId}/restaurant-layout", [BranchRestaurantLayoutController::class, "list"])->whereNumber("branchId")->name("$entity.restaurantLayout");
Route::post("/{branchId}/restaurant-layout/floors", [BranchRestaurantLayoutController::class, "storeFloor"])->whereNumber("branchId")->name("$entity.restaurantLayout.floors.store");
Route::patch("/{branchId}/restaurant-layout/floors/{floorId}", [BranchRestaurantLayoutController::class, "updateFloor"])->whereNumber(["branchId", "floorId"])->name("$entity.restaurantLayout.floors.update");
Route::post("/{branchId}/restaurant-layout/areas", [BranchRestaurantLayoutController::class, "storeArea"])->whereNumber("branchId")->name("$entity.restaurantLayout.areas.store");
Route::patch("/{branchId}/restaurant-layout/areas/{areaId}", [BranchRestaurantLayoutController::class, "updateArea"])->whereNumber(["branchId", "areaId"])->name("$entity.restaurantLayout.areas.update");
Route::post("/{branchId}/restaurant-layout/tables", [BranchRestaurantLayoutController::class, "storeTable"])->whereNumber("branchId")->name("$entity.restaurantLayout.tables.store");
Route::patch("/{branchId}/restaurant-layout/tables/{tableId}", [BranchRestaurantLayoutController::class, "updateTable"])->whereNumber(["branchId", "tableId"])->name("$entity.restaurantLayout.tables.update");
Route::patch("/{branchId}/restaurant-layout/tables/{tableId}/layout", [BranchRestaurantLayoutController::class, "updateTableLayout"])->whereNumber(["branchId", "tableId"])->name("$entity.restaurantLayout.tables.layout");

Route::get("/{branchId}/cash-registers", [BranchCashRegisterController::class, "list"])->whereNumber("branchId")->name("$entity.cashRegisters");
Route::post("/{branchId}/cash-registers", [BranchCashRegisterController::class, "store"])->whereNumber("branchId")->name("$entity.cashRegisters.store");
Route::patch("/{branchId}/cash-registers/{registerId}", [BranchCashRegisterController::class, "update"])->whereNumber(["branchId", "registerId"])->name("$entity.cashRegisters.update");

Route::get("/{id}/public-attendance-link", [BranchController::class, "publicAttendanceLink"])->name("$entity.public-attendance-link");

Route::get("", [BranchController::class, "index"])->name("$entity.index");
Route::get("/init-params", [BranchController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [BranchController::class, "list"])->name("$entity.list");
Route::post("", [BranchController::class, "store"])->name("$entity.store");
Route::patch("/{id}", [BranchController::class, "update"])->whereNumber("id")->name("$entity.update");
