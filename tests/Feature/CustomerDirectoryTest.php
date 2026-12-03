<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exports\System\Customers\{CustomerListExport};
use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Customers\Customers\{CustomerConfigService, CustomerService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Facades\{Excel};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerDirectoryTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $documentType;
    private int $sequence = 0;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::connection()->selectOne("select database() as current_database")->current_database);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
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

    public function test_cursor_walks_collation_ties_both_ways_without_count_offset_or_private_fields(): void {

        foreach(array_merge(["Ágata", "Agata", "Ágata", "Óscar", "Zoe"], array_fill(0, 16, "Agata")) as $name) $this->customer(["name" => "Directory ".$name]);
        $expected = Customer::query()->where("name", "like", "Directory %")->orderBy("name")->orderBy("id")->pluck("id")->all();
        $queries = [];
        DB::listen(function($event) use (&$queries): void {

            if(str_contains($event->sql, "`customers`")) $queries[] = strtolower($event->sql);

        });
        $url = route("customers.list", ["pagination" => "cursor", "filter_by" => "name", "word" => "Directory"]);
        $first = $this->getJson($url)->assertOk()->assertJsonPath("pagination_type", "cursor")->assertJsonPath("per_page", 10)->assertJsonCount(10, "data");
        $first->assertJsonMissingPath("total")->assertJsonMissingPath("last_page");
        foreach(["gender", "birthdate", "formatted_gender", "medical_notes", "emergency_contact_name", "created_at", "created_by", "updated_at", "updated_by"] as $field) $first->assertJsonMissingPath("data.0.".$field);
        $first->assertJsonMissingPath("data.0.identity_document_type.created_at");
        $this->assertSame(["id", "code", "name"], array_keys($first->json("data.0.identity_document_type")));
        $seen = array_column($first->json("data"), "id");
        $second = $this->getJson($first->json("next_page_url"))->assertOk()->assertJsonCount(10, "data");
        $seen = array_merge($seen, array_column($second->json("data"), "id"));
        $third = $this->getJson($second->json("next_page_url"))->assertOk()->assertJsonPath("has_next_page", false)->assertJsonCount(1, "data");
        $seen = array_merge($seen, array_column($third->json("data"), "id"));
        $this->assertSame($expected, $seen);
        $this->assertSame($first->json("data"), $this->getJson($second->json("prev_page_url"))->assertOk()->json("data"));
        $this->assertCount(4, $queries);
        foreach($queries as $sql) {

            $this->assertStringNotContainsString("count(", $sql);
            $this->assertStringNotContainsString(" offset ", $sql);
            $this->assertStringNotContainsString("select *", $sql);
            $this->assertStringNotContainsString("medical_notes", $sql);
            $this->assertStringContainsString("limit 11", $sql);

        }

    }

    public function test_descending_name_order_keeps_ties_filters_cursor_navigation_legacy_and_export_consistent(): void {

        foreach(array_merge(["Ágata", "Agata", "Ágata", "Óscar", "Zoe"], array_fill(0, 16, "Agata")) as $name) $this->customer(["name" => "Descending ".$name]);
        $this->customer(["name" => "Descending Zzz inactive", "status" => "inactive"]);
        $filters = ["filter_by" => "name", "word" => "Descending", "status" => "active", "sort_by" => "name", "sort_direction" => "desc"];
        $expected = Customer::query()->where("name", "like", "Descending %")->where("status", "active")->orderBy("name", "desc")->orderBy("id", "desc")->pluck("id")->all();
        $first = $this->getJson(route("customers.list", $filters + ["pagination" => "cursor"]))->assertOk()->assertJsonCount(10, "data");
        $second = $this->getJson($first->json("next_page_url"))->assertOk()->assertJsonCount(10, "data");
        $third = $this->getJson($second->json("next_page_url"))->assertOk()->assertJsonCount(1, "data")->assertJsonPath("has_next_page", false);
        $this->assertSame($expected, array_merge(array_column($first->json("data"), "id"), array_column($second->json("data"), "id"), array_column($third->json("data"), "id")));
        $this->assertSame($first->json("data"), $this->getJson($second->json("prev_page_url"))->assertOk()->json("data"));
        $this->assertSame($second->json("data"), $this->getJson($third->json("prev_page_url"))->assertOk()->json("data"));
        parse_str((string) parse_url($first->json("next_page_url"), PHP_URL_QUERY), $navigation);
        foreach($filters as $field => $value) $this->assertSame($value, $navigation[$field]);
        $this->getJson(route("customers.list", array_replace($navigation, ["sort_direction" => "asc"])))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $legacy = $this->getJson(route("customers.list", $filters + ["per_page" => 2]))->assertOk()->assertJsonCount(2, "data");
        $this->assertSame(array_slice($expected, 0, 2), array_column($legacy->json("data"), "id"));
        $this->freezeTime();
        Excel::fake();
        $this->get(route("customers.export", $filters))->assertOk();
        Excel::assertDownloaded("clientes_".now()->format("Y-m-d_His").".xlsx", function(CustomerListExport $export) use ($expected): bool {

            $this->assertSame($expected, $export->query()->pluck("customers.id")->all());

            return true;

        });

    }

    public function test_cursor_rejects_filter_actor_size_session_tenant_and_token_changes(): void {

        foreach(range(1, 3) as $number) $this->customer(["name" => "Bound ".$number]);
        $filters = ["filter_by" => "name", "word" => "Bound", "status" => "active"];
        $token = CustomerService::getCursorList($filters, 1, $this->actor->id, 1)->toArray()["next_cursor"];
        $this->assertIsString($token);
        foreach([
            fn() => CustomerService::getCursorList($filters + ["unused" => "ignored"], 2, $this->actor->id, 1, $token),
            fn() => CustomerService::getCursorList(array_replace($filters, ["word" => "Other"]), 1, $this->actor->id, 1, $token),
            fn() => CustomerService::getCursorList(array_replace($filters, ["status" => "inactive"]), 1, $this->actor->id, 1, $token),
            fn() => CustomerService::getCursorList($filters + ["sort_by" => "name", "sort_direction" => "desc"], 1, $this->actor->id, 1, $token),
            fn() => CustomerService::getCursorList($filters, 1, $this->actor->id + 1, 1, $token),
            fn() => CustomerService::getCursorList($filters, 1, $this->actor->id, 2, $token),
            fn() => CustomerService::getCursorList($filters, 1, $this->actor->id, 1, "tampered".$token),
        ] as $read) $this->assertInvalidCursor($read);
        // A missing filter ignores the word in the legacy query; "all" actively applies it.
        $withoutField = ["word" => "No customer has this text", "filter_by" => null];
        $unfiltered = CustomerService::getCursorList($withoutField, 1, $this->actor->id, 1)->toArray();
        $this->assertIsString($unfiltered["next_cursor"]);
        $this->assertInvalidCursor(fn() => CustomerService::getCursorList(array_replace($withoutField, ["filter_by" => "all"]), 1, $this->actor->id, 1, $unfiltered["next_cursor"]));
        parse_str((string) parse_url($unfiltered["next_page_url"], PHP_URL_QUERY), $navigation);
        $this->assertArrayNotHasKey("filter_by", $navigation);
        $this->assertSame($withoutField["word"], $navigation["word"]);
        $this->assertCount(1, CustomerService::getCursorList(["word" => $navigation["word"]], 1, $this->actor->id, 1, $navigation["cursor"]));
        app(TenantContext::class)->set((new TenantDatabase)->setRawAttributes(["public_id" => "00112233-4455-4677-8899-aabbccddeeff"], true));
        $this->assertInvalidCursor(fn() => CustomerService::getCursorList($filters, 1, $this->actor->id, 1, $token));

    }

    public function test_search_and_export_keep_substrings_wildcards_unicode_status_and_legacy_pagination(): void {

        $active = $this->customer(["name" => "Señor 百分 Directory", "email" => "needle@example.test", "phone_number" => "99887766"]);
        $this->customer(["name" => "Señor 百分 Directory inactivo", "status" => "inactive"]);
        foreach(["name" => "百分", "email" => "needle@", "phone_number" => "8877", "document_number" => substr($active->document_number, 2), "all" => "Señ_r 百%"] as $filter => $word) {

            $filters = ["filter_by" => $filter, "word" => $word, "status" => "active"];
            $cursor = CustomerService::getCursorList($filters, 10, $this->actor->id, 1);
            $this->assertSame([$active->id], $cursor->getCollection()->pluck("id")->all());
            $export = new CustomerListExport($filters);
            $rows = $export->query()->get();
            $this->assertSame([$active->id], $rows->pluck("id")->all());
            $this->assertCount(8, $export->map($rows->first()));
            $this->assertStringNotContainsString("medical_notes", $export->query()->toSql());

        }
        $this->getJson(route("customers.list", ["filter_by" => "name", "word" => "Directory", "per_page" => 1]))
            ->assertOk()->assertJsonPath("total", 2)->assertJsonPath("current_page", 1)->assertJsonCount(1, "data");

    }

    public function test_detail_loads_editable_fields_and_update_can_clear_optional_values(): void {

        $customer = $this->customer(["emergency_contact_name" => "Persona", "emergency_contact_phone" => "900000000", "medical_notes" => "Información opcional", "email" => "before@example.test", "phone_number" => "900111222", "birthdate" => "1990-01-01"]);
        $detail = $this->getJson(route("customers.show", $customer->id))->assertOk()->assertJsonPath("data.customer.medical_notes", "Información opcional");
        foreach(["created_at", "created_by", "updated_at", "updated_by"] as $field) $detail->assertJsonMissingPath("data.customer.".$field);
        $this->getJson(route("customers.show", PHP_INT_MAX))->assertNotFound();
        $this->patchJson(route("customers.update", $customer->id), ["identity_document_type_id" => $this->documentType, "document_number" => $customer->document_number, "name" => $customer->name, "status" => "active"])->assertOk();
        $this->assertSame("before@example.test", $customer->fresh()->email);
        $this->assertSame("Información opcional", $customer->fresh()->medical_notes);
        $payload = ["identity_document_type_id" => $this->documentType, "document_number" => $customer->document_number, "name" => $customer->name, "status" => "active", "email" => "", "phone_number" => "", "birthdate" => "", "emergency_contact_name" => "", "emergency_contact_phone" => "", "medical_notes" => ""];
        $this->patchJson(route("customers.update", $customer->id), $payload)->assertOk();
        $fresh = $customer->fresh();
        foreach(["email", "phone_number", "birthdate", "emergency_contact_name", "emergency_contact_phone", "medical_notes"] as $field) $this->assertNull($fresh->$field, $field);
        $this->assertSame($this->actor->id, $fresh->updated_by);

    }

    public function test_create_keeps_gender_unselected_until_explicitly_chosen(): void {

        foreach([[], ["gender" => null], ["gender" => ""], ["gender" => "male"], ["gender" => "female"], ["gender" => "other"]] as $selection) {

            $document = (string) (81000000 + ++$this->sequence);
            $payload = ["identity_document_type_id" => $this->documentType, "document_number" => $document, "name" => "Optional gender ".$this->sequence, "status" => "active"] + $selection;
            $expected = ($selection["gender"] ?? null) ?: null;
            $response = $this->postJson(route("customers.store"), $payload)->assertOk()->assertJsonPath("bool", true);
            $customer = Customer::query()->where("document_number", $document)->firstOrFail();
            $this->assertSame($expected, $customer->gender);
            $this->assertSame($this->actor->id, $customer->created_by);
            $this->assertSame($customer->id, $response->json("customer.id"));
            $this->assertSame($expected, $response->json("customer.gender"));
            $this->getJson(route("customers.show", $customer->id))->assertOk()->assertJsonPath("data.customer.gender", $expected);

        }

    }

    public function test_update_can_preserve_select_or_clear_gender_without_a_fallback(): void {

        $customer = $this->customer(["gender" => "female"]);
        $payload = ["identity_document_type_id" => $this->documentType, "document_number" => $customer->document_number, "name" => $customer->name, "status" => "active"];
        $this->patchJson(route("customers.update", $customer->id), $payload)->assertOk();
        $this->assertSame("female", $customer->fresh()->gender);
        foreach(["male", "other", null] as $gender) {

            $this->patchJson(route("customers.update", $customer->id), $payload + ["gender" => $gender])->assertOk();
            $this->assertSame($gender, $customer->fresh()->gender);

        }
        $this->getJson(route("customers.show", $customer->id))->assertOk()->assertJsonPath("data.customer.gender", null)->assertJsonPath("data.customer.formatted_gender", "");

    }

    public function test_invalid_gender_is_rejected_without_creating_a_customer(): void {

        $document = "81999999";
        $this->postJson(route("customers.store"), ["identity_document_type_id" => $this->documentType, "document_number" => $document, "name" => "Invalid gender", "gender" => "unknown", "status" => "active"])
            ->assertUnprocessable()->assertJsonValidationErrors("gender");
        $this->assertFalse(Customer::query()->where("document_number", $document)->exists());

    }

    public function test_filters_are_bounded_and_view_permissions_do_not_grant_write_or_export(): void {

        foreach([["per_page" => 0], ["per_page" => 51], ["pagination" => "cursor", "per_page" => 5], ["pagination" => "cursor", "per_page" => 25], ["word" => str_repeat("a", 256)], ["filter_by" => "created_by"], ["status" => "deleted"], ["sort_by" => "email"], ["sort_direction" => "invalid"], ["pagination" => "cursor", "cursor" => "invalid"]] as $query) {

            $this->getJson(route("customers.list", $query))->assertUnprocessable();

        }
        $role = DB::table("roles")->insertGetId(["slug" => "customer-reader", "name" => "Customer reader", "is_full_access" => false, "status" => "active"]);
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => '["view"]', "status" => "active"]);
        $this->actor->update(["role_id" => $role]);
        CompanySectionService::clearTenantCache();
        $this->actingAs($this->actor->fresh());
        $customer = $this->customer();
        $this->getJson(route("customers.list", ["pagination" => "cursor", "sort_by" => "name", "sort_direction" => "desc"]))->assertOk();
        $this->getJson(route("customers.show", $customer->id))->assertOk();
        $this->getJson(route("customers.initParams", ["page" => "main"]))->assertOk()->assertJsonPath("config.actions.view", true)
            ->assertJsonPath("config.actions.create", false)->assertJsonPath("config.actions.update", false)->assertJsonPath("config.actions.import", false)->assertJsonPath("config.actions.export", false)
            ->assertJsonPath("config.biometricDevices.records", []);
        $this->patchJson(route("customers.update", $customer->id), [])->assertForbidden();
        $this->postJson(route("customers.store"), [])->assertForbidden();
        $this->getJson(route("customers.export", ["sort_by" => "name", "sort_direction" => "desc"]))->assertForbidden();
        DB::table("role_sub_sections")->where("role_id", $role)->update(["status" => "inactive"]);
        RolePermissionService::clearRoleCache($role);
        $this->getJson(route("customers.show", $customer->id))->assertForbidden();
        $this->getJson(route("customers.list", ["pagination" => "cursor"]))->assertForbidden();

    }

    public function test_disabled_biometrics_do_not_query_devices_and_document_options_are_minimal(): void {

        $module = (int) DB::table("sub_sections")->where("dom_route", "tracking_attendances.index")->value("id");
        DB::table("companies_sub_sections")->where("sub_section_id", $module)->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        CustomerConfigService::clearCache();
        $queries = [];
        DB::listen(function($event) use (&$queries): void { $queries[] = $event->sql; });
        $response = $this->getJson(route("customers.initParams", ["page" => "main"]))->assertOk()->assertJsonPath("config.biometricDevices.records", []);
        $this->assertSame([], array_values(array_filter($queries, fn($sql) => str_contains($sql, "biometric_devices"))));
        $options = $response->json("config.identityDocumentTypes.records");
        $this->assertNotEmpty($options);
        $this->assertSame(["id", "code", "name", "min_length", "max_length", "is_searchable"], array_keys($options[0]));

    }

    private function customer(array $data = []): Customer {

        return Customer::query()->create(array_replace(["identity_document_type_id" => $this->documentType, "document_number" => (string) (80000000 + ++$this->sequence), "name" => "Directory customer ".$this->sequence, "status" => "active", "gender" => "other", "created_by" => $this->actor->id], $data));

    }

    private function assertInvalidCursor(callable $read): void {

        try {

            $read();
            $this->fail("The cursor must reject a changed or invalid context.");

        }catch(ValidationException $failure) {

            $this->assertArrayHasKey("cursor", $failure->errors());

        }

    }

}
