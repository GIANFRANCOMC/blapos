<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Http\Requests\System\Catalogs\{CatalogImportValidation};
use App\Models\System\Catalogs\{Item};
use App\Models\System\Organizations\{User};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Http\{UploadedFile};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class ProductServiceValidationContractTest extends TestCase {
    use ProvisionsSystemDatabase, RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actingAs(User::query()->where("email", "admin@example.test")->firstOrFail());
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, EnsureOperationalScope::class]);
    }

    public function test_product_limits_match_public_contract_for_unicode_lengths_and_creation_date(): void {
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(23, 59));
        $initial = $this->getJson(route("products.initParams"))->assertOk();
        $fields = $initial->json("config.validation.store.fields");
        $this->assertSame("2026-12-05", $fields["expires_at"]["minDate"]);
        $this->assertArrayNotHasKey("minDate", $initial->json("config.validation.update.fields.expires_at"));
        $this->assertArrayNotHasKey("inventory.*.initial_stock", $initial->json("config.validation.update.fields"));
        $this->travel(2)->minutes();
        $this->getJson(route("products.initParams"))->assertOk()->assertJsonPath("config.validation.store.fields.expires_at.minDate", "2026-12-06");

        $name = str_repeat("é", $fields["name"]["maxLength"]);
        $description = str_repeat("🚀", $fields["description"]["maxLength"]);
        $payload = [...$this->commonPayload("PROD-VALIDATION"), "name" => $name, "description" => $description,
            "barcode" => "5901234123457", "expires_at" => "2026-12-06",
            "see_my_web" => false, "see_my_web_price" => false,
            "inventory" => [["warehouse_id" => (int) DB::table("warehouses")->value("id"), "initial_stock" => 0, "minimum_stock" => 0]]];

        $invalid = $this->postJson(route("products.store"), [...$payload, "name" => $name."é", "description" => $description."🚀", "expires_at" => "2026-12-05"]);
        $invalid->assertUnprocessable()->assertJsonValidationErrors(["name", "description", "expires_at"]);
        $this->assertSame($this->maximumMessage($fields["name"]), $invalid->json("errors.name.0"));
        $this->assertSame($this->maximumMessage($fields["description"]), $invalid->json("errors.description.0"));
        $this->assertSame($fields["expires_at"]["messages"]["minDate"], $invalid->json("errors.expires_at.0"));

        $this->postJson(route("products.store"), $payload)->assertSuccessful()->assertJsonPath("bool", true);
        $record = Item::query()->where("internal_code", $payload["internal_code"])->firstOrFail();
        $this->assertSame($name, $record->name);
        $this->assertSame($description, $record->description);
        $this->patchJson(route("products.update", $record->id), [...$payload, "expires_at" => "2026-12-05"])->assertSuccessful();
        $this->travelBack();
    }

    public function test_service_duration_capacity_and_import_limits_match_create_and_update(): void {
        $config = $this->getJson(route("services.initParams"))->assertOk()->json("config");
        $fields = $config["validation"]["fields"];
        $minutes = $fields["estimated_duration_minutes"]["max"];
        $capacity = $fields["capacity_limit"]["max"];
        $this->assertSame(10080, $minutes);
        $this->assertSame(1000000, $capacity);
        $payload = [...$this->commonPayload("SERV-VALIDATION"), "estimated_duration_minutes" => $minutes,
            "capacity_control_enabled" => true, "capacity_limit" => $capacity];

        $this->postJson(route("services.store"), $payload)->assertSuccessful()->assertJsonPath("bool", true);
        $record = Item::query()->where("internal_code", $payload["internal_code"])->firstOrFail();
        $this->assertSame($minutes, (int) $record->estimated_duration_minutes);
        $this->assertSame($capacity, (int) $record->capacity_limit);

        $invalid = $this->patchJson(route("services.update", $record->id), [...$payload,
            "estimated_duration_minutes" => $minutes + 1, "capacity_limit" => $capacity + 1]);
        $invalid->assertUnprocessable()->assertJsonValidationErrors(["estimated_duration_minutes", "capacity_limit"]);
        $this->assertSame($this->maximumMessage($fields["estimated_duration_minutes"]), $invalid->json("errors.estimated_duration_minutes.0"));
        $this->assertSame($this->maximumMessage($fields["capacity_limit"]), $invalid->json("errors.capacity_limit.0"));
        $this->assertSame($capacity, (int) $record->fresh()->capacity_limit);

        $this->assertSame(CatalogImportValidation::forClient(), $config["import_validation"]);
        $maximumKb = $config["import_validation"]["maxSizeKb"];
        $this->assertContains("max:".$maximumKb, CatalogImportValidation::fileRules());
        $file = UploadedFile::fake()->create("servicios.csv", $maximumKb + 1, "text/csv");
        $this->post(route("services.import"), ["file" => $file], ["Accept" => "application/json"])
            ->assertUnprocessable()->assertJsonPath("errors.file.0", $config["import_validation"]["messages"]["file.max"]);
    }

    private function commonPayload(string $code): array {
        return ["internal_code" => $code, "name" => "Prueba de validación", "price" => 10,
            "currency_id" => (int) DB::table("currencies")->value("id"), "commission_type" => "none", "status" => "active"];
    }

    private function maximumMessage(array $definition): string {
        if(isset($definition["maxLength"])) return str_replace(":max", (string) $definition["maxLength"], $definition["messages"]["maxLength"]);
        return str_replace(":max", (string) $definition["max"], $definition["messages"]["max"]);
    }
}
