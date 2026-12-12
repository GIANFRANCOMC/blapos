<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Rule};

final class ListCustomersRequest extends FormRequest {

    public function authorize(): bool {

        return true;

    }

    public function rules(): array {

        return [
            "filter_by" => ["nullable", Rule::in(["all", "document_number", "name", "email", "phone_number"])],
            "word" => ["nullable", "string", SystemFormLimits::rule("customerDirectoryFilters", "word")],
            "status" => ["nullable", Rule::in(["active", "inactive"])],
            "sort_by" => ["nullable", Rule::in(["name"])],
            "sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "per_page" => $this->input("pagination") === "cursor"
                ? ["nullable", "integer", Rule::in([10])]
                : ["nullable", "integer", "min:1", "max:50"],
            "page" => ["nullable", "integer", "min:1", "max:1000000"],
            "pagination" => ["nullable", Rule::in(["cursor", "page"])],
            "cursor" => ["nullable", "string", "max:4096", "prohibited_unless:pagination,cursor"],
        ];

    }


    public function messages(): array {

        return SystemFormLimits::messages("customerDirectoryFilters") + parent::messages();

    }

}
