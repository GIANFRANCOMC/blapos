<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Operations;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class OpenServiceSessionRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "branch_id" => ["required", "integer"],
            "service_station_id" => ["nullable", "integer"],
            "customer_id" => ["nullable", "integer"],
            "assigned_user_id" => ["nullable", "integer"],
            "item_id" => ["nullable", "integer"],
            "quantity" => ["nullable", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "session_type" => ["required", "string", SystemFormLimits::rule("serviceOpen", "session_type")],
            "start_immediately" => ["nullable", "boolean"],
            "started_at" => ["nullable", "date"],
            "scheduled_at" => ["nullable", "date"],
            "expected_end_at" => ["nullable", "date", SystemFormLimits::rule("serviceOpen", "expected_end_at", "after")],
            "tolerance_minutes" => ["nullable", "integer", SystemFormLimits::rule("serviceOpen", "tolerance_minutes", "min"), SystemFormLimits::rule("serviceOpen", "tolerance_minutes", "max")],
            "queue_code" => ["nullable", "string", SystemFormLimits::rule("serviceOpen", "queue_code")],
            "observation" => ["nullable", "string", SystemFormLimits::rule("serviceOpen", "observation")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["session_type", "queue_code", "observation"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("serviceOpen") + parent::messages();

    }

}
