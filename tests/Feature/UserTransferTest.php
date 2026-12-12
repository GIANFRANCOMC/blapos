<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exports\System\Organizations\{UserImportTemplateExport, UserListExport};
use App\Imports\System\Organizations\{UserImport};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Organizations\Users\{UserService};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Concerns\{FromArray, WithHeadings};
use Maatwebsite\Excel\Facades\{Excel};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class UserTransferTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();

    }

    public function test_import_is_atomic_and_creates_inactive_accounts_without_exposing_passwords(): void {

        $documentType = DB::table("identity_document_types")->where("code", "dni")->first(["code", "min_length"]);
        $role = DB::table("roles")->where("status", "active")->first(["name"]);
        $this->assertNotNull($documentType);
        $this->assertNotNull($role);

        $documentNumber = str_repeat("7", (int) $documentType->min_length);
        $row = [
            "perfil" => $role->name,
            "tipo_de_documento" => $documentType->code,
            "numero_de_documento" => $documentNumber,
            "nombre" => "Colaborador importado",
            "correo_electronico" => "importado@example.test",
        ];

        $actorId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");

        try {

            (new UserImport($actorId))->collection(collect([collect($row), collect($row)]));
            $this->fail("La carga duplicada debe rechazarse.");

        }catch(ValidationException $exception) {

            $this->assertStringContainsString("Fila 3", $exception->errors()["file"][0]);

        }

        $this->assertFalse(User::query()->where("email", "importado@example.test")->exists());

        $import = new UserImport($actorId);
        $import->collection(collect([collect($row)]));

        $user = User::query()->where("email", "importado@example.test")->firstOrFail();
        $this->assertSame(1, $import->importedCount());
        $this->assertSame("inactive", $user->status);
        $this->assertSame("inherit", $user->branch_scope_mode);
        $this->assertTrue(Hash::info($user->getRawOriginal("password"))["algoName"] !== "unknown");

        $export = new UserListExport(["filter_by" => "name", "word" => "Colaborador importado"]);
        $this->assertSame($documentNumber, $export->map($export->query()->firstOrFail())[2]);
        $this->assertNotContains("Contraseña", $export->headings());

    }

    public function test_excel_template_headings_are_read_by_the_real_importer(): void {

        $role = DB::table("roles")->where("status", "active")->first(["name"]);
        $this->assertNotNull($role);

        $sheet = new class($role->name) implements FromArray, WithHeadings {

            public function __construct(private readonly string $roleName) {
            }

            public function headings(): array {

                return (new UserImportTemplateExport())->headings();

            }

            public function array(): array {

                return [[$this->roleName, "dni", "87654321", "Colaborador Excel", "excel@example.test", null, null, null]];

            }

        };

        Storage::fake("local");
        Storage::disk("local")->put("colaboradores.xlsx", Excel::raw($sheet, \Maatwebsite\Excel\Excel::XLSX));

        $actorId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");
        $import = new UserImport($actorId);

        Excel::import($import, Storage::disk("local")->path("colaboradores.xlsx"));

        $this->assertSame(1, $import->importedCount());
        $this->assertSame("inactive", User::query()->where("email", "excel@example.test")->value("status"));

    }

    public function test_individual_resource_limits_cannot_be_widened_when_assigning_a_profile(): void {

        $role = Role::create(["slug" => "delegate-users", "name" => "Colaboradores del equipo", "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail()->replicate();
        $actor->fill([
            "role_id" => $role->id,
            "email" => "delegado@example.test",
            "document_number" => "70000238",
            "cash_register_scope_mode" => "restricted",
            "warehouse_scope_mode" => "restricted",
        ])->save();

        $cashRegisterId = (int) DB::table("cash_registers")->value("id");
        $warehouseId = (int) DB::table("warehouses")->value("id");
        $actor->cashRegisters()->attach($cashRegisterId, ["status" => "active"]);
        $actor->warehouses()->attach($warehouseId, ["status" => "active"]);

        $data = [
            "role_id" => $role->id,
            "identity_document_type_id" => $actor->identity_document_type_id,
            "document_number" => "70000239",
            "name" => "Nuevo colaborador",
            "email" => "alta-acotada@example.test",
            "password" => "password",
            "cash_register_scope_mode" => "restricted",
            "cash_register_ids" => [$cashRegisterId],
            "warehouse_scope_mode" => "restricted",
            "warehouse_ids" => [$warehouseId],
        ];

        foreach(["cash_register", "warehouse"] as $scope) {
            try {
                UserService::create(array_replace($data, ["{$scope}_scope_mode" => "inherit", "{$scope}_ids" => []]), $actor->id);
                $this->fail("La selección vacía no puede ampliar el alcance del colaborador.");
            }catch(AuthorizationException $exception) {
                $this->assertStringContainsString("tus recursos permitidos", $exception->getMessage());
            }
            $this->assertDatabaseMissing("users", ["email" => $data["email"]]);
        }

        $user = UserService::create($data, $actor->id);

        $this->assertSame([$cashRegisterId], $user->cashRegisters->modelKeys());
        $this->assertSame([$warehouseId], $user->warehouses->modelKeys());

    }

}
