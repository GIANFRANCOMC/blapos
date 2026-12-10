<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Branches\{BranchRestaurantLayoutRequest, SaveBranchRestaurantAreaRequest, SaveBranchRestaurantFloorRequest, SaveBranchRestaurantTableRequest, UpdateBranchRestaurantTableLayoutRequest};
use App\Services\System\Organizations\Branches\{BranchRestaurantLayoutService};
use DomainException;
use Illuminate\Http\{JsonResponse};

final class BranchRestaurantLayoutController extends BaseController {
    public function list(int $branchId, BranchRestaurantLayoutRequest $request): JsonResponse {
        return response()->json(["bool" => true, "data" => BranchRestaurantLayoutService::listing($this->getAuthUser(), $branchId)]);
    }

    public function storeFloor(int $branchId, SaveBranchRestaurantFloorRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveFloor($this->getUserId(), $branchId, $request->validated()), "Piso agregado correctamente.", 201);
    }

    public function updateFloor(int $branchId, int $floorId, SaveBranchRestaurantFloorRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveFloor($this->getUserId(), $branchId, $request->validated(), $floorId), "Cambios del piso guardados.");
    }

    public function storeArea(int $branchId, SaveBranchRestaurantAreaRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveArea($this->getUserId(), $branchId, $request->validated()), "Área agregada correctamente.", 201);
    }

    public function updateArea(int $branchId, int $areaId, SaveBranchRestaurantAreaRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveArea($this->getUserId(), $branchId, $request->validated(), $areaId), "Cambios del área guardados.");
    }

    public function storeTable(int $branchId, SaveBranchRestaurantTableRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveTable($this->getUserId(), $branchId, $request->validated()), "Mesa agregada correctamente.", 201);
    }

    public function updateTable(int $branchId, int $tableId, SaveBranchRestaurantTableRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveTable($this->getUserId(), $branchId, $request->validated(), $tableId), "Cambios de la mesa guardados.");
    }

    public function updateTableLayout(int $branchId, int $tableId, UpdateBranchRestaurantTableLayoutRequest $request): JsonResponse {
        return $this->execute(fn() => BranchRestaurantLayoutService::saveTable($this->getUserId(), $branchId, $request->validated(), $tableId, layoutOnly: true), "Distribución de la mesa guardada.");
    }

    private function execute(callable $callback, string $message, int $status = 200): JsonResponse {
        try {
            return response()->json(["bool" => true, "msg" => $message, "data" => $callback()], $status);
        }catch(DomainException $exception) {
            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);
        }
    }

    protected function getTranslationNamespace(): string {
        return "System.Operations.service_operation";
    }
}
