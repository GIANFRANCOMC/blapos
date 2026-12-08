<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Operations;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ReassignServiceSessionRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "assigned_user_id" => ["required", "integer"],
            "note" => ["nullable", "string", SystemFormLimits::rule("serviceReassign", "note")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["note"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("serviceReassign") + parent::messages();

    }

}
