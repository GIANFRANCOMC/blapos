<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\UserAttendances;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class StartUserAttendanceBreakRequest extends CompanyFormRequest {

    public function rules(): array {

        return ["reason" => ["nullable", "string", SystemFormLimits::rule("staffBreak", "reason")]];

    }

    protected function normalizedStringFields(): array {

        return ["reason"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("staffBreak") + parent::messages();

    }

}
