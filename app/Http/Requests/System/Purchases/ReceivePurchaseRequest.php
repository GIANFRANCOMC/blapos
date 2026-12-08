<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Purchases;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ReceivePurchaseRequest extends CompanyFormRequest {

    public function authorize(): bool {

        return parent::authorize();

    }

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "received_at" => ["required", "date"],
            "observation" => ["nullable", "string", SystemFormLimits::rule("purchaseReceipt", "observation")],
            "items" => ["required", "array", "min:1"],
            "items.*.purchase_item_id" => ["required", "integer", "distinct"],
            "items.*.quantity" => ["required", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("purchaseReceipt") + parent::messages() + [
            "required" => "Campo obligatorio.",
            "items.min" => "Agrega al menos un producto.",
            "distinct" => "No repitas un producto.",
            "numeric" => "Ingresa un número válido.",
            "gt" => "Debe ser mayor que cero.",
            "max" => "Supera la longitud permitida.",
        ];

    }

}
