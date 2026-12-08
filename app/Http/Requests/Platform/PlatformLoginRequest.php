<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

final class PlatformLoginRequest extends FormRequest {

    public function rules(): array {

        return PlatformFormFields::rules(PlatformFormFields::LOGIN);

    }

    public function messages(): array {

        return PlatformFormFields::messages(PlatformFormFields::LOGIN);

    }

}
