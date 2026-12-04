<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashRegisterContextRequest, CashRegisterPanelFilterRequest, StoreCashRegisterMovementRequest};
use App\Services\System\Finance\{CashMovementCsv, CashMovementService, CashRegisterProfileOptionsService};
use DomainException;
use Illuminate\Http\{JsonResponse};
use Symfony\Component\HttpFoundation\{StreamedResponse};

final class CashRegisterMovementController extends BaseController {
    public function __construct(private readonly CashMovementService $service) {
    }

    public function initParams(int $id, CashRegisterContextRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => CashRegisterProfileOptionsService::movements($this->getAuthUser(), $id)]);
    }

    public function list(int $id, CashRegisterPanelFilterRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => $this->service->listRegisterMovements($id, $request->filters(), $this->getUserId(), $request->validated("cursor"))]);
    }

    public function store(int $id, StoreCashRegisterMovementRequest $request): JsonResponse {
        try {
            $movement = $this->service->registerMovement($this->getUserId(), $request->validated(), $id);

            return response()->json(["bool" => true, "msg" => "Movimiento registrado correctamente.", "data" => $movement->only(["id", "cash_session_id"])]);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    public function export(int $id, CashRegisterPanelFilterRequest $request): StreamedResponse {
        return CashMovementCsv::download($this->service->registerMovementsForExport($id, $request->filters(), $this->getUserId()));
    }

    protected function getTranslationNamespace(): string {
        return "System.Finance.cash_movements";
    }
}
