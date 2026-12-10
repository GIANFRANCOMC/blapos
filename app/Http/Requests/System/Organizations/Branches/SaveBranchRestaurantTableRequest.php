<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Services\System\Operations\{ServiceOperationService};
use Illuminate\Validation\{Rule};

final class SaveBranchRestaurantTableRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantTables", "service_floor_id", "min")], "code" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "code")], "name" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "name")],
            "service_floor_area_id" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantTables", "service_floor_area_id", "min")],
            "station_type" => ["required", "string", SystemFormLimits::rule("branchRestaurantTables", "station_type")], "capacity" => ["required", "integer", SystemFormLimits::rule("branchRestaurantTables", "capacity", "min"), SystemFormLimits::rule("branchRestaurantTables", "capacity", "max")],
            "position_x" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_x", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_x", "max"), $this->decimalRule()], "position_y" => ["nullable", "numeric", SystemFormLimits::rule("branchRestaurantTables", "position_y", "min"), SystemFormLimits::rule("branchRestaurantTables", "position_y", "max"), $this->decimalRule()],
            "color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "shape" => ["nullable", "in:round,square,rectangle"],
            "material" => ["nullable", "string", SystemFormLimits::rule("branchRestaurantTables", "material"), Rule::in(array_column(ServiceOperationService::stationMaterials(), "code"))],
            "description" => ["nullable", "string", SystemFormLimits::rule("branchRestaurantTables", "description")], "status" => ["nullable", "in:active,inactive"],
        ];
    }

    public function messages(): array {
        return SystemFormLimits::messages("branchRestaurantTables") + ["code.required" => "Ingresa el código de la mesa.", "name.required" => "Ingresa el nombre de la mesa.", "station_type.required" => "Selecciona el tipo de mesa o estación.", "capacity.required" => "Indica la capacidad de la mesa.", "material.in" => "Selecciona un material de la lista."];
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "station_type", "color", "material", "shape", "description", "status"];
    }
}
