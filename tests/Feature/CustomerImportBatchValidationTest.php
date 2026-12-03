<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Imports\System\Customers\{CustomerImport};
use App\Models\System\Customers\{Customer};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Event};
use Illuminate\Validation\{ValidationException};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerImportBatchValidationTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private int $actorId;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::connection()->selectOne("SELECT DATABASE() AS current_database")->current_database);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actorId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");

    }

    public function test_full_allowed_batch_keeps_model_events_and_audit_fields_with_bounded_validation_reads(): void {

        DB::table("identity_document_types")->insert([
            "code" => "batch-qa", "name" => "Documento QA", "min_length" => 8,
            "max_length" => 8, "status" => "active", "created_by" => $this->actorId,
        ]);
        $rows = collect();
        for($index = 0; $index < 500; $index++) {

            $rows->push(collect([
                "tipo_de_documento" => $index % 2 === 0 ? "dni" : "batch-qa",
                "numero_de_documento" => sprintf("%08d", 100000 + intdiv($index, 2)),
                "nombre" => "Lote Ágata 李 ".$index,
                "celular" => "000123456",
                "estado" => "active",
            ]));

        }
        $events = 0;
        Event::listen("eloquent.created: ".Customer::class, function() use (&$events): void { $events++; });
        $reads = [];
        DB::listen(function($query) use (&$reads): void {

            if(preg_match('/^select\b/i', ltrim($query->sql)) && preg_match('/\b(customers|identity_document_types)\b/', $query->sql)) $reads[] = $query->sql;

        });
        $import = new CustomerImport($this->actorId);
        $import->collection($rows);
        $this->assertSame(500, $import->importedCount());
        $this->assertSame(500, $events, "El lote mantiene los eventos Eloquent de cada alta.");
        $this->assertLessThanOrEqual(4, count($reads), "No consulta maestros o duplicados por cada fila.");
        $customer = Customer::query()->where("document_number", "00100000")->orderBy("id")->firstOrFail();
        $this->assertSame("Lote Ágata 李 0", $customer->name);
        $this->assertSame("000123456", $customer->phone_number);
        $this->assertNull($customer->gender);
        $this->assertSame($this->actorId, $customer->created_by);
        $this->assertNotNull($customer->created_at);
        $this->assertNotNull($customer->updated_at);
        $this->assertSame(2, Customer::query()->where("document_number", "00100000")->count(), "El mismo documento en tipos distintos es válido.");

    }

    public function test_preloaded_validation_preserves_row_errors_and_atomicity(): void {

        $existingType = (int) DB::table("identity_document_types")->where("code", "dni")->value("id");
        Customer::query()->create([
            "identity_document_type_id" => $existingType, "document_number" => "00200000",
            "name" => "Cliente anterior", "status" => "active", "created_by" => $this->actorId,
        ]);
        DB::table("identity_document_types")->insert([
            "code" => "inactive-qa", "name" => "No disponible", "min_length" => 8,
            "max_length" => 8, "status" => "inactive", "created_by" => $this->actorId,
        ]);
        $valid = ["tipo_de_documento" => "dni", "numero_de_documento" => "00200001", "nombre" => "Transitorio", "estado" => "active"];
        $cases = [
            "existing" => ["numero_de_documento", "00200000", "número de documento ya está en uso"],
            "file_duplicate" => ["numero_de_documento", "00200001", "número de documento ya está en uso"],
            "short" => ["numero_de_documento", "1234567", "debe tener al menos 8 caracteres"],
            "long" => ["numero_de_documento", "123456789", "no debe exceder 8 caracteres"],
            "letters" => ["numero_de_documento", "1234567A", "debe contener solo números"],
            "inactive" => ["tipo_de_documento", "inactive-qa", "identity_document_type_id"],
        ];
        foreach($cases as [$field, $value, $message]) {

            $second = array_merge($valid, ["numero_de_documento" => "00200002", $field => $value]);
            try {

                (new CustomerImport($this->actorId))->collection(collect([collect($valid), collect($second)]));
                $this->fail("Debe rechazar el archivo completo.");

            }catch(ValidationException $exception) {

                $this->assertStringContainsString("Fila 3", $exception->errors()["file"][0]);
                $this->assertStringContainsString($message, $exception->errors()["file"][0]);

            }
            $this->assertDatabaseMissing("customers", ["document_number" => "00200001"]);
            $this->assertDatabaseMissing("customers", ["document_number" => "00200002"]);
            $this->assertDatabaseHas("customers", ["document_number" => "00200000", "name" => "Cliente anterior"]);

        }

    }

    public function test_unique_constraint_failure_after_duplicate_preload_returns_row_error_and_rolls_back(): void {

        // Inject a competing identity after validation, at the real model insertion
        // boundary. This exercises the SQL constraint instead of faking the importer.
        $injected = false;
        Event::listen("eloquent.creating: ".Customer::class, function(Customer $customer) use (&$injected): void {

            if($injected || $customer->document_number !== "00300002") return;
            $injected = true;
            DB::table("customers")->insert([
                "identity_document_type_id" => $customer->identity_document_type_id,
                "document_number" => $customer->document_number,
                "name" => "Identidad ocupada después de validar", "status" => "active",
                "created_by" => $this->actorId,
            ]);

        });
        $rows = collect([
            collect(["tipo_de_documento" => "dni", "numero_de_documento" => "00300001", "nombre" => "Primera fila", "estado" => "active"]),
            collect(["tipo_de_documento" => "dni", "numero_de_documento" => "00300002", "nombre" => "Fila en conflicto", "estado" => "active"]),
        ]);
        try {

            (new CustomerImport($this->actorId))->collection($rows);
            $this->fail("El índice único debe rechazar el alta en conflicto.");

        }catch(ValidationException $exception) {

            $this->assertSame(["Fila 3, document_number: El campo número de documento ya está en uso."], $exception->errors()["file"]);

        }
        $this->assertTrue($injected);
        $this->assertDatabaseMissing("customers", ["document_number" => "00300001"]);
        $this->assertDatabaseMissing("customers", ["document_number" => "00300002"]);

    }

}
