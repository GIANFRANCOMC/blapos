<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService};
use stdClass;

final class CashMovementConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    protected static function getCachePrefix(): string {

        return "cash_movement";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        return self::data([
            "paymentMethods" => CompanyReferenceDataService::forUser($userId)->paymentMethodOptionsFor("sale"),
            "movementTypes" => CashRegisterOptionsService::movementTypes(),
        ]);

    }

}
