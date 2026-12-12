<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Companies;

use App\Models\System\General\{Section, SubSection};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use App\Support\System\{NavigationCacheRevision};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Support\Facades\{Cache, DB, Route};

/**
 * Resolves and caches the modules enabled for a company.
 */
final class CompanySectionService {

    private const CACHE_TTL = 1800;

    private const CACHE_PREFIX = "company_sections";

    public static function getSections(?int $roleId = null, bool $forceRefresh = false): Collection {

        $cacheKey = self::cacheKey($roleId);

        if($forceRefresh) {

            Cache::forget($cacheKey);

        }

        return Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            fn() => self::querySections($roleId)
        );

    }

    public static function clearCache(?int $roleId = null): void {

        Cache::forget(self::cacheKey($roleId));
        Cache::forget(self::cacheKey($roleId, null, true));

    }

    /** Public entry points only; permission administration uses getSections(). */
    public static function getNavigationSections(?int $roleId = null, bool $forceRefresh = false): Collection {
        $cacheKey = self::cacheKey($roleId, null, true);
        if($forceRefresh) Cache::forget($cacheKey);

        return Cache::remember($cacheKey, self::CACHE_TTL, fn() => self::querySections($roleId, true));
    }

    public static function clearTenantCache(): void {

        $previousRevision = app(NavigationCacheRevision::class)->rotate();
        Cache::forget(self::cacheKey(null, $previousRevision));
        Cache::forget(self::cacheKey(null, $previousRevision, true));
        self::clearCache();
        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::ROLES);

        Role::query()
            ->pluck("id")
            ->each(function($roleId) use ($previousRevision): void {

                RolePermissionService::clearRoleCache((int) $roleId, $previousRevision);
                Cache::forget(self::cacheKey((int) $roleId, $previousRevision));
                Cache::forget(self::cacheKey((int) $roleId, $previousRevision, true));
                self::clearCache((int) $roleId);

            });

    }

    public static function isModuleEnabled(string $route): bool {

        return self::enabledModules()->where("dom_route", $route)->exists();

    }

    /**
     * @param  list<string>  $routes
     * @return list<string>
     */
    public static function enabledRoutes(array $routes): array {

        return self::enabledModules()->whereIn("dom_route", $routes)->pluck("dom_route")->all();

    }

    public static function enabledModules(): Builder {

        $companyId = app(TenantCompanyContext::class)->id();

        return SubSection::query()
            ->where("status", "active")
            ->whereHas("section", fn($query) => $query->where("status", "active"))
            ->whereHas("companiesSubSections", function($query) use ($companyId): void {

                $query->where("company_id", $companyId);

            });

    }

    public static function revokeDisabledRolePermissions(array $enabledSubSectionIds): int {

        $enabledIds = collect($enabledSubSectionIds)
            ->map(fn($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $permissions = DB::table("role_sub_sections");

        if($enabledIds->isNotEmpty()) {

            $permissions->whereNotIn("sub_section_id", $enabledIds->all());

        }

        return $permissions->delete();

    }

    public static function cacheKey(?int $roleId = null, ?string $revision = null, bool $navigationOnly = false): string {

        return app(TenantContext::class)->cacheNamespace().":".self::CACHE_PREFIX.":revision:".($revision ?? app(NavigationCacheRevision::class)->current()).":role:".($roleId ?: "all").($navigationOnly ? ":navigation" : "");

    }

    private static function querySections(?int $roleId = null, bool $navigationOnly = false): Collection {

        $companyId = app(TenantCompanyContext::class)->id();
        $mustFilterByRole = $roleId && !RolePermissionService::isFullAccess($roleId);
        $allowedSubSectionIds = $mustFilterByRole
            ? RolePermissionService::allowedSubSectionIds($roleId)
            : [];
        if($mustFilterByRole && $navigationOnly) {
            $actor = new User(["role_id" => $roleId]);
            $entries = SubSection::query()->whereIn("dom_route", config("permissions.navigation_entry_routes", []))->get(["id", "dom_route"]);
            $entryIds = $entries->filter(fn($entry) => RolePermissionService::canAccessRoute($actor, $entry->dom_route))->pluck("id")->all();
            $homeId = self::enabledModules()->where("dom_route", "home.index")->value("id");
            $allowedSubSectionIds = array_values(array_unique([...$allowedSubSectionIds, ...$entryIds, ...($homeId === null ? [] : [$homeId])]));
        }

        $query = Section::query()
            ->select([
                "id",
                "menu_category_id",
                "slug",
                "name",
                "order",
                "dom_id",
                "dom_label",
                "dom_icon",
                "description",
                "has_sub_menu",
                "status",
            ])
            ->selectSub(function($subQuery) use ($companyId) {

                $subQuery->from("companies_sub_sections")
                    ->join("sub_sections", "sub_sections.id", "=", "companies_sub_sections.sub_section_id")
                    ->whereColumn("sub_sections.section_id", "sections.id")
                    ->where("companies_sub_sections.company_id", $companyId)
                    ->where("companies_sub_sections.status", "active")
                    ->selectRaw("MIN(companies_sub_sections.section_order)");

            }, "company_section_order")
            ->where("status", "active")
            ->whereHas("subSections.companiesSubSections", function($query) use ($companyId) {

                $query->where("company_id", $companyId)
                    ->where("status", "active");

            });

        if($mustFilterByRole) {

            $query->whereHas("subSections", function($subQuery) use ($allowedSubSectionIds) {

                $subQuery->whereIn("id", $allowedSubSectionIds);

            });

        }

        $sections = $query->with(["menuCategory:id,slug,name,order,status", "subSections" => function($query) use ($companyId, $allowedSubSectionIds, $mustFilterByRole, $navigationOnly) {

            $query->select([
                "id",
                "section_id",
                "menu_group_id",
                "slug",
                "name",
                "description",
                "order",
                "dom_id",
                "dom_label",
                "dom_icon",
                "dom_route",
                "status",
            ])
                ->selectSub(function($subQuery) use ($companyId) {

                    $subQuery->from("companies_sub_sections")
                        ->whereColumn("companies_sub_sections.sub_section_id", "sub_sections.id")
                        ->where("companies_sub_sections.company_id", $companyId)
                        ->where("companies_sub_sections.status", "active")
                        ->selectRaw("MIN(companies_sub_sections.sub_section_order)");

                }, "company_sub_section_order")
                ->where("sub_sections.status", "active")
                ->whereHas("companiesSubSections", function($companyQuery) use ($companyId) {

                    $companyQuery->where("company_id", $companyId)
                        ->where("status", "active");

                });

            if($mustFilterByRole) {

                $query->whereIn("id", $allowedSubSectionIds);

            }
            if($navigationOnly) {
                $query->whereNotIn("dom_route", [
                    ...config("permissions.internal_modules", []),
                    ...config("permissions.navigation_hidden_routes", []),
                ]);
            }

            $query->orderByRaw("COALESCE(company_sub_section_order, `sub_sections`.`order`, 999)")
                ->orderBy("sub_sections.order");

        }, "subSections.menuGroup:id,section_id,slug,name,dom_icon,order,status"])
            ->orderByRaw("COALESCE(company_section_order, `sections`.`order`, 999)")
            ->orderBy("sections.order")
            ->get()
            ->each(function(Section $section) use ($navigationOnly) {

                $section->setAppends([]);
                if($navigationOnly) {
                    $section->setRelation("subSections", $section->subSections->filter(fn($page) => Route::has($page->dom_route))->values());
                }

                $section->subSections->each(function($subSection) {

                    $subSection->setAppends([]);
                    $subSection->dom_route_url = Route::has($subSection->dom_route)
                        ? route($subSection->dom_route)
                        : "#";

                });

            });

        return $navigationOnly ? $sections->filter(fn(Section $section) => $section->subSections->isNotEmpty())->values() : $sections;

    }

}
