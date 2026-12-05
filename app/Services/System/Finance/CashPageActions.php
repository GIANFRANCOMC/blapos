<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use InvalidArgumentException;

/** Current actor capabilities belong to the response, never to the reference-data cache. */
final class CashPageActions {
    public static function tabsForActor(?User $actor): array {
        $sources = self::movementSourcesForActor($actor);

        return [
            "summary" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_summary.index", "view"),
            "history" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_registers.index", "history"),
            "movements" => $sources["ledger"] || $sources["expenses"],
        ];
    }

    public static function movementSourcesForActor(?User $actor): array {
        return ["ledger" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_movements.index", "view"),
            "expenses" => $actor !== null && RolePermissionService::canPerformAction($actor, "misc_expenses.index", "view")];
    }

    public static function movementActionsForActor(?User $actor): array {
        $sources = self::movementSourcesForActor($actor);

        return ["createMovement" => $sources["ledger"] && self::forActor($actor, "movements")["create"],
            "createExpense" => $sources["expenses"] && self::forActor($actor, "expenses")["create"]];
    }

    public static function workspaceForActor(?User $actor): array {
        $tabs = self::tabsForActor($actor);
        $registers = self::forActor($actor, "registers");
        $sources = self::movementSourcesForActor($actor);

        return ["registers" => $registers["view"] || $registers["history"] || $registers["create"] || $registers["operate"] || $tabs["summary"] || $sources["ledger"],
            "movements" => $tabs["movements"]];
    }

    public static function forActor(?User $actor, string $page): array {
        $routes = match($page) {
            "registers" => ["history" => [["cash_registers.sessions", "GET"]], "create" => [], "operate" => [["cash_sessions.open", "POST"], ["cash_sessions.close", "POST"]]],
            "movements" => ["create" => [["cash_registers.movements.store", "POST"]], "export" => [["cash_registers.movements.export", "GET"]]],
            "expenses" => ["create" => [["cash_registers.workspace.expenses.store", "POST"]], "operate" => [["cash_registers.workspace.expenses.cancel", "PATCH"]]],
            default => throw new InvalidArgumentException("Unknown cash page."),
        };
        $actions = $page === "registers" ? ["view" => $actor !== null && RolePermissionService::canPerformAction($actor, "cash_registers.index", "view")] : [];
        foreach($routes as $action => $requirements) {
            $allowed = $actor !== null && $requirements !== [];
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
