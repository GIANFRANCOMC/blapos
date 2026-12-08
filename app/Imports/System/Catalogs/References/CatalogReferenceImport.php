<?php

declare(strict_types=1);

namespace App\Imports\System\Catalogs\References;

use App\Http\Requests\System\Catalogs\{ImportCatalogReferencesRequest};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Services\System\Base\{InternalCodeService};
use App\Services\System\Catalogs\Brands\{BrandService};
use App\Services\System\Catalogs\Categories\{CategoryService};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Collection;
use Illuminate\Validation\{Rule, ValidationException};
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\{SkipsEmptyRows, ToCollection, WithHeadingRow};

final class CatalogReferenceImport implements SkipsEmptyRows, ToCollection, WithHeadingRow {

    private int $importedCount = 0;

    public function __construct(
        private readonly string $type,
        private readonly int $userId
    ) {

        if(!in_array($type, ["brands", "categories"], true)) {

            throw new InvalidArgumentException("Tipo de catálogo no válido.");

        }

    }

    public function collection(Collection $rows): void {

        if($rows->isEmpty() || $rows->count() > ImportCatalogReferencesRequest::MAX_ROWS) {
            $maxRows = ImportCatalogReferencesRequest::MAX_ROWS;

            throw ValidationException::withMessages([
                "file" => ["El archivo debe contener entre 1 y {$maxRows} registros."],
            ]);

        }

        DB::transaction(function() use ($rows) {

            foreach($rows as $index => $row) {

                $rowNumber = $index + 2;
                $data = $this->normalizeRow($row->toArray());
                $validator = Validator::make($data, $this->rules(), CatalogReferenceValidation::messages($this->entity(), forImport: true));

                if($validator->fails()) {

                    $messages = [];

                    foreach($validator->errors()->toArray() as $field => $errors) {

                        $messages[] = "Fila {$rowNumber}, {$this->fieldLabel($field)}: {$errors[0]}";

                    }

                    throw ValidationException::withMessages(["file" => $messages]);

                }

                if($this->type === "brands") {

                    BrandService::create($data, $this->userId);

                }else {

                    CategoryService::create($data, $this->userId);

                }

                $this->importedCount++;

            }

        });

    }

    public function importedCount(): int {

        return $this->importedCount;

    }

    private function normalizeRow(array $row): array {

        $code = (string) ($row["codigo_interno"] ?? "");
        $base = [
            "internal_code" => $code,
            "name" => trim((string) ($row["nombre"] ?? "")),
            "description" => $this->optionalString($row["descripcion"] ?? null),
            "status" => $this->normalizeStatus($row["estado"] ?? null),
        ];

        if($this->type === "brands") {

            return $base + [
                "website_url" => $this->optionalString($row["sitio_oficial"] ?? null),
            ];

        }

        return $base;

    }

    private function rules(): array {

        $table = $this->type;

        $entity = $this->entity();
        $rules = CatalogReferenceValidation::rules($entity, forImport: true);
        $rules["internal_code"] = ["bail", ...$rules["internal_code"], InternalCodeService::prefixRule($entity), Rule::unique($table, "internal_code")];
        $rules["name"][] = Rule::unique($table, "name");

        return $rules;

    }

    private function entity(): string {
        return $this->type === "brands" ? "brand" : "category";
    }

    private function optionalString(mixed $value): ?string {

        $text = trim((string) ($value ?? ""));

        return $text === "" ? null : $text;

    }

    private function normalizeStatus(mixed $value): string {

        $status = mb_strtolower(trim((string) ($value ?? "")));

        return match ($status) {
            "", "activo", "activa", "active" => "active",
            "inactivo", "inactiva", "inactive" => "inactive",
            default => $status,
        };

    }

    private function fieldLabel(string $field): string {

        return [
            "internal_code" => "código interno",
            "name" => "nombre",
            "description" => "descripción",
            "status" => "estado",
            "website_url" => "sitio oficial",
        ][$field] ?? $field;

    }

}
