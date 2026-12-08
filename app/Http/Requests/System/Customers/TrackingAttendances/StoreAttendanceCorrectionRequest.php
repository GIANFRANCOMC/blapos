<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\TrackingAttendances;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class StoreAttendanceCorrectionRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "start_date" => "nullable|date",
            "end_date" => "nullable|date|after:start_date",
            "reason" => ["required", "string", SystemFormLimits::rule("trackingAttendanceCorrection", "reason")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["start_date", "end_date", "reason"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("trackingAttendanceCorrection") + parent::messages();

    }

}
