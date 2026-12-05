<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Models\System\Finance\{CashRegister, CashSession};
use App\Services\System\Base\{CompanyReferenceDataService};
use RuntimeException;

final class CashRegisterAccess {

    public static function workspaceCursorContext(int $userId): array {
        $references = CompanyReferenceDataService::forUser($userId);
        $scope = [$references->allowedBranchIds(), $references->allowedCashRegisterIds()];
        foreach($scope as &$ids) if($ids !== null) sort($ids, SORT_NUMERIC);
        unset($ids);

        return ["_scope" => hash("sha256", json_encode($scope, JSON_THROW_ON_ERROR))];
    }

    public static function cursorContext(int $userId, int $registerId): array {
        $register = self::findVisible($userId, $registerId);
        $scope = self::allowedIds($userId);
        if($scope !== null) sort($scope, SORT_NUMERIC);

        return ["cash_register_id" => (int) $register->id, "branch_id" => (int) $register->branch_id,
            "_scope" => hash("sha256", json_encode($scope, JSON_THROW_ON_ERROR))];
    }

    public static function openSession(int $registerId): ?array {
        $session = CashSession::query()->where("cash_register_id", $registerId)
            ->where("status", "open")->orderByDesc("opened_at")->orderByDesc("id")->first(["id", "status"]);

        return $session?->only(["id", "status"]);
    }

    public static function findVisible(int $userId, int $registerId): CashRegister {

        $allowedIds = self::allowedIds($userId);

        return CashRegister::query()->select(["id", "branch_id"])
            ->when($allowedIds !== null, fn($query) => $query->whereIn("id", $allowedIds))
            ->findOrFail($registerId);

    }

    public static function allowedIds(?int $userId): ?array {

        return $userId === null
            ? null
            : CompanyReferenceDataService::forUser($userId)->allowedCashRegisterIds();

    }

    public static function assertAccess(int $userId, int $cashRegisterId): void {

        $allowedIds = CashRegisterAccess::allowedIds($userId);

        if($allowedIds !== null && !in_array($cashRegisterId, $allowedIds, true)) {

            throw new RuntimeException("No tienes acceso a la caja seleccionada.");

        }

    }

}
