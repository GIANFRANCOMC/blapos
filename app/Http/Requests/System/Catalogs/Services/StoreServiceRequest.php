<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Services;

use App\Http\Requests\System\Catalogs\{ProductServiceValidation};
use App\Http\Requests\System\Catalogs\Offerings\{OfferingRequest, OfferingValidation};
use App\Rules\System\Defaults\{ExistsInTenant, UniqueInTenant};

class StoreServiceRequest extends OfferingRequest {

    protected function internalCodeEntity(): string {

        return "service";

    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $fields = ProductServiceValidation::serviceFields();
        $rules = array_map(ProductServiceValidation::rules(...), $fields);
        $currentId = $this->route("id") ? (int) $this->route("id") : null;
        ["minimumBound" => $minimumBound, "saleMinimum" => $minValue, "saleMaximum" => $maxValue, "companyMaximum" => $companyMaximum]
            = OfferingValidation::priceBounds($this->input("min_price"), $this->input("max_price"));

        return [
            ...$this->catalogImageRules(),
            ...$rules,
            "internal_code" => ["bail", ...$rules["internal_code"], $this->internalCodeWhitespaceRule(), $this->internalCodePrefixRule(), new UniqueInTenant("items", "internal_code", $currentId, ["type" => "service"], "código interno")],
            "price" => "required|numeric|min:$minValue|max:$maxValue|$decimalRule",
            "max_price" => "nullable|numeric|min:$minimumBound|max:$companyMaximum|$decimalRule",
            "currency_id" => [...$rules["currency_id"], new ExistsInTenant("currencies", ["status" => "active"], "La moneda seleccionada no pertenece a la empresa.")],
        ];

    }

    public function messages(): array {
        return [...parent::messages(), ...ProductServiceValidation::messages(ProductServiceValidation::serviceFields())];
    }

}
