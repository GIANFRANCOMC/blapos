<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Subscriptions;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Concerns\ValidatesCatalogImages;
use App\Http\Requests\System\Concerns\{ValidatesCatalogCommission, ValidatesInternalCodePrefix};
use App\Rules\System\Defaults\{ExistsInTenant, UniqueInTenant};
use Illuminate\Validation\{Validator};

class StoreSubscriptionRequest extends CompanyFormRequest {

    use ValidatesCatalogImages;

    use ValidatesCatalogCommission, ValidatesInternalCodePrefix;

    protected function internalCodeEntity(): string {

        return "subscription";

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

        $validations = [...$this->catalogImageRules(), ...SubscriptionValidationDefinition::rules($this->input("min_price"), $this->input("max_price"))];
        array_unshift($validations["internal_code"], "bail");
        array_push($validations["internal_code"], $this->internalCodeWhitespaceRule(), $this->internalCodePrefixRule(),
            new UniqueInTenant("items", "internal_code", $this->ignoredItemId(), ["type" => "subscription"], "código interno"));
        $validations["currency_id"][] = new ExistsInTenant("currencies", ["status" => "active"], "La moneda seleccionada no pertenece a la empresa.");
        return $validations;

    }

    protected function ignoredItemId(): ?int {

        return null;

    }

    public function messages(): array {

        return array_merge(parent::messages(), SubscriptionValidationDefinition::messages());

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
            ...$this->normalizedCommission(),
        ]);

    }

    private function validateCapacity(Validator $validator): void {

        if($validator->errors()->has("capacity_limit") || !$this->boolean("capacity_control_enabled")) {

            return;

        }

        if(!$this->filled("capacity_limit")) {

            $validator->errors()->add("capacity_limit", SubscriptionValidationDefinition::CAPACITY_REQUIRED);

        }

    }

}
