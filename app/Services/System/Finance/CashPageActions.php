<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use InvalidArgumentException;

/** Current actor capabilities belong to the response, never to the reference-data cache. */
final class CashPageActions {
    public static function tabsForActor(?User $actor): array {
        return [
            "summary" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_summary.index", "view"),
            "history" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_registers.index", "history"),
            "movements" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_movements.index", "view"),
            "expenses" => $actor !== null && RolePermissionService::canPerformAction($actor, "misc_expenses.index", "view"),
        ];
    }

    public static function forActor(?User $actor, string $page): array {
        $routes = match($page) {
            "registers" => ["history" => [["cash_registers.sessions", "GET"]], "create" => [["cash_registers.store", "POST"]], "operate" => [["cash_sessions.open", "POST"], ["cash_sessions.close", "POST"]]],
            "movements" => ["create" => [["cash_registers.movements.store", "POST"]], "export" => [["cash_registers.movements.export", "GET"]]],
            "expenses" => ["create" => [["misc_expenses.store", "POST"]], "operate" => [["misc_expenses.cancel", "PATCH"]]],
            default => throw new InvalidArgumentException("Unknown cash page."),
        };
        $actions = $page === "registers" ? ["view" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_registers.index", "view")] : [];
        foreach($routes as $action => $requirements) {
            $allowed = $actor !== null;
            foreach($requirements as [$route, $method]) {
                if(!$allowed || !RolePermissionService::canAccessRoute($actor, $route, $method)) {
                    $allowed = false;
                    break;
                }
            }
            $actions[$action] = $allowed;
        }

        return $actions;
    }
}
