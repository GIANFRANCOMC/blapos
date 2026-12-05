<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

final class SaveBranchRestaurantTableRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["nullable", "integer", "min:1"], "code" => ["required", "string", "max:50"], "name" => ["required", "string", "max:150"],
            "station_type" => ["required", "string", "max:30"], "capacity" => ["required", "integer", "min:1", "max:999"],
            "position_x" => ["nullable", "numeric", "min:0", "max:100", $this->decimalRule()], "position_y" => ["nullable", "numeric", "min:0", "max:100", $this->decimalRule()],
            "color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "shape" => ["nullable", "in:round,square,rectangle"],
            "description" => ["nullable", "string", "max:500"], "status" => ["nullable", "in:active,inactive"],
        ];
    }

    public function messages(): array {
        return ["code.required" => "Ingresa el código de la mesa.", "name.required" => "Ingresa el nombre de la mesa.", "station_type.required" => "Selecciona el tipo de mesa o estación.", "capacity.required" => "Indica la capacidad de la mesa."];
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "station_type", "color", "shape", "description", "status"];
    }
}
