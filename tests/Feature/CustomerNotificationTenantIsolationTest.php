<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Customers\{Subscription};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** Real tenant resolver, sessions and permissions against three guarded disposable schemas. */
final class CustomerNotificationTenantIsolationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private array $customers = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $type = DB::table("identity_document_types")->where("code", "dni")->value("id");
            $customer = (int) DB::table("customers")->insertGetId(["identity_document_type_id" => $type, "document_number" => "08812001", "name" => "Cliente ".$source, "email" => "same@example.test", "status" => "active"]);
            $this->customers[$source] = $customer;
            $subscription = DB::table("subscriptions")->insertGetId(["customer_id" => $customer, "branch_id" => DB::table("branches")->value("id"), "start_date" => now(), "end_date" => now()->addMonth(), "type" => "manual", "status" => "active"]);
            for($index = 0; $index < ($source === "a" ? 13 : 12); $index++) DB::table("subscription_emails")->insert([
                "model_type" => Subscription::class, "model_id" => (string) $subscription, "to" => "same@example.test", "subject" => "Tenant ".$source." #".$index,
                "body" => "<p>Private ".$source." body</p>", "extras_json" => '{"customer":{"id":999}}', "type" => "SubscriptionWelcome", "status" => "failed", "created_at" => now(),
            ]);
        }
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_customer_notifications_and_retry_never_cross_tenant_or_permission_context(): void {
        $this->assertSame($this->customers["a"], $this->customers["b"]);
        $this->login("a");
        $a = $this->read("a", $this->path("a"))->assertOk()->assertJsonCount(10, "data.page.data");
        $this->assertStringContainsString("Tenant a", $a->getContent());
        $this->assertStringNotContainsString("Tenant b", $a->getContent());
        $cursor = $a->json("data.page.next_cursor");
        $this->assertNotEmpty($cursor);
        $this->read("a", $this->path("a")."/1")->assertOk()->assertJsonPath("data.notification.body_text", "Private a body");
        auth("web")->forgetUser();
        $this->getJson($this->fixture->url("b", $this->path("b")))->assertUnauthorized();

        $this->login("b");
        $b = $this->read("b", $this->path("b"))->assertOk();
        $this->assertStringContainsString("Tenant b", $b->getContent());
        $this->assertStringNotContainsString("Tenant a", $b->getContent());
        $this->read("b", $this->path("b")."?".http_build_query(["cursor" => $cursor]))->assertUnprocessable();
        $this->read("b", $this->path("b")."/13")->assertNotFound();
        $this->retry("b", 13)->assertNotFound();
        $this->retry("b", 1)->assertOk()->assertJsonPath("data.notification.status", "pending");
        $this->assertSame("pending", DB::connection("customer_transfer_b")->table("subscription_emails")->where("id", 1)->value("status"));
        $this->assertSame("failed", DB::connection("customer_transfer_a")->table("subscription_emails")->where("id", 1)->value("status"));

        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        DB::table("roles")->where("id", $actor->role_id)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->where("role_id", $actor->role_id)->where("sub_section_id", 40)->update(["actions" => '["notifications"]']);
        RolePermissionService::clearRoleCache((int) $actor->role_id);
        CompanySectionService::clearTenantCache();
        $this->read("b", "/customers/init-params")->assertOk()->assertJsonPath("config.actions.notifications", true)->assertJsonPath("config.actions.retryNotification", false)->assertJsonPath("config.actions.view", false);
        $this->retry("b", 2)->assertForbidden();
        $this->read("b", $this->path("b"))->assertOk();
        DB::table("role_sub_sections")->where("role_id", $actor->role_id)->where("sub_section_id", 40)->update(["actions" => '["view"]']);
        RolePermissionService::clearRoleCache((int) $actor->role_id);
        $this->read("b", $this->path("b"))->assertForbidden();

        $this->login("a");
        $this->read("a", $this->path("a"))->assertOk();
        $this->assertSame(13, DB::connection("customer_transfer_a")->table("subscription_emails")->count());
        $this->assertSame(12, DB::connection("customer_transfer_b")->table("subscription_emails")->count());
        file_put_contents($this->fixture->directory()."/customer-notifications-proof.json", json_encode(["same_local_customer_ids" => true, "same_email_not_used_as_scope" => true,
            "tenant_cursor_rejected" => true, "cross_tenant_session_rejected" => true, "retry_only_in_selected_tenant" => true, "revoked_permissions_checked" => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function login(string $source): void {
        auth("web")->forgetUser();
        $this->post($this->fixture->url($source, "/login"), ["email" => "admin@example.test", "password" => "password"])->assertRedirect();
    }

    private function read(string $source, string $path) {
        auth("web")->forgetUser();

        return $this->getJson($this->fixture->url($source, $path));
    }

    private function retry(string $source, int $id) {
        auth("web")->forgetUser();

        return $this->patchJson($this->fixture->url($source, $this->path($source)."/".$id."/retry"));
    }

    private function path(string $source): string {
        return "/customers/".$this->customers[$source]."/notifications";
    }
}
