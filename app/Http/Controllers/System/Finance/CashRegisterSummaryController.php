<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashRegisterContextRequest, CashRegisterSummaryRequest};
use App\Services\System\Finance\{CashRegisterProfileOptionsService, CashSummaryService};
use Illuminate\Http\{JsonResponse};

final class CashRegisterSummaryController extends BaseController {
    public function __construct(private readonly CashSummaryService $service) {
    }

    public function initParams(int $id, CashRegisterContextRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => CashRegisterProfileOptionsService::summary($this->getAuthUser(), $id)]);
    }

    public function data(int $id, CashRegisterSummaryRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => $this->service->registerSummary($id, $request->filters(), $this->getUserId())]);
    }

    protected function getTranslationNamespace(): string {
        return "System.Finance.cash_summary";
    }
}
