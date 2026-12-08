<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Users;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\Rules\{Password};

final class ChangeUserPasswordRequest extends FormRequest {

    public function authorize(): bool {

        return true;

    }

    public function rules(): array {

        return [
            "password" => ["required", "confirmed", Password::min(SystemFormLimits::bound("userPassword", "password", "minLength"))->letters()->numbers()],
        ];

    }

    public function messages(): array {

        $messages = SystemFormLimits::messages("userPassword");
        $composition = $messages["password.regex"];

        return $messages + [
            "password.password.letters" => $composition,
            "password.password.numbers" => $composition,
            "password.confirmed" => "Las contraseñas no coinciden.",
        ] + parent::messages();

    }

}
