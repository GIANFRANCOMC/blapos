<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ImportCustomersRequest extends CompanyFormRequest {

    public function rules(): array {

        $file = $this->file("file");
        $csv = $file instanceof \Illuminate\Http\UploadedFile && strtolower($file->getClientOriginalExtension()) === "csv";

        return [
            "file" => ["required", "file", "extensions:xlsx,xls,csv", $csv ? "mimes:csv,txt" : "mimes:xlsx,xls", "max:".$this->numericMaxFileSizeKb()],
        ];

    }

    public function messages(): array {

        return array_merge(parent::messages(), [
            "file.file" => "Selecciona un archivo válido.",
            "file.mimes" => "Usa un archivo Excel o CSV.",
            "file.extensions" => "Usa un archivo Excel o CSV.",
            "file.max" => "El archivo supera el tamaño permitido.",
        ]);

    }

}
