<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerValidationMessagesTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $documentType;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->documentType = (int) DB::table("identity_document_types")->where("code", "dni")->value("id");
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);

    }

    protected function tearDown(): void {

        app(TenantContext::class)->set(null);
        parent::tearDown();

    }

    public function test_required_messages_identify_each_customer_field_without_writing(): void {

        $before = Customer::query()->count();
        $this->postJson(route("customers.store"), [])->assertUnprocessable()
            ->assertJsonPath("errors.identity_document_type_id.0", "Selecciona el tipo de documento.")
            ->assertJsonPath("errors.document_number.0", "Ingresa el número de documento.")
            ->assertJsonPath("errors.name.0", "Ingresa el nombre del cliente.")
            ->assertJsonPath("errors.status.0", "Selecciona el estado del cliente.");
        $this->assertSame($before, Customer::query()->count());

    }

    public function test_optional_field_errors_explain_format_limits_and_the_emergency_pair(): void {

        $payload = $this->payload() + [
            "email" => "correo-invalido", "phone_number" => str_repeat("1", 16),
            "gender" => "unknown", "birthdate" => "not-a-date", "emergency_contact_phone" => "900111222",
            "medical_notes" => str_repeat("a", 5001),
        ];
        $this->postJson(route("customers.store"), $payload)->assertUnprocessable()
            ->assertJsonPath("errors.email.0", "Ingresa un correo válido, por ejemplo nombre@dominio.com.")
            ->assertJsonPath("errors.phone_number.0", "El celular debe tener como máximo 15 caracteres.")
            ->assertJsonPath("errors.gender.0", "Selecciona un género disponible o deja el campo sin seleccionar.")
            ->assertJsonPath("errors.birthdate.0", "Ingresa una fecha de nacimiento válida.")
            ->assertJsonPath("errors.emergency_contact_name.0", "Ingresa el nombre del contacto de emergencia o borra su celular.")
            ->assertJsonPath("errors.medical_notes.0", "Las observaciones médicas deben tener como máximo 5000 caracteres.");
        $this->assertDatabaseMissing("customers", ["document_number" => $payload["document_number"]]);
        $this->postJson(route("customers.store"), $this->payload() + ["emergency_contact_name" => "Persona de contacto"])->assertUnprocessable()
            ->assertJsonPath("errors.emergency_contact_phone.0", "Ingresa el celular del contacto de emergencia o borra su nombre.");

    }

    public function test_update_uses_the_same_messages_and_keeps_its_own_document_available(): void {

        $customer = Customer::query()->create($this->payload());
        $this->patchJson(route("customers.update", $customer->id), array_replace($this->payload(), ["name" => "", "status" => "unknown"]))
            ->assertUnprocessable()
            ->assertJsonPath("errors.name.0", "Ingresa el nombre del cliente.")
            ->assertJsonPath("errors.status.0", "Selecciona Activo o Inactivo como estado del cliente.");
        $this->assertSame("Cliente de mensajes", $customer->fresh()->name);
        $this->patchJson(route("customers.update", $customer->id), $this->payload())->assertOk();
        $this->assertSame("00776611", $customer->fresh()->document_number);

    }

    public function test_document_constraints_keep_human_labels_and_reject_duplicates_or_unavailable_types(): void {

        $this->postJson(route("customers.store"), array_replace($this->payload(), ["document_number" => "1234567"]))
            ->assertUnprocessable()->assertJsonPath("errors.document_number.0", "El campo número de documento debe tener al menos 8 caracteres.");
        $this->postJson(route("customers.store"), array_replace($this->payload(), ["document_number" => "1234567A"]))
            ->assertUnprocessable()->assertJsonPath("errors.document_number.0", "El campo número de documento debe contener solo números.");
        Customer::query()->create($this->payload());
        $this->postJson(route("customers.store"), $this->payload())->assertUnprocessable()
            ->assertJsonPath("errors.document_number.0", "El campo número de documento ya está en uso.");
        $this->postJson(route("customers.store"), array_replace($this->payload(), ["identity_document_type_id" => 999999]))
            ->assertUnprocessable()->assertJsonPath("errors.identity_document_type_id.0", "Selecciona un tipo de documento disponible.");

    }

    public function test_module_permissions_are_checked_before_returning_validation_details(): void {

        $role = (int) $this->actor->role_id;
        DB::table("roles")->where("id", $role)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->update(["actions" => '["view"]']);
        RolePermissionService::clearRoleCache($role);
        CompanySectionService::clearTenantCache();
        $this->postJson(route("customers.store"), [])->assertForbidden()->assertJsonMissingPath("errors.name");
        $this->patchJson(route("customers.update", 1), [])->assertForbidden()->assertJsonMissingPath("errors.name");

    }

    private function payload(): array {

        return ["identity_document_type_id" => $this->documentType, "document_number" => "00776611",
            "name" => "Cliente de mensajes", "status" => "active", "created_by" => $this->actor->id];

    }

}
