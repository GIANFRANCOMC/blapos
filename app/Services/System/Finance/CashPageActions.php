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
            "summary" => self::canAccess($actor, "cash_summary.index"),
            "history" => self::canAccess($actor, "cash_registers.index"),
            "movements" => $sources["ledger"] || $sources["expenses"],
        ];
    }

    public static function movementSourcesForActor(?User $actor): array {
        return ["ledger" => self::canAccess($actor, "cash_movements.index"),
            "expenses" => self::canAccess($actor, "misc_expenses.index")];
    }

    public static function movementActionsForActor(?User $actor): array {
        $sources = self::movementSourcesForActor($actor);

        return ["createMovement" => $sources["ledger"], "createExpense" => $sources["expenses"]];
    }

    public static function workspaceForActor(?User $actor): array {
        $sources = self::movementSourcesForActor($actor);

        return ["registers" => self::canAccess($actor, "cash_registers.index") || self::canAccess($actor, "cash_summary.index") || $sources["ledger"],
            "movements" => $sources["ledger"] || $sources["expenses"]];
    }

    public static function forActor(?User $actor, string $page): array {
        [$module, $actions] = match($page) {
            "registers" => ["cash_registers.index", ["view", "history", "create", "operate"]],
            "movements" => ["cash_movements.index", ["create", "export"]],
            "expenses" => ["misc_expenses.index", ["create", "operate"]],
            default => throw new InvalidArgumentException("Unknown cash page."),
        };

        $flags = array_fill_keys($actions, self::canAccess($actor, $module));
        if($page === "registers") $flags["create"] = false;

        return $flags;
    }

    private static function canAccess(?User $actor, string $module): bool {
        return $actor !== null && RolePermissionService::canAccessModule($actor, $module);
    }
}
