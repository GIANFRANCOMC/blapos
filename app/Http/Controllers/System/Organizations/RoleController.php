<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Services\System\Pagination\{SystemListPagination};

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Roles\{DuplicateRoleRequest, ListRolesRequest, StoreRoleRequest};
use App\Models\System\Organizations\{Role};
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

        return RoleConfigService::getInitParams(
            $this->getPage($request),
            $this->getUserId()
        );

    }

    public function list(ListRolesRequest $request) {
        $filters = $request->validated();
        $actor = $this->getAuthUser();
        $enabledSubSectionIds = RoleService::enabledSubSectionIds();

        return SystemListPagination::paginate(RoleService::query(
            (string) ($filters["word"] ?? ""),
            $filters["sort_direction"] ?? null,
            $filters["status"] ?? null
        ), (int) ($filters["per_page"] ?? Utilities::$per_page_default))
            ->through(function(Role $role) use ($actor, $enabledSubSectionIds): Role {
                $manageable = RolePermissionService::canAssignRole($actor, $role);

                return RoleService::editorData($role, $enabledSubSectionIds)
                    ->setAttribute("can_edit", $manageable)
                    ->setAttribute("can_duplicate", $manageable);
            });
    }

    public function show(int $id): JsonResponse {

        return response()->json(RoleService::editorData(RoleService::find($id), RoleService::enabledSubSectionIds()));

    }

    public function store(StoreRoleRequest $request): JsonResponse {

        $role = RoleService::create(
            $this->getUserId(),
            $request->validated()
        );

        return response()->json([
            "bool" => true,
            "msg" => "Perfil agregado correctamente.",
            "data" => RoleService::editorData($role, RoleService::enabledSubSectionIds()),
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
            "data" => RoleService::editorData($role, RoleService::enabledSubSectionIds()),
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
            "data" => RoleService::editorData($role, RoleService::enabledSubSectionIds()),
        ], 201);

    }

    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
