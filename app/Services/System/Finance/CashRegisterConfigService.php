<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService};
use stdClass;

final class CashRegisterConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    protected static function getCachePrefix(): string {

        return "cash_registers";

    }

    protected static function cachePages(): array {

        return ["main", "directory"];

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "branches" => $references->activeBranchOptions(),
            "paymentMethods" => $page === "directory" ? [] : $references->paymentMethodOptionsFor("sale"),
        ]);

    }

}
