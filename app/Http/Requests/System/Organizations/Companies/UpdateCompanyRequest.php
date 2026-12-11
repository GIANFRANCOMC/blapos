<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Companies;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{DocumentNumberLength, ExistsInTenant};

class UpdateCompanyRequest extends CompanyFormRequest {

    public const IMAGE_FIELDS = ["logomark", "logotype", "combinationmark", "login_image"];

    private const IMAGE_EXTENSIONS = ["png", "jpg", "jpeg"];
    private const SOCIAL_FIELDS = ["facebook", "instagram", "whatsapp"];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {

        $validations = [
            "identity_document_type_id" => ["required", "integer", new ExistsInTenant("identity_document_types", ["status" => "active"], "El tipo de documento no pertenece a la empresa.")],
            "document_number" => ["bail", "required", "string", new DocumentNumberLength((int) $this->identity_document_type_id, "número de documento")],
            "legal_name" => ["required", "string", SystemFormLimits::rule("company", "legal_name")],
            "commercial_name" => ["required", "string", SystemFormLimits::rule("company", "commercial_name")],
            "tagline" => ["nullable", "string", SystemFormLimits::rule("company", "tagline")],
            "description" => ["nullable", "string", SystemFormLimits::rule("company", "description")],
            "address" => ["nullable", "string", SystemFormLimits::rule("company", "address")],
            "telephone" => ["nullable", "string", SystemFormLimits::rule("company", "telephone")],
            "email" => ["nullable", "email", SystemFormLimits::rule("company", "email")],
            "status" => "required|in:active,inactive",
        ];

        foreach(self::SOCIAL_FIELDS as $field) {
            $validations[$field] = ["nullable", "string", "url:http,https", SystemFormLimits::rule("company", $field)];
        }

        $extensions = implode(",", self::IMAGE_EXTENSIONS);
        foreach(self::IMAGE_FIELDS as $field) {
            $validations[$field] = ["bail", "nullable", "file", "extensions:".$extensions, "mimes:".$extensions, "image", "max:".$this->numericMaxFileSizeKb()];
        }

        return $validations;

    }

    public function messages(): array {

        $messages = [
            "identity_document_type_id.required" => "Selecciona el tipo de documento.",
            "document_number.required" => "Ingresa el número de documento.",
        ];
        foreach(self::IMAGE_FIELDS as $field) {
            $messages[$field.".file"] = "Selecciona una imagen válida.";
            $messages[$field.".max"] = "La imagen debe pesar :max KB o menos.";
            foreach(["image", "mimes", "extensions"] as $rule) $messages[$field.".".$rule] = "Selecciona una imagen en formato PNG, JPG o JPEG.";
        }

        return $messages + SystemFormLimits::messages("company") + parent::messages();

    }

    public static function brandingUpload(): array {
        return ["extensions" => self::IMAGE_EXTENSIONS, "maxSizeKb" => Numbers::maxFileSizeKb()];
    }

    protected function normalizedStringFields(): array {
        return ["document_number", "legal_name", "commercial_name", "tagline", "description", "address", "telephone", "email", ...self::SOCIAL_FIELDS];
    }

}
