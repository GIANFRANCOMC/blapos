<?php

declare(strict_types=1);

use App\Http\Controllers\System\Finance\{CashSessionController};
use Illuminate\Support\Facades\{Route};

Route::get("/{id}/close-preview", [CashSessionController::class, "preview"])->whereNumber("id")->name("cash_sessions.preview");
Route::post("/open", [CashSessionController::class, "open"])->name("cash_sessions.open");
Route::post("/close", [CashSessionController::class, "close"])->name("cash_sessions.close");
