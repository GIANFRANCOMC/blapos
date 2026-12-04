<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use App\Models\System\Finance\{CashMovement, CashRegister, CashSession};
use App\Models\System\Organizations\{Branch};
use App\Services\System\Base\{CompanyReferenceDataService, InitParamsCacheInvalidationService};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

final class CashRegisterService {

    public function listRegisters(?int $userId = null, ?array $actions = null) {

        $query = CashRegister::query()
            ->select(["id", "branch_id", "code", "name", "is_main", "status"])
            ->with(["branch:id,name"]);

        $view = $actions === null || ($actions["view"] ?? false) === true;
        $operate = $actions !== null && ($actions["operate"] ?? false) === true;
        if($view) $query->with("openSession:id,cash_register_id,expected_amount,status");
        elseif($operate) $query->with("openSession:id,cash_register_id,status");

        $cashRegisterIds = $userId !== null
            ? CompanyReferenceDataService::forUser($userId)->allowedCashRegisterIds()
            : null;

        if($cashRegisterIds !== null) {

            $query->whereIn("id", $cashRegisterIds);

        }

        $registers = $query->orderBy("name")->orderBy("id")->get();
        if($view) CashSessionProjection::loadMovementTotals($registers->pluck("openSession")->filter()->values());

        return $registers->map(function(CashRegister $register) use ($view, $operate): array {
            if($view) return $this->formatRegister($register);
            $data = $register->only(["id", "code", "name", "is_main", "status"]);
            $data["branch"] = $register->branch?->setAppends([]);
            if($operate) {
                $data["is_open"] = $register->openSession !== null;
                $data["open_session"] = $register->openSession?->only(["id", "cash_register_id", "status"]);
            }

            return $data;
        });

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

            return $register;

        });

    }

    private function formatRegister(CashRegister $register): array {

        $openSession = $register->openSession;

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

    private function generateRegisterCode(): string {

        do {

            $code = "CAJ-".strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

        } while(CashRegister::query()->where("code", $code)->exists());

        return $code;

    }

    private function clearOperationalCaches(): void {

        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CASH_REGISTERS);

    }

    public function listSessions(array $filters, int $perPage, ?int $userId = null, ?string $cursor = null): CashCursorPaginator {

        return app(CashSessionService::class)->listSessions($filters, $perPage, $userId, $cursor);

    }

    public function listMovements(array $filters, int $perPage, ?int $userId = null, ?string $cursor = null): CashCursorPaginator {

        return app(CashMovementService::class)->listMovements($filters, $perPage, $userId, $cursor);

    }

    public function summary(array $filters, ?int $userId = null): array {

        return app(CashSummaryService::class)->summary($filters, $userId);

    }

    public function prepareClose(int $userId, int $sessionId): array {

        return app(CashSessionService::class)->prepareClose($userId, $sessionId);

    }

    public function openSession(int $userId, array $data): CashSession {

        return app(CashSessionService::class)->openSession($userId, $data);

    }

    public function closeSession(int $userId, array $data): CashSession {

        return app(CashSessionService::class)->closeSession($userId, $data);

    }

    public function registerMovement(int $userId, array $data): CashMovement {

        return app(CashMovementService::class)->registerMovement($userId, $data);

    }

    public function movementsForExport(array $filters, ?int $userId = null) {

        return app(CashMovementService::class)->movementsForExport($filters, $userId);

    }

}
