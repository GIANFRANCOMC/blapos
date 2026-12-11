<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Customers\{Customer, Subscription, SubscriptionEmail};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Crypt, DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerNotificationsTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $customer;
    private int $otherCustomer;
    private int $subscription;
    private int $branch;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $type = DB::table("identity_document_types")->where("code", "dni")->value("id");
        $this->customer = (int) DB::table("customers")->insertGetId(["identity_document_type_id" => $type, "document_number" => "08112001", "name" => "Cliente de avisos", "email" => "same@example.test", "medical_notes" => "PRIVATE", "status" => "active"]);
        $this->otherCustomer = (int) DB::table("customers")->insertGetId(["identity_document_type_id" => $type, "document_number" => "08112002", "name" => "Otro cliente", "email" => "same@example.test", "status" => "active"]);
        $this->branch = (int) DB::table("branches")->value("id");
        $this->subscription = $this->membership($this->customer, $this->branch);
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
    }

    protected function tearDown(): void {
        app(TenantContext::class)->set(null);
        parent::tearDown();
    }

    public function test_pages_walk_both_ways_with_minimal_projection_and_no_count_or_offset(): void {
        $ids = [];
        for($index = 0; $index < 21; $index++) $ids[] = $this->notification(["created_at" => "2026-12-01 10:00:00"])->id;
        $queries = [];
        DB::listen(static function($event) use (&$queries): void { if(str_contains($event->sql, "from `subscription_emails`")) $queries[] = strtolower($event->sql); });
        $first = $this->getJson($this->url())->assertOk()->assertJsonPath("bool", true)->assertJsonCount(10, "data.page.data");
        $second = $this->getJson($first->json("data.page.next_page_url"))->assertOk()->assertJsonCount(10, "data.page.data");
        $third = $this->getJson($second->json("data.page.next_page_url"))->assertOk()->assertJsonCount(1, "data.page.data");
        $actual = [...array_column($first->json("data.page.data"), "id"), ...array_column($second->json("data.page.data"), "id"), ...array_column($third->json("data.page.data"), "id")];
        $this->assertSame(array_reverse($ids), $actual);
        $back = $this->getJson($third->json("data.page.prev_page_url"))->assertOk();
        $this->assertSame($second->json("data.page.data"), $back->json("data.page.data"));
        $this->assertSame($first->json("data.page.data"), $this->getJson($back->json("data.page.prev_page_url"))->assertOk()->json("data.page.data"));
        $first->assertJsonMissingPath("data.customer.email")->assertJsonMissingPath("data.customer.medical_notes")->assertJsonMissingPath("data.page.total");
        foreach($first->json("data.page.data") as $row) foreach(["body", "body_text", "extras_json", "formatted_extras_json", "model_id", "model_type", "last_error", "created_by"] as $field) $this->assertArrayNotHasKey($field, $row);
        $this->assertCount(5, $queries);
        foreach($queries as $sql) {
            $this->assertStringNotContainsString("count(", $sql);
            $this->assertStringNotContainsString("offset", $sql);
            $this->assertStringNotContainsString("select *", $sql);
            $this->assertStringNotContainsString("extras_json", $sql);
            $this->assertStringContainsString("limit 11", $sql);
        }
        $first->assertJsonPath("data.available_statuses.0.code", "all")->assertJsonPath("data.available_types.0.code", "all");
    }

    public function test_ownership_comes_only_from_the_subscription_morph_not_email_or_embedded_customer(): void {
        $valid = $this->notification();
        $foreign = $this->notification(["model_id" => $this->membership($this->otherCustomer, $this->branch), "extras_json" => json_encode(["customer" => ["id" => $this->customer]])]);
        $wrongType = $this->notification(["model_type" => User::class]);
        $malformed = $this->notification(["model_id" => $this->subscription."suffix"]);
        $leadingZero = $this->notification(["model_id" => "0".$this->subscription]);
        $trailingSpace = $this->notification(["model_id" => $this->subscription." "]);
        $orphan = $this->notification(["model_id" => "99999999"]);
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.id", $valid->id);
        foreach([$foreign, $wrongType, $malformed, $leadingZero, $trailingSpace, $orphan] as $record) {
            $this->getJson($this->url()."/".$record->id)->assertNotFound();
            $this->patchJson($this->url()."/".$record->id."/retry")->assertNotFound();
            $this->assertSame("failed", $record->fresh()->status);
        }
        $this->getJson($this->url()."/".$valid->id)->assertOk();
    }

    public function test_notification_order_preserves_filtered_pages_and_previous_navigation(): void {
        $ids = [];
        for($index = 0; $index < 12; $index++) $ids[] = $this->notification(["status" => "failed"])->id;
        $this->notification(["status" => "sent"]);
        $filters = ["status" => "failed"];
        $oldest = $this->getJson($this->url($filters + ["sort_direction" => "asc"]))->assertOk();
        $next = $this->getJson($oldest->json("data.page.next_page_url"))->assertOk();
        $this->assertSame($ids, [...array_column($oldest->json("data.page.data"), "id"), ...array_column($next->json("data.page.data"), "id")]);
        $this->getJson($next->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $oldest->json("data.page.data"));
        $this->getJson($this->url($filters + ["cursor" => $oldest->json("data.page.next_cursor")]))->assertUnprocessable();
        $this->getJson($this->url($filters))->assertOk()->assertJsonPath("data.page.data.0.id", end($ids));
    }

    public function test_status_type_and_creation_dates_are_preserved_through_cursor_filters(): void {
        $wanted = $this->notification(["created_at" => "2026-12-01 23:59:59", "type" => "SubscriptionExpired"]);
        $this->notification(["created_at" => "2026-12-02 00:00:00", "type" => "SubscriptionExpired"]);
        $this->notification(["created_at" => "2026-12-01 12:00:00", "type" => "SubscriptionWelcome"]);
        $this->notification(["created_at" => "2026-12-01 13:00:00", "status" => "sent"]);
        $this->getJson($this->url(["status" => "failed", "type" => "SubscriptionExpired", "start_date" => "2026-12-01", "end_date" => "2026-12-01"]))
            ->assertOk()->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.id", $wanted->id);
        $this->getJson($this->url(["end_date" => "2026-12-01"]))->assertOk()->assertJsonCount(3, "data.page.data");
        foreach([["status" => "bad"], ["type" => "bad"], ["per_page" => 50], ["start_date" => "2026-02-30"], ["start_date" => "2026-12-02", "end_date" => "2026-12-01"], ["customer_id" => $this->otherCustomer], ["tenant_id" => 1], ["company_id" => 1]] as $invalid) $this->getJson($this->url($invalid))->assertUnprocessable();
    }

    public function test_detail_is_plain_text_without_large_embedded_data_and_retry_rechecks_under_lock(): void {
        $notification = $this->notification(["body" => '<head><style>PRIVATE CSS</style></head><script>alert(1)</script><p>Hola &amp; Ágata</p><p>&lt;img src=x onerror=alert(2)&gt;Contenido</p>', "last_error" => "SMTP temporal", "attempts" => 3]);
        $detail = $this->getJson($this->url()."/".$notification->id)->assertOk()->assertJsonPath("data.notification.can_retry", true)
            ->assertJsonMissingPath("data.notification.body")->assertJsonMissingPath("data.notification.extras_json");
        $this->assertStringContainsString("Hola & Ágata", $detail->json("data.notification.body_text"));
        foreach(["<script", "<img", "<style", "PRIVATE CSS", "alert(1)"] as $html) $this->assertStringNotContainsString($html, $detail->json("data.notification.body_text"));
        $queries = [];
        DB::listen(static function($event) use (&$queries): void { $queries[] = strtolower($event->sql); });
        $this->patchJson($this->url()."/".$notification->id."/retry")->assertOk()->assertJsonPath("bool", true)->assertJsonPath("data.notification.status", "pending")
            ->assertJsonPath("data.notification.attempts", 0)->assertJsonPath("data.notification.can_retry", false)->assertJsonMissingPath("data.notification.body");
        $fresh = $notification->fresh();
        $this->assertNull($fresh->last_error);
        $this->assertNull($fresh->failed_at);
        $this->assertSame($this->actor->id, $fresh->updated_by);
        $this->assertSame($notification->body, $fresh->body);
        $this->assertSame($notification->extras_json, $fresh->extras_json);
        $this->assertTrue(collect($queries)->contains(static fn($query) => str_contains($query, "subscription_emails") && str_contains($query, "for update")));
        $audit = DB::table("business_audit_logs")->where("module", "customers")->where("action", "retryNotification")->sole();
        $this->assertSame($this->actor->id, $audit->user_id);
        $this->assertSame($this->customer, json_decode($audit->context, true)["customer_id"]);
        $this->assertStringNotContainsString("body", $audit->before_data.$audit->after_data);
        $this->patchJson($this->url()."/".$notification->id."/retry")->assertConflict();
        $this->assertSame(1, DB::table("business_audit_logs")->where("action", "retryNotification")->count());
        foreach(["pending", "sent"] as $status) $this->patchJson($this->url()."/".$this->notification(["status" => $status])->id."/retry")->assertConflict();
        $this->patchJson($this->url()."/".$this->notification()->id."/retry", ["status" => "pending"])->assertUnprocessable();
    }

    public function test_notification_only_permission_exposes_identity_without_customer_crud_or_retry(): void {
        $notification = $this->notification();
        foreach([null, [], "view", [["view"]], ["view"]] as $actions) {
            $this->grant($actions);
            if($actions !== ["view"]) $this->getJson("/customers/init-params")->assertForbidden();
            $this->getJson($this->url())->assertForbidden();
            $this->patchJson($this->url()."/".$notification->id."/retry")->assertForbidden();
        }
        $this->grant(["notifications"]);
        $this->get("/customers")->assertOk();
        $this->getJson("/customers/init-params")->assertOk()->assertJsonPath("config.actions.notifications", true)->assertJsonPath("config.actions.retryNotification", false)->assertJsonPath("config.actions.view", false);
        $this->getJson("/customers/list?pagination=cursor")->assertOk()->assertJsonMissingPath("data.0.email");
        $this->getJson($this->url())->assertOk()->assertJsonPath("data.page.data.0.can_retry", false);
        $this->getJson($this->url()."/".$notification->id)->assertOk();
        $this->getJson("/customers/".$this->customer)->assertForbidden();
        $this->getJson("/customers/".$this->customer."/history")->assertForbidden();
        $this->postJson("/customers", [])->assertForbidden();
        $this->postJson("/customers/import", [])->assertForbidden();
        $this->postJson("/customers/exports")->assertForbidden();
        $this->patchJson($this->url()."/".$notification->id."/retry")->assertForbidden();
        $this->grant(["notifications", "retryNotification"]);
        $this->getJson($this->url())->assertOk()->assertJsonPath("data.page.data.0.can_retry", true);
    }

    public function test_cursor_rejects_changed_filters_customer_actor_session_branches_tampering_and_expiry(): void {
        for($index = 0; $index < 12; $index++) $this->notification();
        $first = $this->getJson($this->url())->assertOk();
        $token = $first->json("data.page.next_cursor");
        $this->assertNotEmpty($token);
        $this->getJson($this->url(["status" => "failed", "cursor" => $token]))->assertUnprocessable();
        $this->getJson("/customers/{$this->otherCustomer}/notifications?".http_build_query(["cursor" => $token]))->assertUnprocessable();
        $this->getJson($this->url(["cursor" => substr($token, 0, -5)."wrong"]))->assertUnprocessable();
        $payload = json_decode(Crypt::decryptString($token), true);
        $payload["expires"] = time() - 1;
        $this->getJson($this->url(["cursor" => Crypt::encryptString(json_encode($payload))]))->assertUnprocessable();
        $this->actor->session_version++;
        $this->getJson($this->url(["cursor" => $token]))->assertUnprocessable();
        $this->actor->session_version--;
        $other = $this->actor->replicate();
        $other->email = "other-actor@example.test";
        $other->document_number = "99881122";
        $other->save();
        $this->actingAs($other);
        $this->getJson($this->url(["cursor" => $token]))->assertUnprocessable();
        $this->actingAs($this->actor);
        $this->grant(["notifications", "retryNotification"]);
        DB::table("roles")->where("id", $this->actor->role_id)->update(["branch_scope_mode" => "restricted"]);
        $this->clearPermissions();
        $this->getJson($this->url(["cursor" => $token]))->assertUnprocessable();
    }

    public function test_branch_scope_filters_rows_detail_and_retry_and_new_actions_never_auto_grant_crud(): void {
        $valid = $this->notification();
        $otherBranch = (int) DB::table("branches")->insertGetId(["company_id" => DB::table("companies")->value("id"), "internal_code" => "NOTIFICATION-B", "name" => "Private branch"]);
        $hidden = $this->notification(["model_id" => $this->membership($this->customer, $otherBranch)]);
        $this->postJson("/roles", ["name" => "Notification-only profile", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 40, "actions" => ["notifications", "retryNotification"]]]])->assertCreated();
        $role = (int) DB::table("roles")->where("name", "Notification-only profile")->value("id");
        $this->assertSame(["notifications", "retryNotification"], json_decode(DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->value("actions"), true));
        $this->postJson("/roles", ["name" => "Invalid notification module", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 50, "actions" => ["notifications"]]]])->assertUnprocessable();
        $this->grant(["notifications", "retryNotification"]);
        DB::table("roles")->where("id", $this->actor->role_id)->update(["branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insertOrIgnore(["role_id" => $this->actor->role_id, "branch_id" => $this->branch, "status" => "active"]);
        $this->clearPermissions();
        $this->getJson($this->url())->assertOk()->assertJsonCount(1, "data.page.data")->assertJsonPath("data.page.data.0.id", $valid->id);
        $this->getJson($this->url()."/".$hidden->id)->assertNotFound();
        $this->patchJson($this->url()."/".$hidden->id."/retry")->assertNotFound();
        $this->assertFalse(Route::has("tracking_notifications.index"));
        $this->assertFalse(Route::has("tracking_notifications.retry"));
    }

    private function membership(int $customer, int $branch): int {
        return (int) DB::table("subscriptions")->insertGetId(["customer_id" => $customer, "branch_id" => $branch, "start_date" => now(), "end_date" => now()->addMonth(), "type" => "manual", "status" => "active"]);
    }

    private function notification(array $overrides = []): SubscriptionEmail {
        return SubscriptionEmail::query()->create(array_replace(["to" => "same@example.test", "subject" => "Aviso Ágata 李", "body" => "<p>Contenido privado</p>", "extras_json" => '{"private":"do not list"}', "type" => "SubscriptionExpired", "model_id" => (string) $this->subscription, "model_type" => Subscription::class, "status" => "failed", "attempts" => 2, "max_attempts" => 3, "failed_at" => now(), "created_at" => now()], $overrides));
    }

    private function url(array $filters = []): string {
        return "/customers/{$this->customer}/notifications".($filters === [] ? "" : "?".http_build_query($filters));
    }

    private function grant(array|string|null $actions): void {
        DB::table("roles")->where("id", $this->actor->role_id)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->actor->role_id, "sub_section_id" => 40], ["actions" => $actions === null ? null : json_encode($actions), "status" => "active"]);
        $this->clearPermissions();
    }

    private function clearPermissions(): void {
        RolePermissionService::clearRoleCache((int) $this->actor->role_id);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        CompanySectionService::clearTenantCache();
    }
}
