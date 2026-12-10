<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};

final class CloseCashSessionRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "cash_session_id" => ["required", "integer"],
            "counted_amount" => ["nullable", "numeric", SystemFormLimits::rule("cashClose", "counted_amount", "min"), "max:{$maxValue}", $decimalRule],
            "payments" => ["nullable", "array", SystemFormLimits::rule("cashClose", "payments", "maxItems")],
            "payments.*.payment_method_id" => ["nullable", "integer"],
            "payments.*.counted_amount" => ["nullable", "numeric", SystemFormLimits::rule("cashClose", "payments.*.counted_amount", "min"), "max:{$maxValue}", $decimalRule],
            "inventory_count_batched" => ["sometimes", "boolean"],
            "inventory_counts" => ["nullable", "array", SystemFormLimits::rule("cashClose", "inventory_counts", "maxItems")],
            "inventory_counts.*.warehouse_id" => ["required_with:inventory_counts", "integer"],
            "inventory_counts.*.item_id" => ["required_with:inventory_counts", "integer"],
            "inventory_counts.*.counted_quantity" => ["required_with:inventory_counts", "numeric", SystemFormLimits::rule("cashClose", "inventory_counts.*.counted_quantity", "min"), "max:{$maxValue}", $decimalRule],
            "inventory_counts.*.system_quantity" => [
                "sometimes", "required", "numeric",
                SystemFormLimits::rule("cashClose", "inventory_counts.*.system_quantity", "min"),
                SystemFormLimits::rule("cashClose", "inventory_counts.*.system_quantity", "max"),
                SystemFormLimits::rule("cashClose", "inventory_counts.*.system_quantity", "decimal"),
            ],
            "inventory_counts.*.observation" => ["nullable", "string", SystemFormLimits::rule("cashClose", "inventory_counts.*.observation")],
            "observation" => ["nullable", "string", SystemFormLimits::rule("cashClose", "observation")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["observation"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("cashClose") + parent::messages();

    }

}
