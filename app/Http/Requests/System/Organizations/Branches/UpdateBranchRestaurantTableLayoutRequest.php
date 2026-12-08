<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
final class UpdateBranchRestaurantTableLayoutRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantTables", "service_floor_id", "min")],
            "position_x" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_x", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_x", "max"), $this->decimalRule()], "position_y" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_y", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_y", "max"), $this->decimalRule()],
            "color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "shape" => ["nullable", "in:round,square,rectangle"],
        ];
    }

    protected function normalizedStringFields(): array {
        return ["color", "shape"];
    }

    public function messages(): array {

        return SystemFormLimits::messages("branchRestaurantTables") + parent::messages();

    }

}
