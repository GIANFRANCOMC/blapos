<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Roles;

use App\Helpers\System\{Utilities};
use App\Models\System\Organizations\{Role, RoleSubSection, User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\{AccessScopeService, BusinessAuditService};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

final class RoleService {

    public static function query(string $word = "", ?string $sortDirection = null): Builder {

        $query = Role::query()
            ->with([
                "roleSubSections:id,role_id,sub_section_id,actions",
                "branches:id,name",
                "cashRegisters:id,branch_id,name",
                "warehouses:id,branch_id,name",
            ])
            ->withCount([
                "users",
                "roleSubSections as modules_count",
            ]);

        $word = trim($word);

        if($word !== "") {

            $query->where("name", "like", "%{$word}%");

        }

        if($sortDirection === null) $query->orderByDesc("is_full_access");

        $direction = $sortDirection === "desc" ? "desc" : "asc";
        return $query->orderBy("name", $direction)->orderBy("id", $direction);

    }

    public static function find(int $roleId): Role {

        return Role::query()
            ->with([
                "roleSubSections:id,role_id,sub_section_id,actions",
                "branches:id,name",
                "cashRegisters:id,branch_id,name",
                "warehouses:id,branch_id,name",
            ])
            ->findOrFail($roleId);

    }

    public static function create(int $userId, array $data): Role {

        self::assertCanDelegate($userId, $data);

        return DB::transaction(function() use ($userId, $data) {

            $role = Role::create([
                "slug" => Utilities::generateCode(),
                "name" => trim((string) $data["name"]),
                "is_full_access" => (bool) $data["is_full_access"],
                "branch_scope_mode" => self::scopeMode($data, "branch"),
                "cash_register_scope_mode" => self::scopeMode($data, "cash_register"),
                "warehouse_scope_mode" => self::scopeMode($data, "warehouse"),
                "status" => $data["status"],
                "created_at" => now(),
                "created_by" => $userId,
            ]);

            self::syncPermissions($role, $data, $userId);
            self::syncScopes($role, $data, $userId);
            self::auditRoleSecurityChange($role->id, $userId, [], self::roleSnapshot(self::find($role->id)), "created");

            return self::find($role->id);

        });

    }

    public static function update(int $roleId, int $userId, array $data): Role {

        self::assertCanDelegate($userId, $data, $roleId);
        self::assertTenantKeepsAdministrator($roleId, $data);

        return DB::transaction(function() use ($roleId, $userId, $data) {

            $before = self::roleSnapshot(self::find($roleId));
            $role = Role::query()
                ->findOrFail($roleId);

            $role->update([
                "name" => trim((string) $data["name"]),
                "is_full_access" => (bool) $data["is_full_access"],
                "branch_scope_mode" => self::scopeMode($data, "branch"),
                "cash_register_scope_mode" => self::scopeMode($data, "cash_register"),
                "warehouse_scope_mode" => self::scopeMode($data, "warehouse"),
                "status" => $data["status"],
                "updated_at" => now(),
                "updated_by" => $userId,
            ]);

            self::syncPermissions($role, $data, $userId);
            self::syncScopes($role, $data, $userId);
            self::auditRoleSecurityChange($role->id, $userId, $before, self::roleSnapshot(self::find($role->id)), "updated");

            return self::find($role->id);

        });

    }

    public static function duplicate(int $roleId, int $userId, string $name): Role {

        $source = self::find($roleId);

        $sourceActions = RolePermissionService::allowedActionsBySubSection(new User(["role_id" => $source->id]));
        $sourceModules = RolePermissionService::isFullAccess((int) $source->id)
            ? self::enabledSubSectionIds()
            : collect(RolePermissionService::allowedSubSectionIds((int) $source->id));
        $moduleRoutes = DB::table("sub_sections")->whereIn("id", $sourceModules->all())->pluck("dom_route", "id");

        $permissions = $source->is_full_access
            ? $sourceModules->map(fn($subSectionId) => [
                "sub_section_id" => (int) $subSectionId,
                "actions" => $sourceActions[(int) $subSectionId]
                    ?? RolePermissionService::actionCodesForModule((string) ($moduleRoutes[(int) $subSectionId] ?? "")),
            ])->values()->all()
            : $source->roleSubSections->map(fn(RoleSubSection $permission) => [
                "sub_section_id" => (int) $permission->sub_section_id,
                "actions" => $permission->actions ?: RolePermissionService::legacyActionCodes(),
            ])->values()->all();

        return self::create($userId, [
            "name" => trim($name),
            "is_full_access" => false,
            "permissions" => $permissions,
            "branch_scope_mode" => $source->branch_scope_mode,
            "cash_register_scope_mode" => $source->cash_register_scope_mode,
            "warehouse_scope_mode" => $source->warehouse_scope_mode,
            "branch_ids" => $source->branches->pluck("id")->all(),
            "cash_register_ids" => $source->cashRegisters->pluck("id")->all(),
            "warehouse_ids" => $source->warehouses->pluck("id")->all(),
            "status" => "active",
        ]);

    }

    private static function syncPermissions(
        Role $role,
        array $data,
        int $userId
    ): void {

        $enabledIds = self::enabledSubSectionIds();
        $moduleRoutes = DB::table("sub_sections")->whereIn("id", $enabledIds->all())->pluck("dom_route", "id");
        $permissions = collect($data["permissions"] ?? [])->map(function($permission) use ($moduleRoutes) {

            $subSectionId = (int) ($permission["sub_section_id"] ?? 0);
            $moduleActions = RolePermissionService::actionCodesForModule((string) ($moduleRoutes[$subSectionId] ?? ""));
            $actions = collect($permission["actions"] ?? $moduleActions)
                ->intersect($moduleActions)
                ->unique();

            $independentActions = ["history", "notifications", "retryNotification"];
            if(($moduleRoutes[$subSectionId] ?? null) === "cash_registers.index") $independentActions[] = "operate";
            if($actions->diff($independentActions)->isNotEmpty() && !$actions->contains("view")) {

                $actions->prepend("view");

            }

            return [
                "sub_section_id" => $subSectionId,
                "actions" => $actions->values()->all(),
            ];

        });

        if($permissions->isEmpty()) {

            $permissions = collect($data["sub_section_ids"] ?? [])->map(fn($id) => [
                "sub_section_id" => (int) $id,
                "actions" => RolePermissionService::actionCodesForModule((string) ($moduleRoutes[(int) $id] ?? "")),
            ]);

        }

        $permissions = $permissions
            ->filter(fn($permission) => $enabledIds->contains($permission["sub_section_id"]) && !empty($permission["actions"]))
            ->unique("sub_section_id")
            ->values();

        RoleSubSection::query()
            ->where("role_id", $role->id)
            ->delete();

        if($role->is_full_access || $permissions->isEmpty()) {

            self::clearRoleCaches((int) $role->id);

            return;

        }

        RoleSubSection::insert($permissions->map(fn($permission) => [
            "role_id" => $role->id,
            "sub_section_id" => $permission["sub_section_id"],
            "actions" => json_encode($permission["actions"]),
            "status" => "active",
            "created_at" => now(),
            "created_by" => $userId,
        ])->all());

        self::clearRoleCaches((int) $role->id);

    }

    private static function syncScopes(Role $role, array $data, int $userId): void {

        $definitions = [
            "branch" => ["table" => "role_branches", "key" => "branch_id", "resource" => "branches"],
            "cash_register" => ["table" => "role_cash_registers", "key" => "cash_register_id", "resource" => "cash_registers"],
            "warehouse" => ["table" => "role_warehouses", "key" => "warehouse_id", "resource" => "warehouses"],
        ];

        $branchIds = self::validScopeIds("branches", $data["branch_ids"] ?? []);

        foreach($definitions as $type => $definition) {

            DB::table($definition["table"])->where("role_id", $role->id)->delete();

            if($role->is_full_access || self::scopeMode($data, $type) !== "restricted") {

                continue;

            }

            $ids = $type === "branch"
                ? $branchIds
                : self::validScopeIds(
                    $definition["resource"],
                    $data["{$type}_ids"] ?? [],
                    $branchIds
                );

            if(empty($ids)) {

                continue;

            }

            DB::table($definition["table"])->insert(array_map(fn($id) => [
                "role_id" => $role->id,
                $definition["key"] => $id,
                "status" => "active",
                "created_at" => now(),
                "created_by" => $userId,
            ], $ids));

        }

        RolePermissionService::clearRoleCache((int) $role->id);

    }

    private static function validScopeIds(
        string $table,
        array $ids,
        ?array $branchIds = null
    ): array {

        $query = DB::table($table)
            ->whereIn("id", collect($ids)->map(fn($id) => (int) $id)->filter()->unique());

        if($branchIds !== null) {

            $query->whereIn("branch_id", $branchIds);

        }

        return $query->pluck("id")->map(fn($id) => (int) $id)->values()->all();

    }

    private static function scopeMode(array $data, string $type): string {

        if((bool) ($data["is_full_access"] ?? false)) {

            return "all";

        }

        return ($data["{$type}_scope_mode"] ?? "all") === "restricted"
            ? "restricted"
            : "all";

    }

    private static function roleSnapshot(?Role $role): array {

        if(!$role) {

            return [];

        }

        return [
            "name" => $role->name,
            "is_full_access" => (bool) $role->is_full_access,
            "module_action_limits" => $role->module_action_limits,
            "status" => $role->status,
            "branch_scope_mode" => $role->branch_scope_mode,
            "cash_register_scope_mode" => $role->cash_register_scope_mode,
            "warehouse_scope_mode" => $role->warehouse_scope_mode,
            "permissions" => $role->is_full_access
                ? ["full_access"]
                : $role->roleSubSections
                    ->map(fn(RoleSubSection $permission) => [
                        "sub_section_id" => (int) $permission->sub_section_id,
                        "actions" => $permission->actions,
                    ])
                    ->sortBy("sub_section_id")
                    ->values()
                    ->all(),
            "branch_ids" => $role->branches->pluck("id")->sort()->values()->all(),
            "cash_register_ids" => $role->cashRegisters->pluck("id")->sort()->values()->all(),
            "warehouse_ids" => $role->warehouses->pluck("id")->sort()->values()->all(),
        ];

    }

    private static function auditRoleSecurityChange(
        int $roleId,
        int $userId,
        array $before,
        array $after,
        string $action
    ): void {

        if($before === $after) {

            return;

        }

        BusinessAuditService::record(
            "roles",
            "security_{$action}",
            "Permisos y alcances actualizados para el perfil #{$roleId}.",
            Role::query()->find($roleId),
            $before,
            $after,
            ["affected_users" => User::query()->where("role_id", $roleId)->where("status", "active")->count()],
            null,
            $userId
        );

    }

    private static function enabledSubSectionIds() {

        return CompanySectionService::getSections()
            ->pluck("subSections")
            ->flatten()
            ->pluck("id")
            ->map(fn($id) => (int) $id);

    }

    private static function assertCanDelegate(
        int $actorId,
        array $data,
        ?int $targetRoleId = null
    ): void {

        $actor = User::query()
            ->with("role.roleSubSections")
            ->findOrFail($actorId);

        if($actor->role && RolePermissionService::isFullAccess((int) $actor->role_id)) {

            return;

        }

        if((bool) ($data["is_full_access"] ?? false)) {

            if($targetRoleId !== null) {
                $target = Role::query()->findOrFail($targetRoleId);
                if($target->is_full_access && RolePermissionService::canAssignRole($actor, $target)) return;
            }

            throw new AuthorizationException("No puedes conceder acceso total.");

        }

        if($targetRoleId && Role::query()
            ->where("id", $targetRoleId)
            ->where("is_full_access", true)
            ->exists()) {

            throw new AuthorizationException("No puedes modificar un perfil con acceso total.");

        }

        $allActions = RolePermissionService::actionCodes();

        $actorPermissions = collect(RolePermissionService::allowedActionsBySubSection($actor));

        $requestedPermissions = collect($data["permissions"] ?? []);

        if($requestedPermissions->isEmpty()) {

            $moduleRoutes = DB::table("sub_sections")->whereIn("id", $data["sub_section_ids"] ?? [])->pluck("dom_route", "id");
            $requestedPermissions = collect($data["sub_section_ids"] ?? [])->map(fn($id) => [
                "sub_section_id" => (int) $id,
                "actions" => RolePermissionService::actionCodesForModule((string) ($moduleRoutes[(int) $id] ?? "")),
            ]);

        }

        foreach($requestedPermissions as $permission) {

            $subSectionId = (int) ($permission["sub_section_id"] ?? 0);
            $allowedActions = collect($actorPermissions->get($subSectionId, []));
            $requestedActions = collect($permission["actions"] ?? $allActions);

            if($subSectionId <= 0 || $requestedActions->diff($allowedActions)->isNotEmpty()) {

                throw new AuthorizationException("No puedes conceder módulos o acciones que no posees.");

            }

        }

        $scopeDefinitions = [
            "branch" => AccessScopeService::BRANCH,
            "cash_register" => AccessScopeService::CASH_REGISTER,
            "warehouse" => AccessScopeService::WAREHOUSE,
        ];

        foreach($scopeDefinitions as $field => $scopeType) {

            $allowedIds = AccessScopeService::allowedIds($actor, $scopeType);
            $mode = (string) ($data["{$field}_scope_mode"] ?? "all");

            if($allowedIds !== null && $mode !== "restricted") {

                throw new AuthorizationException("No puedes ampliar el alcance operativo más allá de tu perfil.");

            }

            $requestedIds = collect($data["{$field}_ids"] ?? [])->map(fn($id) => (int) $id);

            if($allowedIds !== null && $requestedIds->diff($allowedIds)->isNotEmpty()) {

                throw new AuthorizationException("Seleccionaste recursos fuera de tu alcance operativo.");

            }

        }

    }

    private static function assertTenantKeepsAdministrator(int $roleId, array $data): void {

        $role = Role::query()->findOrFail($roleId);
        $removesFullAccess = $role->is_full_access && (
            !(bool) ($data["is_full_access"] ?? false)
            || ($data["status"] ?? "active") !== "active"
        );

        if(!$removesFullAccess) {

            return;

        }

        $otherAdministratorExists = User::query()
            ->where("status", "active")
            ->whereHas("role", fn(Builder $query) => $query
                ->where("status", "active")
                ->where("is_full_access", true)
                ->where("id", "!=", $roleId))
            ->exists();

        if(!$otherAdministratorExists) {

            throw new AuthorizationException("La empresa debe conservar al menos un usuario con acceso total.");

        }

    }

    private static function clearRoleCaches(int $roleId): void {

        RolePermissionService::clearRoleCache($roleId);
        CompanySectionService::clearCache($roleId);

    }

}
