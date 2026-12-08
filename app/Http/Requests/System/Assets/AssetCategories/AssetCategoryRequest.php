<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Assets\AssetCategories;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{UniqueInTenant};

abstract class AssetCategoryRequest extends CompanyFormRequest {

    public function rules(): array {

        $categoryId = $this->route("id") ? (int) $this->route("id") : null;

        return [
            "name" => ["required", "string", SystemFormLimits::rule("assetCategories", "name"), new UniqueInTenant("asset_categories", "name", $categoryId)],
            "description" => ["nullable", "string", SystemFormLimits::rule("assetCategories", "description")],
            "status" => [$this->isMethod("PATCH") ? "required" : "nullable", "in:active,inactive"],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["name", "description", "status"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("assetCategories") + parent::messages();

    }

}
