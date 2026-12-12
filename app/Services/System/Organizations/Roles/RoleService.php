<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Roles;

use App\Helpers\System\{Utilities};
use App\Models\System\Organizations\{Role, RoleSubSection, User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\{AccessScopeService, BusinessAuditService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Support\System\{ModuleRoutes};
use Closure;
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

final class RoleService {

    private const EDITOR_RELATIONS = [
        "roleSubSections:id,role_id,sub_section_id",
        "branches:id,name",
    ];

    public static function query(string $word = "", ?string $sortDirection = null, ?string $status = null): Builder {

        $query = Role::query()
            ->with(self::EDITOR_RELATIONS)
            ->withCount("users")
            ->when($status !== null, fn(Builder $builder) => $builder->where("status", $status));

        $word = trim($word);

        if($word !== "") {

            $query->where("name", "like", "%{$word}%");

        }

        if($sortDirection === null) $query->orderByDesc("is_full_access");

        $direction = $sortDirection === "desc" ? "desc" : "asc";
        return $query->orderBy("name", $direction)->orderBy("id", $direction);

    }

    public static function find(int $roleId): Role {

        return Role::query()->with(self::EDITOR_RELATIONS)->findOrFail($roleId);

    }

    public static function enabledSubSectionIds(): array {

        return CompanySectionService::enabledModules()
            ->where("dom_route", "!=", "")
            ->whereNotIn("dom_route", ModuleRoutes::authenticatedRoutes())
            ->pluck("id")
            ->map(fn($id) => (int) $id)
            ->all();

    }

    public static function editorData(Role $role, array $enabledSubSectionIds): Role {

        $ids = array_values(array_intersect(
            self::savedSubSectionIds($role),
            $enabledSubSectionIds
        ));

        return $role->setAttribute("sub_section_ids", $ids)->setAttribute("modules_count", count($ids));

    }

    public static function create(int $userId, array $data): Role {

        return self::writeProfile(function() use ($userId, $data): Role {

            self::assertCanDelegate($userId, $data);
            $role = Role::create([
                "slug" => Utilities::generateCode(),
                "name" => trim((string) $data["name"]),
                "is_full_access" => (bool) $data["is_full_access"],
                "branch_scope_mode" => self::branchScopeMode($data),
                "status" => $data["status"],
                "created_at" => now(),
                "created_by" => $userId,
            ]);

            self::syncSubSections($role, $data, $userId);
            self::syncBranches($role, $data["branch_ids"] ?? [], $userId);
            $role = self::find($role->id);
            self::auditRoleSecurityChange($role, $userId, [], self::roleSnapshot($role), "created");

            return $role;

        });

    }

    public static function update(int $roleId, int $userId, array $data): Role {

        return self::writeProfile(function() use ($roleId, $userId, $data): Role {

            $role = Role::query()
                ->with(self::EDITOR_RELATIONS)
                ->lockForUpdate()
                ->findOrFail($roleId);
            self::assertCanDelegate($userId, $data, $role);
            self::assertTenantKeepsAdministrator($role, $data);
            $before = self::roleSnapshot($role);

            $role->update([
                "name" => trim((string) $data["name"]),
                "is_full_access" => (bool) $data["is_full_access"],
                "branch_scope_mode" => self::branchScopeMode($data),
                "status" => $data["status"],
                "updated_at" => now(),
                "updated_by" => $userId,
            ]);

            self::syncSubSections($role, $data, $userId);
            self::syncBranches($role, $data["branch_ids"] ?? [], $userId);
            $role = self::find($roleId);
            self::auditRoleSecurityChange($role, $userId, $before, self::roleSnapshot($role), "updated");

            return $role;

        });

    }

    public static function duplicate(int $roleId, int $userId, string $name): Role {

        $source = self::find($roleId);

        if(!RolePermissionService::canAssignRole(User::query()->findOrFail($userId), $source)) {
            throw new AuthorizationException("No puedes duplicar un perfil con acceso superior al tuyo.");
        }

        $enabledIds = self::enabledSubSectionIds();
        $subSectionIds = $source->is_full_access
            ? $enabledIds
            : array_values(array_intersect(self::savedSubSectionIds($source), $enabledIds));

        return self::create($userId, [
            "name" => trim($name),
            "is_full_access" => false,
            "sub_section_ids" => $subSectionIds,
            "branch_scope_mode" => $source->branch_scope_mode,
            "branch_ids" => $source->branches->pluck("id")->all(),
            "status" => "active",
        ]);

    }

    private static function syncSubSections(
        Role $role,
        array $data,
        int $userId
    ): void {

        $ids = $role->is_full_access ? [] : array_intersect(
            self::enabledSubSectionIds(),
            $data["sub_section_ids"] ?? []
        );
        $grants = RoleSubSection::query()->where("role_id", $role->id);
        $grants->whereNotIn("sub_section_id", $ids)->delete();

        $newIds = array_diff($ids, self::savedSubSectionIds($role));
        if($newIds === []) return;

        $now = now();
        RoleSubSection::upsert(array_values(array_map(fn(int $id) => [
            "role_id" => $role->id,
            "sub_section_id" => $id,
            "status" => "active",
            "created_at" => $now,
            "created_by" => $userId,
            "updated_at" => $now,
            "updated_by" => $userId,
        ], $newIds)), ["role_id", "sub_section_id"], ["status", "updated_at", "updated_by"]);

    }

    private static function syncBranches(Role $role, array $branchIds, int $userId): void {

        DB::table("role_branches")->where("role_id", $role->id)->delete();
        if($role->branch_scope_mode !== "restricted") return;

        $validIds = DB::table("branches")->whereIn("id", $branchIds)->pluck("id");
        $now = now();
        DB::table("role_branches")->insert($validIds->map(fn($id) => [
            "role_id" => $role->id,
            "branch_id" => $id,
            "status" => "active",
            "created_at" => $now,
            "created_by" => $userId,
        ])->all());

    }

    private static function branchScopeMode(array $data): string {

        return !(bool) $data["is_full_access"] && ($data["branch_scope_mode"] ?? "all") === "restricted"
            ? "restricted"
            : "all";

    }

    private static function roleSnapshot(Role $role): array {

        return [
            "name" => $role->name,
            "is_full_access" => (bool) $role->is_full_access,
            "status" => $role->status,
            "branch_scope_mode" => $role->branch_scope_mode,
            "sub_section_ids" => self::savedSubSectionIds($role),
            "branch_ids" => $role->branches->pluck("id")->sort()->values()->all(),
        ];

    }

    private static function auditRoleSecurityChange(
        Role $role,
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
            "Accesos y alcances actualizados para el perfil #{$role->id}.",
            $role,
            $before,
            $after,
            ["affected_users" => User::query()->where("role_id", $role->id)->where("status", "active")->count()],
            null,
            $userId
        );

    }

    private static function savedSubSectionIds(Role $role): array {

        return $role->is_full_access ? [] : $role->roleSubSections
            ->pluck("sub_section_id")
            ->map(fn($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

    }

    private static function assertCanDelegate(
        int $actorId,
        array $data,
        ?Role $targetRole = null
    ): void {

        $actor = User::query()->findOrFail($actorId);

        if(RolePermissionService::isFullAccess((int) $actor->role_id)) {

            return;

        }

        if((bool) ($data["is_full_access"] ?? false)) {

            throw new AuthorizationException("No puedes conceder acceso total.");

        }

        if($targetRole !== null && !RolePermissionService::canAssignRole($actor, $targetRole)) {

            throw new AuthorizationException("No puedes modificar un perfil con acceso superior al tuyo.");

        }

        if(array_diff($data["sub_section_ids"] ?? [], RolePermissionService::allowedSubSectionIds((int) $actor->role_id))) {
            throw new AuthorizationException("No puedes conceder módulos a los que no tienes acceso.");
        }

        $allowedBranchIds = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        if($allowedBranchIds === null) return;

        if(self::branchScopeMode($data) !== "restricted") {
            throw new AuthorizationException("Solo puedes delegar acceso a tus sucursales autorizadas.");
        }

        if(array_diff($data["branch_ids"] ?? [], $allowedBranchIds)) {
            throw new AuthorizationException("Seleccionaste sucursales fuera de tu alcance.");
        }

    }

    private static function assertTenantKeepsAdministrator(Role $role, array $data): void {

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
                ->where("id", "!=", $role->id))
            ->exists();

        if(!$otherAdministratorExists) {

            throw new AuthorizationException("La empresa debe conservar al menos un usuario con acceso total.");

        }

    }

    private static function writeProfile(Closure $write): Role {

        $company = app(TenantCompanyContext::class)->get();
        return DB::transaction(function() use ($company, $write): Role {
            // Serializa estos cambios con la habilitación de módulos de la empresa.
            $company->newQuery()->whereKey($company->getKey())->lockForUpdate()->firstOrFail(["id"]);
            return $write();
        });

    }

}
