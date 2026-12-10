<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{AdministrationFormLimits, SystemFormLimits};
use Illuminate\Validation\{Rule};

final class SaveBranchRestaurantAreaRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["required", "integer", SystemFormLimits::rule("branchRestaurantAreas", "service_floor_id", "min")],
            "code" => ["required", "string", SystemFormLimits::rule("branchRestaurantAreas", "code")],
            "name" => ["required", "string", SystemFormLimits::rule("branchRestaurantAreas", "name")],
            "sort_order" => ["nullable", "integer", SystemFormLimits::rule("branchRestaurantAreas", "sort_order", "min"), SystemFormLimits::rule("branchRestaurantAreas", "sort_order", "max")],
            "description" => ["nullable", "string", SystemFormLimits::rule("branchRestaurantAreas", "description")],
            "status" => ["nullable", Rule::in(AdministrationFormLimits::RESTAURANT_AREA_STATUSES)],
        ];
    }

    public function messages(): array {
        return SystemFormLimits::messages("branchRestaurantAreas") + [
            "status.in" => "Selecciona un estado de la lista.",
        ];
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "description", "status"];
    }
}
