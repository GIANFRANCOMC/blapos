<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Roles;

use App\Models\System\Organizations\{Role, User};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{ModuleRoutes};
use stdClass;

final class RoleConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    protected static function getCachePrefix(): string {

        return "roles";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $user = $userId
            ? User::query()->find($userId)
            : null;

        $sections = CompanySectionService::getSections($user?->role_id)
            ->map(function($section) {
                $catalogSection = clone $section;
                $modules = $section->subSections
                    ->reject(fn($module) => ModuleRoutes::isAuthenticatedRoute($module->dom_route))
                    ->values();

                return $catalogSection->setRelation("subSections", $modules);
            })
            ->filter(fn($section) => $section->subSections->isNotEmpty())
            ->values();
        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "sections" => self::data([
                "records" => $sections,
            ]),
            "canGrantFullAccess" => $user?->role_id && RolePermissionService::isFullAccess((int) $user->role_id),
            "duplicateRoute" => route("roles.duplicate", ["id" => "__profile__"], false),
            "branches" => $references->activeBranches(),
            "statuses" => Role::getStatuses(),
        ]);

    }

}
