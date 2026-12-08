<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ImportCatalogReferencesRequest extends CompanyFormRequest {

    public const MAX_ROWS = 500;

    public static function forClient(): array {
        return [...CatalogImportValidation::forClient(), "maxRows" => self::MAX_ROWS];
    }

    public function rules(): array {

        return [
            "file" => CatalogImportValidation::fileRules(),
        ];

    }

    public function messages(): array {

        return array_merge(parent::messages(), CatalogImportValidation::messages());

    }

}
