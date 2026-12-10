<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Branches;

use App\Models\System\Operations\{ServiceFloor, ServiceFloorArea, ServiceSession, ServiceStation};
use App\Models\System\Organizations\{Branch, User};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Operations\{ServiceOperationService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use DomainException;
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB, Route};

/** Branch-bound physical configuration; attention, items and financial data are never written here. */
final class BranchRestaurantLayoutService {
    private const FLOOR_FIELDS = ["id", "code", "name", "level_number", "sort_order", "background_color", "description", "status"];
    private const TABLE_FIELDS = ["id", "service_floor_id", "service_floor_area_id", "code", "name", "station_type", "capacity", "position_x", "position_y", "color", "material", "shape", "description", "status"];

    public static function actions(?User $actor): array {
        $branch = $actor !== null && RolePermissionService::canPerformAction($actor, "branches.index", "view");
        $actions = [];
        foreach(["view", "create", "update"] as $action) $actions[$action] = $branch && RolePermissionService::canPerformAction($actor, "restaurant_pos.index", $action);

        return ["view" => in_array(true, $actions, true), "create" => $actions["create"], "update" => $actions["update"]];
    }

    public static function routes(): array {
        $routes = [];
        foreach([
            "list" => "branches.restaurantLayout",
            "floors" => "branches.restaurantLayout.floors.store",
            "updateFloor" => "branches.restaurantLayout.floors.update",
            "areas" => "branches.restaurantLayout.areas.store",
            "updateArea" => "branches.restaurantLayout.areas.update",
            "tables" => "branches.restaurantLayout.tables.store",
            "updateTable" => "branches.restaurantLayout.tables.update",
            "tableLayout" => "branches.restaurantLayout.tables.layout",
        ] as $key => $name) {
            $routes[$key] = "/".Route::getRoutes()->getByName($name)->uri();
        }

        return $routes;
    }

    public static function branch(int $actorId, int $branchId): Branch {
        $allowed = CompanyReferenceDataService::forUser($actorId)->allowedBranchIds();

        return Branch::query()->select(["id", "name", "status"])->when($allowed !== null, fn($query) => $query->whereIn("id", $allowed))->findOrFail($branchId);
    }

    public static function floor(int $branchId, int $floorId): ServiceFloor {
        return ServiceFloor::query()->where("branch_id", $branchId)->findOrFail($floorId);
    }

    public static function area(int $branchId, int $areaId): ServiceFloorArea {
        return self::areaQuery($branchId)->findOrFail($areaId);
    }

    public static function table(int $branchId, int $tableId): ServiceStation {
        return ServiceStation::query()->where("branch_id", $branchId)->findOrFail($tableId);
    }

    public static function listing(User $actor, int $branchId): array {
        $branch = self::branch((int) $actor->id, $branchId);
        $floors = ServiceFloor::query()->where("branch_id", $branchId)->select(self::FLOOR_FIELDS)
            ->withCount(["stations as tables_count"])->orderBy("sort_order")->orderBy("level_number")->orderBy("name")->orderBy("id")->get();
        $areas = self::areaQuery($branchId)->orderBy("service_floor_id")->inDisplayOrder()->get(ServiceFloorArea::DISPLAY_FIELDS);
        $tables = ServiceStation::query()->where("branch_id", $branchId)->select(self::TABLE_FIELDS)
            ->withExists(["activeSession as has_active_session"])->orderBy("name")->orderBy("id")->get();
        $actions = self::actions($actor);
        if($branch->status !== "active") $actions = array_replace($actions, ["create" => false, "update" => false]);

        return ["branch" => $branch, "actions" => $actions, "floors" => $floors, "areas" => $areas, "tables" => $tables, "options" => [
            "stationTypes" => ServiceOperationService::stationTypes(),
            "stationColors" => ServiceOperationService::stationColors(),
            "stationColorOptions" => ServiceOperationService::stationColorOptions(),
            "stationMaterials" => ServiceOperationService::stationMaterials(),
            "stationShapes" => ServiceOperationService::stationShapes(),
            "statuses" => [["code" => "active", "label" => "Activo"], ["code" => "inactive", "label" => "Inactivo"]],
        ]];
    }

    public static function saveFloor(int $actorId, int $branchId, array $data, ?int $floorId = null): array {
        self::branch($actorId, $branchId);

        return DB::transaction(function() use ($actorId, $branchId, $data, $floorId) {
            self::lockBranch($branchId);
            if($floorId === null) $floor = ServiceOperationService::createFloor($actorId, array_replace($data, ["branch_id" => $branchId]));
            else {
                // Attention locks its station before its floor; use the same order here.
                $stations = ServiceStation::query()->where("branch_id", $branchId)->where("service_floor_id", $floorId)->orderBy("id")->lockForUpdate()->get(["id"]);
                $floor = ServiceFloor::query()->where("branch_id", $branchId)->lockForUpdate()->findOrFail($floorId);
                if(($data["status"] ?? $floor->status) !== "active" && ServiceSession::query()->whereIn("service_station_id", $stations->pluck("id"))->whereIn("status", ["pending", "in_progress"])->orderBy("id")->lockForUpdate()->first(["id"]) !== null) {
                    throw new DomainException("Finaliza las atenciones de este piso antes de inactivarlo.");
                }
                $floor = ServiceOperationService::updateFloor($actorId, $floorId, array_replace($data, ["branch_id" => $branchId]));
            }

            return $floor->only(self::FLOOR_FIELDS);
        });
    }

    public static function saveArea(int $actorId, int $branchId, array $data, ?int $areaId = null): array {
        self::branch($actorId, $branchId);

        return DB::transaction(function() use ($actorId, $branchId, $data, $areaId) {
            self::lockBranch($branchId);
            $area = $areaId === null ? null : self::areaQuery($branchId)->lockForUpdate()->findOrFail($areaId);
            $floor = self::floor($branchId, (int) $data["service_floor_id"]);
            if($area !== null && $area->service_floor_id !== $floor->id) {
                throw new DomainException("El área debe permanecer en su piso original.");
            }

            $code = $data["code"];
            $duplicate = $floor->areas()->where("code", $code)->when($areaId !== null, fn($query) => $query->whereKeyNot($areaId))->exists();
            if($duplicate) throw new DomainException("Ya existe un área con ese código en el piso.");

            $status = $data["status"] ?? $area?->status ?? "active";
            if($status === "inactive" && $area?->stations()->where("status", "active")->exists()) {
                throw new DomainException("Mueve las mesas activas a otra área o déjalas sin área antes de inactivarla.");
            }

            $audit = $area === null ? ["created_by" => $actorId] : ["updated_by" => $actorId];
            $area ??= $floor->areas()->make();
            $area->fill([
                "code" => $code,
                "name" => $data["name"],
                "sort_order" => $data["sort_order"] ?? $area->sort_order ?? 1,
                "description" => array_key_exists("description", $data) ? $data["description"] : $area->description,
                "status" => $status,
            ] + $audit)->save();

            return $area->only(ServiceFloorArea::DISPLAY_FIELDS);
        });
    }

    public static function saveTable(int $actorId, int $branchId, array $data, ?int $tableId = null, bool $layoutOnly = false): array {
        self::branch($actorId, $branchId);

        return DB::transaction(function() use ($actorId, $branchId, $data, $tableId, $layoutOnly) {
            self::lockBranch($branchId);
            $table = $tableId === null ? null : ServiceStation::query()->where("branch_id", $branchId)->lockForUpdate()->findOrFail($tableId);
            $currentFields = $table?->only(self::TABLE_FIELDS) ?? [];
            unset($currentFields["service_floor_area_id"]);
            $payload = array_replace($currentFields, $data, ["branch_id" => $branchId]);
            $floorId = $payload["service_floor_id"] ?? null;
            if($layoutOnly && (int) $table?->service_floor_id !== (int) $floorId) {
                throw new DomainException("Edita la ficha de la mesa para cambiar de piso.");
            }
            if($floorId !== null) {
                $floor = ServiceFloor::query()->where("branch_id", $branchId)->lockForUpdate()->findOrFail((int) $floorId);
                if($floor->status !== "active") throw new DomainException("Activa el piso antes de asignarle una mesa.");
            }
            if($table !== null) {
                $active = ServiceSession::query()->where("service_station_id", $tableId)->whereIn("status", ["pending", "in_progress"])->orderBy("id")->lockForUpdate()->first(["id"]) !== null;
                $moves = (int) $table->service_floor_id !== (int) $floorId || $table->station_type !== $payload["station_type"];
                if($active && ($moves || ($payload["status"] ?? $table->status) !== "active")) {
                    throw new DomainException("Finaliza la atención de esta mesa antes de cambiar su piso, tipo o estado.");
                }
                $table = ServiceOperationService::updateStation($actorId, $tableId, $payload);
            }else $table = ServiceOperationService::createStation($actorId, $payload);

            return $table->only(self::TABLE_FIELDS) + ["has_active_session" => $table->activeSession()->exists()];
        });
    }

    private static function areaQuery(int $branchId): Builder {
        return ServiceFloorArea::query()->whereHas("floor", fn($query) => $query->where("branch_id", $branchId));
    }

    private static function lockBranch(int $branchId): void {
        $branch = Branch::query()->lockForUpdate()->findOrFail($branchId);
        if($branch->status !== "active") throw new DomainException("Activa la sucursal antes de configurar sus pisos, áreas y mesas.");
    }
}
