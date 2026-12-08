<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Purchases;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use Illuminate\Validation\{Rule};

final class StoreSupplierRequest extends CompanyFormRequest {

    public function authorize(): bool {

        return parent::authorize();

    }

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "document_type" => ["nullable", "string", SystemFormLimits::rule("supplier", "document_type")],
            "document_number" => [
                "nullable",
                "string",
                SystemFormLimits::rule("supplier", "document_number"),
                Rule::unique("suppliers", "document_number")
                    ->ignore((int) $this->route("id")),
            ],
            "name" => ["required", "string", SystemFormLimits::rule("supplier", "name")],
            "contact_name" => ["nullable", "string", SystemFormLimits::rule("supplier", "contact_name")],
            "telephone" => ["nullable", "string", SystemFormLimits::rule("supplier", "telephone")],
            "email" => ["nullable", "email", SystemFormLimits::rule("supplier", "email")],
            "address" => ["nullable", "string", SystemFormLimits::rule("supplier", "address")],
            "payment_term_days" => ["nullable", "integer", SystemFormLimits::rule("supplier", "payment_term_days", "min"), SystemFormLimits::rule("supplier", "payment_term_days", "max")],
            "credit_limit" => ["nullable", "numeric", "min:0", "max:{$maxValue}", $decimalRule],
            "contacts" => ["nullable", "array", SystemFormLimits::rule("supplier", "contacts", "maxItems")],
            "contacts.*.name" => ["required", "string", SystemFormLimits::rule("supplier", "contacts.*.name")],
            "contacts.*.position" => ["nullable", "string", SystemFormLimits::rule("supplier", "contacts.*.position")],
            "contacts.*.telephone" => ["nullable", "string", SystemFormLimits::rule("supplier", "contacts.*.telephone")],
            "contacts.*.email" => ["nullable", "email", SystemFormLimits::rule("supplier", "contacts.*.email")],
            "contacts.*.is_primary" => ["nullable", "boolean"],
            "bank_accounts" => ["nullable", "array", SystemFormLimits::rule("supplier", "bank_accounts", "maxItems")],
            "bank_accounts.*.bank_name" => ["required", "string", SystemFormLimits::rule("supplier", "bank_accounts.*.bank_name")],
            "bank_accounts.*.currency_code" => ["required", "string", SystemFormLimits::rule("supplier", "bank_accounts.*.currency_code")],
            "bank_accounts.*.account_number" => ["required", "string", SystemFormLimits::rule("supplier", "bank_accounts.*.account_number")],
            "bank_accounts.*.interbank_code" => ["nullable", "string", SystemFormLimits::rule("supplier", "bank_accounts.*.interbank_code")],
            "bank_accounts.*.is_primary" => ["nullable", "boolean"],
            "status" => ["required", "in:active,inactive"],
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("supplier") + parent::messages() + [
            "required" => "Campo obligatorio.",
            "unique" => "Ya existe un proveedor con este número de documento.",
            "email" => "Ingresa un correo válido.",
            "in" => "Selecciona una opción válida.",
            "max" => "Supera la longitud permitida.",
        ];

    }

}
