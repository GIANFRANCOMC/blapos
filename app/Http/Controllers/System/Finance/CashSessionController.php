<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashFilterRequest, CloseCashSessionRequest, OpenCashSessionRequest};
use App\Services\System\Finance\{CashRegisterOptionsService, CashSessionConfigService, CashSessionService};
use Illuminate\Contracts\View\{View};
use Illuminate\Http\{JsonResponse};
use RuntimeException;

final class CashSessionController extends BaseController {

    public function __construct(private readonly CashSessionService $service) {

    }

    public function index(): View {

        return view("System/general/Finance/cash_sessions/main");

    }

    public function initParams(): JsonResponse {

        $params = clone CashSessionConfigService::getInitParams("main", $this->getUserId());
        $params->config = clone $params->config;
        // Open-session state is fresh for every request, outside reference-data cache.
        $params->config->registers = CashRegisterOptionsService::registers($this->getUserId(), false);

        return response()->json($params);

    }

    public function list(CashFilterRequest $request): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->listSessions(
                $request->filters(),
                $this->getPerPage($request),
                $this->getUserId(),
                $request->validated("cursor")
            ),
        ]);

    }

    public function preview(int $id): JsonResponse {

        try {

            return response()->json(["bool" => true, "data" => $this->service->prepareClose($this->getUserId(), $id)]);

        }catch(RuntimeException $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function open(OpenCashSessionRequest $request): JsonResponse {

        try {

            $session = $this->service->openSession($this->getUserId(), $request->validated());

            return response()->json(["bool" => true, "msg" => "Caja aperturada correctamente.", "data" => $session->only(["id", "cash_register_id", "status"])]);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function close(CloseCashSessionRequest $request): JsonResponse {

        try {

            $session = $this->service->closeSession($this->getUserId(), $request->validated());

            return response()->json([
                "bool" => true,
                "msg" => "Caja cerrada correctamente. Revisa el arqueo para confirmar diferencias.",
                "data" => $session->only(["id", "cash_register_id", "status"]),
            ]);

        }catch(RuntimeException $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    protected function getTranslationNamespace(): string {

        return "System.Finance.cash_sessions";

    }

}
