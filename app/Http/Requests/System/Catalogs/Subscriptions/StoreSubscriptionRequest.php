<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Subscriptions;

use App\Http\Requests\System\Catalogs\Offerings\{OfferingRequest};
use App\Rules\System\Defaults\{ExistsInTenant, UniqueInTenant};

class StoreSubscriptionRequest extends OfferingRequest {

    protected function internalCodeEntity(): string {

        return "subscription";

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

}
