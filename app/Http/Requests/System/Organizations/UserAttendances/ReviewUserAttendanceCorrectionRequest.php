<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\UserAttendances;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ReviewUserAttendanceCorrectionRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "approve" => ["required", "boolean"],
            "note" => ["nullable", "string", SystemFormLimits::rule("staffCorrectionReview", "note")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["note"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("staffCorrectionReview") + parent::messages();

    }

}
