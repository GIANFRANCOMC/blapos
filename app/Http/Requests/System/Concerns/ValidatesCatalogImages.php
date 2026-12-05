<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Concerns;

use App\Rules\System\Catalogs\{CatalogImageList, CatalogImageUrl};
use App\Services\System\Organizations\Companies\CompanySettingService;
use Illuminate\Validation\Validator;

trait ValidatesCatalogImages {
    public function withValidator(Validator $validator): void {
        parent::withValidator($validator);
        $validator->setCustomMessages([
            "image_urls.array" => "Ingresa una lista de enlaces de imagen.",
            "image_urls.max" => "Agrega como máximo :max enlaces de imagen.",
            "image_urls.*.required" => "Ingresa el enlace de la imagen o elimina esta fila.",
            "image_urls.*.string" => "Ingresa un enlace de imagen, no un archivo.",
            "image_urls.*.distinct" => "No repitas el mismo enlace de imagen.",
            "image_urls.*.max" => "Usa un enlace de imagen de hasta :max caracteres.",
        ]);
    }

    protected function catalogImageRules(): array {
        $maximum = CompanySettingService::catalogImageLimit();
        return [
            "image_urls" => ["bail", "sometimes", "array", "max:{$maximum}", new CatalogImageList()],
            "image_urls.*" => ["bail", "required", "string", "max:2048", "distinct:strict", new CatalogImageUrl()],
        ];
    }
}
