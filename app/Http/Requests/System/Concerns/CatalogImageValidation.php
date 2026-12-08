<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Concerns;

use App\Rules\System\Catalogs\{CatalogImageUrl};
use App\Services\System\Organizations\Companies\{CompanySettingService};

final class CatalogImageValidation {

    public const MESSAGES = [
        "listType" => "Ingresa una lista de enlaces de imagen.",
        "maxItems" => "Agrega como máximo :max enlaces de imagen.",
        "required" => "Ingresa el enlace de la imagen o elimina esta fila.",
        "type" => "Ingresa un enlace de imagen, no un archivo.",
        "distinct" => "No repitas el mismo enlace de imagen.",
        "maxLength" => "Usa un enlace de imagen de hasta :max caracteres.",
        "format" => CatalogImageUrl::INVALID_ADDRESS,
    ];

    public static function forClient(): array {
        return [
            "version" => 1,
            "maxItems" => CompanySettingService::catalogImageLimit(),
            "maxLength" => CatalogImageUrl::MAX_LENGTH,
            "lengthUnit" => "codePoint",
            "messages" => self::MESSAGES,
        ];
    }

}
