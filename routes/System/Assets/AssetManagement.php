<?php

use App\Http\Controllers\System\Assets\{AssetManagementController};
use Illuminate\Support\Facades\{Route};

$entity = "assets_management";

Route::post("/assign-asset-to-branch", [AssetManagementController::class, "assignAssetToBranch"])->name("$entity.assignAssetToBranch");
Route::post("/unassign-asset-from-branch", [AssetManagementController::class, "unassignAssetFromBranch"])->name("$entity.unassignAssetFromBranch");
Route::get("/get-asset-assignments", [AssetManagementController::class, "getAssetAssignments"])->name("$entity.getAssetAssignments");
Route::patch("/asset-in-branch/{id}", [AssetManagementController::class, "assetInBranch"])->name("$entity.assetInBranch");
Route::post("/assign-to-user", [AssetManagementController::class, "assignToUser"])->name("$entity.assignToUser");
Route::post("/unassign-to-user", [AssetManagementController::class, "unassignToUser"])->name("$entity.unassignToUser");

Route::get("", [AssetManagementController::class, "index"])->name("$entity.index");
Route::get("/init-params", [AssetManagementController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [AssetManagementController::class, "list"])->name("$entity.list");
