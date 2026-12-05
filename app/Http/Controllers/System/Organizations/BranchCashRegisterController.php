<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Branches\{BranchCashRegisterRequest, SaveBranchCashRegisterRequest};
use App\Services\System\Finance\{CashRegisterAccess};
use App\Services\System\Organizations\Branches\{BranchCashRegisterService};
use DomainException;
use Illuminate\Http\{JsonResponse};

final class BranchCashRegisterController extends BaseController {
    public function list(int $branchId, BranchCashRegisterRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => BranchCashRegisterService::listing($this->getAuthUser(), $branchId)]);
    }

    public function store(int $branchId, SaveBranchCashRegisterRequest $request): JsonResponse {
        return $this->save($branchId, $request);
    }

    public function update(int $branchId, int $registerId, SaveBranchCashRegisterRequest $request): JsonResponse {
        return $this->save($branchId, $request, $registerId);
    }

    private function save(int $branchId, SaveBranchCashRegisterRequest $request, ?int $registerId = null): JsonResponse {
        try {
            $register = BranchCashRegisterService::save($this->getUserId(), $branchId, $request->validated(), $registerId);
            $allowed = CashRegisterAccess::allowedIds($this->getUserId());
            $visible = $allowed === null || in_array((int) $register->id, $allowed, true);
            $message = $registerId === null ? "Caja agregada correctamente." : "Cambios de la caja guardados.";
            if(!$visible) $message = "Caja agregada. Un administrador debe asignarla a tu alcance para que puedas consultarla o editarla.";

            return response()->json(["bool" => true, "msg" => $message, "data" => $register->only(["id", "code", "name", "is_main", "status"]) + ["visible_in_scope" => $visible]], $registerId === null ? 201 : 200);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    protected function getTranslationNamespace(): string {
        return "cash_registers";
    }
}
