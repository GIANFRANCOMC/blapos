<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashMovement, CashSession, MiscExpense};
use App\Services\System\Base\{CompanyReferenceDataService};
use DomainException;
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

final class MiscExpenseService {

    public static function paginate(array $filters, int $userId, int $perPage, ?string $cursor = null): CashCursorPaginator {

        $baseFilters = $filters;
        unset($baseFilters["word"]);
        $references = CompanyReferenceDataService::forUser($userId);
        $query = self::filteredQuery($baseFilters, $references);
        $word = trim((string) ($filters["word"] ?? ""));
        $search = $word === "" ? null : new MiscExpenseSearch($word, ($filters["status"] ?? null) ?: null,
            $references->allowedBranchIds() === [] || $references->allowedCashRegisterIds() === []);

        return CashCursorPagination::paginate($query, "miscExpenses", $filters, $perPage, $userId, $cursor,
            $search === null ? null : fn(Builder $bounded, string $direction, int $limit) => $search->page($bounded, $direction, $limit))
            ->through(function(MiscExpense $expense) {

                foreach(["branch", "currency", "responsibleUser"] as $relation) {

                    $expense->getRelation($relation)?->setAppends([]);

                }

                return $expense;

            });

    }

    public static function query(array $filters = [], ?int $userId = null): Builder {

        return self::filteredQuery($filters, $userId === null ? null : CompanyReferenceDataService::forUser($userId));

    }

    private static function filteredQuery(array $filters, ?CompanyReferenceDataService $references): Builder {

        $query = MiscExpense::query()
            ->select([
                "id", "branch_id", "cash_session_id", "currency_id",
                "misc_expense_category_id", "responsible_user_id", "expense_date", "reference",
                "concept", "amount", "status",
            ])
            ->with([
                "branch:id,name",
                "cashSession:id,cash_register_id,status",
                "cashSession.register:id,name",
                "currency:id,code,sign",
                "category:id,name",
                "responsibleUser:id,name",
            ]);

        if($references !== null) {

            $branchIds = $references->allowedBranchIds();
            $cashRegisterIds = $references->allowedCashRegisterIds();

            if($branchIds !== null) {

                $query->where(function($query) use ($branchIds) {

                    $query->whereNull("branch_id")->orWhereIn("branch_id", $branchIds);

                });

            }

            if($cashRegisterIds !== null) {

                $query->where(function($query) use ($cashRegisterIds) {

                    $query->whereNull("cash_session_id")
                        ->orWhereHas("cashSession", fn($sessions) => $sessions->whereIn("cash_register_id", $cashRegisterIds));

                });

            }

        }

        $word = trim((string) ($filters["word"] ?? ""));

        if($word !== "") {

            $query->where(function($query) use ($word) {

                $query->where("concept", "like", "%{$word}%")
                    ->orWhere("reference", "like", "%{$word}%")
                    ->orWhere("description", "like", "%{$word}%")
                    ->orWhere("observation", "like", "%{$word}%");

            });

        }

        if(!empty($filters["status"])) {

            $query->where("status", $filters["status"]);

        }

        if(!empty($filters["branch_id"])) {

            $query->where("branch_id", (int) $filters["branch_id"]);

        }

        return $query
            ->when($filters["date_from"] ?? null, fn($query, $date) => $query->where("expense_date", ">=", $date))
            ->when($filters["date_to"] ?? null, fn($query, $date) => $query->where("expense_date", "<=", $date))
            ->orderByDesc("expense_date")->orderByDesc("id");

    }

    public static function create(int $userId, array $data): MiscExpense {

        return DB::transaction(function() use ($userId, $data) {

            $branchId = isset($data["branch_id"]) ? (int) $data["branch_id"] : null;

            self::assertBranchAccess($userId, $branchId);

            $cashSessionId = isset($data["cash_session_id"]) ? (int) $data["cash_session_id"] : null;

            $cashSession = null;

            if($cashSessionId) {

                $cashSession = CashSession::query()
                    ->where("status", "open")
                    ->lockForUpdate()
                    ->findOrFail($cashSessionId);
                CashRegisterAccess::assertAccess($userId, (int) $cashSession->cash_register_id);
                self::assertBranchAccess($userId, (int) $cashSession->branch_id);

                if($branchId !== null && $branchId !== (int) $cashSession->branch_id) {

                    throw new DomainException("La caja seleccionada pertenece a otra sucursal. Selecciona una caja de esta sucursal.");

                }

            }

            $amount = Numbers::round($data["amount"]);

            if($amount <= 0) {

                throw new DomainException("El gasto debe tener un importe mayor que cero.");

            }

            $expense = MiscExpense::create([
                "branch_id" => $branchId ?? $cashSession?->branch_id,
                "cash_session_id" => $cashSession?->id,
                "payment_method_id" => $data["payment_method_id"] ?? null,
                "currency_id" => (int) $data["currency_id"],
                "misc_expense_category_id" => $data["misc_expense_category_id"] ?? null,
                "responsible_user_id" => $data["responsible_user_id"] ?? null,
                "expense_date" => $data["expense_date"],
                "reference" => $data["reference"] ?? null,
                "concept" => trim((string) $data["concept"]),
                "amount" => $amount,
                "description" => $data["description"] ?? null,
                "observation" => $data["observation"] ?? null,
                "status" => "active",
                "created_at" => now(),
                "created_by" => $userId,
            ]);

            if($cashSession) {

                CashMovement::create([
                    "branch_id" => $expense->branch_id,
                    "cash_session_id" => $cashSession->id,
                    "payment_method_id" => $expense->payment_method_id,
                    "user_id" => $userId,
                    "movement_type" => "expense",
                    "origin_type" => "misc_expense",
                    "origin_id" => $expense->id,
                    "amount" => $amount * -1,
                    "reference" => mb_substr($expense->concept, 0, 100),
                    "note" => $expense->observation,
                    "occurred_at" => now(),
                    "status" => "active",
                    "created_by" => $userId,
                ]);

            }

            return $expense;

        });

    }

    public static function cancel(int $expenseId, int $userId): MiscExpense {

        return DB::transaction(function() use ($expenseId, $userId) {

            $expense = MiscExpense::query()
                ->whereKey($expenseId)
                ->lockForUpdate()
                ->firstOrFail();

            if($expense->status !== "active") {

                throw new DomainException("El gasto ya fue anulado.");

            }

            self::assertBranchAccess($userId, $expense->branch_id === null ? null : (int) $expense->branch_id);

            if($expense->cash_session_id !== null) {

                $session = CashSession::query()->lockForUpdate()->findOrFail($expense->cash_session_id);
                CashRegisterAccess::assertAccess($userId, (int) $session->cash_register_id);

                if($session->status !== "open") {

                    throw new DomainException("No puedes anular un gasto de un turno cerrado. El arqueo de ese turno ya fue confirmado.");

                }

            }

            $expense->update([
                "status" => "canceled",
                "canceled_at" => now(),
                "canceled_by" => $userId,
                "updated_at" => now(),
                "updated_by" => $userId,
            ]);

            CashMovement::query()
                ->where("origin_type", "misc_expense")
                ->where("origin_id", $expense->id)
                ->update([
                    "status" => "canceled",
                    "updated_at" => now(),
                    "updated_by" => $userId,
                ]);

            return $expense;

        });

    }

    private static function assertBranchAccess(int $userId, ?int $branchId): void {

        $allowedIds = CompanyReferenceDataService::forUser($userId)->allowedBranchIds();

        if($branchId !== null && $allowedIds !== null && !in_array($branchId, $allowedIds, true)) {

            throw new DomainException("No tienes acceso a la sucursal seleccionada.");

        }

    }

}
