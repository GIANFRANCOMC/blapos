<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashRegisterContextRequest, CashRegisterSessionsRequest};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Finance\{CashPageActions, CashRegisterAccess, CashRegisterConfigService, CashRegisterOptionsService, CashRegisterService, CashSessionService};
use Illuminate\Http\{JsonResponse, Request};

final class CashRegisterController extends BaseController {

    public function __construct(private readonly CashRegisterService $service) {

    }

    public function getTranslationNamespace(): string {

        return "cash_registers";

    }

    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Finance/cash_registers/main.js"]);

    }

    public function initParams(): JsonResponse {

        $actions = CashPageActions::forActor($this->getAuthUser(), "registers");
        $page = $actions["create"] || $actions["operate"] ? "main" : "directory";
        $params = clone CashRegisterConfigService::getInitParams($page, $this->getUserId());
        $params->config = clone $params->config;
        $params->config->actions = $actions;
        $params->config->tabs = CashPageActions::tabsForActor($this->getAuthUser());
        $params->config->workspace = CashPageActions::workspaceForActor($this->getAuthUser());
        $params->config->movementSources = CashPageActions::movementSourcesForActor($this->getAuthUser());
        $params->config->movementActions = CashPageActions::movementActionsForActor($this->getAuthUser());
        $params->config->statuses = CashRegisterOptionsService::statuses();
        if($actions["operate"]) {
            $routeParameters = ["id" => "__SESSION__"];
            $params->config->inventoryCountRoutes = [
                "page" => route("cash_sessions.inventory-count.page", $routeParameters, false),
                "save" => route("cash_sessions.inventory-count.save", $routeParameters, false),
                "fill" => route("cash_sessions.inventory-count.fill", $routeParameters, false),
            ];
        }

        return response()->json($params);

    }

    public function list(Request $request): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->listRegisters(
                $this->getUserId(),
                CashPageActions::forActor($this->getAuthUser(), "registers"),
                $request->input("sort_direction") === "desc" ? "desc" : "asc"
            ),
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

}
