<?php

declare(strict_types=1);

namespace App\Services\System\Operations;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};

/** Presentation capabilities follow the actual HTTP contracts; they never replace authorization. */
final class ServiceOperationActions {
    private const ROUTES = [
        "openSession" => ["service_operations.sessions.store", "POST"],
        "operate" => ["service_operations.sessions.start", "PATCH"],
        "preparation" => ["service_operations.items.preparation-status", "PATCH"],
        "checkout" => ["sales.pos", "GET"],
    ];

    public static function forActor(int $actorId): array {
        $actor = User::query()->where("status", "active")->find($actorId);
        $actions = [];
        foreach(self::ROUTES as $key => [$route, $method]) $actions[$key] = $actor !== null && RolePermissionService::canAccessRoute($actor, $route, $method);

        return $actions;
    }
}
