<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Operations;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class CancelServiceSessionRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "reason" => ["required", "string", SystemFormLimits::rule("serviceCancel", "reason")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["reason"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("serviceCancel") + parent::messages();

    }

}
