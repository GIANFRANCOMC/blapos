<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers, Utilities};
use App\Models\System\Finance\{CashMovement, CashRegister, CashSession, CashSessionInventoryCount, CashSessionPayment, PaymentMethod};
use App\Models\System\Organizations\{Branch};
use App\Models\System\Warehouses\{WarehouseItem};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use App\Services\System\Sales\{SaleConfigService};
use App\Services\System\Warehouses\Inventory\{InventoryMovementService};
use Carbon\{Carbon};
use Illuminate\Contracts\Pagination\{LengthAwarePaginator};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};
use RuntimeException;

final class CashRegisterService {

    public function listRegisters(?int $userId = null) {

        $query = CashRegister::query()
            ->select(["id", "branch_id", "code", "name", "is_main", "status"])
            ->with([
                "branch:id,name",
                "openSession" => fn($sessions) => $this->withMovementTotal($sessions->getQuery()
                    ->select(["id", "cash_register_id", "branch_id", "opened_at", "opened_by", "expected_amount", "status"])),
            ]);

        $cashRegisterIds = $userId !== null
            ? CompanyReferenceDataService::forUser($userId)->allowedCashRegisterIds()
            : null;

        if($cashRegisterIds !== null) {

            $query->whereIn("id", $cashRegisterIds);

        }

        return $query->orderBy("name")
            ->get()
            ->map(fn(CashRegister $register) => $this->formatRegister($register));

    }

    public function createRegister(int $userId, array $data): CashRegister {

        return DB::transaction(function() use ($userId, $data) {

            $branch = Branch::query()
                ->where("status", "active")
                ->find((int) $data["branch_id"]);

            if(!$branch) {

                throw new RuntimeException("Seleccione una sucursal activa para registrar la caja.");

            }

            $allowedBranchIds = CompanyReferenceDataService::forUser($userId)->allowedBranchIds();

            if($allowedBranchIds !== null && !in_array((int) $branch->id, $allowedBranchIds, true)) {

                throw new RuntimeException("No tienes acceso a la sucursal seleccionada.");

            }

            if((bool) ($data["is_main"] ?? false)) {

                CashRegister::query()
                    ->where("branch_id", $branch->id)
                    ->update(["is_main" => false]);

            }

            $register = CashRegister::create([
                "branch_id" => $branch->id,
                "code" => $data["code"] ?? $this->generateRegisterCode(),
                "name" => $data["name"],
                "is_main" => (bool) ($data["is_main"] ?? false),
                "status" => $data["status"] ?? "active",
                "created_by" => $userId,
            ]);

            $this->clearOperationalCaches();

            return $register->load("branch");

        });

    }

    public function listSessions(array $filters, int $perPage, ?int $userId = null): LengthAwarePaginator {

        return $this->sessionsQuery($filters, $userId)
            ->latest("opened_at")->orderByDesc("id")
            ->paginate(max(1, min(100, $perPage)))
            ->through($this->projectExpectedAmount(...));

    }

    public function listMovements(array $filters, int $perPage, ?int $userId = null): LengthAwarePaginator {

        return $this->movementsQuery($filters, $userId)->paginate(max(1, min(100, $perPage)))
            ->through(function(CashMovement $movement) {

                $movement->user?->setAppends([]);
                $movement->branch?->setAppends([]);

                return $movement;

            });

    }

    private function movementsQuery(array $filters, ?int $userId = null): Builder {

        $query = CashMovement::query()
            ->select(["id", "branch_id", "cash_session_id", "payment_method_id", "user_id", "movement_type", "reference", "note", "occurred_at", "amount"])
            ->with(["branch:id,name", "cashSession:id,cash_register_id", "cashSession.register:id,name", "paymentMethod:id,name", "user" => fn($query) => $query->select(["id", "name"])->setEagerLoads([])])
            ->when($filters["branch_id"] ?? null, fn($query, $branchId) => $query->where("branch_id", $branchId))
            ->when($filters["cash_session_id"] ?? null, fn($query, $sessionId) => $query->where("cash_session_id", $sessionId))
            ->when($filters["payment_method_id"] ?? null, fn($query, $paymentMethodId) => $query->where("payment_method_id", $paymentMethodId))
            ->when($filters["user_id"] ?? null, fn($query, $responsibleId) => $query->where("user_id", $responsibleId))
            ->when($filters["movement_type"] ?? null, fn($query, $type) => $query->where("movement_type", $type))
            ->when($filters["cash_register_id"] ?? null, function($query, $registerId) {

                $query->whereHas("cashSession", fn($sessionQuery) => $sessionQuery->where("cash_register_id", $registerId));

            })
            ->when($filters["search"] ?? null, function($query, $search) {

                $query->where(function($subQuery) use ($search) {

                    $subQuery->where("reference", "like", "%{$search}%")
                        ->orWhere("note", "like", "%{$search}%")
                        ->orWhereHas("cashSession.register", function($registerQuery) use ($search) {

                            $registerQuery->where("name", "like", "%{$search}%")
                                ->orWhere("code", "like", "%{$search}%");

                        })
                        ->orWhereHas("user", fn($userQuery) => $userQuery->where("name", "like", "%{$search}%"));

                });

            })
            ->when($filters["date_from"] ?? null, fn($query, $date) => $query->where("occurred_at", ">=", Utilities::startOfDay($date)))
            ->when($filters["date_to"] ?? null, fn($query, $date) => $query->where("occurred_at", "<=", Utilities::endOfDay($date)))
            ->where("status", "active")
            ->latest("occurred_at")->orderByDesc("id");

        $cashRegisterIds = $this->allowedCashRegisterIds($userId);

        if($cashRegisterIds !== null) {

            $query->whereHas("cashSession", fn($sessionQuery) => $sessionQuery->whereIn("cash_register_id", $cashRegisterIds));

        }

        return $query;

    }

    public function summary(array $filters, ?int $userId = null): array {

        // Keep the selection in SQL: no materialized history or unbounded ID lists.
        $sessionIds = $this->sessionsQuery($filters, $userId, false)->select("cash_sessions.id");
        $sessions = $this->sessionsQuery($filters, $userId, false);
        $movementTotals = DB::table("cash_movements")
            ->select("cash_session_id")->selectRaw("SUM(amount) as amount")
            ->where("status", "active")
            ->whereIn("cash_session_id", clone $sessionIds)
            ->groupBy("cash_session_id");
        $liveAmount = Numbers::sqlRound("COALESCE(movements.amount, 0)");
        $totals = DB::query()->fromSub($sessions->toBase(), "sessions")
            ->leftJoinSub($movementTotals, "movements", "movements.cash_session_id", "=", "sessions.id")
            ->selectRaw("COUNT(*) as session_count, SUM(sessions.opening_amount) as opening,
                SUM(CASE WHEN sessions.status = 'open' THEN {$liveAmount} ELSE sessions.expected_amount END) as expected,
                SUM(CASE WHEN sessions.status = 'closed' THEN sessions.counted_amount ELSE 0 END) as counted,
                SUM(CASE WHEN sessions.status = 'closed' THEN sessions.difference_amount ELSE 0 END) as difference")
            ->first();

        $paymentsQuery = CashMovement::query()
            ->select("payment_method_id")->selectRaw("SUM(amount) as amount")
            ->with("paymentMethod:id,name")
            ->whereIn("cash_session_id", clone $sessionIds)
            ->where("status", "active")
            ->when($filters["payment_method_id"] ?? null, fn($query, $methodId) => $query->where("payment_method_id", $methodId));
        $payments = (clone $paymentsQuery)->groupBy("payment_method_id")->get()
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

        if($methodId = $filters["payment_method_id"] ?? null) {

            $closedIds = (clone $sessionIds)->where("cash_sessions.status", "closed");
            $counted = CashSessionPayment::query()->whereIn("cash_session_id", clone $closedIds)
                ->where("payment_method_id", $methodId)->sum("counted_amount");
            $closedExpected = CashMovement::query()->whereIn("cash_session_id", $closedIds)
                ->where("status", "active")->where("payment_method_id", $methodId)->sum("amount");
            $amounts = [
                "opening" => Numbers::storage(0),
                "expected" => Numbers::storage((clone $paymentsQuery)->sum("amount")),
                "counted" => Numbers::storage($counted),
                "difference" => Numbers::subtractText($counted, $closedExpected),
            ];

        }

        return ["session_count" => (int) $totals->session_count, "payments" => $payments, "totals" => $amounts];

    }

    public function prepareClose(int $userId, int $sessionId): array {

        $session = CashSession::query()->with("register:id,is_main")
            ->where("status", "open")->findOrFail($sessionId);
        $this->assertRegisterAccess($userId, (int) $session->cash_register_id);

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
                ->with("branch")
                ->where("status", "active")
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_register_id"]);

            $this->assertRegisterAccess($userId, (int) $register->id);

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

            return $session->load(["register", "branch", "openedBy"]);

        });

    }

    public function closeSession(int $userId, array $data): CashSession {

        return DB::transaction(function() use ($userId, $data) {

            $session = CashSession::query()
                ->with(["register", "branch"])
                ->where("status", "open")
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_session_id"]);

            $this->assertRegisterAccess($userId, (int) $session->cash_register_id);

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

            $expectedAmount = Numbers::round(CashMovement::query()
                ->where("cash_session_id", $session->id)
                ->where("status", "active")
                ->sum("amount"));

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

                $expectedByMethod = $this->expectedByPaymentMethod($session->id, $payment["payment_method_id"]);
                $paymentMethod = $payment["payment_method_id"]
                    ? PaymentMethod::query()->find($payment["payment_method_id"])
                    : null;

                CashSessionPayment::create([
                    "cash_session_id" => $session->id,
                    "payment_method_id" => $payment["payment_method_id"],
                    "payment_method_name" => $paymentMethod?->name ?? "Efectivo / apertura",
                    "expected_amount" => $expectedByMethod,
                    "counted_amount" => $payment["counted_amount"],
                    "difference_amount" => Numbers::subtract($payment["counted_amount"], $expectedByMethod),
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

            return $session->load(["register", "branch", "closedBy", "paymentSummary.paymentMethod", "inventoryCounts.item", "inventoryCounts.warehouse"]);

        });

    }

    public function registerMovement(int $userId, array $data): CashMovement {

        return DB::transaction(function() use ($userId, $data) {

            $session = CashSession::query()
                ->with("register")
                ->where("status", "open")
                ->lockForUpdate()
                ->findOrFail((int) $data["cash_session_id"]);

            $this->assertRegisterAccess($userId, (int) $session->cash_register_id);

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
            ])->load(["branch", "cashSession.register", "paymentMethod", "user"]);

        });

    }

    public function movementsForExport(array $filters, ?int $userId = null) {

        $query = $this->movementsQuery($filters, $userId);
        $lastId = (clone $query)->reorder()->max("id");
        $query->where("id", "<=", $lastId ?? 0);
        $limit = max(100, (int) CompanySettingService::value("reports", "export_max_rows", 25000));
        $candidateIds = (clone $query)->reorder()->select("id")->limit($limit + 1)->toBase();

        if(DB::query()->fromSub($candidateIds, "export_candidates")->count() > $limit) {

            throw ValidationException::withMessages([
                "filter" => "El reporte supera {$limit} movimientos. Reduce el rango de fechas o aplica más filtros.",
            ]);

        }

        // Eager load the small relations per chunk; cursor() would cause N+1 queries.
        return $query->lazy(500)->take($limit);

    }

    private function sessionsQuery(array $filters, ?int $userId = null, bool $withDetails = true): Builder {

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
                        ->orWhereHas("register", function($registerQuery) use ($search) {

                            $registerQuery->where("name", "like", "%{$search}%")
                                ->orWhere("code", "like", "%{$search}%");

                        })
                        ->orWhereHas("openedBy", fn($userQuery) => $userQuery->where("name", "like", "%{$search}%"))
                        ->orWhereHas("closedBy", fn($userQuery) => $userQuery->where("name", "like", "%{$search}%"));

                });

            })
            ->when($filters["date_from"] ?? null, fn($query, $date) => $query->where("opened_at", ">=", Utilities::startOfDay($date)))
            ->when($filters["date_to"] ?? null, fn($query, $date) => $query->where("opened_at", "<=", Utilities::endOfDay($date)));

        $cashRegisterIds = $this->allowedCashRegisterIds($userId);

        if($cashRegisterIds !== null) {

            $query->whereIn("cash_register_id", $cashRegisterIds);

        }

        if(!$withDetails) {

            return $query;

        }

        return $this->withMovementTotal($query)->with([
            "register:id,name", "branch:id,name",
            "openedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
            "closedBy" => fn($users) => $users->select(["id", "name"])->setEagerLoads([]),
        ]);

    }

    private function allowedCashRegisterIds(?int $userId): ?array {

        return $userId === null
            ? null
            : CompanyReferenceDataService::forUser($userId)->allowedCashRegisterIds();

    }

    private function formatRegister(CashRegister $register): array {

        $openSession = $register->openSession;
        if($openSession) {
            $this->projectExpectedAmount($openSession);
        }

        return [
            "id" => $register->id,
            "code" => $register->code,
            "name" => $register->name,
            "is_main" => (bool) $register->is_main,
            "status" => $register->status,
            "branch" => $register->branch?->setAppends([]),
            "open_session" => $openSession,
            "is_open" => $openSession !== null,
            "current_amount" => $openSession ? Numbers::round($openSession->expected_amount) : 0,
        ];

    }

    private function withMovementTotal(Builder $sessions): Builder {

        return $sessions->withSum([
            "movements as active_movement_total" => fn($query) => $query->where("status", "active"),
        ], "amount");

    }

    private function projectExpectedAmount(CashSession $session): CashSession {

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

    private function expectedByPaymentMethod(int $sessionId, ?int $paymentMethodId): float {

        return Numbers::round(CashMovement::query()
            ->where("cash_session_id", $sessionId)
            ->where("status", "active")
            ->when($paymentMethodId === null, fn($query) => $query->whereNull("payment_method_id"))
            ->when($paymentMethodId !== null, fn($query) => $query->where("payment_method_id", $paymentMethodId))
            ->sum("amount"));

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

    private function emptyTotals(): array {

        $zero = Numbers::storage(0);

        return [
            "opening" => $zero,
            "expected" => $zero,
            "counted" => $zero,
            "difference" => $zero,
        ];

    }

    private function manualMovementLabel(string $movementType): string {

        return match ($movementType) {
            "income" => "Ingreso manual de caja",
            "expense" => "Salida manual de caja",
            "adjustment" => "Ajuste manual de caja",
            default => "Movimiento manual de caja"
        };

    }

    private function generateRegisterCode(): string {

        do {

            $code = "CAJ-".strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

        } while(CashRegister::query()->where("code", $code)->exists());

        return $code;

    }

    private function assertRegisterAccess(int $userId, int $cashRegisterId): void {

        $allowedIds = $this->allowedCashRegisterIds($userId);

        if($allowedIds !== null && !in_array($cashRegisterId, $allowedIds, true)) {

            throw new RuntimeException("No tienes acceso a la caja seleccionada.");

        }

    }

    private function clearOperationalCaches(): void {

        CashRegisterConfigService::clearAllCache();
        SaleConfigService::clearAllCache();

    }

}
