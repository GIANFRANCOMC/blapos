<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class UpdatePlatformProfileRequest extends PlatformFormRequest {

    protected const FORM = PlatformFormFields::PROFILE;

    public function rules(): array {

        $rules = parent::rules();
        $rules["email"][] = \Illuminate\Validation\Rule::unique("landlord.platform_users", "email")->ignore($this->attributes->get("platformUser")->id);

        return $rules;

    }

    public function messages(): array {

        return parent::messages() + ["email.unique" => "Este correo ya está en uso."];

    }

}
