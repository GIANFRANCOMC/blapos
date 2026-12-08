<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Products;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Catalogs\{CatalogImportValidation};
use App\Rules\System\Defaults\{ExistsInTenant};

final class ImportProductsRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "file" => CatalogImportValidation::fileRules(),
            "warehouse_id" => [
                "bail",
                "required",
                "integer",
                new ExistsInTenant("warehouses", ["status" => "active"], "El almacen seleccionado no esta disponible."),
            ],
        ];

    }

    public function messages(): array {

        return [...parent::messages(), ...CatalogImportValidation::messages()];

    }

}
