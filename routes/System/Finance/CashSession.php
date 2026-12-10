<?php

declare(strict_types=1);

use App\Http\Controllers\System\Finance\{CashSessionController};
use Illuminate\Support\Facades\{Route};

Route::get("/{id}/close-preview", [CashSessionController::class, "preview"])->whereNumber("id")->name("cash_sessions.preview");
Route::get("/{id}/inventory-count", [CashSessionController::class, "inventoryCountPage"])->whereNumber("id")->name("cash_sessions.inventory-count.page");
Route::put("/{id}/inventory-count", [CashSessionController::class, "saveInventoryCountBatch"])->whereNumber("id")->name("cash_sessions.inventory-count.save");
Route::post("/{id}/inventory-count/use-system-stock", [CashSessionController::class, "fillPendingInventoryCounts"])->whereNumber("id")->name("cash_sessions.inventory-count.fill");
Route::post("/open", [CashSessionController::class, "open"])->name("cash_sessions.open");
Route::post("/close", [CashSessionController::class, "close"])->name("cash_sessions.close");
