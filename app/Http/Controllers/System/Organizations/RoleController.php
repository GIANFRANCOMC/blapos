<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Services\System\Pagination\{SystemListPagination};

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Roles\{DuplicateRoleRequest, ListRolesRequest, StoreRoleRequest};
use App\Services\System\Organizations\Roles\{RoleConfigService, RolePermissionService, RoleService};
use Illuminate\Http\{JsonResponse, Request};

class RoleController extends BaseController {

    private const TRANSLATION_NAMESPACE = "System.Organizations.role";

    public function index() {

        return view("system.page", [
            "entry" => "resources/js/System/Pages/Organizations/roles/main.js",
            "mountElement" => "main",
        ]);

    }

    public function initParams(Request $request) {

        $params = clone RoleConfigService::getInitParams(
            $this->getPage($request),
            $this->getUserId()
        );
        $params->config = clone $params->config;
        $actor = $this->getAuthUser();
        $params->config->actions = [
            "create" => RolePermissionService::canAccessRoute($actor, "roles.store", "POST"),
            "update" => RolePermissionService::canAccessRoute($actor, "roles.update", "PATCH"),
            "duplicate" => RolePermissionService::canAccessRoute($actor, "roles.duplicate", "POST"),
        ];
        $params->config->duplicateRoute = $params->config->actions["duplicate"]
            ? route("roles.duplicate", ["id" => "__profile__"], false)
            : null;

        return $params;

    }

    public function list(ListRolesRequest $request) {
        $filters = $request->validated();
        return SystemListPagination::paginate(RoleService::query(
            (string) ($filters["word"] ?? ""),
            $filters["sort_direction"] ?? null,
            $filters["status"] ?? null
        ), (int) ($filters["per_page"] ?? Utilities::$per_page_default));
    }

    public function show(int $id): JsonResponse {

        return response()->json(RoleService::find($id));

    }

    public function store(StoreRoleRequest $request): JsonResponse {

        $role = RoleService::create(
            $this->getUserId(),
            $request->validated()
        );

        return response()->json([
            "bool" => true,
            "msg" => "Perfil agregado correctamente.",
            "data" => $role,
        ], 201);

    }

    public function update(StoreRoleRequest $request, int $id): JsonResponse {

        $role = RoleService::update(
            $id,
            $this->getUserId(),
            $request->validated()
        );

        return response()->json([
            "bool" => true,
            "msg" => "Perfil actualizado correctamente.",
            "data" => $role,
        ]);

    }

    public function duplicate(DuplicateRoleRequest $request, int $id): JsonResponse {

        $data = $request->validated();
        $role = RoleService::duplicate(
            $id,
            $this->getUserId(),
            $data["name"]
        );

        return response()->json([
            "bool" => true,
            "msg" => "Perfil duplicado correctamente.",
            "data" => $role,
        ], 201);

    }

    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
