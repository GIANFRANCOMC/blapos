<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use Illuminate\Validation\{Rule};

final class StoreCustomerExportRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "filter_by" => ["nullable", Rule::in(["all", "document_number", "name", "email", "phone_number"])],
            "word" => ["nullable", "string", SystemFormLimits::rule("customerDirectoryFilters", "word")],
            "status" => ["nullable", Rule::in(["active", "inactive"])],
            "sort_by" => ["nullable", Rule::in(["name"])],
            "sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "cursor" => ["prohibited"],
            "page" => ["prohibited"],
            "per_page" => ["prohibited"],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["word"];

    }


    public function messages(): array {

        return SystemFormLimits::messages("customerDirectoryFilters") + parent::messages();

    }

}
