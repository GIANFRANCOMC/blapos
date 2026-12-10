<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Operations;

use App\Helpers\System\{ApiResponse};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Operations\{AddServiceSessionItemRequest, CancelServiceSessionRequest, OpenServiceSessionRequest, PauseServiceSessionRequest, ReassignServiceSessionRequest, UpdatePreparationStatusRequest};
use App\Services\System\Operations\{ServiceOperationConfigService, ServiceOperationService};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\{Rule};
use Throwable;

final class ServiceOperationController extends BaseController {

    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Operations/service_operations/main.js"]);

    }

    public function initParams(Request $request): JsonResponse {

        return response()->json(
            ServiceOperationConfigService::getInitParams(
                (string) $request->input("page", "restaurant"),
                $this->getUserId()
            )
        );

    }

    public function stations(Request $request): JsonResponse {

        $request->validate(["branch_id" => ["required", "integer"]]);

        return response()->json([
            "bool" => true,
            "data" => ServiceOperationService::stations(
                $this->getUserId(),
                (int) $request->input("branch_id"),
                $request->filled("service_floor_id") ? (int) $request->input("service_floor_id") : null
            ),
        ]);

    }

    public function board(Request $request): JsonResponse {

        $data = $request->validate([
            "branch_id" => ["required", "integer"],
            "service_floor_id" => ["nullable", "integer"],
        ]);

        return response()->json([
            "bool" => true,
            "data" => ServiceOperationService::board(
                $this->getUserId(),
                (int) $data["branch_id"],
                isset($data["service_floor_id"]) ? (int) $data["service_floor_id"] : null
            ),
        ]);

    }

    public function floors(Request $request): JsonResponse {

        $request->validate(["branch_id" => ["required", "integer"]]);

        return response()->json([
            "bool" => true,
            "data" => ServiceOperationService::floors(
                $this->getUserId(),
                (int) $request->input("branch_id")
            ),
        ]);

    }

    public function sessions(Request $request): JsonResponse {

        $sort = $request->validate(["sort_direction" => ["nullable", "in:asc,desc"]]);

        return response()->json([
            "bool" => true,
            "data" => ServiceOperationService::sessions(
                $this->getUserId(),
                $request->only([
                    "branch_id",
                    "service_station_id",
                    "assigned_user_id",
                    "status",
                    "session_type",
                    "date_from",
                    "date_to",
                ]) + $sort,
                $this->getPerPage($request)
            ),
        ]);

    }

    public function reports(Request $request): JsonResponse {

        $sessionType = "catalog_service";
        $request->validate(["session_type" => ["nullable", "string", Rule::in([$sessionType])]]);

        return response()->json([
            "bool" => true,
            "data" => ServiceOperationService::reports(
                $this->getUserId(),
                $request->only([
                    "branch_id",
                    "service_station_id",
                    "assigned_user_id",
                    "date_from",
                    "date_to",
                ]) + ["session_type" => $sessionType]
            ),
        ]);

    }

    public function show(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::find($id, $this->getUserId())
        );

    }

    public function openSession(OpenServiceSessionRequest $request): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::open(
                $this->getUserId(),
                $request->validated()
            ),
            "Atención iniciada correctamente."
        );

    }

    public function addItem(AddServiceSessionItemRequest $request, int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::addItem(
                $this->getUserId(),
                $id,
                $request->validated()
            ),
            "Detalle agregado a la atención."
        );

    }

    public function startSession(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::start($this->getUserId(), $id),
            "Servicio iniciado."
        );

    }

    public function completeSession(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::complete($this->getUserId(), $id),
            "Servicio finalizado correctamente."
        );

    }

    public function startItem(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::startItem($this->getUserId(), $id),
            "Detalle iniciado."
        );

    }

    public function completeItem(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::completeItem($this->getUserId(), $id),
            "Detalle finalizado."
        );

    }

    public function updatePreparationStatus(UpdatePreparationStatusRequest $request, int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::updatePreparationStatus(
                $this->getUserId(),
                $id,
                (string) $request->validated("status")
            ),
            "Estado de preparación actualizado."
        );

    }

    public function reassignSession(ReassignServiceSessionRequest $request, int $id): JsonResponse {

        $data = $request->validated();

        return $this->execute(
            fn() => ServiceOperationService::reassign(
                $this->getUserId(),
                $id,
                (int) $data["assigned_user_id"],
                $data["note"] ?? null
            ),
            "Responsable actualizado correctamente."
        );

    }

    public function pauseSession(PauseServiceSessionRequest $request, int $id): JsonResponse {

        $data = $request->validated();

        return $this->execute(
            fn() => ServiceOperationService::pause(
                $this->getUserId(),
                $id,
                isset($data["service_session_item_id"]) ? (int) $data["service_session_item_id"] : null,
                $data["reason"] ?? null
            ),
            "Pausa registrada correctamente."
        );

    }

    public function resumeSession(int $id): JsonResponse {

        return $this->execute(
            fn() => ServiceOperationService::resume($this->getUserId(), $id),
            "Atención reanudada correctamente."
        );

    }

    public function cancelSession(CancelServiceSessionRequest $request, int $id): JsonResponse {

        $data = $request->validated();

        return $this->execute(
            fn() => ServiceOperationService::cancel(
                $this->getUserId(),
                $id,
                $data["reason"]
            ),
            "Atención cancelada correctamente."
        );

    }

    private function execute(callable $callback, string $message = "Operación completada."): JsonResponse {

        try {

            return ApiResponse::success($callback(), $message);

        }catch(Throwable $exception) {

            return ApiResponse::error($exception->getMessage(), 422);

        }

    }

    protected function getTranslationNamespace(): string {

        return "System.Operations.service_operation";

    }

}
