<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Companies;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{DocumentNumberLength, ExistsInTenant};

class UpdateCompanyRequest extends CompanyFormRequest {

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {

        $maxSize = $this->numericMaxFileSizeKb();

        $validations = [
            "identity_document_type_id" => ["required", "integer", new ExistsInTenant("identity_document_types", ["status" => "active"], "El tipo de documento no pertenece a la empresa.")],
            "document_number" => ["required", "string", new DocumentNumberLength((int) $this->identity_document_type_id)],
            "legal_name" => ["required", "string", SystemFormLimits::rule("company", "legal_name")],
            "commercial_name" => ["required", "string", SystemFormLimits::rule("company", "commercial_name")],
            "tagline" => ["nullable", "string", SystemFormLimits::rule("company", "tagline")],
            "description" => ["nullable", "string", SystemFormLimits::rule("company", "description")],
            "address" => ["nullable", "string", SystemFormLimits::rule("company", "address")],
            "telephone" => ["nullable", "string", SystemFormLimits::rule("company", "telephone")],
            "email" => ["nullable", "email", SystemFormLimits::rule("company", "email")],
            "status" => "required|in:active,inactive",
            "logotype" => "nullable|file|image|mimes:jpeg,png,jpg|max:$maxSize",
            "combinationmark" => "nullable|file|image|mimes:jpeg,png,jpg|max:$maxSize",
            "logomark" => "nullable|file|image|mimes:jpeg,png,jpg|max:$maxSize",
            "login_image" => "nullable|file|image|mimes:jpeg,png,jpg|max:$maxSize",
        ];

        return $validations;

    }

    public function messages(): array {

        return SystemFormLimits::messages("company") + parent::messages();

    }

}
