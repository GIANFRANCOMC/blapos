<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Categories;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Http\Requests\System\Concerns\{ValidatesCatalogImages, ValidatesInternalCodePrefix};
use App\Rules\System\Defaults\{UniqueInTenant};

abstract class CategoryRequest extends CompanyFormRequest {

    use ValidatesCatalogImages, ValidatesInternalCodePrefix;

    protected function internalCodeEntity(): string {

        return "category";

    }

    public function rules(): array {

        $categoryId = $this->route("id") ? (int) $this->route("id") : null;
        $rules = CatalogReferenceValidation::rules("category");

        return [
            ...$this->catalogImageRules(),
            ...$rules,
            "internal_code" => [
                "bail",
                ...$rules["internal_code"],
                $this->internalCodePrefixRule(),
                new UniqueInTenant("categories", "internal_code", $categoryId, [], "código interno"),
            ],
            "name" => [
                ...$rules["name"],
                new UniqueInTenant("categories", "name", $categoryId, [], "nombre"),
            ],
        ];

    }

    public function attributes(): array {

        return [
            "internal_code" => "código interno",
            "name" => "nombre",
            "description" => "descripción",
            "status" => "estado",
        ];

    }

    public function messages(): array {
        return array_merge(parent::messages(), CatalogReferenceValidation::messages("category"));
    }

    protected function normalizedStringFields(): array {

        return [
            "name",
            "description",
        ];

    }


}
