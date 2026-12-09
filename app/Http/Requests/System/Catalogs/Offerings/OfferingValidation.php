<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Offerings;

use App\Helpers\System\{Numbers};

final class OfferingValidation {

    public const CAPACITY_MIN = 1;
    public const CAPACITY_MAX = 1000000;
    public const CAPACITY_REQUIRED = "Indica cuántos cupos estarán disponibles.";

    public static function priceBounds(mixed $minimum, mixed $maximum): array {
        $companyMaximum = Numbers::maxValue();
        $minimumBound = is_numeric($minimum) && (float) $minimum > 0 ? $minimum : 0;

        return [
            "minimumBound" => $minimumBound,
            "saleMinimum" => $minimumBound ?: Numbers::decimalStep(),
            "saleMaximum" => is_numeric($maximum) && (float) $maximum > 0 ? $maximum : $companyMaximum,
            "companyMaximum" => $companyMaximum,
        ];
    }
}
