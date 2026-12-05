<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashWorkspaceFilterRequest, CashWorkspaceRequest, StoreCashWorkspaceExpenseRequest};
use App\Services\System\Finance\{CashMovementWorkspaceOptionsService, MiscExpenseService};
use DomainException;
use Illuminate\Http\{JsonResponse};

final class CashMovementExpenseController extends BaseController {
    public function initParams(CashWorkspaceRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => CashMovementWorkspaceOptionsService::expenses($this->getAuthUser())]);
    }

    public function list(CashWorkspaceFilterRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => MiscExpenseService::paginateWorkspace($request->filters(), $this->getUserId(), $request->validated("cursor"))]);
    }

    public function show(int $expenseId, CashWorkspaceRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => MiscExpenseService::detail($expenseId, $this->getUserId())]);
    }

    public function store(StoreCashWorkspaceExpenseRequest $request): JsonResponse {
        try {
            $expense = MiscExpenseService::createWorkspace($this->getUserId(), $request->validated());

            return response()->json(["bool" => true, "msg" => "Gasto registrado correctamente.", "data" => $expense->only(["id", "status"])], 201);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    public function cancel(int $expenseId, CashWorkspaceRequest $request): JsonResponse {
        try {
            $expense = MiscExpenseService::cancel($expenseId, $this->getUserId());

            return response()->json(["bool" => true, "msg" => "Gasto anulado correctamente.", "data" => $expense->only(["id", "status"])]);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    protected function getTranslationNamespace(): string {
        return "System.Finance.misc_expenses";
    }
}
