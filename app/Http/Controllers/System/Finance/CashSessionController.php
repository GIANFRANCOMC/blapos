<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Helpers\System\{ApiResponse};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Finance\{CashInventoryCountRequest, CloseCashSessionRequest, OpenCashSessionRequest};
use App\Services\System\Finance\{CashSessionService};
use DomainException;
use Illuminate\Http\{JsonResponse};
use Illuminate\Validation\{ValidationException};
use RuntimeException;

final class CashSessionController extends BaseController {

    public function __construct(private readonly CashSessionService $service) {

    }

    public function preview(int $id): JsonResponse {

        try {

            return response()->json(["bool" => true, "data" => $this->service->prepareClose($this->getUserId(), $id)]);

        }catch(RuntimeException $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function inventoryCountPage(int $id, CashInventoryCountRequest $request): JsonResponse {

        return $this->inventoryCountResponse(fn() => $this->service->inventoryCountPage(
            $this->getUserId(), $id, $request->validated("cursor"), (bool) $request->validated("pending_only")
        ));

    }

    public function saveInventoryCountBatch(int $id, CashInventoryCountRequest $request): JsonResponse {

        return $this->inventoryCountResponse(fn() => $this->service->saveInventoryCountBatch(
            $this->getUserId(), $id, $request->validated("inventory_counts")
        ));

    }

    public function fillPendingInventoryCounts(int $id, CashInventoryCountRequest $request): JsonResponse {

        return $this->inventoryCountResponse(fn() => $this->service->fillPendingInventoryCounts($this->getUserId(), $id));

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

    private function inventoryCountResponse(callable $action): JsonResponse {

        try {
            return ApiResponse::success($action());
        }catch(ValidationException $exception) {
            return ApiResponse::validationError($exception->errors(), $exception->getMessage());
        }catch(DomainException $exception) {
            return ApiResponse::error($exception->getMessage(), 422);
        }

    }

}
