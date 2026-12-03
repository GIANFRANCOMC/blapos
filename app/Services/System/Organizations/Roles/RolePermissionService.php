<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Roles;

use App\Models\System\General\{SubSection};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use Illuminate\Support\Facades\{Cache};

final class RolePermissionService {

    private const CACHE_TTL = 1800;

    private const CACHE_PREFIX = "role_permissions:v3";

    private const AUTHENTICATED_ROUTE_PREFIXES = ["account", "workspace", "helpers", "logout"];
    private const START_ROUTES = ["home.index", "home.data"];

    public static function canAccessRoute(
        User $user,
        ?string $routeName,
        string $httpMethod = "GET",
        ?string $context = null
    ): bool {

        if(!$routeName) {

            return true;

        }

        $prefix = self::routePrefix($routeName);

        if(in_array($routeName, self::START_ROUTES, true)
            || in_array($prefix, self::AUTHENTICATED_ROUTE_PREFIXES, true)) {

            return true;

        }

        if(!$user->role_id) {

            return false;

        }

        $permissions = self::getPermissions((int) $user->role_id);

        $action = self::actionForRoute($routeName, $httpMethod);
        $routeAnyActions = config("permissions.route_any_actions", []);
        $acceptedActions = in_array(strtoupper($httpMethod), ["GET", "HEAD"], true) ? ($routeAnyActions[$routeName] ?? [$action]) : [$action];
        $routeModules = config("permissions.route_modules", []);
        $candidates = $routeModules[$routeName] ?? null;

        if($routeName === "sales.store" && $context === "pos") {

            $action = "operate";
            $acceptedActions = [$action];
            $candidates = ["sales.pos"];

        }

        if(!is_array($candidates)) {

            $candidates = in_array($routeName, $permissions["catalog_routes"], true)
                ? [$routeName]
                : collect(array_keys($permissions["modules"]))
                    ->filter(fn($moduleRoute) => self::routePrefix($moduleRoute) === $prefix)
                    ->values()
                    ->all();

        }

        return collect($candidates)->contains(function($moduleRoute) use ($permissions, $acceptedActions) {

            $allowedActions = $permissions["modules"][$moduleRoute] ?? null;

            return is_array($allowedActions) && array_intersect($acceptedActions, $allowedActions) !== [];

        });

    }

    public static function actionForRoute(string $routeName, string $httpMethod = "GET"): string {

        $routeActions = config("permissions.route_actions", []);
        $configuredAction = $routeActions[$routeName] ?? null;

        if(is_string($configuredAction) && in_array($configuredAction, self::actionCodes(), true)) {

            return $configuredAction;

        }

        $segments = array_map("strtolower", explode(".", $routeName));
        array_shift($segments);

        foreach(["export", "import", "delete"] as $action) {

            if(self::containsRouteToken($segments, $action)) {

                return $action;

            }

        }

        if(in_array(strtoupper($httpMethod), ["GET", "HEAD"], true)) {

            if(in_array("pos", $segments, true)) {

                return "operate";

            }

            if(in_array("create", $segments, true)) {

                return "create";

            }

            if(in_array("edit", $segments, true)) {

                return "update";

            }

            return "view";

        }

        if(self::containsRouteToken($segments, "operate")) {

            return "operate";

        }

        return match (strtoupper($httpMethod)) {
            "DELETE" => "delete",
            "PUT", "PATCH" => "update",
            "POST" => self::containsRouteToken($segments, "update") ? "update" : "create",
            default => "view"
        };

    }

    private static function containsRouteToken(array $segments, string $action): bool {

        $tokens = config("permissions.route_tokens.{$action}", []);

        return collect($segments)->contains(fn($segment) => in_array($segment, $tokens, true));

    }

    public static function actionCodes(): array {

        return collect(config("permissions.actions", []))->pluck("code")->values()->all();

    }

    /** Actions that have a meaning on this module, without exposing customer history elsewhere. */
    public static function actionCodesForModule(string $moduleRoute): array {

        $scopedActions = config("permissions.module_actions", []);

        return array_values(array_filter(self::actionCodes(), fn(string $code): bool => !isset($scopedActions[$code]) || in_array($moduleRoute, $scopedActions[$code], true)));

    }

    /** NULL permissions predate the separate history grant and must not acquire it implicitly. */
    public static function legacyActionCodes(): array {

        return array_values(array_diff(self::actionCodes(), ["history"]));

    }

    public static function allowedActionsBySubSection(User $user): array {

        $role = Role::query()
            ->with("roleSubSections.subSection:id,dom_route")
            ->find($user->role_id);

        if(!$role || $role->is_full_access) {

            return [];

        }

        $allActions = self::legacyActionCodes();

        return $role->roleSubSections->mapWithKeys(fn($permission) => [
            (int) $permission->sub_section_id => collect($permission->actions ?: $allActions)
                ->intersect(self::actionCodesForModule((string) $permission->subSection?->dom_route))
                ->values()
                ->all(),
        ])->all();

    }

    public static function allowedSubSectionIds(int $roleId): array {

        $permissions = self::getPermissions($roleId);

        return $permissions["is_full_access"] ? [] : $permissions["sub_section_ids"];

    }

    public static function isFullAccess(int $roleId): bool {

        return self::getPermissions($roleId)["is_full_access"];

    }

    public static function canAssignRole(User $actor, Role $targetRole): bool {

        $actorPermissions = self::getPermissions((int) $actor->role_id);

        if($actorPermissions["is_full_access"]) {

            return true;

        }

        $targetPermissions = self::getPermissions((int) $targetRole->id);

        if($targetPermissions["is_full_access"]) {

            return false;

        }

        foreach($targetPermissions["modules"] as $moduleRoute => $actions) {

            $actorActions = $actorPermissions["modules"][$moduleRoute] ?? [];

            if(array_diff($actions, $actorActions)) {

                return false;

            }

        }

        $targetRole->loadMissing(["branches:id", "cashRegisters:id", "warehouses:id"]);

        $scopes = [
            [AccessScopeService::BRANCH, "branch_scope_mode", "branches"],
            [AccessScopeService::CASH_REGISTER, "cash_register_scope_mode", "cashRegisters"],
            [AccessScopeService::WAREHOUSE, "warehouse_scope_mode", "warehouses"],
        ];

        foreach($scopes as [$type, $modeField, $relation]) {

            $actorIds = AccessScopeService::allowedIds($actor, $type);

            if($actorIds === null) {

                continue;

            }

            if(($targetRole->{

                $modeField

            } ?? "all") !== "restricted") {

                return false;

            }

            $targetIds = $targetRole->{$relation}->pluck("id")->map(fn($id) => (int) $id)->all();

            if(array_diff($targetIds, $actorIds)) {

                return false;

            }

        }

        return true;

    }

    public static function clearRoleCache(int $roleId): void {

        Cache::forget(self::cacheKey($roleId));
        AccessScopeService::clearRoleCache($roleId);

    }

    public static function cacheKey(int $roleId): string {

        return app(TenantContext::class)->cacheNamespace().":".self::CACHE_PREFIX.":role:{$roleId}";

    }

    private static function getPermissions(int $roleId): array {

        return Cache::remember(
            self::cacheKey($roleId),
            self::CACHE_TTL,
            fn() => self::queryPermissions($roleId)
        );

    }

    private static function queryPermissions(int $roleId): array {

        $companyId = app(TenantCompanyContext::class)->id();
        $role = Role::query()
            ->where("status", "active")
            ->with(["roleSubSections.subSection" => function($query) use ($companyId) {

                $query->where("status", "active")->whereHas("companiesSubSections", function($companyQuery) use ($companyId) {

                    $companyQuery->where("company_id", $companyId)->where("status", "active");

                });

            }])
            ->find($roleId);

        if(!$role) {

            return self::deniedPermissions();

        }

        $allActions = self::actionCodes();

        $enabledSubSections = $role->is_full_access
            ? SubSection::query()
                ->where("status", "active")
                ->whereHas("companiesSubSections", function($query) use ($companyId): void {

                    $query->where("company_id", $companyId)->where("status", "active");

                })
                ->get()
            : $role->roleSubSections
                ->filter(fn($permission) => $permission->subSection)
                ->pluck("subSection");

        $modulePermissions = $enabledSubSections
            ->mapWithKeys(function($subSection) use ($allActions, $role) {

                $moduleRoute = (string) $subSection->dom_route;
                $permission = $role->is_full_access
                    ? null
                    : $role->roleSubSections->firstWhere("sub_section_id", $subSection->id);

                $actions = collect($permission?->actions ?: ($role->is_full_access ? $allActions : self::legacyActionCodes()))
                    ->intersect(self::actionCodesForModule($moduleRoute))
                    ->unique()
                    ->values()
                    ->all();

                return $moduleRoute !== "" ? [$moduleRoute => $actions] : [];

            })
            ->all();

        return [
            "is_full_access" => (bool) $role->is_full_access,
            "catalog_routes" => SubSection::query()
                ->where("status", "active")
                ->where("dom_route", "!=", "")
                ->pluck("dom_route")
                ->values()
                ->all(),
            "sub_section_ids" => $enabledSubSections
                ->pluck("id")
                ->map(fn($id) => (int) $id)
                ->values()
                ->all(),
            "modules" => $modulePermissions,
        ];

    }

    private static function deniedPermissions(): array {

        return ["is_full_access" => false, "catalog_routes" => [], "sub_section_ids" => [], "modules" => []];

    }

    private static function routePrefix(string $routeName): string {

        return explode(".", $routeName)[0] ?? $routeName;

    }

}
