<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class OpenCashSessionRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "cash_register_id" => ["required", "integer"],
            "opening_amount" => ["nullable", "numeric", SystemFormLimits::rule("cashOpen", "opening_amount", "min"), "max:{$maxValue}", $decimalRule],
            "observation" => ["nullable", "string", SystemFormLimits::rule("cashOpen", "observation")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["observation"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("cashOpen") + parent::messages();

    }

}
