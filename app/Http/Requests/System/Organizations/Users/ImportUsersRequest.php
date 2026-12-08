<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Users;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\{CatalogImportValidation};

final class ImportUsersRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "file" => CatalogImportValidation::fileRules(),
        ];

    }

    public function messages(): array {

        return CatalogImportValidation::messages() + parent::messages();

    }

}
