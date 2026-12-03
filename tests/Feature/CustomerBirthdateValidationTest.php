<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Imports\System\Customers\{CustomerImport};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy, CustomerConfigService};
use App\Services\System\Organizations\Companies\{CompanySectionService, CompanySettingService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Sales\{SaleConfigService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Http\{UploadedFile};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{ValidationException};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerBirthdateValidationTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $documentType;
    private int $documentSequence = 440000;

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
        $this->freeze("2026-12-02 12:00:00", "America/Lima");

    }

    protected function tearDown(): void {

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        CompanySettingService::clearCache();
        app(TenantContext::class)->set(null);
        parent::tearDown();

    }

    public function test_create_rejects_only_future_dates_and_keeps_birthdate_optional(): void {

        $before = Customer::query()->count();
        foreach(["2026-12-03", "2026-12-04", "2036-12-02"] as $birthdate) {

            $this->postJson(route("customers.store"), $this->payload($birthdate))->assertUnprocessable()
                ->assertJsonPath("errors.birthdate.0", CustomerBirthdatePolicy::MESSAGE);
            $this->assertSame($before, Customer::query()->count());

        }
        foreach(["2026-12-02", "2026-12-01", "2026-11-30", null, ""] as $birthdate) {

            $payload = $this->payload($birthdate);
            $this->postJson(route("customers.store"), $payload)->assertOk()->assertJsonPath("bool", true);
            $this->assertDatabaseHas("customers", ["document_number" => $payload["document_number"], "birthdate" => $birthdate ?: null]);

        }
        $this->assertSame($before + 5, Customer::query()->count());

    }

    public function test_update_does_not_write_rejected_dates_and_can_clear_an_optional_date(): void {

        $customer = Customer::query()->create($this->payload("1990-04-15") + ["created_by" => $this->actor->id]);
        $payload = $customer->only(["identity_document_type_id", "document_number", "name", "status"]);
        foreach(["2026-12-03", "2026-12-04", "2036-12-02"] as $birthdate) {

            $this->patchJson(route("customers.update", $customer->id), $payload + ["birthdate" => $birthdate])
                ->assertUnprocessable()->assertJsonPath("errors.birthdate.0", CustomerBirthdatePolicy::MESSAGE);
            $this->assertSame("1990-04-15", $customer->fresh()->birthdate);

        }
        foreach(["2026-12-02", "2026-12-01", "2026-11-30", null, ""] as $birthdate) {

            $this->patchJson(route("customers.update", $customer->id), $payload + ["birthdate" => $birthdate])->assertOk();
            $this->assertSame($birthdate ?: null, $customer->fresh()->birthdate);

        }

    }

    public function test_import_applies_the_same_boundary_and_rolls_back_the_entire_file(): void {

        $before = Customer::query()->count();
        foreach(["2026-12-03", "2026-12-04", "2036-12-02"] as $birthdate) {

            $first = $this->importRow("2000-01-01");
            $second = $this->importRow($birthdate);
            try {

                (new CustomerImport($this->actor->id))->collection(collect([collect($first), collect($second)]));
                $this->fail("La fecha rechazada debe impedir la importación completa.");

            }catch(ValidationException $exception) {

                $this->assertSame(["Fila 3, birthdate: ".CustomerBirthdatePolicy::MESSAGE], $exception->errors()["file"]);

            }
            $this->assertSame($before, Customer::query()->count());
            $this->assertDatabaseMissing("customers", ["document_number" => $first["numero_de_documento"]]);

        }
        $import = new CustomerImport($this->actor->id);
        $import->collection(collect(array_map(fn($date) => collect($this->importRow($date)), ["2026-12-02", "2026-12-01", "2026-11-30", null, ""])));
        $this->assertSame(5, $import->importedCount());
        $this->assertSame($before + 5, Customer::query()->count());

    }

    public function test_civil_boundary_handles_leap_year_end_and_daylight_saving_dates(): void {

        $cases = [
            ["2028-02-29 12:00:00", "America/Lima", "America/Lima", "2028-02-29", "2028-03-01"],
            ["2025-02-28 12:00:00", "America/Lima", "America/Lima", "2025-02-28", "2025-03-01"],
            ["2025-03-01 12:00:00", "America/Lima", "America/Lima", "2025-03-01", "2025-03-02"],
            ["2026-12-31 23:30:00", "America/Lima", "America/Lima", "2026-12-31", "2027-01-01"],
            ["2026-03-08 06:30:00", "UTC", "America/New_York", "2026-03-08", "2026-03-09"],
            ["2026-03-08 07:30:00", "UTC", "America/New_York", "2026-03-08", "2026-03-09"],
            ["2026-11-01 05:30:00", "UTC", "America/New_York", "2026-11-01", "2026-11-02"],
            ["2026-11-01 06:30:00", "UTC", "America/New_York", "2026-11-01", "2026-11-02"],
        ];
        foreach($cases as [$instant, $clockZone, $timezone, $day, $before]) {

            $this->timezone($timezone);
            $this->freeze($instant, $clockZone);
            $policy = CustomerBirthdatePolicy::current();
            $this->assertSame(["today" => $day, "beforeDate" => $before, "maxDate" => $day, "timeZone" => $timezone], $policy);
            $today = CarbonImmutable::parse($day, $timezone);
            foreach([$today, $today->subDay(), $today->subWeek()] as $birthdate) {

                $this->assertTrue(Validator::make(["birthdate" => $birthdate->toDateString()], ["birthdate" => CustomerBirthdatePolicy::rules($policy)])->passes());

            }
            foreach([$today->addDay(), $today->addDays(2), $today->addYears(20)] as $birthdate) {

                $validator = Validator::make(["birthdate" => $birthdate->toDateString()], ["birthdate" => CustomerBirthdatePolicy::rules($policy)]);
                $this->assertTrue($validator->fails());
                $this->assertSame([CustomerBirthdatePolicy::MESSAGE], $validator->errors()->get("birthdate"));

            }

        }

    }

    public function test_business_timezone_and_live_metadata_remain_authoritative_across_cached_init_params(): void {

        $this->timezone("Pacific/Kiritimati");
        $this->freeze("2026-12-02 10:30:00", "UTC");
        $expected = ["today" => "2026-12-03", "beforeDate" => "2026-12-04", "maxDate" => "2026-12-03", "timeZone" => "Pacific/Kiritimati"];
        $this->assertSame($expected, CustomerBirthdatePolicy::current());
        $customers = CustomerConfigService::getInitParams("main", $this->actor->id);
        $sales = SaleConfigService::getInitParams("main", $this->actor->id);
        $this->assertSame($expected, $customers->config->customerBirthdatePolicy);
        $this->assertSame($expected, $sales->config->customers->customerBirthdatePolicy);
        $this->postJson(route("customers.store"), $this->payload("2026-12-03"))->assertOk();
        $this->freeze("2026-12-03 10:30:00", "UTC");
        $this->assertSame("2026-12-04", CustomerConfigService::getInitParams("main", $this->actor->id)->config->customerBirthdatePolicy["today"]);
        $this->assertSame("2026-12-04", SaleConfigService::getInitParams("main", $this->actor->id)->config->customers->customerBirthdatePolicy["today"]);
        $this->assertSame("2026-12-04", CustomerConfigService::getInitParams("main", $this->actor->id)->config->customerBirthdatePolicy["maxDate"]);
        $this->assertSame("2026-12-03", $customers->config->customerBirthdatePolicy["today"], "No muta el objeto anterior ni el catálogo cacheado.");
        $this->timezone("America/Lima");
        $this->freeze("2026-12-02 10:30:00", "UTC");
        $this->postJson(route("customers.store"), $this->payload("2026-12-03"))->assertUnprocessable();
        $this->timezone("invalid/timezone");
        $this->assertSame(config("app.timezone"), CustomerBirthdatePolicy::current()["timeZone"]);

    }

    public function test_existing_date_parser_formats_and_nullable_contract_are_preserved(): void {

        $rules = CustomerBirthdatePolicy::rules();
        foreach(["2000-01-01", "2000/01/01", "January 1, 2000", "2000-01-01 12:30:00", null, ""] as $value) {

            $this->assertTrue(Validator::make(["birthdate" => $value], ["birthdate" => $rules])->passes());

        }
        $this->postJson(route("customers.store"), $this->payload("not-a-date"))->assertUnprocessable()
            ->assertJsonPath("errors.birthdate.0", "Ingresa una fecha de nacimiento válida.");

    }

    public function test_permissions_reject_create_update_and_import_before_birthdate_validation(): void {

        $before = Customer::query()->count();
        $role = (int) $this->actor->role_id;
        DB::table("roles")->where("id", $role)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->update(["actions" => '["view"]']);
        RolePermissionService::clearRoleCache($role);
        CompanySectionService::clearTenantCache();
        $payload = $this->payload("2027-01-01");
        $this->postJson(route("customers.store"), $payload)->assertForbidden()->assertJsonMissingPath("errors.birthdate");
        $this->patchJson(route("customers.update", 1), $payload)->assertForbidden()->assertJsonMissingPath("errors.birthdate");
        $file = UploadedFile::fake()->createWithContent("clientes.csv", "tipo_de_documento,numero_de_documento,nombre,fecha_de_nacimiento,estado\ndni,00880011,Cliente,2027-01-01,active\n");
        $this->postJson(route("customers.import"), ["file" => $file])->assertForbidden();
        $this->assertSame($before, Customer::query()->count());

    }

    public function test_offsets_do_not_move_the_written_birthday_across_the_civil_boundary(): void {

        $rules = ["birthdate" => CustomerBirthdatePolicy::rules()];
        foreach(["2026-12-03T00:00:00+14:00", "2026-12-03T23:59:59-12:00", new \DateTimeImmutable("2026-12-03T00:00:00+14:00")] as $value) {

            $validator = Validator::make(["birthdate" => $value], $rules);
            $this->assertTrue($validator->fails());
            $this->assertSame([CustomerBirthdatePolicy::MESSAGE], $validator->errors()->get("birthdate"));

        }
        foreach(["2026-12-02T23:59:59-12:00", "2026-12-02T00:00:00+14:00", new \DateTimeImmutable("2026-12-02T23:59:59-12:00")] as $value) {

            $this->assertTrue(Validator::make(["birthdate" => $value], $rules)->passes());

        }
        $this->postJson(route("customers.store"), $this->payload("2026-12-03T00:00:00+14:00"))
            ->assertUnprocessable()->assertJsonPath("errors.birthdate.0", CustomerBirthdatePolicy::MESSAGE);
        $this->assertCount(1, Validator::make(["birthdate" => "2030-02-31"], $rules)->errors()->get("birthdate"));

    }

    private function freeze(string $date, string $timezone): void {

        $instant = CarbonImmutable::parse($date, $timezone);
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);

    }

    private function timezone(string $timezone): void {

        DB::table("company_settings")->updateOrInsert([
            "company_id" => app(TenantCompanyContext::class)->id(), "group" => "localization", "key" => "timezone",
        ], ["value" => $timezone, "value_type" => "string", "status" => "active"]);
        CompanySettingService::clearCache();

    }

    private function payload(?string $birthdate): array {

        return ["identity_document_type_id" => $this->documentType, "document_number" => sprintf("%08d", ++$this->documentSequence),
            "name" => "Cliente de fecha", "birthdate" => $birthdate, "status" => "active"];

    }

    private function importRow(?string $birthdate): array {

        $payload = $this->payload($birthdate);

        return ["tipo_de_documento" => "dni", "numero_de_documento" => $payload["document_number"], "nombre" => $payload["name"],
            "fecha_de_nacimiento" => $birthdate, "estado" => "active"];

    }

}
