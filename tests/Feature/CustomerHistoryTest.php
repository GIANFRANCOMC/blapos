<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerHistoryTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $customerId;
    private int $branchId;
    private int $serieId;
    private int $sequence = 700000;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::connection()->selectOne("SELECT DATABASE() AS name")->name);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->branchId = (int) DB::table("branches")->value("id");
        $this->serieId = (int) DB::table("series")->where("branch_id", $this->branchId)->value("id");
        $this->customerId = (int) DB::table("customers")->insertGetId([
            "identity_document_type_id" => DB::table("identity_document_types")->where("code", "dni")->value("id"),
            "document_number" => "08001888", "name" => "Cliente Historial Ágata 李", "email" => "private@example.test",
            "medical_notes" => "PRIVATE medical", "emergency_contact_name" => "PRIVATE emergency", "status" => "active",
        ]);
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);

    }

    protected function tearDown(): void {

        app(TenantContext::class)->set(null);
        parent::tearDown();

    }

    public function test_activity_sort_uses_the_filtered_history_and_binds_the_cursor(): void {

        for($index = 0; $index < 13; $index++) $this->event("attendances");
        $this->event("sales");
        $filters = ["type" => "attendances"];
        $newest = $this->getJson($this->url($filters))->assertOk();
        $newestNext = $this->getJson($newest->json("data.page.next_page_url"))->assertOk();
        $oldest = $this->getJson($this->url($filters + ["sort_direction" => "asc"]))->assertOk();
        $oldestNext = $this->getJson($oldest->json("data.page.next_page_url"))->assertOk();
        $newestIds = [...array_column($newest->json("data.page.data"), "id"), ...array_column($newestNext->json("data.page.data"), "id")];
        $oldestIds = [...array_column($oldest->json("data.page.data"), "id"), ...array_column($oldestNext->json("data.page.data"), "id")];
        $this->assertCount(13, $oldestIds);
        $this->assertSame(array_reverse($newestIds), $oldestIds);
        $this->getJson($oldestNext->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $oldest->json("data.page.data"));
        $this->getJson($this->url($filters + ["cursor" => $oldest->json("data.page.next_cursor")]))->assertUnprocessable();

    }

    public function test_mixed_history_walks_ties_both_ways_without_unbounded_models_count_or_offset(): void {

        $expected = [];
        foreach(["sales" => 13, "subscriptions" => 12, "attendances" => 12] as $type => $size) {
            $ids = [];
            for($index = 0; $index < $size; $index++) $ids[] = $this->event($type);
            foreach(array_reverse($ids) as $id) $expected[] = $type.":".$id;
        }
        $queries = [];
        DB::listen(static function($event) use (&$queries): void { $queries[] = strtolower($event->sql); });
        $url = $this->url();
        $pages = [];
        $responses = [];
        do {
            $response = $this->getJson($url)->assertOk()->assertJsonPath("bool", true)->assertJsonPath("data.page.per_page", 10);
            $responses[] = $response;
            $pages[] = array_map(static fn($row) => $row["type"].":".$row["id"], $response->json("data.page.data"));
            $response->assertJsonMissingPath("data.customer.email")->assertJsonMissingPath("data.customer.medical_notes")
                ->assertJsonMissingPath("data.customer.emergency_contact_name")->assertJsonMissingPath("data.page.total");
            foreach($response->json("data.page.data") as $row) {
                $this->assertArrayNotHasKey("created_by", $row);
                $this->assertArrayNotHasKey("observation", $row);
                if($row["type"] === "sales") $this->assertIsString($row["total"]);
                if($row["type"] === "attendances") $this->assertIsString($row["worked_hours"]);
            }
            $url = $response->json("data.page.next_page_url");
        } while($url !== null && count($pages) < 5);
        $this->assertSame([10, 10, 10, 7], array_map("count", $pages));
        $this->assertSame($expected, array_merge(...$pages));
        $back = $this->getJson($responses[3]->json("data.page.prev_page_url"))->assertOk();
        $this->assertSame($responses[2]->json("data.page.data"), $back->json("data.page.data"));
        $back = $this->getJson($back->json("data.page.prev_page_url"))->assertOk();
        $this->assertSame($responses[1]->json("data.page.data"), $back->json("data.page.data"));
        $back = $this->getJson($back->json("data.page.prev_page_url"))->assertOk();
        $this->assertSame($responses[0]->json("data.page.data"), $back->json("data.page.data"));
        $this->assertFalse($back->json("data.page.has_previous_page"));
        $sourceQueries = array_filter($queries, static fn($sql) => str_contains($sql, "history_events"));
        $this->assertCount(7, $sourceQueries);
        foreach($sourceQueries as $sql) {
            $this->assertStringNotContainsString("count(", $sql);
            $this->assertStringNotContainsString("offset", $sql);
            $this->assertStringNotContainsString("select *", $sql);
            $this->assertStringContainsString("limit 11", $sql);
            $this->assertSame(2, substr_count($sql, "union all"));
        }

    }

    public function test_type_period_scope_and_current_memberships_are_independent_and_do_not_leak_branches(): void {

        $second = DB::table("branches")->insertGetId(["company_id" => DB::table("companies")->value("id"), "internal_code" => "HISTORY-B", "name" => "Sede no permitida", "address" => "PRIVATE branch"]);
        $serie = DB::table("series")->where("id", $this->serieId)->first();
        $otherSerie = DB::table("series")->insertGetId(["branch_id" => $second, "document_type_id" => $serie->document_type_id, "code" => "H", "number" => "999", "init" => 1, "status" => "active"]);
        $sale = $this->event("sales");
        $this->event("sales", ["serie_id" => $otherSerie]);
        $attendance = $this->event("attendances");
        $this->event("attendances", ["branch_id" => $second]);
        $this->event("subscriptions", ["created_at" => now()->subYear()->format("Y-m-d H:i:s")]);
        $this->event("subscriptions", ["branch_id" => $second]);
        DB::table("roles")->where("id", $this->actor->role_id)->update(["is_full_access" => false, "branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insertOrIgnore(["role_id" => $this->actor->role_id, "branch_id" => $this->branchId, "status" => "active"]);
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->actor->role_id, "sub_section_id" => $module], ["actions" => '["history"]', "status" => "active"]);
        $this->clearPermissions();
        $this->getJson($this->url(["type" => "sales"]))->assertOk()->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.id", $sale);
        $this->getJson($this->url(["type" => "attendances"]))->assertOk()->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.id", $attendance);
        $response = $this->getJson($this->url([], true))->assertOk()->assertJsonPath("data.summary.sales_count", 1)
            ->assertJsonPath("data.summary.attendances", 1)->assertJsonPath("data.summary.active_subscriptions", 0)
            ->assertJsonCount(1, "data.summary.subscription_end_dates")->assertJsonPath("data.summary.subscription_end_dates.0.branch_id", $this->branchId);
        $this->assertStringNotContainsString("Sede no permitida", $response->getContent());
        $this->getJson($this->url(["period_type" => "custom", "start_date" => now()->subYears(2)->toDateString(), "end_date" => now()->toDateString(), "type" => "subscriptions"]))
            ->assertOk()->assertJsonCount(1, "data.page.data");

    }

    public function test_current_memberships_include_every_authorized_branch_without_limiting_activity_pages(): void {

        $company = (int) DB::table("companies")->value("id");
        $allowed = [];
        $denied = [];
        for($index = 1; $index <= 104; $index++) {
            $branch = (int) DB::table("branches")->insertGetId([
                "company_id" => $company, "internal_code" => "HISTORY-VALID-".$index,
                "name" => ($index <= 102 ? "Sede autorizada " : "Sede privada ").$index,
            ]);
            if($index <= 102) $allowed[] = $branch;
            else $denied[] = $branch;
            // Multiple memberships at a branch still produce only its maximum current validity.
            $this->event("subscriptions", ["branch_id" => $branch]);
            $this->event("subscriptions", ["branch_id" => $branch, "end_date" => now()->addMonths(2)->format("Y-m-d H:i:s")]);
        }
        DB::table("roles")->where("id", $this->actor->role_id)->update(["is_full_access" => false, "branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insert(array_map(fn(int $branch) => ["role_id" => $this->actor->role_id, "branch_id" => $branch, "status" => "active"], $allowed));
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->actor->role_id, "sub_section_id" => $module], ["actions" => '["history"]', "status" => "active"]);
        $this->clearPermissions();

        $response = $this->getJson($this->url(["type" => "subscriptions"], true))->assertOk()
            ->assertJsonCount(102, "data.summary.subscription_end_dates")
            ->assertJsonPath("data.summary.active_subscriptions", 204)
            ->assertJsonMissingPath("data.summary.subscription_end_dates_has_more");
        $memberships = $response->json("data.summary.subscription_end_dates");
        $this->assertSame($allowed, array_column($memberships, "branch_id"));
        foreach($memberships as $membership) {
            $this->assertNotContains($membership["branch_id"], $denied);
            $this->assertSame(now()->addMonths(2)->format("Y-m-d"), substr($membership["end_date"], 0, 10));
        }
        $this->assertStringNotContainsString("Sede privada", $response->getContent());
        $this->getJson($this->url(["type" => "subscriptions"]))->assertOk()
            ->assertJsonCount(10, "data.page.data")->assertJsonPath("data.page.per_page", 10)
            ->assertJsonPath("data.page.has_next_page", true);

    }

    public function test_history_permission_does_not_grant_customer_details_or_transfer_actions(): void {

        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("roles")->where("id", $this->actor->role_id)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->actor->role_id, "sub_section_id" => $module], ["actions" => '["history"]', "status" => "active"]);
        $this->clearPermissions();
        $this->getJson($this->url())->assertOk();
        $this->getJson($this->url([], true))->assertOk();
        $this->getJson("/customers/".$this->customerId)->assertForbidden();
        $this->postJson("/customers", [])->assertForbidden();
        $this->patchJson("/customers/".$this->customerId, [])->assertForbidden();
        $this->postJson("/customers/exports")->assertForbidden();
        $this->postJson("/customers/import", [])->assertForbidden();
        DB::table("role_sub_sections")->where("role_id", $this->actor->role_id)->where("sub_section_id", $module)->update(["actions" => '["view"]']);
        $this->clearPermissions();
        $this->getJson($this->url())->assertForbidden();
        $this->getJson($this->url([], true))->assertForbidden();
        $this->assertFalse(Route::has("tracking_customers.index"));
        $this->getJson("/tracking_customers")->assertNotFound();

    }

    public function test_cursor_rejects_another_customer_filter_actor_tenant_and_corruption(): void {

        for($index = 0; $index < 12; $index++) $this->event("attendances");
        $token = $this->getJson($this->url())->assertOk()->json("data.page.next_cursor");
        $this->assertNotNull($token);
        $this->getJson($this->url(["type" => "attendances", "cursor" => $token]))->assertUnprocessable();
        $this->getJson($this->url(["cursor" => "corrupt-token"]))->assertUnprocessable();
        $otherCustomer = (int) DB::table("customers")->where("id", "!=", $this->customerId)->value("id");
        $this->getJson("/customers/{$otherCustomer}/history?cursor=".urlencode($token))->assertUnprocessable();
        $other = $this->actor->replicate();
        $other->email = "history-other@example.test";
        $other->document_number = "08001999";
        $other->save();
        $this->actingAs($other);
        $this->getJson($this->url(["cursor" => $token]))->assertUnprocessable();
        $this->actingAs($this->actor);
        app(TenantContext::class)->set(new TenantDatabase(["public_id" => "different-history-tenant", "database_name" => "blapos_testing"]));
        $this->getJson($this->url(["cursor" => $token]))->assertUnprocessable();
        app(TenantContext::class)->set(null);
        $this->getJson($this->url(["period_type" => "custom", "start_date" => "2026-05-12", "end_date" => "2026-05-01"]))->assertUnprocessable();
        $this->getJson($this->url(["period_type" => "last_999_years"]))->assertUnprocessable();
        $this->getJson($this->url(["per_page" => 100]))->assertUnprocessable();
        $this->getJson($this->url(["customer_id" => $otherCustomer]))->assertUnprocessable();

    }

    private function url(array $filters = [], bool $summary = false): string {

        return "/customers/".$this->customerId.($summary ? "/history-summary" : "/history")."?".http_build_query($filters);

    }

    private function clearPermissions(): void {

        RolePermissionService::clearRoleCache((int) $this->actor->role_id);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        CompanySectionService::clearTenantCache();

    }

    private function event(string $type, array $override = []): int {

        $common = ["created_at" => now()->toDateString()." 12:00:00", "status" => "active"];
        if($type === "sales") return (int) DB::table("sales_header")->insertGetId(array_merge($common, [
            "holder_id" => $this->customerId, "serie_id" => $this->serieId, "sequential" => $this->sequence++, "seller_id" => $this->actor->id,
            "currency_id" => DB::table("currencies")->value("id"), "issue_date" => now()->toDateString(), "total" => "123.456",
        ], $override));
        $data = $common + ["customer_id" => $this->customerId, "branch_id" => $this->branchId, "start_date" => now()->subHour()->format("Y-m-d H:i:s"), "end_date" => now()->addMonth()->format("Y-m-d H:i:s")];
        if($type === "attendances") $data["end_date"] = now()->format("Y-m-d H:i:s");
        else $data += ["type" => "manual", "duration_type" => "month", "duration_value" => 1];

        return (int) DB::table($type)->insertGetId(array_merge($data, $override));

    }

}
