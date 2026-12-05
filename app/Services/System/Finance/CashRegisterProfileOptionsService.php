<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{MiscExpenseCategory};
use App\Models\System\Organizations\{User};
use App\Services\System\Base\{CompanyReferenceDataService, MasterReferenceDataService};

final class CashRegisterProfileOptionsService {
    public static function summary(User $actor, int $registerId): array {
        CashRegisterAccess::findVisible((int) $actor->id, $registerId);

        return [
            "paymentMethods" => CompanyReferenceDataService::forUser((int) $actor->id)->paymentMethodOptionsFor("sale"),
            "statuses" => CashRegisterOptionsService::statuses(),
        ];
    }

    public static function movements(User $actor, int $registerId): array {
        CashRegisterAccess::findVisible((int) $actor->id, $registerId);
        $actions = CashPageActions::forActor($actor, "movements");
        $actions["createExpense"] = CashPageActions::movementActionsForActor($actor)["createExpense"];

        return [
            "actions" => $actions,
            "paymentMethods" => CompanyReferenceDataService::forUser((int) $actor->id)->paymentMethodOptionsFor("sale"),
            "movementTypes" => CashRegisterOptionsService::movementTypes(),
            "openSession" => $actions["create"] ? CashRegisterAccess::openSession($registerId) : null,
        ];
    }

    public static function expenses(User $actor, int $registerId): array {
        CashRegisterAccess::findVisible((int) $actor->id, $registerId);
        $actions = CashPageActions::forActor($actor, "expenses");
        $data = ["actions" => $actions, "openSession" => null,
            "statuses" => [["id" => "active", "label" => "Activo"], ["id" => "canceled", "label" => "Anulado"]]];
        if(!$actions["create"]) return $data;

        $references = CompanyReferenceDataService::forUser((int) $actor->id);
        $data["openSession"] = CashRegisterAccess::openSession($registerId);

        return $data + [
            "paymentMethods" => $references->paymentMethodOptionsFor("purchase"),
            "currencies" => MasterReferenceDataService::currencies()->map(fn($currency) => $currency->only(["id", "name", "code", "sign"])),
            "categories" => MiscExpenseCategory::query()->where("status", "active")->orderBy("name")->orderBy("id")->select(["id", "name"])->toBase()->get(),
            "users" => $references->userOptions()->map(fn($user) => $user->only(["id", "name"])),
        ];
    }
}
