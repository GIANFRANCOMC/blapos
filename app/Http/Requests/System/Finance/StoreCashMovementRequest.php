<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class StoreCashMovementRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "cash_session_id" => ["required", "integer"],
            "payment_method_id" => ["nullable", "integer"],
            "movement_type" => ["required", "in:income,expense,adjustment"],
            "amount" => ["required", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "reference" => ["nullable", "string", SystemFormLimits::rule("cashMovement", "reference")],
            "note" => ["nullable", "string", SystemFormLimits::rule("cashMovement", "note")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["movement_type", "reference", "note"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("cashMovement") + parent::messages();

    }

}
