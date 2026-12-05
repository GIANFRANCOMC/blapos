<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashRegisterContextRequest, CashRegisterPanelFilterRequest, StoreCashRegisterExpenseRequest};
use App\Services\System\Finance\{CashRegisterProfileOptionsService, MiscExpenseService};
use DomainException;
use Illuminate\Http\{JsonResponse};

final class CashRegisterExpenseController extends BaseController {
    public function show(int $id, int $expenseId, CashRegisterContextRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => MiscExpenseService::detail($expenseId, $this->getUserId(), $id)]);
    }

    public function initParams(int $id, CashRegisterContextRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => CashRegisterProfileOptionsService::expenses($this->getAuthUser(), $id)]);
    }

    public function list(int $id, CashRegisterPanelFilterRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => MiscExpenseService::paginateRegister($id, $request->filters(), $this->getUserId(), $request->validated("cursor"))]);
    }

    public function store(int $id, StoreCashRegisterExpenseRequest $request): JsonResponse {
        try {
            $expense = MiscExpenseService::create($this->getUserId(), $request->validated(), $id);

            return response()->json(["bool" => true, "msg" => "Gasto registrado correctamente.", "data" => $expense->only(["id", "status"])], 201);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    public function cancel(int $id, int $expenseId, CashRegisterContextRequest $request): JsonResponse {
        try {
            $expense = MiscExpenseService::cancel($expenseId, $this->getUserId(), $id);

            return response()->json(["bool" => true, "msg" => "Gasto anulado correctamente.", "data" => $expense->only(["id", "status"])]);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    protected function getTranslationNamespace(): string {
        return "System.Finance.misc_expenses";
    }
}
