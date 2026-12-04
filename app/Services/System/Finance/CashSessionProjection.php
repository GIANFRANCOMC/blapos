<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashMovement, CashSession};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\{Collection};

final class CashSessionProjection {

    public static function withMovementTotal(Builder $sessions): Builder {

        return $sessions->withSum([
            "movements as active_movement_total" => fn($query) => $query
                ->where("cash_movements.status", "active")
                ->where("cash_sessions.status", "open"),
        ], "amount");

    }

    public static function withListRelations(Builder $sessions): Builder {

        return $sessions->with([
            "register:id,name", "branch:id,name",
            "openedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
            "closedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
        ]);

    }

    public static function withHistoryRelations(Builder $sessions): Builder {

        return $sessions->with([
            "openedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
            "closedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
        ]);

    }

    public static function loadMovementTotals(Collection $sessions): Collection {

        $openIds = $sessions->where("status", "open")->pluck("id")->all();
        $totals = empty($openIds) ? collect() : CashMovement::query()
            ->select("cash_session_id")->selectRaw("SUM(amount) as amount")
            ->whereIn("cash_session_id", $openIds)->where("status", "active")
            ->groupBy("cash_session_id")->toBase()->pluck("amount", "cash_session_id");

        return $sessions->map(function(CashSession $session) use ($totals) {

            if($session->status === "open") {

                $session->setAttribute("active_movement_total", $totals->get($session->id, 0));

            }

            return self::projectExpectedAmount($session);

        });

    }

    public static function projectExpectedAmount(CashSession $session): CashSession {

        foreach(["branch", "openedBy", "closedBy"] as $relation) {

            if($session->relationLoaded($relation)) {

                $session->getRelation($relation)?->setAppends([]);

            }

        }

        if($session->status === "open") {

            $session->expected_amount = Numbers::storage($session->active_movement_total ?? 0);

        }

        return $session->makeHidden("active_movement_total");

    }

}
