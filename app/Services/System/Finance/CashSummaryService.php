<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashMovement, CashSessionPayment};
use Illuminate\Support\Facades\{DB};

final class CashSummaryService {

    public function registerSummary(int $registerId, array $filters, int $userId): array {
        CashRegisterAccess::findVisible($userId, $registerId);
        $filters = array_intersect_key($filters, array_flip(["search", "status", "user_id", "payment_method_id", "date_from", "date_to"]));
        $filters["cash_register_id"] = $registerId;

        return $this->summary($filters, $userId);
    }

    public function summary(array $filters, ?int $userId = null): array {

        // Keep the selection in SQL: no materialized history or unbounded ID lists.
        $sessions = app(CashSessionService::class)->sessionsQuery($filters, $userId, false);

        $sessions->select(["cash_sessions.id", "cash_sessions.status", "opening_amount", "expected_amount", "counted_amount", "difference_amount"]);
        $sessionIds = (clone $sessions)->select("cash_sessions.id");
        $methodId = $filters["payment_method_id"] ?? null;

        if($methodId) {

            // Method totals below replace the global amounts; only the count is needed here.
            $totals = (object) ["session_count" => (clone $sessions)->toBase()->count()];

        }else {

            $openSessionIds = (clone $sessionIds)->where("cash_sessions.status", "open");
            $movementTotals = DB::table("cash_movements")
                ->select("cash_session_id")->selectRaw("SUM(amount) as amount")
                ->where("status", "active")
                ->whereIn("cash_session_id", $openSessionIds)
                ->groupBy("cash_session_id");

            $liveAmount = Numbers::sqlRound("COALESCE(movements.amount, 0)");
            $totals = DB::query()->fromSub($sessions->toBase(), "sessions")
                ->leftJoinSub($movementTotals, "movements", "movements.cash_session_id", "=", "sessions.id")
                ->selectRaw("COUNT(*) as session_count, SUM(sessions.opening_amount) as opening,
                    SUM(CASE WHEN sessions.status = 'open' THEN {$liveAmount} ELSE sessions.expected_amount END) as expected,
                    SUM(CASE WHEN sessions.status = 'closed' THEN sessions.counted_amount ELSE 0 END) as counted,
                    SUM(CASE WHEN sessions.status = 'closed' THEN sessions.difference_amount ELSE 0 END) as difference")
                ->first();

        }

        if((int) $totals->session_count === 0) {

            return [
                "session_count" => 0, "payments" => collect(),
                "totals" => array_fill_keys(["opening", "expected", "counted", "difference"], Numbers::storage(0)),
            ];

        }

        $paymentsQuery = CashMovement::query()
            ->select("cash_movements.payment_method_id")->selectRaw("SUM(cash_movements.amount) as amount")
            ->with("paymentMethod:id,name")
            ->where("cash_movements.status", "active");

        if($methodId) {

            // The same pass supplies the historical expected amount of closed sessions.
            $paymentsQuery->joinSub((clone $sessions)->select(["cash_sessions.id", "cash_sessions.status"])->toBase(), "selected_sessions", "selected_sessions.id", "=", "cash_movements.cash_session_id")
                ->where("cash_movements.payment_method_id", $methodId)
                ->selectRaw("SUM(CASE WHEN selected_sessions.status = 'closed' THEN cash_movements.amount ELSE 0 END) as closed_expected");

        }else {

            $paymentsQuery->whereIn("cash_movements.cash_session_id", clone $sessionIds);

        }

        $paymentTotals = $paymentsQuery->groupBy("cash_movements.payment_method_id")->get();

        $payments = $paymentTotals
            ->map(fn($row) => [
                "payment_method_id" => $row->payment_method_id,
                "payment_method" => $row->paymentMethod,
                "amount" => Numbers::storage($row->getRawOriginal("amount")),
            ])->values();

        $amounts = [
            "opening" => Numbers::storage($totals->opening ?? 0),
            "expected" => Numbers::storage($totals->expected ?? 0),
            "counted" => Numbers::storage($totals->counted ?? 0),
            "difference" => Numbers::storage($totals->difference ?? 0),
        ];

        if($methodId) {

            $closedIds = (clone $sessionIds)->where("cash_sessions.status", "closed");
            $counted = CashSessionPayment::query()->whereIn("cash_session_id", clone $closedIds)
                ->where("payment_method_id", $methodId)->sum("counted_amount");

            $closedExpected = $paymentTotals->first()?->getRawOriginal("closed_expected") ?? 0;
            $amounts = [
                "opening" => Numbers::storage(0),
                "expected" => $payments->first()["amount"] ?? Numbers::storage(0),
                "counted" => Numbers::storage($counted),
                "difference" => Numbers::subtractText($counted, $closedExpected),
            ];

        }

        return ["session_count" => (int) $totals->session_count, "payments" => $payments, "totals" => $amounts];

    }

}
