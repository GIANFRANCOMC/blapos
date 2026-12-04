<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers, Utilities};
use App\Models\System\Finance\{CashMovement, CashRegister, CashSession, CashSessionInventoryCount, CashSessionPayment, PaymentMethod};
use App\Models\System\Organizations\{User};
use App\Models\System\Warehouses\{WarehouseItem};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Warehouses\Inventory\{InventoryMovementService};
use Carbon\{Carbon};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};
use RuntimeException;

final class CashSessionService {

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

        $session = CashSession::query()->with("register:id,is_main")
            ->where("status", "open")->findOrFail($sessionId);
        CashRegisterAccess::assertAccess($userId, (int) $session->cash_register_id);

        $payments = CashMovement::query()
            ->select("payment_method_id")->selectRaw("SUM(amount) as amount")
            ->with("paymentMethod:id,name")->where("cash_session_id", $sessionId)
            ->where("status", "active")->groupBy("payment_method_id")->get();

        $inventory = collect();

        if($session->register?->is_main) {

            $inventory = DB::table("warehouse_items as stock")
                ->join("warehouses as warehouse", "warehouse.id", "=", "stock.warehouse_id")
                ->join("items as item", "item.id", "=", "stock.item_id")
                ->leftJoin("brands as brand", "brand.id", "=", "item.brand_id")
                ->where("warehouse.branch_id", $session->branch_id)
                ->where("warehouse.status", "active")->where("stock.status", "active")
                ->where("item.status", "active")->where("item.type", "product")
                ->orderBy("stock.warehouse_id")->orderBy("stock.item_id")
                ->limit(501)->get([
                    "stock.warehouse_id", "stock.item_id", "stock.quantity as system_quantity",
                    "warehouse.name as warehouse_name", "item.name as item_name",
                    "item.internal_code as item_internal_code", "brand.name as brand_name",
                ])->map(function($row) {

                    $row->system_quantity = Numbers::storage($row->system_quantity);

                    return $row;

                });

        }

        if($inventory->count() > 500) {

            throw ValidationException::withMessages([
                "inventory_counts" => "Esta sucursal supera las 500 posiciones admitidas por el cierre actual. Se necesita el flujo de conteo por lotes para cerrar la caja principal.",
            ]);

        }

        return [
            "expected_amount" => Numbers::sumText($payments->map(fn($payment) => $payment->getRawOriginal("amount"))),
            "payments" => $payments->map(fn($payment) => [
                "payment_method_id" => $payment->payment_method_id,
                "label" => $payment->paymentMethod?->name ?? "Efectivo / fondo",
                "expected_amount" => Numbers::storage($payment->getRawOriginal("amount")),
            ]),
            "inventory_counts" => $inventory,
        ];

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

        return DB::transaction(function() use ($userId, $data) {

            $session = CashSession::query()
                ->with("register:id,is_main")
                ->where("status", "open")
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_session_id"]);

            CashRegisterAccess::assertAccess($userId, (int) $session->cash_register_id);

            $inventoryCounts = is_array($data["inventory_counts"] ?? null) ? $data["inventory_counts"] : [];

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

                if(empty($inventoryCounts) && $this->branchHasCountableInventory((int) $session->branch_id)) {

                    throw new RuntimeException("Completa el conteo físico de inventario antes de cerrar la caja principal.");

                }

            }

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

            $this->syncInventoryCounts(
                $userId,
                $session,
                $inventoryCounts
            );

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

        });

    }

    private function syncInventoryCounts(int $userId, CashSession $session, array $counts): void {

        if(!$session->register?->is_main || empty($counts)) {

            return;

        }

        CashSessionInventoryCount::query()
            ->where("cash_session_id", $session->id)
            ->delete();

        foreach($counts as $count) {

            $warehouseId = (int) ($count["warehouse_id"] ?? 0);
            $itemId = (int) ($count["item_id"] ?? 0);

            if($warehouseId <= 0 || $itemId <= 0) {

                continue;

            }

            $warehouseItem = WarehouseItem::query()
                ->whereHas("warehouse", function($query) use ($session) {

                    $query->where("branch_id", $session->branch_id);

                })
                ->where("warehouse_id", $warehouseId)
                ->where("item_id", $itemId)
                ->first();

            $systemQuantity = Numbers::round(($warehouseItem?->quantity ?? 0));
            $countedQuantity = Numbers::round(($count["counted_quantity"] ?? $systemQuantity));
            $difference = Numbers::subtract($countedQuantity, $systemQuantity);
            $movement = null;

            if($difference !== 0.0) {

                $movement = InventoryMovementService::apply([
                    "warehouse_id" => $warehouseId,
                    "item_id" => $itemId,
                    "user_id" => $userId,
                    "movement_type" => InventoryMovementService::TYPE_CORRECTION,
                    "origin_type" => InventoryMovementService::ORIGIN_PHYSICAL_COUNT,
                    "origin_id" => $session->id,
                    "resulting_balance" => $countedQuantity,
                    "reason" => "Ajuste por conteo físico en cierre de caja principal.",
                    "metadata" => [
                        "cash_session_id" => $session->id,
                        "cash_register_id" => $session->cash_register_id,
                        "observation" => $count["observation"] ?? null,
                    ],
                    "allow_negative" => false,
                ]);

            }

            CashSessionInventoryCount::create([
                "branch_id" => $session->branch_id,
                "cash_session_id" => $session->id,
                "warehouse_id" => $warehouseId,
                "item_id" => $itemId,
                "inventory_movement_id" => $movement?->id,
                "system_quantity" => $systemQuantity,
                "counted_quantity" => $countedQuantity,
                "difference_quantity" => $difference,
                "observation" => $count["observation"] ?? null,
                "status" => $movement ? "adjusted" : "ignored",
                "created_by" => $userId,
            ]);

        }

    }

    private function branchHasCountableInventory(int $branchId): bool {

        return WarehouseItem::query()
            ->where("status", "active")
            ->whereHas("warehouse", function($query) use ($branchId) {

                $query->where("branch_id", $branchId)
                    ->where("status", "active");

            })
            ->whereHas("item", function($query) {

                $query->where("type", "product")
                    ->where("status", "active");

            })
            ->exists();

    }

    private function clearOperationalCaches(): void {

        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CASH_REGISTERS);

    }

}
