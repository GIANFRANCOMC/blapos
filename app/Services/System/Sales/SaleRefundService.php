<?php

declare(strict_types=1);

namespace App\Services\System\Sales;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashMovement, CashSession};
use App\Models\System\Operations\{ServiceSession};
use App\Models\System\Organizations\{User};
use App\Models\System\Sales\{SaleHeader, SalePayment, SaleRefund, SaleRefundPayment};
use App\Services\System\Finance\{CashRegisterAccess};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use Brick\Math\{BigDecimal};
use DomainException;
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\{Collection, Str};

final class SaleRefundService {
    private const TOKEN_MINUTES = 15;

    public static function canRefund(User $actor): bool {
        return $actor->status === "active"
            && RolePermissionService::canAccessRoute($actor, "sales.refund.store", "POST")
            && RolePermissionService::canAccessRoute($actor, "cash_registers.workspace.movements.store", "POST");
    }

    public function preview(int $saleId, int $userId): array {
        $actor = User::query()->where("status", "active")->findOrFail($userId);
        $sale = $this->sale($saleId);
        $this->authorizeSale($sale, $actor);
        $refund = SaleRefund::query()->where("sale_header_id", $saleId)->first();
        $payments = $this->payments($saleId);
        $restaurant = $this->restaurant($sale);
        $ledger = $this->ledger($saleId);
        $reason = $refund ? "El reembolso de esta venta ya está registrado." : $this->ineligibleReason($sale, $payments, $restaurant, $ledger);
        $eligible = $reason === null;
        $canRefund = self::canRefund($actor);
        $originalSession = $sale->cash_session_id ? CashSession::query()->with("register:id,name")->find($sale->cash_session_id) : null;

        return [
            "sale" => [
                "id" => (int) $sale->id,
                "code" => $this->saleCode($sale),
                "currencySign" => (string) ($sale->currency?->sign ?? ""),
                "amount" => $this->amount($sale->getRawOriginal("total")),
                "branchName" => (string) ($sale->serie?->branch?->name ?? ""),
                "originalCashSessionId" => $originalSession ? (int) $originalSession->id : null,
                "originalCashSessionLabel" => $originalSession ? $this->sessionLabel($originalSession) : null,
            ],
            "eligible" => $eligible,
            "reason" => $reason,
            "canRefund" => $canRefund,
            "confirmationToken" => $eligible && $canRefund ? $this->token($sale, $actor, $payments, $restaurant, $ledger) : null,
            "sessions" => $eligible && $canRefund ? $this->openSessions((int) $sale->serie->branch_id, $userId) : [],
            "payments" => $payments->where("status", "active")->map(fn(SalePayment $payment) => [
                "id" => (int) $payment->id,
                "name" => (string) $payment->name,
                "variantName" => $payment->paymentMethodVariant?->name,
                "amount" => $this->amount($payment->getRawOriginal("amount")),
                "referenceRequired" => $this->referenceRequired($payment),
            ])->values()->all(),
            "refund" => $refund ? $this->projectRefund($refund) : null,
        ];
    }

    public function recordRefund(int $saleId, int $userId, array $data): array {
        return DB::transaction(function() use ($saleId, $userId, $data) {
            $sale = $this->sale($saleId, true);
            $actor = User::query()->where("status", "active")->findOrFail($userId);
            $this->authorizeSale($sale, $actor);
            if(!self::canRefund($actor)) {
                throw new AuthorizationException("Necesitas permiso de reembolso y de registro de movimientos de caja.");
            }

            $existing = SaleRefund::query()->where("sale_header_id", $saleId)->first();
            if($existing) {
                return ["refund" => $this->projectRefund($existing), "saleId" => $saleId, "alreadyRecorded" => true];
            }

            $payments = $this->payments($saleId, true);
            $restaurant = $this->restaurant($sale);
            $ledger = $this->ledger($saleId, true);
            $reason = $this->ineligibleReason($sale, $payments, $restaurant, $ledger);
            if($reason !== null) throw new DomainException($reason);
            $this->validateToken((string) ($data["confirmation_token"] ?? ""), $sale, $actor, $payments, $restaurant, $ledger);

            if(!in_array($data["confirmed"] ?? false, [true, 1, "1"], true)) {
                throw new DomainException("Confirma que ya realizaste la devolución del dinero al cliente.");
            }
            $reason = trim((string) ($data["reason"] ?? ""));
            if($reason === "" || mb_strlen($reason) > 500) throw new DomainException("Indica el motivo del reembolso, con un máximo de 500 caracteres.");

            $session = CashSession::query()->with("register:id,name,status")->lockForUpdate()->findOrFail((int) ($data["cash_session_id"] ?? 0));
            if($session->status !== "open") {
                throw new DomainException("Este turno ya se cerró. Selecciona un turno abierto para registrar el reembolso.");
            }
            if((int) $session->branch_id !== (int) $sale->serie->branch_id) {
                throw new DomainException("El reembolso debe salir de un turno de la misma sucursal de la venta.");
            }
            if(!AccessScopeService::canAccess($actor, AccessScopeService::CASH_REGISTER, (int) $session->cash_register_id)
                || !AccessScopeService::canAccess($actor, AccessScopeService::BRANCH, (int) $session->branch_id)) {
                throw new AuthorizationException("No tienes acceso a la caja del reembolso.");
            }
            if($session->register?->status !== "active") {
                throw new DomainException("La caja seleccionada no está disponible. Selecciona otra caja abierta de esta sucursal.");
            }

            $activePayments = $payments->where("status", "active")->values();
            $references = $this->references($activePayments, $data["payment_references"] ?? []);
            $now = now();
            $refund = SaleRefund::create([
                "uuid" => (string) Str::uuid(),
                "sale_header_id" => $saleId,
                "service_session_id" => (int) $restaurant->id,
                "branch_id" => (int) $sale->serie->branch_id,
                "currency_id" => (int) $sale->currency_id,
                "original_cash_session_id" => $sale->cash_session_id,
                "cash_session_id" => (int) $session->id,
                "cash_session_label" => $this->sessionLabel($session),
                "amount" => $this->amount($sale->getRawOriginal("total")),
                "reason" => $reason,
                "created_by" => $userId,
                "created_by_name" => (string) $actor->name,
                "created_at" => $now,
            ]);

            foreach($activePayments as $payment) {
                $amount = $this->amount($payment->getRawOriginal("amount"));
                $reference = $references[(int) $payment->id] ?? null;
                $movement = CashMovement::create([
                    "branch_id" => (int) $session->branch_id,
                    "cash_session_id" => (int) $session->id,
                    "payment_method_id" => $payment->payment_method_id,
                    "user_id" => $userId,
                    "movement_type" => "withdrawal",
                    "origin_type" => "sale_refund",
                    "origin_id" => (int) $refund->id,
                    "amount" => $this->amount(BigDecimal::of($amount)->negated()),
                    "reference" => $this->saleCode($sale),
                    "note" => "Reembolso ".$refund->uuid.". ".$reason.($reference !== null ? " Referencia de devolución: ".$reference : ""),
                    "occurred_at" => $now,
                    "status" => "active",
                    "created_at" => $now,
                    "created_by" => $userId,
                ]);
                SaleRefundPayment::create([
                    "sale_refund_id" => (int) $refund->id,
                    "sale_payment_id" => (int) $payment->id,
                    "cash_movement_id" => (int) $movement->id,
                    "payment_method_id" => $payment->payment_method_id,
                    "payment_method_variant_id" => $payment->payment_method_variant_id,
                    "name" => (string) $payment->name,
                    "variant_name" => $payment->paymentMethodVariant?->name,
                    "original_reference" => $payment->reference,
                    "reference" => $reference,
                    "amount" => $amount,
                    "created_at" => $now,
                ]);
            }

            return ["refund" => $this->projectRefund($refund), "saleId" => $saleId, "alreadyRecorded" => false];
        });
    }

    private function sale(int $saleId, bool $locked = false): SaleHeader {
        return SaleHeader::query()->with(["serie:id,branch_id,code,number", "serie.branch:id,name", "currency:id,sign"])
            ->when($locked, fn($query) => $query->lockForUpdate())->findOrFail($saleId);
    }

    private function authorizeSale(SaleHeader $sale, User $actor): void {
        $branchId = (int) $sale->serie?->branch_id;
        if($branchId <= 0 || !AccessScopeService::canAccess($actor, AccessScopeService::BRANCH, $branchId)
            || ($sale->warehouse_id && !AccessScopeService::canAccess($actor, AccessScopeService::WAREHOUSE, (int) $sale->warehouse_id))) {
            throw new AuthorizationException("La venta no está disponible en tu contexto operativo.");
        }
    }

    private function payments(int $saleId, bool $locked = false): Collection {
        return SalePayment::query()->where("sale_header_id", $saleId)
            ->with(["paymentMethod:id,category,code,requires_reference", "paymentMethodVariant:id,name,requires_reference"])
            ->orderBy("id")->when($locked, fn($query) => $query->lockForUpdate())->get();
    }

    private function restaurant(SaleHeader $sale): ?ServiceSession {
        return ServiceSession::query()->where("sale_header_id", $sale->id)->where("session_type", "restaurant")
            ->where("status", "completed")->where("branch_id", (int) $sale->serie?->branch_id)->orderBy("id")
            ->first(["id", "branch_id", "sale_header_id", "status", "session_type"]);
    }

    private function ledger(int $saleId, bool $locked = false): Collection {
        return CashMovement::query()->where("origin_type", "sale")->where("origin_id", $saleId)
            ->orderBy("id")->when($locked, fn($query) => $query->lockForUpdate())
            ->get(["id", "branch_id", "cash_session_id", "payment_method_id", "movement_type", "amount", "status"]);
    }

    private function ineligibleReason(SaleHeader $sale, Collection $payments, ?ServiceSession $restaurant, Collection $ledger): ?string {
        if($sale->status !== "canceled") return "Primero anula la venta para registrar su reembolso.";
        if(!$restaurant || !DB::table("series_correlative_movements")->where("sale_header_id", $sale->id)->where("action", "issued")->where("source", "pos")->exists()) {
            return "Este flujo sólo admite ventas cobradas desde POS restaurante.";
        }
        if($sale->payment_modality !== "paid_now" || $sale->payment_status !== "paid" || Numbers::compare($sale->getRawOriginal("balance_due"), 0) !== 0) {
            return "Sólo se puede reembolsar por este flujo una venta pagada por completo al momento de cobrar.";
        }
        $active = $payments->where("status", "active");
        if($active->isEmpty() || $active->count() > 100 || $active->contains(fn($payment) => Numbers::compare($payment->getRawOriginal("amount"), 0) <= 0)) {
            return "Los pagos originales no están disponibles para un reembolso completo.";
        }
        $paid = $this->sum($active->map(fn($payment) => $payment->getRawOriginal("amount")));
        if(Numbers::compare($paid, 0) <= 0 || Numbers::compare($paid, $sale->getRawOriginal("paid_amount")) !== 0 || Numbers::compare($paid, $sale->getRawOriginal("total")) !== 0) {
            return "Los pagos originales no coinciden con el total cobrado. Revisa la venta antes de reembolsar.";
        }
        if(!$sale->cash_session_id) {
            return $ledger->isEmpty() ? null : "La venta no tiene turno de origen, pero contiene movimientos de caja. Revisa su trazabilidad.";
        }
        if($ledger->isEmpty() || $ledger->contains(fn($movement) => $movement->status !== "active" || $movement->movement_type !== "sale"
            || (int) $movement->cash_session_id !== (int) $sale->cash_session_id || (int) $movement->branch_id !== (int) $sale->serie->branch_id
            || Numbers::compare($movement->getRawOriginal("amount"), 0) <= 0)) {
            return "Los movimientos de caja originales no están completos. Revisa la venta antes de reembolsar.";
        }
        $paidByMethod = $active->groupBy(fn($payment) => (string) ($payment->payment_method_id ?? "none"));
        $ledgerByMethod = $ledger->groupBy(fn($movement) => (string) ($movement->payment_method_id ?? "none"));
        if($paidByMethod->count() !== $ledgerByMethod->count()) return "Los métodos de pago y los movimientos originales no coinciden.";
        foreach($paidByMethod as $method => $lines) {
            if(!$ledgerByMethod->has($method) || Numbers::compare($this->sum($lines->map(fn($line) => $line->getRawOriginal("amount"))), $this->sum($ledgerByMethod[$method]->map(fn($line) => $line->getRawOriginal("amount")))) !== 0) {
                return "Los métodos de pago y los movimientos originales no coinciden.";
            }
        }

        return null;
    }

    private function openSessions(int $branchId, int $userId): array {
        $allowedIds = CashRegisterAccess::allowedIds($userId);

        return CashSession::query()->with("register:id,name")->where("branch_id", $branchId)->where("status", "open")
            ->whereHas("register", fn($query) => $query->where("status", "active"))
            ->when($allowedIds !== null, fn($query) => $query->whereIn("cash_register_id", $allowedIds))
            ->orderByDesc("opened_at")->orderByDesc("id")->get(["id", "cash_register_id"])
            ->map(fn(CashSession $session) => ["id" => (int) $session->id, "label" => $this->sessionLabel($session)])->all();
    }

    private function referenceRequired(SalePayment $payment): bool {
        return strtolower((string) $payment->paymentMethod?->category) !== "cash"
            || (bool) $payment->paymentMethod?->requires_reference
            || (bool) $payment->paymentMethodVariant?->requires_reference;
    }

    private function references(Collection $payments, array $input): array {
        $allowed = $payments->keyBy("id");
        $references = [];
        foreach($input as $line) {
            $id = (int) ($line["sale_payment_id"] ?? 0);
            if(!$allowed->has($id) || array_key_exists($id, $references)) throw new DomainException("Las referencias deben corresponder una sola vez a cada pago original de esta venta.");
            $reference = trim((string) ($line["reference"] ?? ""));
            if(mb_strlen($reference) > 100) throw new DomainException("La referencia de devolución debe tener como máximo 100 caracteres.");
            $references[$id] = $reference !== "" ? $reference : null;
        }
        foreach($payments as $payment) {
            if($this->referenceRequired($payment) && ($references[(int) $payment->id] ?? null) === null) {
                throw new DomainException("Ingresa la referencia de devolución para ".$payment->name.". Confirma primero la devolución con tu proveedor de pago.");
            }
        }

        return $references;
    }

    private function token(SaleHeader $sale, User $actor, Collection $payments, ServiceSession $restaurant, Collection $ledger): string {
        return Crypt::encryptString(json_encode([
            "database" => DB::connection()->getDatabaseName(),
            "actor" => (int) $actor->id,
            "sale" => (int) $sale->id,
            "digest" => $this->digest($sale, $payments, $restaurant, $ledger),
            "expires" => now()->addMinutes(self::TOKEN_MINUTES)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    private function validateToken(string $token, SaleHeader $sale, User $actor, Collection $payments, ServiceSession $restaurant, Collection $ledger): void {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        }catch(DecryptException|\JsonException $exception) {
            throw new DomainException("La confirmación no es válida. Vuelve a abrir el reembolso para revisar los importes.");
        }
        if(!is_array($payload) || ($payload["database"] ?? null) !== DB::connection()->getDatabaseName()
            || ($payload["actor"] ?? null) !== (int) $actor->id || ($payload["sale"] ?? null) !== (int) $sale->id
            || !is_int($payload["expires"] ?? null) || $payload["expires"] <= now()->timestamp
            || !is_string($payload["digest"] ?? null) || !hash_equals($this->digest($sale, $payments, $restaurant, $ledger), $payload["digest"])) {
            throw new DomainException("La confirmación venció o los pagos cambiaron. Vuelve a abrir el reembolso antes de continuar.");
        }
    }

    private function digest(SaleHeader $sale, Collection $payments, ServiceSession $restaurant, Collection $ledger): string {
        return hash("sha256", json_encode([
            "sale" => $sale->only(["id", "serie_id", "currency_id", "warehouse_id", "cash_session_id", "status", "payment_modality", "payment_status"]),
            "amounts" => [$sale->getRawOriginal("total"), $sale->getRawOriginal("paid_amount"), $sale->getRawOriginal("balance_due")],
            "branch" => (int) $sale->serie->branch_id,
            "restaurant" => $restaurant->only(["id", "branch_id", "status"]),
            "payments" => $payments->map(fn($payment) => [
                $payment->only(["id", "payment_method_id", "payment_method_variant_id", "name", "reference", "status"]),
                $payment->getRawOriginal("amount"), $payment->paymentMethod?->only(["category", "code", "requires_reference"]),
                $payment->paymentMethodVariant?->only(["name", "requires_reference"]),
            ])->all(),
            "ledger" => $ledger->map(fn($movement) => [$movement->only(["id", "branch_id", "cash_session_id", "payment_method_id", "movement_type", "status"]), $movement->getRawOriginal("amount")])->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function projectRefund(SaleRefund $refund): array {
        $refund->loadMissing(["payments"]);

        return [
            "uuid" => (string) $refund->uuid,
            "amount" => $this->amount($refund->getRawOriginal("amount")),
            "reason" => (string) $refund->reason,
            "createdAt" => $refund->created_at?->toIso8601String(),
            "createdBy" => (string) $refund->created_by_name,
            "cashSessionLabel" => (string) $refund->cash_session_label,
            "payments" => $refund->payments->map(fn($payment) => [
                "name" => (string) $payment->name,
                "variantName" => $payment->variant_name,
                "amount" => $this->amount($payment->getRawOriginal("amount")),
                "reference" => $payment->reference,
                "cashMovementId" => (int) $payment->cash_movement_id,
            ])->all(),
        ];
    }

    private function saleCode(SaleHeader $sale): string {
        return (string) $sale->serie?->code.(string) $sale->serie?->number."-".str_pad((string) $sale->sequential, 8, "0", STR_PAD_LEFT);
    }

    private function sessionLabel(CashSession $session): string {
        return (string) ($session->register?->name ?? "Caja")." · Turno #".$session->id;
    }

    private function amount(mixed $amount): string {
        return Numbers::formatDecimal($amount, 3, "");
    }

    private function sum(iterable $amounts): string {
        $total = BigDecimal::zero();
        foreach($amounts as $amount) $total = $total->plus($amount);

        return $this->amount($total);
    }
}
