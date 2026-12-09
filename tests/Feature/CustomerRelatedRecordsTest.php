<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\Guest\{BookComplaint as GuestBookComplaint};
use App\Models\System\Organizations\{BookComplaint, User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Customers\Customers\{CustomerRelatedCursor};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext, TenantStoragePath};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Storage};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerRelatedRecordsTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $customer;
    private int $other;
    private int $branch;
    private int $documentType;

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->documentType = (int) DB::table("identity_document_types")->where("code", "dni")->value("id");
        $this->branch = (int) DB::table("branches")->value("id");
        $this->customer = $this->customer("08812001");
        $this->other = $this->customer("08812002");
        app(TenantContext::class)->set(new TenantDatabase(["id" => 991, "public_id" => "11111111-2222-4333-8444-555555555555", "slug" => "related-testing", "status" => "active"]));
    }

    public function test_memberships_have_bounded_cursor_pages_filters_and_lazy_detail(): void {
        for($i = 0; $i < 13; $i++) $this->subscription(["created_at" => "2026-12-01 10:00:00"]);
        $foreign = $this->subscription(["customer_id" => $this->other]);
        $queries = [];
        DB::listen(static function($event) use (&$queries): void { $queries[] = $event->sql; });
        $first = $this->getJson($this->url("subscriptions"))->assertOk()->assertJsonCount(10, "data.page.data")->assertJsonPath("data.page.per_page", 10)->assertJsonPath("data.as_of_date", now()->toDateString());
        $row = $first->json("data.page.data.0");
        foreach(["observation", "motive", "created_by", "sale", "customer"] as $field) $this->assertArrayNotHasKey($field, $row);
        $this->assertSame([], array_values(array_filter($queries, static fn($sql) => str_contains(strtolower($sql), "count(*)") || str_contains($sql, "`observation`"))));
        $second = $this->getJson($first->json("data.page.next_page_url"))->assertOk()->assertJsonCount(3, "data.page.data");
        $this->getJson($second->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $first->json("data.page.data"));
        $ascending = $this->getJson($this->url("subscriptions")."?sort_direction=asc&status=active")->assertOk();
        $ascendingNext = $this->getJson($ascending->json("data.page.next_page_url"))->assertOk();
        $ascendingIds = [...array_column($ascending->json("data.page.data"), "id"), ...array_column($ascendingNext->json("data.page.data"), "id")];
        $descendingIds = [...array_column($first->json("data.page.data"), "id"), ...array_column($second->json("data.page.data"), "id")];
        $this->assertSame(array_reverse($descendingIds), $ascendingIds);
        $this->getJson($ascendingNext->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $ascending->json("data.page.data"));
        $this->getJson($this->url("subscriptions")."?status=active&cursor=".urlencode($ascending->json("data.page.next_cursor")))->assertUnprocessable();
        $this->getJson($this->url("subscriptions")."?start_date=2026-12-01&end_date=2026-12-01&type=manual&status=active")->assertOk()->assertJsonCount(10, "data.page.data");
        $this->getJson($this->url("subscriptions")."?start_date=2030-01-01")->assertOk()->assertJsonCount(0, "data.page.data")->assertJsonPath("data.page.has_next_page", false);
        $detail = $this->getJson($this->url("subscriptions")."/".$row["id"])->assertOk()->assertJsonPath("data.as_of_date", now()->toDateString());
        $this->assertSame("Nota privada de membresía", $detail->json("data.subscription.observation"));
        $this->getJson($this->url("subscriptions")."/".$foreign)->assertNotFound();
    }

    public function test_expired_active_and_future_memberships_preserve_model_status_without_writes(): void {
        $expired = $this->subscription(["end_date" => now()->subDays(3)->toDateTimeString(), "attendance_limit_per_day" => null]);
        $future = $this->subscription(["start_date" => now()->addDays(5)->toDateTimeString(), "end_date" => now()->addDays(35)->toDateTimeString()]);
        $old = $this->getJson($this->url("subscriptions")."/".$expired)->assertOk()->assertJsonPath("data.subscription.status", "active")->assertJsonPath("data.subscription.attendance_limit_per_day", null);
        $this->assertLessThan(0, $old->json("data.subscription.remaining_days"));
        $this->assertNotEmpty($old->json("data.subscription.remaining_time_label"));
        $next = $this->getJson($this->url("subscriptions")."/".$future)->assertOk();
        $this->assertGreaterThan(0, $next->json("data.subscription.remaining_days"));
        $this->assertSame("active", DB::table("subscriptions")->where("id", $expired)->value("status"));
    }

    public function test_membership_as_of_date_uses_the_current_business_timezone_for_list_and_detail(): void {
        $instant = CarbonImmutable::parse("2026-12-03 10:30:00", "UTC");
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);
        try {
            $subscription = $this->subscription();
            foreach(["Pacific/Kiritimati" => "2026-12-04", "America/Lima" => "2026-12-03"] as $timezone => $day) {
                DB::table("company_settings")->updateOrInsert(["company_id" => app(TenantCompanyContext::class)->id(), "group" => "localization", "key" => "timezone"], ["value" => $timezone, "value_type" => "string", "status" => "active"]);
                CompanySettingService::clearCache();
                $this->getJson($this->url("subscriptions"))->assertOk()->assertJsonPath("data.as_of_date", $day);
                $this->getJson($this->url("subscriptions")."/".$subscription)->assertOk()->assertJsonPath("data.as_of_date", $day);
            }
        }finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            CompanySettingService::clearCache();
        }
    }

    public function test_complaints_are_stably_linked_and_keep_the_declared_snapshot_after_document_edit(): void {
        for($i = 0; $i < 13; $i++) $this->complaint(["created_at" => "2026-12-01 10:00:00"]);
        $foreign = $this->complaint(["document_number" => "08812002"]);
        $unlinked = $this->complaint();
        DB::table("book_complaints")->where("id", $unlinked)->update(["customer_id" => null]);
        $first = $this->getJson($this->url("complaints"))->assertOk()->assertJsonCount(10, "data.page.data");
        $row = $first->json("data.page.data.0");
        foreach(["description", "request", "admin_response", "attachments", "status_histories", "submitted_ip", "email"] as $field) $this->assertArrayNotHasKey($field, $row);
        $second = $this->getJson($first->json("data.page.next_page_url"))->assertOk()->assertJsonCount(3, "data.page.data");
        $this->getJson($second->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $first->json("data.page.data"));
        $this->getJson($this->url("complaints")."/".$foreign)->assertNotFound();
        DB::table("customers")->where("id", $this->customer)->update(["document_number" => "08812999", "name" => "Nombre actual cambiado"]);
        $newOwner = $this->customer("08812001");
        $detail = $this->getJson($this->url("complaints")."/".$row["id"])->assertOk()->assertJsonPath("data.complaint.declared_identity_differs", true);
        $this->assertSame("08812001", $detail->json("data.complaint.declared_customer.document_number"));
        $this->assertSame("Declarante original Ñandú", $detail->json("data.complaint.declared_customer.name"));
        $this->getJson("/customers/{$newOwner}/complaints")->assertOk()->assertJsonCount(0, "data.page.data");
        $this->assertSame($this->customer, (int) DB::table("book_complaints")->where("id", $row["id"])->value("customer_id"));
        $this->assertNull(DB::table("book_complaints")->where("id", $unlinked)->value("customer_id"));
    }

    public function test_complaint_filters_keep_inclusive_dates_and_three_cursor_pages_after_navigation(): void {
        $ids = [];
        for($i = 0; $i < 23; $i++) {
            $ids[] = $this->complaint(["created_at" => $i === 22 ? "2026-12-01 23:59:59" : "2026-12-01 00:00:00"]);
        }
        foreach([
            ["created_at" => "2026-11-30 23:59:59"],
            ["created_at" => "2026-12-02 00:00:00"],
            ["created_at" => "2026-12-01 10:00:00", "type" => "complaint"],
            ["created_at" => "2026-12-01 10:00:00", "status" => "resolved"],
            ["created_at" => "2026-12-01 10:00:00", "document_number" => "08812002"],
        ] as $excluded) $this->complaint($excluded);
        $unlinked = $this->complaint(["created_at" => "2026-12-01 10:00:00"]);
        DB::table("book_complaints")->where("id", $unlinked)->update(["customer_id" => null]);
        $before = DB::table("book_complaints")->orderBy("id")->get()->map(static fn($row) => (array) $row)->all();
        $query = "?status=pending&type=claim&branch_id={$this->branch}&start_date=2026-12-01&end_date=2026-12-01";
        $first = $this->getJson($this->url("complaints").$query)->assertOk()->assertJsonCount(10, "data.page.data");
        $second = $this->getJson($first->json("data.page.next_page_url"))->assertOk()->assertJsonCount(10, "data.page.data");
        $third = $this->getJson($second->json("data.page.next_page_url"))->assertOk()->assertJsonCount(3, "data.page.data")->assertJsonPath("data.page.has_next_page", false);
        $actual = array_merge($first->json("data.page.data"), $second->json("data.page.data"), $third->json("data.page.data"));
        $this->assertSame(array_reverse($ids), array_column($actual, "id"));
        $back = $this->getJson($third->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $second->json("data.page.data"));
        $this->getJson($back->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $first->json("data.page.data"));
        $changed = str_replace("status=pending", "status=resolved", $first->json("data.page.next_page_url"));
        $this->getJson($changed)->assertUnprocessable();
        $this->getJson($this->url("complaints")."?type=unknown")->assertUnprocessable();
        $this->getJson($this->url("complaints")."?status=unknown")->assertUnprocessable();
        $this->getJson($this->url("complaints").$query."&start_date=2030-01-01&end_date=2030-01-01")->assertOk()->assertJsonCount(0, "data.page.data");
        $after = DB::table("book_complaints")->orderBy("id")->get()->map(static fn($row) => (array) $row)->all();
        $this->assertSame($before, $after);
    }

    public function test_both_creation_channels_ignore_spoofed_links_and_customer_deletion_preserves_declarations(): void {
        $system = $this->complaint(["customer_id" => $this->other]);
        $attributes = (array) DB::table("book_complaints")->where("id", $system)->first();
        unset($attributes["id"]);
        $attributes["customer_id"] = $this->other;
        $attributes["tracking_code"] = "GUEST-".bin2hex(random_bytes(8));
        $guest = GuestBookComplaint::create($attributes);
        $this->assertSame($this->customer, (int) DB::table("book_complaints")->where("id", $system)->value("customer_id"));
        $this->assertSame($this->customer, (int) $guest->customer_id);
        $generic = DB::table("customers")->where("name", "Cliente varios")->sole();
        $unlinked = $this->complaint(["identity_document_type_id" => $generic->identity_document_type_id, "document_number" => $generic->document_number, "customer_id" => $this->customer]);
        $this->assertNull(DB::table("book_complaints")->where("id", $unlinked)->value("customer_id"));
        DB::table("customers")->where("id", $this->customer)->delete();
        foreach([$system, $guest->id] as $id) {
            $record = DB::table("book_complaints")->where("id", $id)->sole();
            $this->assertNull($record->customer_id);
            $this->assertSame("08812001", $record->document_number);
            $this->assertSame("Declarante original Ñandú", $record->name);
        }
    }

    public function test_attachment_download_rechecks_customer_case_branch_and_tenant_storage_path(): void {
        Storage::fake("local");
        $complaint = $this->complaint();
        $foreign = $this->complaint(["document_number" => "08812002"]);
        $path = TenantStoragePath::for("complaints/{$complaint}/proof.txt");
        Storage::disk("local")->put($path, "Private local evidence");
        $attachment = DB::table("book_complaint_attachments")->insertGetId(["book_complaint_id" => $complaint, "file_name" => "prueba.txt", "mime_type" => "text/plain", "file_size" => 22, "file_path" => $path]);
        $url = $this->url("complaints")."/{$complaint}/attachments/{$attachment}/download";
        $this->grant([40 => ["history"], 45 => ["view"]]);
        $this->get($url)->assertOk()->assertDownload("prueba.txt");
        $this->get("/book-complaints/attachments/{$attachment}")->assertOk()->assertDownload("prueba.txt");
        $this->getJson($this->url("complaints")."/{$foreign}/attachments/{$attachment}/download")->assertNotFound();
        $this->getJson("/customers/{$this->other}/complaints/{$complaint}/attachments/{$attachment}/download")->assertNotFound();
        DB::table("book_complaint_attachments")->where("id", $attachment)->update(["file_path" => "tenants/foreign/complaints/{$complaint}/proof.txt"]);
        $this->getJson($url)->assertNotFound();
        $this->getJson("/book-complaints/attachments/{$attachment}")->assertNotFound();
    }

    public function test_permissions_require_both_existing_customer_access_and_the_related_domain_view(): void {
        foreach([[40 => ["view"]], [42 => ["view"], 45 => ["view"]], [40 => ["notifications"], 42 => ["view"], 45 => ["view"]]] as $index => $grants) {
            $this->grant($grants);
            $config = $this->getJson("/customers/init-params");
            if($index === 1) $config->assertForbidden();
            else $config->assertOk()->assertJsonPath("config.actions.subscriptions", $index === 2)->assertJsonPath("config.actions.complaints", $index === 2);
            foreach(["subscriptions", "complaints"] as $resource) {
                $response = $this->getJson($this->url($resource));
                $index === 2 ? $response->assertOk() : $response->assertForbidden();
                $detail = $this->getJson($this->url($resource)."/999999");
                $index === 2 ? $detail->assertNotFound() : $detail->assertForbidden();
            }
        }
        $this->getJson("/customers/{$this->customer}")->assertForbidden();
        $this->postJson("/customers", [])->assertForbidden();
    }

    public function test_branch_scope_is_applied_before_pages_details_choices_and_downloads(): void {
        $otherBranch = (array) DB::table("branches")->where("id", $this->branch)->first();
        unset($otherBranch["id"]);
        $otherBranch["name"] = "Sucursal restringida";
        $otherBranch["internal_code"] = "QA-OTHER";
        $branch = (int) DB::table("branches")->insertGetId($otherBranch);
        $subscription = $this->subscription(["branch_id" => $branch]);
        $complaint = $this->complaint(["branch_id" => $branch]);
        $role = $this->grant([40 => ["history"], 42 => ["view"], 45 => ["view", "update"]]);
        DB::table("roles")->where("id", $role)->update(["branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $this->branch, "status" => "active"]);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        foreach(["subscriptions" => $subscription, "complaints" => $complaint] as $resource => $record) {
            $page = $this->getJson($this->url($resource))->assertOk()->assertJsonCount(0, "data.page.data");
            $this->assertNotContains($branch, array_column($page->json("data.available_branches"), "id"));
            $this->getJson($this->url($resource)."/".$record)->assertNotFound();
            $this->getJson($this->url($resource)."?branch_id=".$branch)->assertForbidden();
        }
        $this->getJson($this->url("complaints")."/{$complaint}/attachments/1/download")->assertNotFound();
        $this->getJson("/book-complaints/list")->assertOk()->assertJsonCount(0, "data");
        $this->patchJson("/book-complaints/{$complaint}", ["status" => "in_progress"])->assertNotFound();
        $this->assertSame("pending", DB::table("book_complaints")->where("id", $complaint)->value("status"));
        Storage::fake("local");
        $path = TenantStoragePath::for("complaints/{$complaint}/foreign.txt");
        Storage::disk("local")->put($path, "Outside allowed branch");
        $attachment = DB::table("book_complaint_attachments")->insertGetId(["book_complaint_id" => $complaint, "file_name" => "foreign.txt", "mime_type" => "text/plain", "file_size" => 22, "file_path" => $path]);
        $this->getJson("/book-complaints/attachments/{$attachment}")->assertNotFound();
        $this->getJson($this->url("complaints")."/{$complaint}/attachments/{$attachment}/download")->assertNotFound();
    }

    public function test_filters_and_cursors_reject_changed_customer_resource_actor_session_or_scope(): void {
        for($i = 0; $i < 12; $i++) $this->subscription();
        $first = $this->getJson($this->url("subscriptions"))->assertOk();
        $cursor = $first->json("data.page.next_cursor");
        foreach(["per_page=25", "status=unknown", "type=unknown", "branch_id=all", "start_date=2026-02-30", "start_date=2026-12-02&end_date=2026-12-01", "customer_id=".$this->other, "company_id=1", "tenant_id=other", "cursor=bad"] as $query) $this->getJson($this->url("subscriptions")."?".$query)->assertUnprocessable();
        foreach([$this->url("complaints"), "/customers/{$this->other}/subscriptions", $this->url("subscriptions")."?status=inactive", $this->url("subscriptions")."?branch_id=".$this->branch] as $url) $this->getJson($url.(str_contains($url, "?") ? "&" : "?")."cursor=".urlencode($cursor))->assertUnprocessable();
        $expired = CustomerRelatedCursor::encode((object) ["id" => 1], CustomerRelatedCursor::context("subscriptions", $this->customer, (int) $this->actor->id, (int) $this->actor->session_version, ["status" => "all", "type" => "all", "branch_id" => null, "start_date" => null, "end_date" => null], null), time() - 1, false);
        $this->getJson($this->url("subscriptions")."?cursor=".urlencode($expired))->assertUnprocessable();
        $otherActor = $this->actor->replicate();
        $otherActor->email = "related-reader@example.test";
        $otherActor->document_number = "90000888";
        $otherActor->save();
        $this->actingAs($otherActor);
        $this->getJson($this->url("subscriptions")."?cursor=".urlencode($cursor))->assertUnprocessable();
        $this->actor->update(["session_version" => $this->actor->session_version + 1]);
        $this->actingAs($this->actor->fresh());
        $this->getJson($this->url("subscriptions")."?cursor=".urlencode($cursor))->assertUnprocessable();
    }

    private function customer(string $document): int {
        return (int) DB::table("customers")->insertGetId(["identity_document_type_id" => $this->documentType, "document_number" => $document, "name" => "Cliente Ñandú", "email" => "same@example.test", "status" => "active"]);
    }

    private function subscription(array $changes = []): int {
        return (int) DB::table("subscriptions")->insertGetId(array_replace(["customer_id" => $this->customer, "branch_id" => $this->branch, "start_date" => now()->subDay(), "end_date" => now()->addMonth(), "duration_type" => "month", "duration_value" => 1, "type" => "manual", "status" => "active", "observation" => "Nota privada de membresía", "created_by" => $this->actor->id, "created_at" => now()], $changes));
    }

    private function complaint(array $changes = []): int {
        return (int) BookComplaint::create(array_replace(["identity_document_type_id" => $this->documentType, "document_number" => "08812001", "name" => "Declarante original Ñandú", "email" => "same@example.test", "branch_id" => $this->branch, "type" => "claim", "status" => "pending", "description" => "Descripción legal larga <script>no ejecutar</script>", "request" => "Solución solicitada", "tracking_code" => bin2hex(random_bytes(8)), "created_at" => now()], $changes))->id;
    }

    private function grant(array $grants): int {
        $role = (int) DB::table("roles")->insertGetId(["slug" => "related-".bin2hex(random_bytes(4)), "name" => "Related reader", "is_full_access" => false, "status" => "active"]);
        foreach($grants as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions, JSON_THROW_ON_ERROR), "status" => "active"]);
        $this->actor->update(["role_id" => $role]);
        RolePermissionService::clearRoleCache($role);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        $this->actingAs($this->actor->fresh());

        return $role;
    }

    private function url(string $resource): string {
        return "/customers/{$this->customer}/{$resource}";
    }
}
