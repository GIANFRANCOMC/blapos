<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers, Utilities};
use App\Models\System\Finance\{CashMovement, CashRegister, CashSession, CashSessionPayment, PaymentMethod};
use App\Models\System\Organizations\{User};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use Carbon\{Carbon};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};
use RuntimeException;

final class CashSessionService {

    public function __construct(private readonly CashCloseInventoryService $inventory = new CashCloseInventoryService) {
    }

    public function listRegisterSessions(int $registerId, array $filters, int $userId, ?string $cursor = null): CashCursorPaginator {

        $filters = array_intersect_key($filters, array_flip(["search", "status", "date_from", "date_to", "user_id", "payment_method_id"]));
        $filters = array_replace($filters, CashRegisterAccess::cursorContext($userId, $registerId));

        return $this->listSessions($filters, 10, $userId, $cursor, "registerSessions");

    }

    public function listSessions(array $filters, int $perPage, ?int $userId = null, ?string $cursor = null, string $cursorEntity = "sessions"): CashCursorPaginator {

        if(empty($filters["search"]) || DB::transactionLevel() > 0) {

            return $this->paginateSessions($filters, $perPage, $userId, $cursor, false, $cursorEntity);

        }

        // Catalog pruning and all displayed data must share the same read snapshot.
        // SET TRANSACTION changes only the next transaction, preserving the session default.
        DB::statement("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ");

        return DB::transaction(fn() => $this->paginateSessions($filters, $perPage, $userId, $cursor, true, $cursorEntity));

    }

    private function paginateSessions(array $filters, int $perPage, ?int $userId, ?string $cursor, bool $snapshot, string $cursorEntity): CashCursorPaginator {

        $baseFilters = $filters;
        unset($baseFilters["search"]);
        $query = $this->sessionsQuery($baseFilters, $userId, false);
        $query = $cursorEntity === "registerSessions"
            ? CashSessionProjection::withHistoryRelations($query)
            : CashSessionProjection::withListRelations($query);
        $search = !empty($filters["search"])
            ? new CashSessionSearch((string) $filters["search"], ($filters["status"] ?? null) ?: null, !empty($filters["cash_register_id"]))
            : null;
        $page = CashCursorPagination::paginate($query, $cursorEntity, $filters, $perPage, $userId, $cursor,
            $search === null ? null : fn(Builder $bounded, string $direction, int $limit) => $snapshot
                ? $search->pageInSnapshot($bounded, $direction, $limit)
                : $search->page($bounded, $direction, $limit));

        return $page->setCollection(CashSessionProjection::loadMovementTotals($page->getCollection()));

    }

    public function sessionsQuery(array $filters, ?int $userId = null, bool $withDetails = true): Builder {

        $query = CashSession::query()
            ->select(["cash_sessions.id", "branch_id", "cash_register_id", "opened_by", "closed_by", "opened_at", "closed_at", "opening_amount", "expected_amount", "counted_amount", "difference_amount", "status"])
            ->when($filters["branch_id"] ?? null, fn($query, $branchId) => $query->where("branch_id", $branchId))
            ->when($filters["cash_register_id"] ?? null, fn($query, $registerId) => $query->where("cash_register_id", $registerId))
            ->when($filters["user_id"] ?? null, function($query, $responsibleId) {

                $query->where(function($userQuery) use ($responsibleId) {

                    $userQuery->where("opened_by", $responsibleId)
                        ->orWhere("closed_by", $responsibleId);

                });

            })
            ->when($filters["payment_method_id"] ?? null, function($query, $paymentMethodId) {

                $query->where(function($paymentQuery) use ($paymentMethodId) {

                    $paymentQuery->whereHas("paymentSummary", fn($summaryQuery) => $summaryQuery
                        ->where("payment_method_id", $paymentMethodId))
                        ->orWhereHas("movements", fn($movementQuery) => $movementQuery
                            ->where("payment_method_id", $paymentMethodId)
                            ->where("status", "active"));

                });

            })
            ->when($filters["status"] ?? null, fn($query, $status) => $query->where("status", $status))
            ->when($filters["search"] ?? null, function($query, $search) {

                $query->where(function($subQuery) use ($search) {

                    $subQuery->where("observation", "like", "%{$search}%")
                        ->orWhereIn("cash_register_id", CashRegister::query()->select("id")->where(function($registerQuery) use ($search) {

                            $registerQuery->where("name", "like", "%{$search}%")
                                ->orWhere("code", "like", "%{$search}%");

                        }))
                        ->orWhereIn("opened_by", User::query()->select("id")->where("name", "like", "%{$search}%"))
                        ->orWhereIn("closed_by", User::query()->select("id")->where("name", "like", "%{$search}%"));

                });

            })
            ->when($filters["date_from"] ?? null, fn($query, $date) => $query->where("opened_at", ">=", Utilities::startOfDay($date)))
            ->when($filters["date_to"] ?? null, fn($query, $date) => $query->where("opened_at", "<=", Utilities::endOfDay($date)));

        $cashRegisterIds = CashRegisterAccess::allowedIds($userId);

        if($cashRegisterIds !== null) {

            $query->whereIn("cash_register_id", $cashRegisterIds);

        }

        if(!$withDetails) {

            return $query;

        }

        return CashSessionProjection::withListRelations(CashSessionProjection::withMovementTotal($query));

    }

    public function prepareClose(int $userId, int $sessionId): array {

        $allowed = CashRegisterAccess::allowedIds($userId);

        return DB::transaction(function() use ($sessionId, $allowed) {
            $session = $this->openSessionFor($sessionId, $allowed);
            $payments = CashMovement::query()
                ->select("payment_method_id")->selectRaw("SUM(amount) as amount")
                ->with("paymentMethod:id,name")->where("cash_session_id", $sessionId)
                ->where("status", "active")->groupBy("payment_method_id")->get();

            return [
                "expected_amount" => Numbers::sumText($payments->map(fn($payment) => $payment->getRawOriginal("amount"))),
                "payments" => $payments->map(fn($payment) => [
                    "payment_method_id" => $payment->payment_method_id,
                    "label" => $payment->paymentMethod?->name ?? "Efectivo / fondo",
                    "expected_amount" => Numbers::storage($payment->getRawOriginal("amount")),
                ]),
            ] + $this->inventory->preview($session);
        });

    }

    public function inventoryCountPage(int $userId, int $sessionId, ?string $cursor = null, bool $pendingOnly = false): array {
        $allowed = CashRegisterAccess::allowedIds($userId);

        return DB::transaction(fn() => $this->inventory->page($this->inventorySession($sessionId, $allowed), $userId, $cursor, $pendingOnly));
    }

    public function saveInventoryCountBatch(int $userId, int $sessionId, array $counts): array {
        $allowed = CashRegisterAccess::allowedIds($userId);

        return DB::transaction(fn() => $this->inventory->save($this->inventorySession($sessionId, $allowed, true), $userId, $counts), 3);
    }

    public function fillPendingInventoryCounts(int $userId, int $sessionId): array {
        $allowed = CashRegisterAccess::allowedIds($userId);

        return DB::transaction(fn() => $this->inventory->fill($this->inventorySession($sessionId, $allowed, true), $userId), 3);
    }

    private function openSessionFor(int $sessionId, ?array $allowed, bool $lock = false): CashSession {
        return CashSession::query()->with("register:id,is_main")->where("status", "open")
            ->when($allowed !== null, fn(Builder $query) => $query->whereIn("cash_register_id", $allowed))
            ->when($lock, fn(Builder $query) => $query->lockForUpdate())->findOrFail($sessionId);
    }

    private function inventorySession(int $sessionId, ?array $allowed, bool $lock = false): CashSession {
        $session = $this->openSessionFor($sessionId, $allowed, $lock);
        if(!$session->register?->is_main) {
            throw ValidationException::withMessages(["inventory_counts" => "El conteo físico corresponde a la caja principal de la sucursal."]);
        }

        return $session;

    }

    public function openSession(int $userId, array $data): CashSession {

        return DB::transaction(function() use ($userId, $data) {

            $register = CashRegister::query()
                ->where("status", "active")
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_register_id"]);

            CashRegisterAccess::assertAccess($userId, (int) $register->id);

            $hasOpenSession = CashSession::query()
                ->where("cash_register_id", $register->id)
                ->where("status", "open")
                ->exists();

            if($hasOpenSession) {

                throw new RuntimeException("Esta caja ya tiene una apertura activa.");

            }

            $openingAmount = Numbers::round(($data["opening_amount"] ?? 0));

            $session = CashSession::create([
                "branch_id" => $register->branch_id,
                "cash_register_id" => $register->id,
                "opened_by" => $userId,
                "opened_at" => Carbon::now(),
                "opening_amount" => $openingAmount,
                "expected_amount" => $openingAmount,
                "counted_amount" => 0,
                "difference_amount" => 0,
                "observation" => $data["observation"] ?? null,
                "status" => "open",
                "created_by" => $userId,
            ]);

            CashMovement::create([
                "branch_id" => $register->branch_id,
                "cash_session_id" => $session->id,
                "user_id" => $userId,
                "movement_type" => "opening",
                "origin_type" => "cash_session",
                "origin_id" => $session->id,
                "amount" => $openingAmount,
                "reference" => "Apertura de caja",
                "note" => $data["observation"] ?? null,
                "occurred_at" => Carbon::now(),
                "status" => "active",
                "created_by" => $userId,
            ]);

            $this->clearOperationalCaches();

            return $session;

        });

    }

    public function closeSession(int $userId, array $data): CashSession {

        $allowed = CashRegisterAccess::allowedIds($userId);

        return DB::transaction(function() use ($userId, $data, $allowed) {

            $session = $this->openSessionFor((int) $data["cash_session_id"], $allowed, true);

            if($session->register?->is_main) {

                $hasOpenSecondarySessions = CashSession::query()
                    ->where("branch_id", $session->branch_id)
                    ->where("status", "open")
                    ->where("id", "!=", $session->id)
                    ->whereHas("register", fn($query) => $query->where("is_main", false))
                    ->exists();

                if($hasOpenSecondarySessions) {

                    throw new RuntimeException("Primero cierra las cajas secundarias de la sucursal antes de cerrar la caja principal.");

                }

            }

            $this->inventory->finalize(
                $session, $userId,
                is_array($data["inventory_counts"] ?? null) ? $data["inventory_counts"] : [],
                (bool) ($data["inventory_count_batched"] ?? false)
            );

            $expectedByMethod = CashMovement::query()
                ->select("payment_method_id")->selectRaw("SUM(amount) as amount")
                ->where("cash_session_id", $session->id)
                ->where("status", "active")
                ->groupBy("payment_method_id")->get()
                ->mapWithKeys(fn($movement) => [(string) ($movement->payment_method_id ?? "") => $movement->getRawOriginal("amount")]);

            $expectedAmount = Numbers::round(Numbers::sumText($expectedByMethod));

            $countedPayments = collect($data["payments"] ?? [])
                ->map(function($payment) {

                    return [
                        "payment_method_id" => $payment["payment_method_id"] ?? null,
                        "counted_amount" => Numbers::round(($payment["counted_amount"] ?? 0)),
                    ];

                });

            $countedAmount = $countedPayments->isNotEmpty()
                ? Numbers::sum($countedPayments->pluck("counted_amount"))
                : Numbers::round(($data["counted_amount"] ?? 0));

            $methodIds = $countedPayments->pluck("payment_method_id")->filter()->unique()->all();
            $methodNames = empty($methodIds) ? collect() : PaymentMethod::query()->whereIn("id", $methodIds)->pluck("name", "id");

            $session->update([
                "closed_by" => $userId,
                "closed_at" => Carbon::now(),
                "expected_amount" => $expectedAmount,
                "counted_amount" => $countedAmount,
                "difference_amount" => Numbers::subtract($countedAmount, $expectedAmount),
                "observation" => $data["observation"] ?? $session->observation,
                "status" => "closed",
                "updated_by" => $userId,
            ]);

            CashSessionPayment::query()->where("cash_session_id", $session->id)->delete();

            foreach($countedPayments as $payment) {

                $methodExpected = Numbers::round($expectedByMethod->get((string) ($payment["payment_method_id"] ?? ""), 0));

                CashSessionPayment::create([
                    "cash_session_id" => $session->id,
                    "payment_method_id" => $payment["payment_method_id"],
                    "payment_method_name" => $methodNames->get($payment["payment_method_id"]) ?? "Efectivo / apertura",
                    "expected_amount" => $methodExpected,
                    "counted_amount" => $payment["counted_amount"],
                    "difference_amount" => Numbers::subtract($payment["counted_amount"], $methodExpected),
                    "created_by" => $userId,
                ]);

            }

            CashMovement::create([
                "branch_id" => $session->branch_id,
                "cash_session_id" => $session->id,
                "user_id" => $userId,
                "movement_type" => "closing",
                "origin_type" => "cash_session",
                "origin_id" => $session->id,
                "amount" => 0,
                "reference" => "Cierre de caja",
                "note" => $data["observation"] ?? null,
                "occurred_at" => Carbon::now(),
                "status" => "active",
                "created_by" => $userId,
            ]);

            $this->clearOperationalCaches();

            return $session;

        }, 3);

    }

    private function clearOperationalCaches(): void {

        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CASH_REGISTERS);

    }

}
