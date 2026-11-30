<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Services\System\Base\{CompanyReferenceDataService};
use RuntimeException;

final class CashRegisterAccess {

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
