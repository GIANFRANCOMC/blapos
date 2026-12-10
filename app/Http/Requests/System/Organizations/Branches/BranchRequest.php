<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Concerns\{ValidatesInternalCodePrefix};
use App\Models\System\Organizations\{Branch};
use App\Rules\System\Defaults\{UniqueInTenant};
use Illuminate\Validation\{Rule};

abstract class BranchRequest extends CompanyFormRequest {

    use ValidatesInternalCodePrefix;

    protected function internalCodeEntity(): string {

        return "branch";

    }

    protected function normalizedStringFields(): array {

        return [
            "name",
            "address",
            "reference",
            "telephone",
            "email",
            "map_url",
        ];

    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    protected function branchRules(?int $branchId = null): array {

        return [
            "internal_code" => ["bail", "required", "string", SystemFormLimits::rule("branches", "internal_code"), $this->internalCodeWhitespaceRule(), $this->internalCodePrefixRule(), new UniqueInTenant("branches", "internal_code", $branchId, [], "código interno")],
            "name" => ["required", "string", SystemFormLimits::rule("branches", "name")],
            "address" => ["nullable", "string", SystemFormLimits::rule("branches", "address")],
            "reference" => ["nullable", "string", SystemFormLimits::rule("branches", "reference")],
            "telephone" => ["nullable", "string", SystemFormLimits::rule("branches", "telephone")],
            "email" => ["nullable", "email", SystemFormLimits::rule("branches", "email")],
            "capacity" => ["nullable", "integer", SystemFormLimits::rule("branches", "capacity", "min"), SystemFormLimits::rule("branches", "capacity", "max")],
            "map_url" => ["nullable", "url", SystemFormLimits::rule("branches", "map_url")],
            "status" => ["required", Rule::in(Branch::STATUSES)],
        ];

    }

    public function attributes(): array {

        return ["capacity" => "aforo"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("branches") + parent::messages();

    }

}
