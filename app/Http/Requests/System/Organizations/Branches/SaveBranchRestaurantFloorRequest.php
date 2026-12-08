<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
final class SaveBranchRestaurantFloorRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "code" => ["required", "string", SystemFormLimits::rule("branchRestaurantFloors", "code")], "name" => ["required", "string", SystemFormLimits::rule("branchRestaurantFloors", "name")],
            "level_number" => ["required", "integer", SystemFormLimits::rule("branchRestaurantFloors", "level_number", "min"), SystemFormLimits::rule("branchRestaurantFloors", "level_number", "max")], "sort_order" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantFloors", "sort_order", "min"), SystemFormLimits::rule("branchRestaurantFloors", "sort_order", "max")],
            "background_color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "description" => ["nullable", "string", SystemFormLimits::rule("branchRestaurantFloors", "description")], "status" => ["nullable", "in:active,inactive"],
        ];
    }

    public function messages(): array {
        return SystemFormLimits::messages("branchRestaurantFloors") + ["code.required" => "Ingresa el código del piso.", "name.required" => "Ingresa el nombre del piso.", "level_number.required" => "Indica el nivel del piso."];
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "background_color", "description", "status"];
    }
}
