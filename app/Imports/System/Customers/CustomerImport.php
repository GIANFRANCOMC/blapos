<?php

declare(strict_types=1);

namespace App\Imports\System\Customers;

use App\Http\Requests\System\Customers\Customers\{CustomerValidationRules};
use App\Models\System\General\{IdentityDocumentType};
use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy, CustomerService};
use Illuminate\Database\{QueryException};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\{Collection};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Concerns\{SkipsEmptyRows, ToCollection, WithEvents, WithHeadingRow};
use Maatwebsite\Excel\Events\{BeforeSheet};
use Maatwebsite\Excel\Imports\{HeadingRowFormatter};
use PhpOffice\PhpSpreadsheet\Cell\{DataType};
use PhpOffice\PhpSpreadsheet\Shared\{Date};

final class CustomerImport implements SkipsEmptyRows, ToCollection, WithEvents, WithHeadingRow {

    private int $importedCount = 0;

    public function __construct(private readonly int $userId) {
    }

    public function registerEvents(): array {

        return [BeforeSheet::class => function(BeforeSheet $event): void {

            $sheet = $event->sheet->getDelegate();
            $headings = $sheet->rangeToArray("A1:".$sheet->getHighestDataColumn()."1", null, false, false)[0];
            $column = array_search("fecha_de_nacimiento", HeadingRowFormatter::format($headings), true);
            if($column === false) return;

            for($row = 2, $last = $sheet->getHighestDataRow(); $row <= $last; $row++) {

                $cell = $sheet->getCellByColumnAndRow($column + 1, $row);
                $value = $cell->getValue();
                // Only real date-formatted spreadsheet cells are serial dates.
                // Bare CSV numbers and identity/contact columns retain validation.
                if(is_numeric($value) && Date::isDateTime($cell, $value)) {

                    $cell->setValueExplicit(Date::excelToDateTimeObject((float) $value)->format("Y-m-d"), DataType::TYPE_STRING);

                }

            }

        }];

    }

    public function collection(Collection $rows): void {

        if($rows->isEmpty()) {

            throw ValidationException::withMessages(["file" => ["El archivo no contiene clientes para importar."]]);

        }

        if($this->importedCount + $rows->count() > 500) {

            throw ValidationException::withMessages(["file" => ["El archivo puede contener como máximo 500 clientes."]]);

        }

        DB::transaction(function() use ($rows) {

            $birthdatePolicy = CustomerBirthdatePolicy::current();

            // The file is bounded to 500 rows. Read constraints once, in this tenant,
            // and keep active document masters stable until the file commits.
            $documentTypes = IdentityDocumentType::query()
                ->where("status", "active")
                ->sharedLock()
                ->get(["id", "code", "min_length", "max_length", "status"])
                ->keyBy(fn($type) => strtolower((string) $type->code));
            $normalized = $rows->map(function($row) use ($documentTypes): array {

                $values = $row->toArray();
                $code = strtolower(trim((string) ($values["tipo_de_documento"] ?? "")));

                return $this->normalizeRow($values, $documentTypes->get($code));

            });
            $documents = new CustomerImportDocumentSet($normalized->all());
            $typesById = $documentTypes->keyBy("id");

            foreach($normalized as $index => $data) {

                $rowNumber = $index + 2;
                $documentTypeId = (int) ($data["identity_document_type_id"] ?? 0);
                $validator = Validator::make($data, CustomerValidationRules::forImport($typesById->get($documentTypeId), $documents->rule($documentTypeId), $birthdatePolicy));

                if($validator->fails()) {

                    $messages = [];

                    foreach($validator->errors()->toArray() as $field => $errors) {

                        $messages[] = "Fila {$rowNumber}, {$field}: {$errors[0]}";

                    }

                    throw ValidationException::withMessages(["file" => $messages]);

                }

                try {

                    // Keep per-model events, timestamps and the normal creation contract.
                    CustomerService::create($data, $this->userId);

                }catch(QueryException $exception) {

                    // A concurrent insertion can win after the bounded duplicate read.
                    // The unique SQL constraint remains authoritative and the file rolls back.
                    if((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), "customers_identity_document_unique")) {

                        throw ValidationException::withMessages(["file" => ["Fila {$rowNumber}, document_number: El campo número de documento ya está en uso."]]);

                    }
                    throw $exception;

                }
                $documents->remember($documentTypeId, $data["document_number"]);

                $this->importedCount++;

            }

        });

    }

    public function importedCount(): int {

        return $this->importedCount;

    }

    private function normalizeRow(array $values, ?IdentityDocumentType $documentType): array {

        return [
            "identity_document_type_id" => $documentType === null ? null : (int) $documentType->id,
            "document_number" => trim((string) ($values["numero_de_documento"] ?? "")),
            "name" => trim((string) ($values["nombre"] ?? "")),
            "email" => $this->optionalText($values["correo_electronico"] ?? null),
            "phone_number" => $this->optionalText($values["celular"] ?? null),
            "gender" => $this->optionalText($values["genero"] ?? null),
            "birthdate" => $this->optionalText($values["fecha_de_nacimiento"] ?? null),
            "emergency_contact_name" => $this->optionalText($values["contacto_de_emergencia"] ?? null),
            "emergency_contact_phone" => $this->optionalText($values["celular_de_emergencia"] ?? null),
            "medical_notes" => $this->optionalText($values["observaciones_medicas"] ?? null),
            "status" => strtolower($this->optionalText($values["estado"] ?? null) ?? "active"),
        ];

    }

    private function optionalText(mixed $value): ?string {

        $text = trim((string) ($value ?? ""));

        return $text === "" ? null : $text;

    }

}
