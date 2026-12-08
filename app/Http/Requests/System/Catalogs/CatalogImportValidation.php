<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs;

use App\Helpers\System\{Numbers};

final class CatalogImportValidation {

    private const EXTENSIONS = ["xlsx", "xls", "csv"];

    public static function forClient(): array {
        return ["extensions" => self::EXTENSIONS, "maxSizeKb" => Numbers::maxFileSizeKb(), "messages" => self::messages()];
    }

    public static function fileRules(): array {
        return ["required", "file", "mimes:".implode(",", self::EXTENSIONS), "max:".Numbers::maxFileSizeKb()];
    }

    public static function messages(): array {
        $maximumKb = Numbers::maxFileSizeKb();
        $size = $maximumKb % 1024 === 0 ? intdiv($maximumKb, 1024)." MB" : $maximumKb." KB";
        return [
            "file.required" => "Selecciona el archivo que completaste.",
            "file.file" => "Selecciona un archivo válido.",
            "file.mimes" => "Usa un archivo Excel o CSV.",
            "file.max" => "El archivo no debe superar {$size}.",
        ];
    }
}
