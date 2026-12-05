<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

final class UpdateBranchRestaurantTableLayoutRequest extends BranchRestaurantLayoutRequest {
    public function rules(): array {
        return parent::rules() + [
            "service_floor_id" => ["nullable", "integer", "min:1"],
            "position_x" => ["nullable", "numeric", "min:0", "max:100", $this->decimalRule()], "position_y" => ["nullable", "numeric", "min:0", "max:100", $this->decimalRule()],
            "color" => ["nullable", "regex:/^#[0-9a-fA-F]{6}$/"], "shape" => ["nullable", "in:round,square,rectangle"],
        ];
    }

    protected function normalizedStringFields(): array {
        return ["color", "shape"];
    }
}
