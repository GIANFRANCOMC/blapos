<?php

use App\Http\Controllers\System\Finance\{CashMovementExpenseController, CashMovementWorkspaceController, CashRegisterController, CashRegisterExpenseController, CashRegisterMovementController, CashRegisterSummaryController};
use Illuminate\Support\Facades\{Route};

$entity = "cash_registers";

Route::get("", [CashRegisterController::class, "index"])->name("$entity.index");
Route::get("/init-params", [CashRegisterController::class, "initParams"])->name("$entity.initParams");
Route::get("/list", [CashRegisterController::class, "list"])->name("$entity.list");
Route::get("/movements", [CashMovementWorkspaceController::class, "list"])->name("$entity.workspace.movements");
Route::get("/movements/init-params", [CashMovementWorkspaceController::class, "initParams"])->name("$entity.workspace.movements.initParams");
Route::post("/movements", [CashMovementWorkspaceController::class, "store"])->name("$entity.workspace.movements.store");
Route::get("/movements/export", [CashMovementWorkspaceController::class, "export"])->name("$entity.workspace.movements.export");
Route::get("/movements/expenses", [CashMovementExpenseController::class, "list"])->name("$entity.workspace.expenses");
Route::get("/movements/expenses/init-params", [CashMovementExpenseController::class, "initParams"])->name("$entity.workspace.expenses.initParams");
Route::post("/movements/expenses", [CashMovementExpenseController::class, "store"])->name("$entity.workspace.expenses.store");
Route::get("/movements/expenses/{expenseId}", [CashMovementExpenseController::class, "show"])->whereNumber("expenseId")->name("$entity.workspace.expenses.show");
Route::patch("/movements/expenses/{expenseId}/cancel", [CashMovementExpenseController::class, "cancel"])->whereNumber("expenseId")->name("$entity.workspace.expenses.cancel");
Route::get("/{id}/sessions", [CashRegisterController::class, "sessions"])->whereNumber("id")->name("$entity.sessions");
Route::get("/{id}/sessions/init-params", [CashRegisterController::class, "sessionParams"])->whereNumber("id")->name("$entity.sessions.initParams");
Route::get("/{id}/summary", [CashRegisterSummaryController::class, "data"])->whereNumber("id")->name("$entity.summary");
Route::get("/{id}/summary/init-params", [CashRegisterSummaryController::class, "initParams"])->whereNumber("id")->name("$entity.summary.initParams");
Route::get("/{id}/movements", [CashRegisterMovementController::class, "list"])->whereNumber("id")->name("$entity.movements");
Route::get("/{id}/movements/init-params", [CashRegisterMovementController::class, "initParams"])->whereNumber("id")->name("$entity.movements.initParams");
Route::post("/{id}/movements", [CashRegisterMovementController::class, "store"])->whereNumber("id")->name("$entity.movements.store");
Route::get("/{id}/movements/export", [CashRegisterMovementController::class, "export"])->whereNumber("id")->name("$entity.movements.export");
Route::get("/{id}/movements/expenses", [CashRegisterExpenseController::class, "list"])->whereNumber("id")->name("$entity.movements.expenses");
Route::get("/{id}/movements/expenses/init-params", [CashRegisterExpenseController::class, "initParams"])->whereNumber("id")->name("$entity.movements.expenses.initParams");
Route::post("/{id}/movements/expenses", [CashRegisterExpenseController::class, "store"])->whereNumber("id")->name("$entity.movements.expenses.store");
Route::get("/{id}/movements/expenses/{expenseId}", [CashRegisterExpenseController::class, "show"])->whereNumber(["id", "expenseId"])->name("$entity.movements.expenses.show");
Route::patch("/{id}/movements/expenses/{expenseId}/cancel", [CashRegisterExpenseController::class, "cancel"])->whereNumber(["id", "expenseId"])->name("$entity.movements.expenses.cancel");
