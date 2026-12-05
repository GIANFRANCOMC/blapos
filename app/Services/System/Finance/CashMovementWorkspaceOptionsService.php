<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{MiscExpenseCategory};
use App\Models\System\Organizations\{User};
use App\Services\System\Base\{CompanyReferenceDataService, MasterReferenceDataService};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{Collection};

/** Small references are scoped to the actor; open turns are always read fresh. */
final class CashMovementWorkspaceOptionsService {
    public static function movements(User $actor): array {
        $actions = CashPageActions::forActor($actor, "movements");
        $actions["createExpense"] = CashPageActions::movementActionsForActor($actor)["createExpense"];
        $references = CompanyReferenceDataService::forUser((int) $actor->id);
        $data = ["actions" => $actions, "branches" => $references->activeBranchOptions(),
            "cashRegisters" => CashRegisterOptionsService::registers((int) $actor->id),
            "paymentMethods" => $references->paymentMethodOptionsFor("sale"),
            "movementTypes" => CashRegisterOptionsService::movementTypes()];
        if($actions["create"]) $data["cashSessions"] = self::openSessions((int) $actor->id);

        return $data;
    }

    public static function expenses(User $actor): array {
        $actions = CashPageActions::forActor($actor, "expenses");
        $references = CompanyReferenceDataService::forUser((int) $actor->id);
        $data = ["actions" => $actions, "branches" => $references->activeBranchOptions(),
            "statuses" => [["id" => "active", "label" => "Activo"], ["id" => "canceled", "label" => "Anulado"]]];
        if(!$actions["create"]) return $data;

        return $data + [
            "cashSessions" => self::openSessions((int) $actor->id),
            "paymentMethods" => $references->paymentMethodOptionsFor("purchase"),
            "currencies" => MasterReferenceDataService::currencies()->map(fn($currency) => $currency->only(["id", "name", "code", "sign"])),
            "categories" => MiscExpenseCategory::query()->where("status", "active")->orderBy("name")->orderBy("id")->select(["id", "name"])->toBase()->get(),
            "users" => $references->userOptions()->map(fn($user) => $user->only(["id", "name"])),
        ];
    }

    private static function openSessions(int $userId): Collection {
        $allowedIds = CashRegisterAccess::allowedIds($userId);

        return DB::table("cash_sessions as sessions")
            ->join("cash_registers as registers", "registers.id", "=", "sessions.cash_register_id")
            ->where("sessions.status", "open")
            ->when($allowedIds !== null, fn($query) => $query->whereIn("sessions.cash_register_id", $allowedIds))
            ->orderByDesc("sessions.opened_at")->orderByDesc("sessions.id")
            ->get(["sessions.id", "sessions.branch_id", "registers.id as register_id", "registers.name as register_name"])
            ->map(fn($session) => ["id" => $session->id, "branch_id" => $session->branch_id,
                "register" => ["id" => $session->register_id, "name" => $session->register_name]]);
    }
}
