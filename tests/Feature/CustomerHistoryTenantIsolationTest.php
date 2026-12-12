<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Support\Facades\{DB};
use Illuminate\Testing\{TestResponse};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** Real resolver, tenant-bound sessions and history permission over independent owned schemas. */
final class CustomerHistoryTenantIsolationTest extends TestCase {

    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private array $customers = [];

    protected function setUp(): void {

        parent::setUp();
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        foreach(["a", "b"] as $source) $this->customers[$source] = $this->seedHistory($source);

    }

    protected function tearDown(): void {

        try {
            $this->fixture?->destroy();
        }finally {
            try {
                $this->httpTrust?->restore();
            }finally {
                parent::tearDown();
            }
        }

    }

    public function test_history_and_summary_remain_in_the_resolved_tenant_with_matching_local_ids(): void {

        $this->assertSame($this->customers["a"], $this->customers["b"]);
        $this->assertSame($this->fixture->tenant("a")["admin_id"], $this->fixture->tenant("b")["admin_id"]);
        $id = $this->customers["a"];
        $this->login("a");
        $pageA = $this->read("a", "/customers/{$id}/history")->assertOk()
            ->assertJsonPath("data.customer.name", "Tenant A · Ágata 李")
            ->assertJsonPath("data.customer.document_number", "08001889")
            ->assertJsonCount(10, "data.page.data");
        $tokenA = $pageA->json("data.page.next_cursor");
        $this->assertIsString($tokenA);
        $this->assertStringNotContainsString("Tenant B", $pageA->getContent());
        $pageA->assertJsonMissingPath("data.customer.email")->assertJsonMissingPath("data.customer.medical_notes");
        $this->assertSame(["Tenant A · Sucursal"], array_unique(array_column(array_column($pageA->json("data.page.data"), "branch"), "name")));
        $this->read("a", "/customers/{$id}/history-summary")->assertOk()
            ->assertJsonPath("data.customer.name", "Tenant A · Ágata 李")
            ->assertJsonPath("data.summary.sales_count", 11)
            ->assertJsonPath("data.summary.active_sales_amounts.0.total", "111.10")
            ->assertJsonPath("data.summary.active_subscriptions", 1)
            ->assertJsonPath("data.summary.attendances", 1)
            ->assertJsonPath("data.summary.attendance_hours", "1.50")
            ->assertJsonPath("data.summary.subscription_end_dates.0.branch.name", "Tenant A · Sucursal");
        $this->read("a", "/customers/{$id}/history?cursor=".rawurlencode($tokenA))->assertOk()->assertJsonCount(3, "data.page.data");

        // Matching local actor/customer/document IDs must not make A's session valid on B.
        $this->read("b", "/customers/{$id}/history")->assertUnauthorized();
        $this->assertTenant("b");
        $this->login("b");
        $pageB = $this->read("b", "/customers/{$id}/history")->assertOk()
            ->assertJsonPath("data.customer.name", "Tenant B · Ñandú")
            ->assertJsonPath("data.customer.document_number", "08001889")
            ->assertJsonCount(10, "data.page.data");
        $this->assertStringNotContainsString("Tenant A", $pageB->getContent());
        $this->assertSame(["Tenant B · Sucursal"], array_unique(array_column(array_column($pageB->json("data.page.data"), "branch"), "name")));
        $this->read("b", "/customers/{$id}/history-summary")->assertOk()
            ->assertJsonPath("data.customer.name", "Tenant B · Ñandú")
            ->assertJsonPath("data.summary.sales_count", 11)
            ->assertJsonPath("data.summary.active_sales_amounts.0.total", "222.20")
            ->assertJsonPath("data.summary.attendance_hours", "2.50")
            ->assertJsonPath("data.summary.subscription_end_dates.0.branch.name", "Tenant B · Sucursal");
        $this->read("b", "/customers/{$id}/history?type=attendances")->assertOk()
            ->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.worked_hours", "2.50");
        $this->read("b", "/customers/{$id}/history?cursor=".rawurlencode($tokenA))->assertUnprocessable()
            ->assertJsonValidationErrors("cursor");

        $this->restrictToCustomers();
        $this->read("b", "/customers/{$id}/history")->assertOk();
        $this->read("b", "/customers/{$id}/history-summary")->assertOk();
        $directory = $this->read("b", "/customers/list?pagination=cursor&filter_by=document_number&word=08001889")->assertOk();
        $this->assertSame(["Tenant B · Ñandú"], array_column($directory->json("data"), "name"));
        $directory->assertJsonPath("data.0.email", "b@private.test")->assertJsonMissingPath("data.0.medical_notes");
        $this->read("b", "/customers/{$id}")->assertOk();
        $this->revokeCustomers();
        $this->read("b", "/customers/{$id}/history")->assertForbidden();
        auth("web")->forgetUser();
        $this->postJson($this->fixture->url("b", "/customers/exports"))->assertForbidden();
        auth("web")->forgetUser();
        $this->postJson($this->fixture->url("b", "/customers"), [])->assertForbidden();
        auth("web")->forgetUser();
        $this->patchJson($this->fixture->url("b", "/customers/{$id}"), [])->assertForbidden();
        auth("web")->forgetUser();
        $this->postJson($this->fixture->url("b", "/customers/import"), [])->assertForbidden();

        // The permission change on B must not affect A's same local role ID or cached scope.
        $this->login("a");
        $this->read("a", "/customers/{$id}")->assertOk();
        $this->read("a", "/customers/{$id}/history?cursor=".rawurlencode($tokenA))->assertOk();
        $this->read("a", "/customers/{$id}/history-summary")->assertOk()->assertJsonPath("data.summary.active_sales_amounts.0.total", "111.10");

    }

    private function seedHistory(string $source): int {

        $this->fixture->connect($source);
        $label = strtoupper($source);
        $id = (int) DB::table("customers")->insertGetId([
            "identity_document_type_id" => DB::table("identity_document_types")->where("code", "dni")->value("id"),
            "document_number" => "08001889", "name" => $source === "a" ? "Tenant A · Ágata 李" : "Tenant B · Ñandú",
            "email" => $source."@private.test", "phone_number" => "999000111", "medical_notes" => "PRIVATE medical ".$label,
            "emergency_contact_name" => "PRIVATE emergency ".$label, "status" => "active",
        ]);
        $branch = (int) DB::table("branches")->value("id");
        DB::table("branches")->where("id", $branch)->update(["name" => "Tenant ".$label." · Sucursal"]);
        $serie = (int) DB::table("series")->where("branch_id", $branch)->value("id");
        $currency = (int) DB::table("currencies")->value("id");
        $actor = $this->fixture->tenant($source)["admin_id"];
        for($index = 0; $index < 11; $index++) DB::table("sales_header")->insert([
            "holder_id" => $id, "serie_id" => $serie, "sequential" => 450000 + $index,
            "seller_id" => $actor, "currency_id" => $currency, "issue_date" => now()->toDateString(),
            "total" => $source === "a" ? "10.100" : "20.200", "status" => "active", "created_at" => now()->startOfDay(),
        ]);
        $common = ["customer_id" => $id, "branch_id" => $branch, "status" => "active", "created_at" => now()->startOfDay()];
        DB::table("subscriptions")->insert($common + ["type" => "manual", "duration_type" => "month", "duration_value" => 1,
            "start_date" => now()->subHour(), "end_date" => now()->addMonth()]);
        DB::table("attendances")->insert(array_replace($common, ["type" => "manual_form", "status" => "finalized",
            "start_date" => now()->startOfDay(), "end_date" => now()->startOfDay()->addMinutes($source === "a" ? 90 : 150)]));

        return $id;

    }

    private function restrictToCustomers(): void {

        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = (int) $actor->role_id;
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("roles")->where("id", $role)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "status" => "active"]);
        RolePermissionService::clearRoleCache($role);
        AccessScopeService::clearUserCache((int) $actor->id);
        CompanySectionService::clearTenantCache();

    }

    private function revokeCustomers(): void {

        $role = (int) User::query()->where("email", "admin@example.test")->value("role_id");
        DB::table("role_sub_sections")->where("role_id", $role)->update(["status" => "inactive"]);
        RolePermissionService::clearRoleCache($role);

    }

    private function login(string $source): void {

        auth("web")->forgetUser();
        $this->post($this->fixture->url($source, "/login"), ["email" => "admin@example.test", "password" => "password"])->assertRedirect();
        $this->assertTenant($source);
        $this->assertSame($this->fixture->tenant($source)["id"], session("_tenant_database_id"));

    }

    private function read(string $source, string $path): TestResponse {

        auth("web")->forgetUser();

        return $this->getJson($this->fixture->url($source, $path));

    }

    private function assertTenant(string $source): void {

        $this->assertSame("tenant", DB::getDefaultConnection());
        $this->assertSame($this->fixture->databases()[$source], DB::connection()->getDatabaseName());
        $this->assertSame($this->fixture->tenant($source)["public_id"], app(TenantContext::class)->get()?->public_id);

    }

}
