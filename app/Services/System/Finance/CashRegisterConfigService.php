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

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "branches" => $references->activeBranchOptions(),
            "paymentMethods" => $references->paymentMethodOptionsFor("sale"),
            "statuses" => [
                ["id" => "open", "label" => "Abierta"],
                ["id" => "closed", "label" => "Cerrada"],
                ["id" => "canceled", "label" => "Anulada"],
            ],
            "movementTypes" => [
                ["id" => "opening", "label" => "Apertura"],
                ["id" => "sale", "label" => "Venta"],
                ["id" => "income", "label" => "Ingreso"],
                ["id" => "expense", "label" => "Salida"],
                ["id" => "adjustment", "label" => "Ajuste"],
                ["id" => "closing", "label" => "Cierre"],
            ],
        ]);

    }

}
