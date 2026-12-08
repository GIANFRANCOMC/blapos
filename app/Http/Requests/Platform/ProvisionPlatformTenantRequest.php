<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class ProvisionPlatformTenantRequest extends PlatformFormRequest {

    protected const FORM = PlatformFormFields::PROVISION;

    public function rules(): array {

        $rules = parent::rules();
        $rules["slug"][] = \Illuminate\Validation\Rule::notIn(config("tenancy.reserved_subdomains", []));

        return $rules;

    }

    public function messages(): array {

        return parent::messages() + ["slug.not_in" => "Este subdominio está reservado. Elige otro."];

    }

}
