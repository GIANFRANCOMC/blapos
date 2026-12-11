<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Roles;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Models\System\Organizations\{Role};
use Illuminate\Validation\{Rule};

final class ListRolesRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "word" => ["nullable", "string", SystemFormLimits::rule("roleDirectoryFilters", "word")],
            "status" => ["nullable", Rule::in(array_column(Role::getStatuses(), "code"))],
            "sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "per_page" => ["nullable", "integer", "min:1"],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["word"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("roleDirectoryFilters") + parent::messages();

    }

}
