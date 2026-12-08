<?php

declare(strict_types=1);

namespace App\Http\Requests\System\General;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class SaveMasterDataRequest extends CompanyFormRequest {

    private const PAYMENT_IMAGE_EXTENSIONS = ["jpg", "jpeg", "png", "webp"];

    public static function paymentImageValidation(): array {
        $maxSizeKb = Numbers::maxFileSizeKb();
        return [
            "extensions" => self::PAYMENT_IMAGE_EXTENSIONS,
            "maxSizeKb" => $maxSizeKb,
            "messages" => [
                "image" => "Selecciona una imagen válida.",
                "mimes" => "Usa una imagen JPG, PNG o WebP.",
                "max" => "Usa una imagen de {$maxSizeKb} KB o menos.",
            ],
        ];
    }

    public function authorize(): bool {

        return parent::authorize() && $this->route("resource") !== "automatic";

    }

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return match ((string) $this->route("resource")) {
            "identity-documents" => [
                "code" => ["required", "string", SystemFormLimits::rule("masterIdentityDocuments", "code")],
                "name" => ["required", "string", SystemFormLimits::rule("masterIdentityDocuments", "name")],
                "is_searchable" => ["required", "boolean"],
                "min_length" => ["required", "integer", SystemFormLimits::rule("masterIdentityDocuments", "min_length", "min"), SystemFormLimits::rule("masterIdentityDocuments", "min_length", "max")],
                "max_length" => ["required", "integer", "gte:min_length", SystemFormLimits::rule("masterIdentityDocuments", "max_length", "max")],
                "status" => ["required", "in:active,inactive"],
            ],
            "currencies" => [
                "code" => ["required", "string", SystemFormLimits::rule("masterCurrencies", "code")],
                "sign" => ["required", "string", SystemFormLimits::rule("masterCurrencies", "sign")],
                "singular_name" => ["required", "string", SystemFormLimits::rule("masterCurrencies", "singular_name")],
                "plural_name" => ["required", "string", SystemFormLimits::rule("masterCurrencies", "plural_name")],
                "status" => ["required", "in:active,inactive"],
            ],
            "taxes" => [
                "code" => ["required", "string", SystemFormLimits::rule("masterTaxes", "code")],
                "name" => ["required", "string", SystemFormLimits::rule("masterTaxes", "name")],
                "description" => ["nullable", "string", SystemFormLimits::rule("masterTaxes", "description")],
                "rate" => ["required", "numeric", SystemFormLimits::rule("masterTaxes", "rate", "min"), "max:{$maxValue}", $decimalRule],
                "calculation_type" => ["required", "in:percentage,fixed"],
                "operation_type" => ["required", "in:addition,subtraction"],
                "min_apply_quantity" => ["nullable", "integer", SystemFormLimits::rule("masterTaxes", "min_apply_quantity", "min")],
                "max_apply_quantity" => ["nullable", "integer", "gte:min_apply_quantity"],
                "scope" => ["required", "in:sale,purchase"],
                "is_required" => ["required", "boolean"],
                "is_default" => ["required", "boolean"],
                "status" => ["required", "in:active,inactive"],
            ],
            "payment-methods" => [
                "code" => ["required", "string", SystemFormLimits::rule("masterPaymentMethods", "code")],
                "name" => ["required", "string", SystemFormLimits::rule("masterPaymentMethods", "name")],
                "sunat_code" => ["nullable", "string", SystemFormLimits::rule("masterPaymentMethods", "sunat_code")],
                "image" => ["nullable", "image", "mimes:".implode(",", self::PAYMENT_IMAGE_EXTENSIONS), "max:".$this->numericMaxFileSizeKb()],
                "scope" => ["required", "in:sale,purchase,both"],
                "requires_reference" => ["required", "boolean"],
                "is_default" => ["required", "boolean"],
                "status" => ["required", "in:active,inactive"],
            ],
            "company-settings" => [
                "group" => ["required", "string", SystemFormLimits::rule("masterCompanySettings", "group")],
                "key" => ["required", "string", SystemFormLimits::rule("masterCompanySettings", "key")],
                "value" => ["nullable"],
                "description" => ["nullable", "string", SystemFormLimits::rule("masterCompanySettings", "description")],
                "value_type" => ["required", "in:string,boolean,integer,decimal,json"],
                "status" => ["required", "in:active,inactive"],
            ],
            default => [
                "code" => ["required", "string", SystemFormLimits::rule("masterDocumentTypes", "code")],
                "name" => ["required", "string", SystemFormLimits::rule("masterDocumentTypes", "name")],
                "status" => ["required", "in:active,inactive"],
            ]
        };

    }

    protected function normalizedStringFields(): array {

        return [
            "code",
            "name",
            "description",
            "sign",
            "singular_name",
            "plural_name",
            "sunat_code",
            "scope",
            "group",
            "key",
            "value_type",
            "status",
        ];

    }

    public function messages(): array {

        $form = match((string) $this->route("resource")) {
            "identity-documents" => "masterIdentityDocuments",
            "currencies" => "masterCurrencies",
            "taxes" => "masterTaxes",
            "payment-methods" => "masterPaymentMethods",
            "company-settings" => "masterCompanySettings",
            default => "masterDocumentTypes",
        };

        $images = [];
        if($form === "masterPaymentMethods") {
            foreach(self::paymentImageValidation()["messages"] as $rule => $message) {
                $images["image.".$rule] = $message;
            }
        }

        return SystemFormLimits::messages($form) + $images + parent::messages();

    }

}
