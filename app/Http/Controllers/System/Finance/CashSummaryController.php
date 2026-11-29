<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashFilterRequest};
use App\Services\System\Finance\{CashRegisterService};
use Illuminate\Contracts\View\{View};
use Illuminate\Http\{JsonResponse};

final class CashSummaryController extends BaseController {

    public function __construct(private readonly CashRegisterService $service) {

    }

    public function index(): View {

        return view("System/general/Finance/cash_summary/main");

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
