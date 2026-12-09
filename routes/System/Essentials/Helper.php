<?php

use App\Http\Controllers\System\Essentials\{HelperController};
use Illuminate\Support\Facades\{Route};

$entity = "helpers";

Route::get("/search-document-number", [HelperController::class, "searchDocumentNumber"])->name("$entity.searchDocumentNumber");
Route::post("/send-email", [HelperController::class, "sendEmail"])->name("$entity.sendEmail");
