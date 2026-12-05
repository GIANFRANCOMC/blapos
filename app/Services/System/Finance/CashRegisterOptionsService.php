<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{Collection};

final class CashRegisterOptionsService {

    public static function registers(int $userId, bool $operational = false): Collection {

        $allowedIds = CashRegisterAccess::allowedIds($userId);
        $query = DB::table("cash_registers as registers")
            ->leftJoin("branches as branch", "branch.id", "=", "registers.branch_id")
            ->select(["registers.id", "registers.name", "branch.id as branch_id", "branch.name as branch_name"])
            ->when($allowedIds !== null, fn($query) => $query->whereIn("registers.id", $allowedIds));

        if($operational) {

            $query->addSelect(["open_session_id" => DB::table("cash_sessions")
                ->select("id")->whereColumn("cash_register_id", "registers.id")
                ->where("status", "open")->orderByDesc("opened_at")->orderByDesc("id")->limit(1),
            ]);

        }

        return $query->orderBy("registers.name")->orderBy("registers.id")
            ->get()->map(function($register) use ($operational) {

                $option = [
                    "id" => $register->id, "name" => $register->name,
                    "branch" => $register->branch_id === null ? null : [
                        "id" => $register->branch_id, "name" => $register->branch_name,
                    ],
                ];

                if($operational) {

                    $option["open_session"] = $register->open_session_id === null ? null : ["id" => $register->open_session_id];

                }

                return $option;

            });

    }

    public static function statuses(): array {

        return [
            ["id" => "open", "label" => "Abierta"],
            ["id" => "closed", "label" => "Cerrada"],
            ["id" => "canceled", "label" => "Anulada"],
        ];

    }

    public static function movementTypes(): array {

        return [
            ["id" => "opening", "label" => "Apertura"],
            ["id" => "sale", "label" => "Venta"],
            ["id" => "purchase", "label" => "Compra"],
            ["id" => "income", "label" => "Ingreso"],
            ["id" => "expense", "label" => "Salida"],
            ["id" => "withdrawal", "label" => "Retiro"],
            ["id" => "adjustment", "label" => "Ajuste"],
            ["id" => "closing", "label" => "Cierre"],
        ];

    }

    public static function movementLabel(string $type, ?string $origin = null): string {
        if($origin === "sale_refund") return "Reembolso";

        return collect(self::movementTypes())->firstWhere("id", $type)["label"] ?? $type;
    }

}
