<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
final class SaveBranchRestaurantTableRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantTables", "service_floor_id", "min")], "code" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "code")], "name" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "name")],
            "station_type" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "station_type")], "capacity" => ["required", "integer", SystemFormLimits::rule("branchRestaurantTables", "capacity", "min"), SystemFormLimits::rule("branchRestaurantTables", "capacity", "max")],
            "position_x" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_x", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_x", "max"), $this->decimalRule()], "position_y" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_y", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_y", "max"), $this->decimalRule()],
            "color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "shape" => ["nullable", "in:round,square,rectangle"],
            "description" => ["nullable", "string", SystemFormLimits::rule("branchRestaurantTables", "description")], "status" => ["nullable", "in:active,inactive"],
        ];
    }

    public function messages(): array {
        return SystemFormLimits::messages("branchRestaurantTables") + ["code.required" => "Ingresa el código de la mesa.", "name.required" => "Ingresa el nombre de la mesa.", "station_type.required" => "Selecciona el tipo de mesa o estación.", "capacity.required" => "Indica la capacidad de la mesa."];
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "station_type", "color", "shape", "description", "status"];
    }
}
