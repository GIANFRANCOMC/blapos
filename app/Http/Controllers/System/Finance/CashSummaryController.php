<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashFilterRequest};
use App\Services\System\Finance\{CashRegisterOptionsService, CashSummaryConfigService, CashSummaryService};
use Illuminate\Contracts\View\{View};
use Illuminate\Http\{JsonResponse};

final class CashSummaryController extends BaseController {

    public function __construct(private readonly CashSummaryService $service) {

    }

    public function index(): View {

        return view("System/general/Finance/cash_summary/main");

    }

    public function initParams(): JsonResponse {

        $params = clone CashSummaryConfigService::getInitParams("main", $this->getUserId());
        $params->config = clone $params->config;
        // Open-session state is fresh for every request, outside reference-data cache.
        $params->config->registers = CashRegisterOptionsService::registers($this->getUserId(), false);

        return response()->json($params);

    }

    public function data(CashFilterRequest $request): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->summary(
                $request->filters(),
                $this->getUserId()
            ),
        ]);

    }

    protected function getTranslationNamespace(): string {

        return "System.Finance.cash_summary";

    }

}
