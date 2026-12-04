<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CancelMiscExpenseRequest, MiscExpenseFilterRequest, StoreMiscExpenseRequest};
use App\Services\System\Finance\{CashPageActions, MiscExpenseConfigService, MiscExpenseService};
use Illuminate\Http\{JsonResponse};

final class MiscExpenseController extends BaseController {

    private const TRANSLATION_NAMESPACE = "System.Finance.misc_expenses";

    public function index() {

        return view("System/general/Finance/misc_expenses/main");

    }

    public function initParams(): JsonResponse {

        $config = MiscExpenseConfigService::forUser($this->getUserId());
        $config["actions"] = CashPageActions::forActor($this->getAuthUser(), "expenses");

        return response()->json(["bool" => true, "data" => $config]);

    }

    public function list(MiscExpenseFilterRequest $request) {

        return MiscExpenseService::paginate(
            $request->validated(),
            $this->getUserId(),
            $this->getPerPage($request, Utilities::$per_page_default),
            $request->validated("cursor")
        );

    }

    public function store(StoreMiscExpenseRequest $request): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "msg" => "Gasto registrado correctamente.",
                "data" => MiscExpenseService::create($this->getUserId(), $request->validated())->only(["id", "status"]),
            ], 201);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function cancel(CancelMiscExpenseRequest $request, int $id): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "msg" => "Gasto anulado correctamente.",
                "data" => MiscExpenseService::cancel($id, $this->getUserId())->only(["id", "status"]),
            ]);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
