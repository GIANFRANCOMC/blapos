<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Warehouses;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Support\System\Warehouses\{InventoryOperationTemplate};
use Illuminate\Validation\{Rule};

final class PreviewInventoryOperationRequest extends CompanyFormRequest {

    private const FILE_EXTENSIONS = ["xlsx", "xls", "csv"];

    public static function fileValidationForClient(): array {

        return [
            "accept" => implode(",", array_map(fn(string $extension): string => ".".$extension, self::FILE_EXTENSIONS)),
            "maxSizeKb" => Numbers::maxFileSizeKb(),
            "maxSizeMessage" => self::fileMessages()["file.max"],
        ];

    }

    public function rules(): array {

        return [
            "warehouse_id" => ["required", "integer"],
            "operation_code" => ["required", "string", Rule::in(InventoryOperationTemplate::codes())],
            "file" => ["required", "file", "mimes:".implode(",", self::FILE_EXTENSIONS), "max:".$this->numericMaxFileSizeKb()],
        ];

    }

    public function messages(): array {

        return self::fileMessages() + parent::messages();

    }

    private static function fileMessages(): array {

        return [
            "file.mimes" => "Usa un archivo Excel o CSV.",
            "file.max" => "El archivo supera el tamaño permitido.",
        ];

    }

}
