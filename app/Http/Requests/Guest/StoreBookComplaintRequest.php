<?php

declare(strict_types=1);

namespace App\Http\Requests\Guest;

use App\Helpers\System\{Numbers};
use App\Models\Guest\{BookComplaint, Branch};
use App\Services\Security\{TurnstileVerificationService};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Rule, Validator};

final class StoreBookComplaintRequest extends FormRequest {

    private const TEXT_LIMITS = [
        "document_number" => 30,
        "name" => 255,
        "email" => 255,
        "phone_number" => 30,
        "description" => 5000,
        "request" => 5000,
    ];
    private const ATTACHMENT_COUNT = 5;
    private const ATTACHMENT_EXTENSIONS = ["pdf", "jpg", "jpeg", "png"];

    public static function publicFormLimits(): array {

        return [
            "text" => self::TEXT_LIMITS,
            "attachments" => [
                "count" => self::ATTACHMENT_COUNT,
                "extensions" => self::ATTACHMENT_EXTENSIONS,
                "sizeKb" => Numbers::maxFileSizeKb(),
            ],
        ];

    }

    public function authorize(): bool {

        return true;

    }

    public function rules(): array {

        $text = self::TEXT_LIMITS;
        $maxFileSizeKb = Numbers::maxFileSizeKb();

        return [
            "branch_id" => [
                "required",
                "integer",
                Branch::activeIdRule(),
            ],
            "identity_document_type_id" => [
                "required",
                "integer",
                Rule::exists("identity_document_types", "id"),
            ],
            "document_number" => ["required", "string", "max:".$text["document_number"]],
            "name" => ["required", "string", "max:".$text["name"]],
            "email" => ["nullable", "email:rfc", "max:".$text["email"], "required_without:phone_number"],
            "phone_number" => ["nullable", "string", "max:".$text["phone_number"], "required_without:email"],
            "type" => ["required", Rule::in(array_column(BookComplaint::getTypes(), "code"))],
            "description" => ["required", "string", "max:".$text["description"]],
            "request" => ["nullable", "string", "max:".$text["request"]],
            "evidence" => ["nullable", "string", "max:500"],
            "attachments" => ["nullable", "array", "max:".self::ATTACHMENT_COUNT],
            "attachments.*" => ["file", "mimes:".implode(",", self::ATTACHMENT_EXTENSIONS), "max:{$maxFileSizeKb}"],
            "cf-turnstile-response" => [
                Rule::requiredIf(TurnstileVerificationService::enabled()),
                "nullable",
                "string",
                "max:2048",
            ],
            "website" => ["prohibited"],
        ];

    }

    public function messages(): array {

        $contact = "Ingresa un correo electrónico o un número de celular.";

        return [
            "email.required_without" => $contact,
            "phone_number.required_without" => $contact,
            "attachments.max" => "Puedes adjuntar hasta :max archivos.",
            "attachments.*.mimes" => "Usa uno de los formatos permitidos para los adjuntos.",
            "attachments.*.max" => "El archivo debe pesar como máximo :max KB.",
        ];

    }

    public function after(): array {

        return [function(Validator $validator): void {

            if($validator->errors()->has("cf-turnstile-response")) {

                return;

            }

            if(!TurnstileVerificationService::verify(
                $this->input("cf-turnstile-response"),
                $this->ip()
            )) {

                $validator->errors()->add("captcha", "No se pudo validar el control antiabuso.");

            }

        }];

    }

}
