<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Sales;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Contracts\Validation\{Validator};
use Illuminate\Http\Exceptions\{HttpResponseException};

final class StoreQuotationRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "branch_id" => ["nullable", "integer"],
            "holder_id" => ["required", "integer"],
            "currency_id" => ["required", "integer"],
            "issue_date" => ["required", "date"],
            "valid_until" => ["nullable", "date", "after_or_equal:issue_date"],
            "observation" => ["nullable", "string", SystemFormLimits::rule("quotation", "observation")],
            "taxes" => ["nullable", "array", "max:20"],
            "taxes.*.tax_id" => ["required_with:taxes", "integer"],
            "taxes.*.quantity" => ["nullable", "integer", "min:1"],
            "details" => ["required", "array", "min:1", SystemFormLimits::rule("quotation", "details", "maxItems")],
            "details.*.item_id" => ["required", "integer"],
            "details.*.currency_id" => ["nullable", "integer"],
            "details.*.name" => ["nullable", "string", "max:255"],
            "details.*.quantity" => ["required", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "details.*.price" => $this->numericRules(min: 0),
            "details.*.price_includes_tax" => ["nullable", "boolean"],
            "details.*.igv_exempt" => ["nullable", "boolean"],
            "details.*.observation" => ["nullable", "string", SystemFormLimits::rule("quotation", "details.*.observation")],
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("quotation") + [
            "required" => "Campo obligatorio.",
            "details.min" => "Agrega al menos un detalle.",
            "numeric" => "Ingresa un número válido.",
            "gt" => "Debe ser mayor que cero.",
            "decimal" => Numbers::decimalError(),
            "after_or_equal" => "No puede ser anterior a la fecha de emisión.",
        ];

    }

    protected function failedValidation(Validator $validator): never {

        throw new HttpResponseException(response()->json(["bool" => false, "errors" => $validator->errors()], 422));

    }

}
