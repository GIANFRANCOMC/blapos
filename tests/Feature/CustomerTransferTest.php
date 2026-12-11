<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exports\System\Customers\{CustomerImportTemplateExport, CustomerListExport};
use App\Imports\System\Customers\{CustomerImport};
use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Http\{UploadedFile};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\Facades\{Storage};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Concerns\{FromArray, WithHeadings};
use Maatwebsite\Excel\Facades\{Excel};
use PhpOffice\PhpSpreadsheet\{IOFactory, Spreadsheet};
use PhpOffice\PhpSpreadsheet\Cell\{DataType};
use PhpOffice\PhpSpreadsheet\Shared\{Date};
use PhpOffice\PhpSpreadsheet\Writer\{Xls, Xlsx};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerTransferTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::connection()->selectOne("select database() as current_database")->current_database);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);

    }

    protected function tearDown(): void {

        app(TenantContext::class)->set(null);
        parent::tearDown();

    }

    public function test_import_is_atomic_and_export_reuses_customer_filters(): void {

        $documentType = DB::table("identity_document_types")
            ->where("status", "active")
            ->first(["id", "code", "min_length"]);

        $this->assertNotNull($documentType);

        $documentNumber = str_repeat("7", max(1, (int) $documentType->min_length));
        $row = [
            "tipo_de_documento" => $documentType->code,
            "numero_de_documento" => $documentNumber,
            "nombre" => "Cliente de prueba Excel",
            "correo_electronico" => "cliente@example.test",
            "estado" => "active",
        ];

        $userId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");

        try {

            (new CustomerImport($userId))->collection(collect([collect($row), collect($row)]));
            $this->fail("La carga duplicada debe rechazarse.");

        }catch(ValidationException $exception) {

            $this->assertStringContainsString("Fila 3", $exception->errors()["file"][0]);

        }

        $this->assertFalse(Customer::query()->where("document_number", $documentNumber)->exists());

        $import = new CustomerImport($userId);
        $import->collection(collect([collect($row)]));

        $this->assertSame(1, $import->importedCount());

        $export = new CustomerListExport(["filter_by" => "name", "word" => "Cliente de prueba Excel"]);
        $customer = $export->query()->firstOrFail();

        $this->assertSame($documentNumber, $export->map($customer)[1]);
        $this->assertCount(8, $export->headings());
        $this->assertCount(11, (new CustomerImportTemplateExport())->headings());
        $this->assertSame("import", RolePermissionService::actionForRoute("customers.import.template", "GET"));
        $this->assertSame("export", RolePermissionService::actionForRoute("customers.export.store", "POST"));

    }

    public function test_excel_template_headings_are_read_by_the_real_importer(): void {

        $documentType = DB::table("identity_document_types")
            ->where("status", "active")
            ->first(["code", "min_length"]);

        $this->assertNotNull($documentType);

        $documentNumber = str_repeat("8", max(1, (int) $documentType->min_length));
        $sheet = new class($documentType->code, $documentNumber) implements FromArray, WithHeadings {

            public function __construct(private readonly string $typeCode, private readonly string $documentNumber) {
            }

            public function headings(): array {

                return (new CustomerImportTemplateExport())->headings();

            }

            public function array(): array {

                return [[$this->typeCode, $this->documentNumber, "Cliente desde XLSX", null, null, null, null, null, null, null, "active"]];

            }

        };

        Storage::fake("local");
        Storage::disk("local")->put("clientes.xlsx", Excel::raw($sheet, \Maatwebsite\Excel\Excel::XLSX));

        $userId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");
        $import = new CustomerImport($userId);

        Excel::import($import, Storage::disk("local")->path("clientes.xlsx"));

        $this->assertSame(1, $import->importedCount());
        $this->assertSame("Cliente desde XLSX", Customer::query()->where("document_number", $documentNumber)->value("name"));

    }

    public function test_http_downloaded_template_can_be_completed_uploaded_and_read_from_database(): void {

        $template = $this->download("customers.import.template", [], "plantilla_clientes.xlsx");
        $book = IOFactory::load($template);
        $sheet = $book->getActiveSheet();
        $this->assertSame("Plantilla de clientes", $sheet->getTitle());
        $this->assertSame((new CustomerImportTemplateExport())->headings(), $sheet->rangeToArray("A1:K1")[0]);
        $this->assertSame("@", $sheet->getStyle("B2")->getNumberFormat()->getFormatCode());
        $rows = [
            ["dni", "00000101", "Ágata Ñandú 李 😀", "agata@example.test", "000999111", "female", "1994-04-15", "Contacto sintético", "000998877", "Observación sintética", "active"],
            ["dni", "00000102", "Cliente sin género", null, null, null, null, null, null, null, "inactive"],
        ];
        foreach($rows as $index => $values) foreach($values as $column => $value) {
            $sheet->getCellByColumnAndRow($column + 1, $index + 2)->setValueExplicit($value ?? "", DataType::TYPE_STRING);
        }
        $path = $this->artifact("clientes_desde_plantilla.xlsx");
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->upload($path)->assertOk()->assertJsonPath("bool", true)->assertJsonPath("data.imported", 2);
        $customer = Customer::query()->where("document_number", "00000101")->firstOrFail();
        $this->assertSame("Ágata Ñandú 李 😀", $customer->name);
        $this->assertSame("000999111", $customer->phone_number);
        $this->assertSame("female", $customer->gender);
        $this->assertSame("1994-04-15", $customer->birthdate);
        $this->assertSame("Contacto sintético", $customer->emergency_contact_name);
        $this->assertSame("000998877", $customer->emergency_contact_phone);
        $this->assertSame("Observación sintética", $customer->medical_notes);
        $this->assertSame($this->actor->id, $customer->created_by);
        $unselected = Customer::query()->where("document_number", "00000102")->firstOrFail();
        foreach(["gender", "birthdate", "email", "phone_number", "medical_notes", "emergency_contact_name", "emergency_contact_phone"] as $field) $this->assertNull($unselected->$field);
        $this->assertSame("inactive", $unselected->status);
        $this->getJson(route("customers.list", ["pagination" => "cursor", "filter_by" => "name", "word" => "Ágata Ñandú"]))->assertOk()->assertJsonPath("data.0.document_number", "00000101");
        $before = Customer::query()->count();
        $this->upload($path)->assertUnprocessable()->assertJsonValidationErrors("file");
        $this->assertSame($before, Customer::query()->count(), "Reimportar no duplica los clientes existentes.");

    }

    public function test_http_csv_upload_preserves_utf8_documents_and_optional_gender(): void {

        $path = $this->csv("clientes_utf8.csv", [
            ["dni", "00000111", "CSV Ñandú 百分", "csv@example.test", "000123456", null, "2000-02-29", null, null, null, "active"],
            ["dni", "00000112", "CSV selección explícita", null, null, "other", null, null, null, null, "inactive"],
        ]);
        $this->upload($path)->assertOk()->assertJsonPath("data.imported", 2);
        $this->assertDatabaseHas("customers", ["document_number" => "00000111", "name" => "CSV Ñandú 百分", "phone_number" => "000123456", "gender" => null, "birthdate" => "2000-02-29"]);
        $this->assertDatabaseHas("customers", ["document_number" => "00000112", "gender" => "other", "status" => "inactive"]);

    }

    public function test_http_template_accepts_a_real_excel_date_cell(): void {

        $book = IOFactory::load($this->download("customers.import.template", [], "plantilla_fecha_excel.xlsx"));
        $sheet = $book->getActiveSheet();
        foreach(["dni", "00000121", "Fecha Excel real", null, null, null, null, null, null, null, "active"] as $column => $value) {
            $sheet->getCellByColumnAndRow($column + 1, 2)->setValueExplicit($value ?? "", DataType::TYPE_STRING);
        }
        $sheet->getCell("G2")->setValueExplicit(Date::PHPToExcel(new \DateTimeImmutable("1994-04-15")), DataType::TYPE_NUMERIC);
        $this->assertSame("yyyy-mm-dd", $sheet->getStyle("G2")->getNumberFormat()->getFormatCode());
        $path = $this->artifact("clientes_fecha_excel.xlsx");
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->upload($path)->assertOk()->assertJsonPath("data.imported", 1);
        $this->assertDatabaseHas("customers", ["document_number" => "00000121", "birthdate" => "1994-04-15"]);

    }

    public function test_import_restores_reader_settings_after_success_and_validation_failure(): void {

        $original = config("excel.imports.read_only", true);
        try {

            foreach([true, false] as $index => $readOnly) {

                config(["excel.imports.read_only" => $readOnly]);
                $row = ["dni", "0000013".$index, "Configuración temporal ".$index, null, null, null, null, null, null, null, "active"];
                $this->upload($this->csv("clientes_config_{$index}.csv", [$row]))->assertOk()->assertJsonPath("data.imported", 1);
                $this->assertSame($readOnly, config("excel.imports.read_only"));
                $row[1] = "0000014".$index;
                $row[5] = "invalid";
                $this->upload($this->csv("clientes_config_invalid_{$index}.csv", [$row]))->assertUnprocessable()->assertJsonValidationErrors("file");
                $this->assertSame($readOnly, config("excel.imports.read_only"));
                $this->assertDatabaseMissing("customers", ["document_number" => $row[1]]);

            }

        }finally {

            config(["excel.imports.read_only" => $original]);

        }

    }

    public function test_http_invalid_files_reject_the_entire_batch_and_return_row_errors(): void {

        $valid = ["dni", "00000201", "Fila válida transitoria", null, null, null, null, null, null, null, "active"];
        foreach(["duplicate" => [1, "00000201"], "gender" => [5, "unknown"], "birthdate" => [6, "not-a-date"], "csv_serial" => [6, "34439"], "email" => [3, "invalid-email"], "document_type" => [0, "missing-type"], "name" => [2, ""]] as $case => [$column, $invalid]) {
            $second = $valid;
            $second[1] = "00000202";
            $second[$column] = $invalid;
            $before = Customer::query()->count();
            $response = $this->upload($this->csv("clientes_invalidos_{$case}.csv", [$valid, $second]));
            $response->assertUnprocessable()->assertJsonValidationErrors("file");
            $this->assertStringContainsString("Fila 3", $response->json("errors.file.0"));
            $this->assertSame($before, Customer::query()->count(), $case." no deja filas parciales");
            $this->assertDatabaseMissing("customers", ["document_number" => "00000201"]);
        }
        $this->upload($this->csv("clientes_vacio.csv", []))->assertUnprocessable()->assertJsonValidationErrors("file");
        $this->post(route("customers.import"), [], ["Accept" => "application/json"])->assertUnprocessable()->assertJsonValidationErrors("file");
        $invalidFile = $this->artifact("clientes_no_admitidos.txt");
        file_put_contents($invalidFile, "Esto no es un libro ni un CSV de clientes.");
        $this->upload($invalidFile)->assertUnprocessable()->assertJsonValidationErrors("file");
        $textWorkbook = $this->artifact("texto_renombrado.xlsx");
        file_put_contents($textWorkbook, "Esto tampoco es un libro Excel.");
        $this->upload($textWorkbook)->assertUnprocessable()->assertJsonValidationErrors("file");
        $binaryCsv = $this->artifact("binario_renombrado.csv");
        file_put_contents($binaryCsv, "\x89PNG\r\n\x1a\n".str_repeat("\0", 100));
        $this->upload($binaryCsv)->assertUnprocessable()->assertJsonValidationErrors("file");

    }

    public function test_http_import_accepts_500_rows_and_rejects_501_without_partial_writes(): void {

        $rows = [];
        for($index = 0; $index < 501; $index++) $rows[] = ["dni", (string) (72000000 + $index), "Límite funcional ".$index, null, null, null, null, null, null, null, "active"];
        $before = Customer::query()->count();
        $response = $this->upload($this->csv("clientes_501_rechazados.csv", $rows));
        $response->assertUnprocessable()->assertJsonValidationErrors("file");
        $this->assertStringContainsString("500", $response->json("errors.file.0"));
        $this->assertSame($before, Customer::query()->count());
        array_pop($rows);
        $this->upload($this->csv("clientes_500_permitidos.csv", $rows))->assertOk()->assertJsonPath("data.imported", 500);
        $this->assertSame($before + 500, Customer::query()->count());

    }

    public function test_http_real_xlsx_export_matches_all_filtered_rows_beyond_the_visible_cursor_page(): void {

        $rows = [];
        for($index = 0; $index < 13; $index++) $rows[] = ["dni", sprintf("%08d", 300 + $index), "Transfer Ñandú ".sprintf("%02d", $index), "transfer{$index}@example.test", "000123".sprintf("%03d", $index), $index === 0 ? "female" : null, $index === 0 ? "1994-04-15" : null, "Contacto privado", "999888777", "Nota que no se exporta", "active"];
        $rows[] = ["dni", "00000399", "Transfer Ñandú inactivo", null, null, null, null, null, null, null, "inactive"];
        $this->upload($this->csv("clientes_para_exportar.csv", $rows))->assertOk()->assertJsonPath("data.imported", 14);
        $filters = ["filter_by" => "name", "word" => "Transfer Ñandú", "status" => "active", "sort_by" => "name", "sort_direction" => "desc"];
        $this->getJson(route("customers.list", $filters + ["pagination" => "cursor"]))->assertOk()->assertJsonCount(10, "data")->assertJsonPath("has_next_page", true);
        $path = $this->export($filters, "clientes_filtrados.xlsx");
        $book = IOFactory::load($path);
        $sheet = $book->getActiveSheet();
        $this->assertSame("Clientes 1", $sheet->getTitle());
        $values = $sheet->toArray(null, true, false);
        $this->assertSame((new CustomerListExport())->headings(), array_shift($values));
        $expected = Customer::query()->where("name", "like", "%Transfer Ñandú%")
            ->where("status", "active")->orderByDesc("name")->orderByDesc("id")->pluck("document_number")->all();
        $this->assertCount(13, $values);
        $this->assertSame($expected, array_column($values, 1));
        $this->assertSame(DataType::TYPE_INLINE, $sheet->getCell("B2")->getDataType());
        $this->assertSame("000123012", $values[0][4]);
        $this->assertSame("Activo", $values[0][7]);
        $this->assertCount(8, $values[0]);
        $this->assertStringNotContainsString("Nota que no se exporta", json_encode($values, JSON_THROW_ON_ERROR));
        $book->disconnectWorksheets();
        foreach(["document_number" => "00000300", "email" => "transfer0@", "phone_number" => "000123000", "all" => "Ñand_"] as $field => $word) {
            $filters = ["filter_by" => $field, "word" => $word, "status" => "active", "sort_direction" => "asc"];
            $file = $this->export($filters, "clientes_filtro_{$field}.xlsx");
            $book = IOFactory::load($file);
            $values = $book->getActiveSheet()->toArray(null, true, false);
            array_shift($values);
            $expected = (new CustomerListExport($filters))->query()->pluck("customers.document_number")->all();
            $this->assertSame($expected, array_column($values, 1));
            $book->disconnectWorksheets();
        }
        $book = IOFactory::load($this->export(["filter_by" => "all", "word" => "ningún resultado sintético"], "clientes_sin_resultados.xlsx"));
        $this->assertSame([(new CustomerListExport())->headings()], $book->getActiveSheet()->toArray(null, true, false));
        $book->disconnectWorksheets();

    }

    public function test_http_import_and_export_permissions_are_independent_and_block_database_writes(): void {

        $file = $this->csv("clientes_permisos.csv", [["dni", "00000401", "Permiso sintético", null, null, null, null, null, null, null, "active"]]);
        $before = Customer::query()->count();
        $role = DB::table("roles")->insertGetId(["slug" => "customer-transfer-limited", "name" => "Transferencias limitadas", "is_full_access" => false, "status" => "active"]);
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => '["view"]', "status" => "active"]);
        $this->actor->update(["role_id" => $role]);
        $this->actingAs($this->actor->fresh());
        CompanySectionService::clearTenantCache();
        $this->upload($file)->assertForbidden();
        $this->getJson(route("customers.import.template"))->assertForbidden();
        $this->postJson(route("customers.export.store"))->assertForbidden();
        $this->assertSame($before, Customer::query()->count());
        DB::table("role_sub_sections")->where("role_id", $role)->update(["actions" => '["view","import"]']);
        RolePermissionService::clearRoleCache($role);
        $this->download("customers.import.template", [], "plantilla_permiso_importar.xlsx");
        $this->upload($file)->assertOk()->assertJsonPath("data.imported", 1);
        $this->postJson(route("customers.export.store"))->assertForbidden();
        DB::table("role_sub_sections")->where("role_id", $role)->update(["actions" => '["view","export"]']);
        RolePermissionService::clearRoleCache($role);
        $this->getJson(route("customers.import.template"))->assertForbidden();
        $this->upload($file)->assertForbidden();
        $this->export(["word" => "Permiso sintético"], "clientes_permiso_exportar.xlsx");
        $this->assertSame($before + 1, Customer::query()->count());

    }

    public function test_http_two_sheet_workbook_applies_the_500_row_limit_to_the_entire_file_atomically(): void {

        $book = new Spreadsheet();
        $sheets = [$book->getActiveSheet(), $book->createSheet()];
        $sheets[0]->setTitle("Clientes uno");
        $sheets[1]->setTitle("Clientes dos");
        foreach($sheets as $index => $sheet) {

            $sheet->fromArray((new CustomerImportTemplateExport())->headings());
            for($row = 0, $count = $index === 0 ? 250 : 251; $row < $count; $row++) {

                $document = (string) (76000000 + $index * 1000 + $row);
                foreach(["dni", $document, "Dos hojas ".$document, null, null, null, null, null, null, null, "active"] as $column => $value) {

                    $sheet->getCellByColumnAndRow($column + 1, $row + 2)->setValueExplicit($value ?? "", DataType::TYPE_STRING);

                }

            }

        }
        $before = Customer::query()->count();
        $path = $this->artifact("clientes_dos_hojas_501.xlsx");
        (new Xlsx($book))->save($path);
        $response = $this->upload($path)->assertUnprocessable()->assertJsonValidationErrors("file")->assertJsonMissingPath("data.imported");
        $this->assertStringContainsString("500", $response->json("errors.file.0"));
        $this->assertSame($before, Customer::query()->count(), "El rechazo de la segunda hoja también revierte la primera.");
        $this->assertDatabaseMissing("customers", ["document_number" => "76000000"]);
        $sheets[1]->removeRow(252);
        $path = $this->artifact("clientes_dos_hojas_500.xlsx");
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->upload($path)->assertOk()->assertJsonPath("data.imported", 500);
        $this->assertSame($before + 500, Customer::query()->count());

    }

    public function test_http_legacy_xls_upload_preserves_text_identifiers_and_excel_birthdate(): void {

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray((new CustomerImportTemplateExport())->headings());
        foreach(["dni", "00000501", "XLS Céline 百分", "xls@example.test", "000111222", null, null, null, null, null, "active"] as $column => $value) {

            $sheet->getCellByColumnAndRow($column + 1, 2)->setValueExplicit($value ?? "", DataType::TYPE_STRING);

        }
        $sheet->getCell("G2")->setValueExplicit(Date::PHPToExcel(new \DateTimeImmutable("2000-02-29")), DataType::TYPE_NUMERIC);
        $sheet->getStyle("G2")->getNumberFormat()->setFormatCode("yyyy-mm-dd");
        $path = $this->artifact("clientes_legacy.xls");
        (new Xls($book))->save($path);
        $book->disconnectWorksheets();
        $this->upload($path)->assertOk()->assertJsonPath("data.imported", 1);
        $this->assertDatabaseHas("customers", ["document_number" => "00000501", "name" => "XLS Céline 百分", "phone_number" => "000111222", "birthdate" => "2000-02-29", "gender" => null]);

    }

    private function artifact(string $name): string {

        $directory = storage_path("app/customers-transfer-qa");
        if(!is_dir($directory)) mkdir($directory, 0700, true);
        return $directory.DIRECTORY_SEPARATOR.$name;

    }

    private function csv(string $name, array $rows): string {

        $path = $this->artifact($name);
        $file = fopen($path, "wb");
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, (new CustomerImportTemplateExport())->headings());
        foreach($rows as $row) fputcsv($file, $row);
        fclose($file);
        return $path;

    }

    private function upload(string $path): \Illuminate\Testing\TestResponse {

        return $this->post(route("customers.import"), ["file" => new UploadedFile($path, basename($path), null, null, true)], ["Accept" => "application/json"]);

    }

    private function download(string $route, array $filters, string $name): string {

        $response = $this->get(route($route, $filters), ["Accept" => "application/json"])->assertOk();
        return $this->saveDownload($response, $name);

    }

    private function export(array $filters, string $name): string {

        $uuid = $this->postJson(route("customers.export.store"), $filters)->assertAccepted()->json("data.id");
        $this->postJson(route("customers.export.advance", $uuid))->assertOk()->assertJsonPath("data.status", "finalizing");
        $this->postJson(route("customers.export.advance", $uuid))->assertOk()->assertJsonPath("data.status", "ready");
        $response = $this->get(route("customers.export.download", $uuid))->assertOk();
        return $this->saveDownload($response, $name);

    }

    private function saveDownload(\Illuminate\Testing\TestResponse $response, string $name): string {

        $response->assertDownload();
        $path = $this->artifact($name);
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $this->assertFileExists($path);
        $this->assertGreaterThan(1000, filesize($path));
        return $path;

    }

}
