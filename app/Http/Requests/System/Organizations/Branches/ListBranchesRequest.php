<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Models\System\Organizations\{Branch};
use Illuminate\Validation\{Rule};

final class ListBranchesRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "filter_by" => ["nullable", "string"],
            "word" => ["nullable", "string", SystemFormLimits::rule("branchDirectoryFilters", "word")],
            "status" => ["nullable", Rule::in(Branch::STATUSES)],
            "sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "per_page" => ["nullable", "integer", "min:1"],
        ];

    }

    public function messages(): array {
        return SystemFormLimits::messages("branchDirectoryFilters") + parent::messages();
    }

}
