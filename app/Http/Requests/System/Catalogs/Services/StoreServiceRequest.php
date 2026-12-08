<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Services;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\{ProductServiceValidation};
use App\Http\Requests\System\Concerns\ValidatesCatalogImages;
use App\Http\Requests\System\Concerns\{ValidatesCatalogCommission, ValidatesInternalCodePrefix};
use App\Rules\System\Defaults\{ExistsInTenant, UniqueInTenant};
use Illuminate\Validation\{Validator};

class StoreServiceRequest extends CompanyFormRequest {

    use ValidatesCatalogImages;

    use ValidatesCatalogCommission, ValidatesInternalCodePrefix;

    protected function internalCodeEntity(): string {

        return "service";

    }

    protected function normalizedStringFields(): array {

        return ["name", "description"];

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
        $minimumPrice = $this->input("min_price");
        $maximumPrice = $this->input("max_price");
        $companyMaximum = $fields["price"]["max"];
        $minimumBound = is_numeric($minimumPrice) && (float) $minimumPrice > 0 ? $minimumPrice : 0;
        $minValue = $minimumBound ?: $fields["price"]["min"];
        $maxValue = is_numeric($maximumPrice) && (float) $maximumPrice > 0 ? $maximumPrice : $companyMaximum;

        return [
            ...$this->catalogImageRules(),
            ...$rules,
            "internal_code" => ["bail", ...$rules["internal_code"], $this->internalCodeWhitespaceRule(), $this->internalCodePrefixRule(), new UniqueInTenant("items", "internal_code", $currentId, ["type" => "service"], "código interno")],
            "price" => "required|numeric|min:$minValue|max:$maxValue|$decimalRule",
            "max_price" => "nullable|numeric|min:$minimumBound|max:$companyMaximum|$decimalRule",
            "currency_id" => [...$rules["currency_id"], new ExistsInTenant("currencies", ["status" => "active"], "La moneda seleccionada no pertenece a la empresa.")],
            "commission_rate" => "nullable|numeric|min:0|max:100|$decimalRule",
        ];

    }

    public function messages(): array {
        return [...parent::messages(), ...ProductServiceValidation::messages(ProductServiceValidation::serviceFields())];
    }

    public function after(): array {

        return [

            function(Validator $validator) {

                $this->validateCommission($validator);
                $this->validateCapacity($validator);

            },
        ];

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
            "commission_rate" => $this->normalizeDecimalInput($this->input("commission_rate")),
            ...$this->normalizedCommission(),
        ]);

    }

    private function validateCapacity(Validator $validator): void {

        if($validator->errors()->has("capacity_limit") || !$this->boolean("capacity_control_enabled")) {

            return;

        }

        if(!$this->filled("capacity_limit")) {

            $validator->errors()->add("capacity_limit", ProductServiceValidation::SERVICE_CAPACITY_REQUIRED);

        }

    }

}
