<?php

use App\Http\Controllers\System\Finance\{CashRegisterController, CashRegisterExpenseController, CashRegisterMovementController, CashRegisterSummaryController};
use Illuminate\Support\Facades\{Route};

$entity = "cash_registers";

Route::get("", [CashRegisterController::class, "index"])->name("$entity.index");
Route::get("/initParams", [CashRegisterController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [CashRegisterController::class, "list"])->name("$entity.list");
Route::get("/{id}/sessions", [CashRegisterController::class, "sessions"])->whereNumber("id")->name("$entity.sessions");
Route::get("/{id}/sessions/initParams", [CashRegisterController::class, "sessionParams"])->whereNumber("id")->name("$entity.sessions.initParams");
Route::get("/{id}/summary", [CashRegisterSummaryController::class, "data"])->whereNumber("id")->name("$entity.summary");
Route::get("/{id}/summary/initParams", [CashRegisterSummaryController::class, "initParams"])->whereNumber("id")->name("$entity.summary.initParams");
Route::get("/{id}/movements", [CashRegisterMovementController::class, "list"])->whereNumber("id")->name("$entity.movements");
Route::get("/{id}/movements/initParams", [CashRegisterMovementController::class, "initParams"])->whereNumber("id")->name("$entity.movements.initParams");
Route::post("/{id}/movements", [CashRegisterMovementController::class, "store"])->whereNumber("id")->name("$entity.movements.store");
Route::get("/{id}/movements/export", [CashRegisterMovementController::class, "export"])->whereNumber("id")->name("$entity.movements.export");
Route::get("/{id}/miscExpenses", [CashRegisterExpenseController::class, "list"])->whereNumber("id")->name("$entity.miscExpenses");
Route::get("/{id}/miscExpenses/initParams", [CashRegisterExpenseController::class, "initParams"])->whereNumber("id")->name("$entity.miscExpenses.initParams");
Route::post("/{id}/miscExpenses", [CashRegisterExpenseController::class, "store"])->whereNumber("id")->name("$entity.miscExpenses.store");
Route::patch("/{id}/miscExpenses/{expenseId}/cancel", [CashRegisterExpenseController::class, "cancel"])->whereNumber(["id", "expenseId"])->name("$entity.miscExpenses.cancel");
Route::post("", [CashRegisterController::class, "store"])->name("$entity.store");
