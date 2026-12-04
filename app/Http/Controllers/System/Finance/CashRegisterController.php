<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashRegisterContextRequest, CashRegisterSessionsRequest, StoreCashRegisterRequest};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Finance\{CashPageActions, CashRegisterAccess, CashRegisterConfigService, CashRegisterOptionsService, CashRegisterService, CashSessionService};
use Illuminate\Http\{JsonResponse};

final class CashRegisterController extends BaseController {

    public function __construct(private readonly CashRegisterService $service) {

    }

    public function getTranslationNamespace(): string {

        return "cash_registers";

    }

    public function index() {

        return view("System/general/Finance/cash_registers/main");

    }

    public function initParams(): JsonResponse {

        $actions = CashPageActions::forActor($this->getAuthUser(), "registers");
        $page = $actions["create"] || $actions["operate"] ? "main" : "directory";
        $params = clone CashRegisterConfigService::getInitParams($page, $this->getUserId());
        $params->config = clone $params->config;
        $params->config->actions = $actions;
        $params->config->tabs = CashPageActions::tabsForActor($this->getAuthUser());
        $params->config->statuses = CashRegisterOptionsService::statuses();

        return response()->json($params);

    }

    public function list(): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->listRegisters($this->getUserId(), CashPageActions::forActor($this->getAuthUser(), "registers")),
        ]);

    }

    public function sessions(int $id, CashRegisterSessionsRequest $request, CashSessionService $sessions): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $sessions->listRegisterSessions($id, $request->filters(), $this->getUserId(), $request->validated("cursor")),
        ]);

    }

    public function sessionParams(int $id, CashRegisterContextRequest $request): JsonResponse {

        CashRegisterAccess::findVisible($this->getUserId(), $id);

        return response()->json(["bool" => true, "data" => [
            "paymentMethods" => CompanyReferenceDataService::forUser($this->getUserId())->paymentMethodOptionsFor("sale"),
            "statuses" => CashRegisterOptionsService::statuses(),
        ]]);

    }

    public function store(StoreCashRegisterRequest $request): JsonResponse {

        try {

            $register = $this->service->createRegister(
                $this->getUserId(),
                $request->validated()
            );

            return response()->json([
                "bool" => true,
                "msg" => "Caja registrada correctamente.",
                "data" => $register->only(["id", "status"]),
            ]);

        }catch(\Throwable $exception) {

            return response()->json([
                "bool" => false,
                "msg" => $exception->getMessage(),
            ], 422);

        }

    }

}
