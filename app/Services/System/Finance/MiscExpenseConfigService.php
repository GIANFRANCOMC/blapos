<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{MiscExpenseCategory};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService, MasterReferenceDataService};
use Illuminate\Support\Facades\{DB};
use stdClass;

final class MiscExpenseConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    protected static function getCachePrefix(): string {

        return "misc_expenses";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "branches" => $references->activeBranchOptions(),
            "paymentMethods" => $references->paymentMethodOptionsFor("purchase"),
            "currencies" => MasterReferenceDataService::currencies()->map(fn($currency) => $currency->only(["id", "name", "code", "sign"])),
            "categories" => MiscExpenseCategory::query()->where("status", "active")
                ->orderBy("name")->orderBy("id")->select(["id", "name"])->toBase()->get(),
            "users" => $references->userOptions()->map(fn($user) => $user->only(["id", "name"])),
        ]);

    }

    public static function forUser(int $userId): array {

        $config = self::getInitParams("main", $userId)->config;
        $allowedIds = CompanyReferenceDataService::forUser($userId)->allowedCashRegisterIds();

        // A turn can open or close while reference data remains cached.
        return [
            "branches" => $config->branches,
            "paymentMethods" => $config->paymentMethods,
            "currencies" => $config->currencies,
            "categories" => $config->categories,
            "users" => $config->users,
            "cashSessions" => DB::table("cash_sessions as sessions")
                ->leftJoin("cash_registers as registers", "registers.id", "=", "sessions.cash_register_id")
                ->where("sessions.status", "open")
                ->when($allowedIds !== null, fn($query) => $query->whereIn("sessions.cash_register_id", $allowedIds))
                ->orderByDesc("sessions.opened_at")->orderByDesc("sessions.id")
                ->get(["sessions.id", "sessions.branch_id", "registers.id as register_id", "registers.name as register_name"])
                ->map(fn($session) => [
                    "id" => $session->id,
                    "branch_id" => $session->branch_id,
                    "register" => $session->register_id === null ? null : ["id" => $session->register_id, "name" => $session->register_name],
                ]),
        ];

    }

}
