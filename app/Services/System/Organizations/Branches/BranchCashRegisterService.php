<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Branches;

use App\Models\System\Finance\{CashRegister, CashSession};
use App\Models\System\Organizations\{Branch, Company, User};
use App\Services\System\Base\{CompanyReferenceDataService, InitParamsCacheInvalidationService};
use App\Services\System\Finance\{CashRegisterAccess};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Support\System\{NavigationCacheRevision};
use DomainException;
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};

/** Manual physical-register configuration; no sessions, ledger entries or balances are written here. */
final class BranchCashRegisterService {
    public static function actions(?User $actor): array {
        $branch = $actor !== null && RolePermissionService::canPerformAction($actor, "branches.index", "view");
        $actions = [];
        foreach(["view", "create", "update"] as $action) $actions[$action] = $branch && RolePermissionService::canPerformAction($actor, "cash_registers.index", $action);

        return ["view" => in_array(true, $actions, true), "create" => $actions["create"], "update" => $actions["update"]];
    }

    public static function branch(int $actorId, int $branchId): Branch {
        $allowed = CompanyReferenceDataService::forUser($actorId)->allowedBranchIds();

        return Branch::query()->select(["id", "name", "status"])
            ->when($allowed !== null, fn($query) => $query->whereIn("id", $allowed))->findOrFail($branchId);
    }

    public static function register(int $actorId, int $branchId, int $registerId): CashRegister {
        $allowed = CashRegisterAccess::allowedIds($actorId);

        return CashRegister::query()->where("branch_id", $branchId)
            ->when($allowed !== null, fn($query) => $query->whereIn("id", $allowed))->findOrFail($registerId);
    }

    public static function listing(User $actor, int $branchId): array {
        $branch = self::branch((int) $actor->id, $branchId);
        $allowed = CashRegisterAccess::allowedIds((int) $actor->id);
        $registers = CashRegister::query()->where("branch_id", $branchId)
            ->when($allowed !== null, fn($query) => $query->whereIn("id", $allowed))
            ->select(["id", "code", "name", "is_main", "status"])->withExists(["sessions as has_open_session" => fn($sessions) => $sessions->where("status", "open")])
            ->orderByDesc("is_main")->orderBy("name")->orderBy("id")->get();
        $actions = self::actions($actor);

        return ["branch" => $branch, "actions" => ["create" => $actions["create"], "update" => $actions["update"]], "records" => $registers];
    }

    public static function save(int $actorId, int $branchId, array $data, ?int $registerId = null): CashRegister {
        self::branch($actorId, $branchId);
        if($registerId !== null) self::register($actorId, $branchId, $registerId);

        return DB::transaction(function() use ($actorId, $branchId, $data, $registerId) {
            // Serialize configuration with register locks; no financial data is written.
            Company::query()->whereKey(app(TenantCompanyContext::class)->id())->lockForUpdate()->firstOrFail();
            $branch = Branch::query()->lockForUpdate()->findOrFail($branchId);
            $registers = CashRegister::query()->where("branch_id", $branchId)->orderBy("id")->lockForUpdate()->get();
            $register = $registerId === null ? null : $registers->firstWhere("id", $registerId);
            if($registerId !== null && $register === null) abort(404);
            if($register === null && $branch->status !== "active") throw new DomainException("Activa la sucursal antes de agregar una caja.");
            $main = array_key_exists("is_main", $data) ? (bool) $data["is_main"] : (bool) $register?->is_main;
            $status = $data["status"];
            if($main && $status !== "active") throw new DomainException("La caja principal debe estar activa.");
            if($status === "active" && $branch->status !== "active") throw new DomainException("Activa la sucursal antes de activar sus cajas.");
            $changedControl = $register !== null && ($register->status !== $status || (bool) $register->is_main !== $main);
            $demoted = $main ? $registers->filter(fn($row) => $row->is_main && (int) $row->id !== $registerId) : collect();
            $allowed = CashRegisterAccess::allowedIds($actorId);
            if($allowed !== null && $demoted->contains(fn($row) => !in_array((int) $row->id, $allowed, true))) {
                throw new AuthorizationException("No puedes cambiar la caja principal porque no tienes acceso a la caja principal actual.");
            }
            $affected = $demoted->pluck("id")->all();
            if($changedControl) $affected[] = $registerId;
            if($affected !== [] && CashSession::query()->whereIn("cash_register_id", $affected)->where("status", "open")->exists()) {
                throw new DomainException("Cierra los turnos abiertos de las cajas afectadas antes de cambiar su estado o la caja principal.");
            }
            $code = $register === null ? ($data["code"] ?? self::newCode()) : (array_key_exists("code", $data) ? $data["code"] : $register->code);
            if($code !== null && CashRegister::query()->where("code", $code)->when($registerId !== null, fn($query) => $query->where("id", "!=", $registerId))->exists()) {
                throw ValidationException::withMessages(["code" => "Este código ya pertenece a otra caja."]);
            }
            if(CashRegister::query()->where("branch_id", $branchId)->where("name", $data["name"])->when($registerId !== null, fn($query) => $query->where("id", "!=", $registerId))->exists()) {
                throw ValidationException::withMessages(["name" => "Ya existe una caja con este nombre en la sucursal."]);
            }
            foreach($demoted as $previous) $previous->update(["is_main" => false, "updated_by" => $actorId]);
            $attributes = ["code" => $code, "name" => $data["name"], "is_main" => $main, "status" => $status];
            if($register === null) $register = CashRegister::create($attributes + ["branch_id" => $branchId, "created_by" => $actorId]);
            else $register->update($attributes + ["updated_by" => $actorId]);
            DB::afterCommit(static function(): void {
                app(NavigationCacheRevision::class)->rotate();
                InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CASH_REGISTERS);
            });

            return $register;
        });
    }

    private static function newCode(): string {
        do {
            $code = "CAJ-".strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while(CashRegister::query()->where("code", $code)->exists());

        return $code;
    }
}
