<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Offerings;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Concerns\{ValidatesCatalogCommission, ValidatesCatalogImages, ValidatesInternalCodePrefix};
use Illuminate\Validation\{Validator};

abstract class OfferingRequest extends CompanyFormRequest {

    use ValidatesCatalogCommission, ValidatesCatalogImages, ValidatesInternalCodePrefix;

    protected function normalizedStringFields(): array {
        return ["name", "description"];
    }

    protected function prepareForValidation(): void {
        parent::prepareForValidation();
        $capacityEnabled = $this->boolean("capacity_control_enabled");

        $this->merge([
            "capacity_control_enabled" => $capacityEnabled,
            "capacity_limit" => $capacityEnabled ? $this->input("capacity_limit") : null,
            "expires_at" => $this->filled("expires_at") ? $this->input("expires_at") : null,
            "price" => $this->normalizeDecimalInput($this->input("price")),
            "min_price" => $this->normalizeDecimalInput($this->input("min_price")),
            "max_price" => $this->normalizeDecimalInput($this->input("max_price")),
            ...$this->normalizedCommission(),
        ]);
    }

    public function after(): array {
        return [function(Validator $validator) {
            $this->validateCommission($validator);
            if($this->boolean("capacity_control_enabled") && !$this->filled("capacity_limit") && !$validator->errors()->has("capacity_limit")) {
                $validator->errors()->add("capacity_limit", OfferingValidation::CAPACITY_REQUIRED);
            }
        }];
    }
}
