<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Brands;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Http\Requests\System\Concerns\{ValidatesCatalogImages, ValidatesInternalCodePrefix};
use App\Rules\System\Defaults\{UniqueInTenant};

abstract class BrandRequest extends CompanyFormRequest {

    use ValidatesCatalogImages, ValidatesInternalCodePrefix;

    protected function internalCodeEntity(): string {

        return "brand";

    }

    public function rules(): array {

        $brandId = $this->route("id") ? (int) $this->route("id") : null;
        $rules = CatalogReferenceValidation::rules("brand");

        return [
            ...$this->catalogImageRules(),
            ...$rules,
            "internal_code" => [
                ...$rules["internal_code"],
                $this->internalCodePrefixRule(),
                new UniqueInTenant("brands", "internal_code", $brandId, [], "código interno"),
            ],
            "name" => [
                ...$rules["name"],
                new UniqueInTenant("brands", "name", $brandId, [], "nombre"),
            ],
        ];

    }

    public function attributes(): array {

        return [
            "internal_code" => "código interno",
            "name" => "nombre",
            "description" => "descripción",
            "website_url" => "sitio oficial",
            "status" => "estado",
        ];

    }

    public function messages(): array {

        return array_merge(parent::messages(), CatalogReferenceValidation::messages("brand"));

    }

    protected function normalizedStringFields(): array {

        return [
            "name",
            "description",
            "website_url",
        ];

    }


}
