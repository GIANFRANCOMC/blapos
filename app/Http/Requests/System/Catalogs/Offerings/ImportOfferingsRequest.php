<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Offerings;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\{CatalogImportValidation};

final class ImportOfferingsRequest extends CompanyFormRequest {

    public function rules(): array {

        return ["file" => CatalogImportValidation::fileRules()];

    }

    public function messages(): array {

        return [...parent::messages(), ...CatalogImportValidation::messages()];

    }

}
