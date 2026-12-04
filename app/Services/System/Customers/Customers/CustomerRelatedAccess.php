<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Auth\Access\{AuthorizationException};

final class CustomerRelatedAccess {
    public static function allows(User $actor, string $resource): bool {
        $route = match($resource) {
            "subscriptions" => "tracking_subscriptions.index",
            "complaints" => "book_complaints.index",
            default => null,
        };

        return $route !== null && RolePermissionService::canAccessRoute($actor, "customers.index", "GET")
            && RolePermissionService::canAccessRoute($actor, $route, "GET");
    }

    public static function authorize(User $actor, string $resource): void {
        if(!self::allows($actor, $resource)) throw new AuthorizationException;
    }
}
