<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Http\Requests\System\Customers\Customers\{CustomerValidationDefinition, CustomerValidationMessages, CustomerValidationRules};
use App\Imports\System\Customers\{CustomerImport};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy, CustomerConfigService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use App\Services\System\Sales\{SaleConfigService};
use App\Services\System\Tenancy\{TenantContext};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerValidationContractTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $documentType;
    private int $sequence = 660000;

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
        CompanySettingService::clearCache();
        $this->freeze("2026-12-02 12:00:00");

    }

    protected function tearDown(): void {

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        CompanySettingService::clearCache();
        app(TenantContext::class)->set(null);
        parent::tearDown();

    }

    public function test_public_contract_is_safe_and_matches_editor_import_and_quick_form_constraints(): void {

        $policy = CustomerBirthdatePolicy::current();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $contract = CustomerValidationDefinition::forClient($policy);
        $this->assertSame([], DB::getQueryLog(), "Serializar las restricciones no consulta por campo.");
        DB::disableQueryLog();
        $this->assertSame(1, $contract["version"]);
        $this->assertCount(11, $contract["fields"]);
        $this->assertSame(array_keys(CustomerValidationDefinition::rules($policy)), array_keys($contract["fields"]));
        $allowed = ["required", "nullable", "type", "format", "maxLength", "lengthUnit", "allowedValues", "requiredWith", "maxDate", "lengthSource", "messages"];
        foreach($contract["fields"] as $field => $definition) {

            $this->assertSame([], array_diff(array_keys($definition), $allowed));
            $this->assertIsBool($definition["required"]);
            $this->assertIsBool($definition["nullable"]);
            if($definition["type"] === "string") $this->assertSame("codePoint", $definition["lengthUnit"]);

        }
        $fields = $contract["fields"];
        $this->assertSame([100, 100, 15, 255, 50, 5000], array_map(fn($field) => $fields[$field]["maxLength"], ["name", "email", "phone_number", "emergency_contact_name", "emergency_contact_phone", "medical_notes"]));
        $this->assertSame("integer", $fields["identity_document_type_id"]["type"]);
        $this->assertSame("digits", $fields["document_number"]["format"]);
        $this->assertSame("identityDocumentType", $fields["document_number"]["lengthSource"]);
        $this->assertSame(["male", "female", "other"], $fields["gender"]["allowedValues"]);
        $this->assertSame(["active", "inactive"], $fields["status"]["allowedValues"]);
        $this->assertSame(["emergency_contact_phone"], $fields["emergency_contact_name"]["requiredWith"]);
        $this->assertSame(["emergency_contact_name"], $fields["emergency_contact_phone"]["requiredWith"]);
        $this->assertSame(CustomerValidationMessages::messages()["name.required"], $fields["name"]["messages"]["required"]);
        $this->assertSame("El nombre del cliente debe tener como máximo :max caracteres.", $fields["name"]["messages"]["maxLength"]);
        $this->assertSame("Ingresa al menos :min dígitos.", $fields["document_number"]["messages"]["minLength"]);
        $this->assertSame(CustomerBirthdatePolicy::MESSAGE, $fields["birthdate"]["messages"]["maxDate"]);
        $json = json_encode($contract, JSON_THROW_ON_ERROR);
        foreach(["UniqueInTenant", "ExistsInTenant", "DocumentNumberLength", "Closure", "identity_document_types", "company_id", "tenant_id", "SELECT ", "rules"] as $private) $this->assertStringNotContainsString($private, $json);
        $this->assertSame($contract, json_decode($json, true, 512, JSON_THROW_ON_ERROR));

        $this->getJson(route("customers.initParams"))->assertOk()->assertJsonPath("config.validation", $contract);
        foreach(["main", "pos"] as $page) $this->getJson(route("sales.initParams", ["page" => $page]))->assertOk()->assertJsonPath("config.customers.validation", $contract);
        $this->getJson(route("quotations.initParams"))->assertOk()->assertJsonPath("config.customers.validation", $contract);

        $editorRules = CustomerValidationRules::forDocumentType($this->documentType);
        foreach($fields as $field => $definition) {

            $this->assertSame($definition["required"], in_array("required", $editorRules[$field], true), $field." required");
            $this->assertSame($definition["nullable"], in_array("nullable", $editorRules[$field], true), $field." nullable");
            if(isset($definition["maxLength"])) $this->assertContains("max:".$definition["maxLength"], $editorRules[$field]);
            if(isset($definition["allowedValues"])) $this->assertContains("in:".implode(",", $definition["allowedValues"]), $editorRules[$field]);
            if(isset($definition["requiredWith"])) $this->assertContains("required_with:".implode(",", $definition["requiredWith"]), $editorRules[$field]);

        }
        $snapshot = json_decode(file_get_contents(base_path("tests/Fixtures/Customers/validation-contract.json")), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($contract, $snapshot, "El fixture frontend procede del contrato PHP vigente.");

    }

    public function test_policy_and_contract_refresh_together_without_mutating_cached_catalogs(): void {

        $customers = CustomerConfigService::getInitParams("main", $this->actor->id);
        $sales = SaleConfigService::getInitParams("main", $this->actor->id);
        $this->assertSame("2026-12-02", $customers->config->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame($customers->config->customerBirthdatePolicy["maxDate"], $customers->config->validation["fields"]["birthdate"]["maxDate"]);
        $this->freeze("2026-12-03 00:01:00");
        $freshCustomers = CustomerConfigService::getInitParams("main", $this->actor->id);
        $freshSales = SaleConfigService::getInitParams("main", $this->actor->id);
        $this->assertSame("2026-12-03", $freshCustomers->config->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame($freshCustomers->config->customerBirthdatePolicy["maxDate"], $freshCustomers->config->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame("2026-12-03", $freshSales->config->customers->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame($freshSales->config->customers->customerBirthdatePolicy["maxDate"], $freshSales->config->customers->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame("2026-12-02", $customers->config->validation["fields"]["birthdate"]["maxDate"]);
        $this->assertSame("2026-12-02", $sales->config->customers->validation["fields"]["birthdate"]["maxDate"]);

    }

    public function test_unicode_limits_accept_code_points_for_create_update_and_import(): void {

        $payload = $this->maximumPayload();
        $this->assertSame(100, mb_strlen($payload["name"], "UTF-8"));
        $this->assertGreaterThan(100, strlen($payload["name"]));
        $this->postJson(route("customers.store"), $payload)->assertOk()->assertJsonPath("bool", true);
        $customer = Customer::query()->where("document_number", $payload["document_number"])->firstOrFail();
        $this->assertSame($payload["name"], $customer->name);
        $this->assertSame("2026-12-02", $customer->birthdate);
        $payload["name"] = str_repeat("李", 100);
        $this->patchJson(route("customers.update", $customer->id), $payload)->assertOk();
        $this->assertSame($payload["name"], $customer->fresh()->name);
        $payload["document_number"] = $this->documentNumber();
        $payload["name"] = str_repeat("🚀", 100);
        $import = new CustomerImport($this->actor->id);
        $import->collection(collect([collect($this->importRow($payload))]));
        $this->assertSame(1, $import->importedCount());
        $this->assertDatabaseHas("customers", ["document_number" => $payload["document_number"], "name" => $payload["name"]]);

    }

    public function test_the_same_overlimits_reject_create_update_and_atomic_import(): void {

        $base = $this->maximumPayload();
        $customer = Customer::query()->create($base + ["created_by" => $this->actor->id]);
        $before = Customer::query()->count();
        $cases = ["name" => str_repeat("😀", 101), "email" => $this->email(101), "phone_number" => str_repeat("李", 16),
            "emergency_contact_name" => str_repeat("Ñ", 256), "emergency_contact_phone" => str_repeat("🚀", 51), "medical_notes" => str_repeat("李", 5001)];
        foreach($cases as $field => $value) {

            $invalid = array_replace($base, ["document_number" => $this->documentNumber(), $field => $value]);
            $this->postJson(route("customers.store"), $invalid)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson(route("customers.update", $customer->id), array_replace($base, [$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertSame($base[$field], $customer->fresh()->getAttribute($field));
            $first = array_replace($base, ["document_number" => $this->documentNumber()]);
            $invalid["document_number"] = $this->documentNumber();
            try {

                (new CustomerImport($this->actor->id))->collection(collect([collect($this->importRow($first)), collect($this->importRow($invalid))]));
                $this->fail("El archivo con un límite excedido debe revertirse.");

            }catch(ValidationException $exception) {

                $this->assertStringContainsString("Fila 3, {$field}:", $exception->errors()["file"][0]);

            }
            $this->assertSame($before, Customer::query()->count());
            $this->assertDatabaseMissing("customers", ["document_number" => $first["document_number"]]);

        }

    }

    private function maximumPayload(): array {

        return ["identity_document_type_id" => $this->documentType, "document_number" => $this->documentNumber(),
            "name" => str_repeat("😀", 100), "email" => $this->email(100), "phone_number" => str_repeat("李", 15),
            "emergency_contact_name" => str_repeat("Ñ", 255), "emergency_contact_phone" => str_repeat("🚀", 50),
            "medical_notes" => str_repeat("李", 5000), "gender" => "female", "birthdate" => "2026-12-02", "status" => "active"];

    }

    private function importRow(array $payload): array {

        return ["tipo_de_documento" => "dni", "numero_de_documento" => $payload["document_number"], "nombre" => $payload["name"],
            "correo_electronico" => $payload["email"], "celular" => $payload["phone_number"], "genero" => $payload["gender"],
            "fecha_de_nacimiento" => $payload["birthdate"], "contacto_de_emergencia" => $payload["emergency_contact_name"],
            "celular_de_emergencia" => $payload["emergency_contact_phone"], "observaciones_medicas" => $payload["medical_notes"], "estado" => $payload["status"]];

    }

    private function email(int $length): string {

        return str_repeat("a", 60)."@".str_repeat("b", $length - 66).".test";

    }

    private function documentNumber(): string {

        return sprintf("%08d", ++$this->sequence);

    }

    private function freeze(string $date): void {

        $instant = CarbonImmutable::parse($date, "America/Lima");
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

    }

}
