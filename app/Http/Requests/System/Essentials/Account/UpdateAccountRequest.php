<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Essentials\Account;

use App\Rules\System\Defaults\{UniqueInTenant};
use App\Http\Requests\System\Validation\{EssentialsFormLimits, SystemFormLimits};
use Carbon\{CarbonImmutable};
use Illuminate\Foundation\Http\{FormRequest};

final class UpdateAccountRequest extends FormRequest {

    private static function latestBirthdate(): string {

        return CarbonImmutable::today()->toDateString();

    }

    public static function validationContract(): array {

        $contract = SystemFormLimits::forClient("account");
        $contract["fields"]["birthdate"]["maxDate"] = self::latestBirthdate();

        return $contract;

    }

    protected function prepareForValidation(): void {

        $this->merge([
            "email" => strtolower(trim((string) $this->input("email"))),
            "phone_number" => $this->filled("phone_number")
                ? trim((string) $this->input("phone_number"))
                : null,
        ]);

    }

    public function authorize(): bool {

        return $this->user() !== null;

    }

    public function rules(): array {

        return [
            "email" => [
                "required",
                "email",
                SystemFormLimits::rule("account", "email"),
                new UniqueInTenant("users", "email", (int) $this->user()->id, [], "correo electrónico"),
            ],
            "phone_number" => ["nullable", "string", SystemFormLimits::rule("account", "phone_number")],
            "gender" => ["nullable", "in:".implode(",", EssentialsFormLimits::FORMS["account"]["gender"]["allowedValues"])],
            "birthdate" => ["nullable", "date", "before_or_equal:".self::latestBirthdate()],
        ];

    }

    public function messages(): array {

        $fields = EssentialsFormLimits::FORMS["account"];

        return SystemFormLimits::messages("account") + [
            "gender.in" => $fields["gender"]["messages"]["allowedValues"],
            "birthdate.before_or_equal" => $fields["birthdate"]["messages"]["maxDate"],
        ];

    }

    public function attributes(): array {

        return [
            "email" => "correo electrónico",
            "phone_number" => "celular",
            "gender" => "género",
            "birthdate" => "fecha de nacimiento",
        ];

    }

}
