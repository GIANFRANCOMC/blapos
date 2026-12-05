<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers, Utilities};
use App\Models\System\Finance\{CashMovement, CashSession};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use Carbon\{Carbon};
use DomainException;
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{LazyCollection};
use Illuminate\Validation\{ValidationException};

final class CashMovementService {

    public function listWorkspaceMovements(array $filters, int $userId, ?string $cursor = null): CashCursorPaginator {
        return $this->listMovements(array_replace($filters, CashRegisterAccess::workspaceCursorContext($userId)), 10, $userId, $cursor, "workspaceMovements");
    }

    public function listRegisterMovements(int $registerId, array $filters, int $userId, ?string $cursor = null): CashCursorPaginator {

        $filters = array_replace($filters, CashRegisterAccess::cursorContext($userId, $registerId));

        return $this->listMovements($filters, 10, $userId, $cursor, "registerMovements");

    }

    public function listMovements(array $filters, int $perPage, ?int $userId = null, ?string $cursor = null, string $cursorEntity = "movements"): CashCursorPaginator {

        $search = $this->searchFor($filters);

        $queryFilters = $filters;
        if($cursorEntity === "registerMovements") unset($queryFilters["branch_id"]);
        $query = $this->movementsQuery($queryFilters, $userId);
        if($cursorEntity === "registerMovements") {
            $query->select(["id", "cash_session_id", "payment_method_id", "user_id", "movement_type", "origin_type", "origin_id", "reference", "note", "occurred_at", "amount"])
                ->setEagerLoads([])->with(["paymentMethod:id,name", "user" => fn($users) => $users->select(["id", "name"])->setEagerLoads([])]);
        }

        return CashCursorPagination::paginate($query, $cursorEntity, $filters, $perPage, $userId, $cursor,
            $search === null ? null : fn(Builder $bounded, string $direction, int $limit) => $search->page($bounded, $direction, $limit))
            ->through($this->projectMovement(...));

    }

    private function movementsQuery(array $filters, ?int $userId = null): Builder {

        $cashRegisterIds = CashRegisterAccess::allowedIds($userId);
        $registerId = $filters["cash_register_id"] ?? null;

        return CashMovement::query()
            ->select(["id", "branch_id", "cash_session_id", "payment_method_id", "user_id", "movement_type", "origin_type", "origin_id", "reference", "note", "occurred_at", "amount"])
            ->with($this->movementRelations())
            ->when($filters["branch_id"] ?? null, fn($query, $branchId) => $query->where("branch_id", $branchId))
            ->when($filters["cash_session_id"] ?? null, fn($query, $sessionId) => $query->where("cash_session_id", $sessionId))
            ->when($filters["payment_method_id"] ?? null, fn($query, $paymentMethodId) => $query->where("payment_method_id", $paymentMethodId))
            ->when($filters["user_id"] ?? null, fn($query, $responsibleId) => $query->where("user_id", $responsibleId))
            ->when($filters["movement_type"] ?? null, fn($query, $type) => $query->where("movement_type", $type))
            ->when($registerId || $cashRegisterIds !== null, function($query) use ($registerId, $cashRegisterIds) {

                // A scalar PK probe prevents MySQL from sorting a large session semijoin before the movement LIMIT.
                $sessions = CashSession::query()->selectRaw("1")
                    ->whereColumn("cash_movements.cash_session_id", "cash_sessions.id")
                    ->when($registerId, fn($sessions) => $sessions->where("cash_register_id", $registerId))
                    ->when($cashRegisterIds !== null, fn($sessions) => $sessions->whereIn("cash_register_id", $cashRegisterIds))
                    ->limit(1);

                $query->where($sessions, 1);

            })
            ->when($filters["date_from"] ?? null, fn($query, $date) => $query->where("occurred_at", ">=", Utilities::startOfDay($date)))
            ->when($filters["date_to"] ?? null, fn($query, $date) => $query->where("occurred_at", "<=", Utilities::endOfDay($date)))
            ->where("status", "active")
            ->latest("occurred_at")->orderByDesc("id");

    }

    public function registerMovement(int $userId, array $data, ?int $registerId = null): CashMovement {

        return DB::transaction(function() use ($userId, $data, $registerId) {

            $session = CashSession::query()
                ->when($registerId !== null, fn($query) => $query->where("cash_register_id", $registerId))
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_session_id"]);

            if($session->status !== "open") {
                throw new DomainException("Este turno ya se cerró. Selecciona un turno abierto antes de registrar el movimiento.");
            }

            CashRegisterAccess::assertAccess($userId, (int) $session->cash_register_id);

            $movementType = (string) $data["movement_type"];
            $amount = Numbers::round($data["amount"]);

            if(in_array($movementType, ["expense"], true)) {

                $amount = abs($amount) * -1;

            }else {

                $amount = abs($amount);

            }

            return CashMovement::create([
                "branch_id" => $session->branch_id,
                "cash_session_id" => $session->id,
                "payment_method_id" => $data["payment_method_id"] ?? null,
                "user_id" => $userId,
                "movement_type" => $movementType,
                "origin_type" => "cash_manual",
                "origin_id" => null,
                "amount" => $amount,
                "reference" => $data["reference"] ?? $this->manualMovementLabel($movementType),
                "note" => $data["note"] ?? null,
                "occurred_at" => Carbon::now(),
                "status" => "active",
                "created_by" => $userId,
            ]);

        });

    }

    public function movementsForExport(array $filters, ?int $userId = null) {

        $query = $this->movementsQuery($filters, $userId);
        $search = $this->searchFor($filters);
        $lastId = $search === null ? (clone $query)->reorder()->max("id") : $search->maximumId($query);
        $query->where("cash_movements.id", "<=", $lastId ?? 0);
        $direction = ($filters["sort_direction"] ?? null) === "asc" ? "asc" : "desc";
        $operator = $direction === "asc" ? ">" : "<";
        $query->reorder()->orderBy("occurred_at", $direction)->orderBy("id", $direction);
        $limit = max(100, (int) CompanySettingService::value("reports", "export_max_rows", 25000));

        if($search !== null && $search->exceedsTextLimit($query, $limit)) {

            throw ValidationException::withMessages([
                "filter" => "El reporte supera {$limit} movimientos. Reduce el rango de fechas o aplica más filtros.",
            ]);

        }

        $candidates = $search === null ? clone $query : $search->page($query, $direction, $limit + 1);

        $candidateIds = $candidates->reorder()->select("cash_movements.id")->limit($limit + 1)->toBase();

        if(DB::query()->fromSub($candidateIds, "export_candidates")->count() > $limit) {

            throw ValidationException::withMessages([
                "filter" => "El reporte supera {$limit} movimientos. Reduce el rango de fechas o aplica más filtros.",
            ]);

        }

        // Walk the ordered export by date and ID; later blocks do not rescan an OFFSET.
        // Each block eager loads its small relations to avoid cursor() N+1 reads.
        return LazyCollection::make(function() use ($query, $limit, $search, $direction, $operator) {

            $remaining = $limit;
            $lastDate = null;
            $lastId = null;

            while($remaining > 0) {

                $batchQuery = clone $query;

                if($lastId !== null) {

                    $batchQuery->where(function($cursor) use ($lastDate, $lastId, $operator) {

                        $cursor->where("occurred_at", $operator, $lastDate)
                            ->orWhere(fn($sameDate) => $sameDate->where("occurred_at", $lastDate)->where("id", $operator, $lastId));

                    });

                }

                $batchSize = min(500, $remaining);

                $batchQuery = $search === null ? $batchQuery->limit($batchSize) : $search->page($batchQuery, $direction, $batchSize);
                $batch = $batchQuery->get();

                if($batch->isEmpty()) {

                    break;

                }

                foreach($batch as $movement) {

                    yield $movement;

                }

                $lastDate = $batch->last()->getRawOriginal("occurred_at");

                $lastId = (int) $batch->last()->id;
                $remaining -= $batch->count();

                if($batch->count() < $batchSize) {

                    break;

                }

            }

        });

    }

    public function registerMovementsForExport(int $registerId, array $filters, int $userId): LazyCollection {

        $filters = array_replace($filters, CashRegisterAccess::cursorContext($userId, $registerId));
        unset($filters["branch_id"]);

        return $this->movementsForExport($filters, $userId);

    }

    private function searchFor(array $filters): ?CashMovementSearch {

        $term = $filters["search"] ?? null;

        if(!$term) {

            return null;

        }

        return new CashMovementSearch((string) $term, (bool) ($filters["cash_session_id"] ?? null));

    }

    private function movementRelations(): array {

        return [
            "branch:id,name", "cashSession:id,cash_register_id", "cashSession.register:id,name", "paymentMethod:id,name",
            "user" => fn($query) => $query->select(["id", "name"])->setEagerLoads([]),
        ];

    }

    private function projectMovement(CashMovement $movement): CashMovement {

        $movement->user?->setAppends([]);
        if($movement->relationLoaded("branch")) $movement->branch?->setAppends([]);
        $movement->setAttribute("movement_label", CashRegisterOptionsService::movementLabel((string) $movement->movement_type, $movement->origin_type));

        return $movement;

    }

    private function manualMovementLabel(string $movementType): string {

        return match ($movementType) {
            "income" => "Ingreso manual de caja",
            "expense" => "Salida manual de caja",
            "adjustment" => "Ajuste manual de caja",
            default => "Movimiento manual de caja"
        };

    }

}
