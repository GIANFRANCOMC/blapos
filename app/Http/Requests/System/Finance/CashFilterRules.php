<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Services\System\Finance\{CashRegisterOptionsService};
use Illuminate\Validation\{Rule};

trait CashFilterRules {
    protected function cashDateFilterRules(): array {
        $end = ["nullable", "date_format:Y-m-d"];
        if($this->filled("filter.date_from")) {
            $end[] = SystemFormLimits::rule("cashRegisterFilters", "filter.date_to", "afterOrEqual");
        }

        return ["filter.date_from" => ["nullable", "date_format:Y-m-d"], "filter.date_to" => $end];
    }

    protected function cashMovementTypeRule(): array {
        return ["nullable", Rule::in(array_column(CashRegisterOptionsService::movementTypes(), "id"))];
    }
}
