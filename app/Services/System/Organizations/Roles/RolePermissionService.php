<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Roles;

use App\Models\System\Organizations\{Role, User};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Tenancy\{TenantContext};
use App\Support\System\{ModuleRoutes, NavigationCacheRevision};
use Illuminate\Support\Facades\{Cache};

final class RolePermissionService {

    private const CACHE_TTL = 1800;
    private const CACHE_PREFIX = "role_permissions";

    public static function canAccessModule(User $user, string $moduleRoute): bool {

        return $user->role_id
            && in_array($moduleRoute, self::permissions((int) $user->role_id)["routes"], true);

    }

    public static function canAccessRoute(User $user, ?string $routeName, ?string $context = null): bool {

        if(!$routeName) return false;
        if(ModuleRoutes::isAuthenticatedRoute($routeName)) return true;
        if(!$user->role_id) return false;

        return array_intersect(
            ModuleRoutes::candidates($routeName, $context),
            self::permissions((int) $user->role_id)["routes"]
        ) !== [];

    }

    public static function allowedSubSectionIds(int $roleId): array {

        return self::permissions($roleId)["sub_section_ids"];

    }

    public static function isFullAccess(int $roleId): bool {

        return self::permissions($roleId)["is_full_access"];

    }

    public static function canAssignRole(User $actor, Role $targetRole): bool {

        if(!$actor->role_id) return false;

        $actorPermissions = self::permissions((int) $actor->role_id);

        if($actorPermissions["is_full_access"]) return true;
        if(!$actorPermissions["is_active"] || $targetRole->is_full_access) return false;

        $targetRole->loadMissing([
            "roleSubSections:id,role_id,sub_section_id",
            "branches:id",
        ]);

        // Check the target's saved grants even while its profile is inactive.
        if(array_diff($targetRole->roleSubSections->pluck("sub_section_id")->all(), $actorPermissions["sub_section_ids"])) {
            return false;
        }

        $allowedBranchIds = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);

        return $allowedBranchIds === null || (
            $targetRole->branch_scope_mode === "restricted"
            && array_diff($targetRole->branches->pluck("id")->all(), $allowedBranchIds) === []
        );

    }

    public static function clearRoleCache(int $roleId, ?string $previousRevision = null): void {

        if($previousRevision !== null) Cache::forget(self::cacheKey($roleId, $previousRevision));
        Cache::forget(self::cacheKey($roleId));
        AccessScopeService::clearRoleCache($roleId);

    }

    public static function invalidateRole(int $roleId): void {

        self::clearRoleCache($roleId);
        CompanySectionService::clearCache($roleId);
        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::ROLES);

    }

    public static function cacheKey(int $roleId, ?string $revision = null): string {

        return app(TenantContext::class)->cacheNamespace().":".self::CACHE_PREFIX.":revision:".($revision ?? app(NavigationCacheRevision::class)->current()).":role:{$roleId}";

    }

    private static function permissions(int $roleId): array {

        return Cache::remember(
            self::cacheKey($roleId),
            self::CACHE_TTL,
            fn() => self::queryPermissions($roleId)
        );

    }

    private static function queryPermissions(int $roleId): array {

        $role = Role::query()->where("status", "active")->find($roleId);

        if(!$role) {
            return ["is_active" => false, "is_full_access" => false, "sub_section_ids" => [], "routes" => []];
        }

        $modules = CompanySectionService::enabledModules()
            ->where("dom_route", "!=", "")
            ->when(!$role->is_full_access, fn($query) => $query
                ->whereHas("roleSubSections", fn($pivot) => $pivot->where("role_id", $roleId)))
            ->get(["id", "dom_route"]);

        return [
            "is_active" => true,
            "is_full_access" => $role->is_full_access,
            "sub_section_ids" => $modules->map(fn($module) => (int) $module->id)->all(),
            "routes" => $modules->pluck("dom_route")->all(),
        ];

    }

}
