<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashWorkspaceFilterRequest, CashWorkspaceRequest, StoreCashWorkspaceMovementRequest};
use App\Services\System\Finance\{CashMovementCsv, CashMovementService, CashMovementWorkspaceOptionsService};
use DomainException;
use Illuminate\Http\{JsonResponse};
use Symfony\Component\HttpFoundation\{StreamedResponse};

final class CashMovementWorkspaceController extends BaseController {
    public function __construct(private readonly CashMovementService $service) {
    }

    public function initParams(CashWorkspaceRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => CashMovementWorkspaceOptionsService::movements($this->getAuthUser())]);
    }

    public function list(CashWorkspaceFilterRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => $this->service->listWorkspaceMovements($request->filters(), $this->getUserId(), $request->validated("cursor"))]);
    }

    public function store(StoreCashWorkspaceMovementRequest $request): JsonResponse {
        try {
            $movement = $this->service->registerMovement($this->getUserId(), $request->validated());

            return response()->json(["bool" => true, "msg" => "Movimiento registrado correctamente.", "data" => $movement->only(["id", "cash_session_id"])]);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    public function export(CashWorkspaceFilterRequest $request): StreamedResponse {
        return CashMovementCsv::download($this->service->movementsForExport($request->filters(), $this->getUserId()));
    }

    protected function getTranslationNamespace(): string {
        return "System.Finance.cash_movements";
    }
}
