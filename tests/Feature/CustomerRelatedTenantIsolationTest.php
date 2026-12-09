<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{BookComplaint, User};
use App\Services\System\Customers\Customers\{CustomerComplaintLink};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantStoragePath};
use Illuminate\Support\Facades\{DB, Storage};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CustomerRelatedTenantIsolationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private array $customers = [];
    private ?string $loggedSource = null;
    private array $artifactPaths = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $type = DB::table("identity_document_types")->where("code", "dni")->value("id");
            $branch = DB::table("branches")->value("id");
            $this->customers[$source] = (int) DB::table("customers")->insertGetId(["identity_document_type_id" => $type, "document_number" => "08812001", "name" => "Tenant ".$source, "status" => "active"]);
            for($i = 0; $i < 12; $i++) {
                DB::table("subscriptions")->insert(["customer_id" => $this->customers[$source], "branch_id" => $branch, "start_date" => now(), "end_date" => now()->addMonth(), "type" => "manual", "status" => "active"]);
                BookComplaint::create(["identity_document_type_id" => $type, "document_number" => "08812001", "name" => "Declared ".$source, "branch_id" => $branch, "type" => "claim", "description" => "Private ".$source, "tracking_code" => "QA-".$source."-".$i, "status" => "pending"]);
            }
        }
    }

    protected function tearDown(): void {
        try {
            foreach($this->artifactPaths as $path) {
                $owned = array_filter(["a", "b"], fn($source) => str_starts_with($path, "tenants/".$this->fixture->tenant($source)["public_id"]."/"));
                if(!$owned) throw new \RuntimeException("Refusing to remove an unowned attachment fixture.");
                Storage::disk("local")->delete($path);
            }
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_backfill_and_read_only_sections_preserve_exact_document_links_and_real_tenant_context(): void {
        $this->fixture->connect("a");
        $migration = require database_path("migrations/2026_12_03_000003_link_customer_complaints.php");
        $migration->down();
        $type = (int) DB::table("identity_document_types")->where("code", "dni")->value("id");
        $branch = (int) DB::table("branches")->value("id");
        DB::statement("ALTER TABLE customers ADD INDEX related_test_document_type_idx (identity_document_type_id)");
        DB::statement("ALTER TABLE customers DROP INDEX customers_identity_document_unique");
        foreach(["08819999", "08819999", "00001234", "Ñ東京001", ""] as $document) DB::table("customers")->insert(["identity_document_type_id" => $type, "document_number" => $document, "name" => "Historical candidate", "status" => "active"]);
        $generic = DB::table("customers")->where("name", "Cliente varios")->sole();
        $ids = [];
        foreach(["ambiguous" => [$type, "08819999"], "leading_zero_mismatch" => [$type, "1234"], "unicode_exact" => [$type, "Ñ東京001"], "unicode_fold_mismatch" => [$type, "N東京001"], "empty" => [$type, ""], "generic" => [$generic->identity_document_type_id, $generic->document_number]] as $case => [$documentType, $document]) {
            $ids[$case] = DB::table("book_complaints")->insertGetId(["branch_id" => $branch, "identity_document_type_id" => $documentType, "document_number" => $document, "name" => "Same name must not link", "email" => "same@example.test", "type" => "claim", "description" => "Immutable ".$case, "tracking_code" => "LEGACY-".$case, "status" => "pending"]);
        }
        $snapshots = DB::table("book_complaints")->orderBy("id")->get()->map(static fn($row) => (array) $row)->all();
        $migration->up();
        foreach($ids as $case => $id) {
            $linked = DB::table("book_complaints")->where("id", $id)->value("customer_id");
            $case === "unicode_exact" ? $this->assertNotNull($linked) : $this->assertNull($linked, $case);
        }
        foreach(DB::table("book_complaints")->orderBy("id")->get() as $i => $row) $this->assertSame($snapshots[$i], array_diff_key((array) $row, ["customer_id" => true]));
        $this->assertNull(CustomerComplaintLink::resolve($type, "08819999"));
        $this->assertNull(CustomerComplaintLink::resolve((int) $generic->identity_document_type_id, $generic->document_number));
        $this->assertSame($this->customers["a"], CustomerComplaintLink::resolve($type, "08812001"));
        $this->assertSame($this->customers["a"], $this->customers["b"]);

        $this->login("a");
        $cursors = [];
        foreach(["subscriptions", "complaints"] as $resource) {
            $first = $this->read("a", $resource)->assertOk()->assertJsonCount(10, "data.page.data");
            $cursors[$resource] = $first->json("data.page.next_cursor");
            $this->read("a", $resource, "?cursor=".urlencode($cursors[$resource]))->assertOk()->assertJsonCount(2, "data.page.data");
        }
        auth("web")->forgetUser();
        $this->getJson($this->fixture->url("b", "/customers/{$this->customers['b']}/complaints"))->assertUnauthorized();
        $this->login("b");
        foreach(["subscriptions", "complaints"] as $resource) {
            $this->read("b", $resource)->assertOk()->assertJsonPath("data.customer.name", "Tenant b");
            $this->read("b", $resource, "?cursor=".urlencode($cursors[$resource]))->assertUnprocessable();
        }
        $this->read("b", "complaints", "/1")->assertOk()->assertJsonPath("data.complaint.description", "Private b");
        $this->read("b", "complaints", "/".$ids["unicode_exact"])->assertNotFound();
        $this->assertSame(12, DB::connection("customer_transfer_b")->table("book_complaints")->count());
        $this->assertSame(18, DB::connection("customer_transfer_a")->table("book_complaints")->count());
    }

    public function test_real_kernel_reader_downloads_own_tenant_file_and_rechecks_permissions(): void {
        $cases = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $branch = (int) DB::table("branches")->value("id");
            $otherBranch = (array) DB::table("branches")->where("id", $branch)->first();
            unset($otherBranch["id"]);
            $otherBranch["internal_code"] = "RELATED-RESTRICTED";
            $otherBranch["name"] = "Restricted branch ".$source;
            $otherBranchId = (int) DB::table("branches")->insertGetId($otherBranch);
            $role = (int) DB::table("roles")->insertGetId(["slug" => "related-kernel-reader", "name" => "Related kernel reader", "is_full_access" => false, "branch_scope_mode" => "restricted", "status" => "active"]);
            foreach([40 => ["history"], 42 => ["view"], 45 => ["view"]] as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions, JSON_THROW_ON_ERROR), "status" => "active"]);
            DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $branch, "status" => "active"]);
            $reader = User::query()->where("email", "admin@example.test")->firstOrFail()->replicate();
            $reader->role_id = $role;
            $reader->email = "related-reader@example.test";
            $reader->document_number = "90000888";
            $reader->password = "password";
            $reader->save();
            $customer = DB::table("customers")->where("id", $this->customers[$source])->sole();
            $allowed = (int) DB::table("book_complaints")->where("customer_id", $customer->id)->max("id");
            $blocked = BookComplaint::create(["branch_id" => $otherBranchId, "identity_document_type_id" => $customer->identity_document_type_id, "document_number" => $customer->document_number, "name" => $customer->name, "type" => "claim", "tracking_code" => "BRANCH-".$source, "description" => "Outside reader branch", "status" => "pending"]);
            DB::table("subscriptions")->insert(["customer_id" => $customer->id, "branch_id" => $otherBranchId, "start_date" => now(), "end_date" => now()->addMonth(), "type" => "manual", "status" => "active"]);
            $path = TenantStoragePath::for("complaints/{$allowed}/kernel-proof.txt");
            $this->artifactPaths[] = $path;
            $contents = "Private real-file proof for tenant ".$source;
            Storage::disk("local")->put($path, $contents);
            $attachment = (int) DB::table("book_complaint_attachments")->insertGetId(["book_complaint_id" => $allowed, "file_name" => "proof-{$source}.txt", "file_path" => $path, "mime_type" => "text/plain", "file_size" => strlen($contents)]);
            $cases[$source] = ["role" => $role, "reader" => (int) $reader->id, "allowed" => $allowed, "blocked" => (int) $blocked->id, "branch" => $branch, "other_branch" => $otherBranchId, "attachment" => $attachment, "path" => $path, "contents" => $contents];
        }
        $cursors = [];
        foreach(["a", "b"] as $source) {
            $this->login($source, "related-reader@example.test");
            $case = $cases[$source];
            $this->getJson($this->fixture->url($source, "/customers/{$this->customers[$source]}"))->assertForbidden();
            $this->getJson($this->fixture->url($source, "/customers/init-params"))->assertOk()->assertJsonPath("config.actions.view", false)->assertJsonPath("config.actions.subscriptions", true)->assertJsonPath("config.actions.complaints", true);
            foreach(["subscriptions", "complaints"] as $resource) {
                $first = $this->read($source, $resource)->assertOk()->assertJsonCount(10, "data.page.data");
                if($source === "a") $cursors[$resource] = $first->json("data.page.next_cursor");
                else $this->read($source, $resource, "?cursor=".urlencode($cursors[$resource]))->assertUnprocessable();
                $next = $this->getJson($first->json("data.page.next_page_url"))->assertOk()->assertJsonCount(2, "data.page.data");
                $this->getJson($next->json("data.page.prev_page_url"))->assertOk()->assertJsonPath("data.page.data", $first->json("data.page.data"));
                $this->read($source, $resource, "?branch_id=".$case["other_branch"])->assertForbidden();
            }
            $this->read($source, "complaints", "/".$case["blocked"])->assertNotFound();
            $this->read($source, "complaints", "/".$case["allowed"])->assertOk()->assertJsonPath("data.complaint.description", "Private ".$source);
            $url = $this->fixture->url($source, "/customers/{$this->customers[$source]}/complaints/{$case['allowed']}/attachments/{$case['attachment']}/download");
            $download = $this->get($url)->assertOk()->assertDownload("proof-{$source}.txt");
            ob_start();
            $download->baseResponse->sendContent();
            $this->assertSame($case["contents"], ob_get_clean());
            if($source === "b") {
                DB::table("book_complaint_attachments")->where("id", $case["attachment"])->update(["file_path" => $cases["a"]["path"]]);
                $this->getJson($url)->assertNotFound();
                DB::table("book_complaint_attachments")->where("id", $case["attachment"])->update(["file_path" => $case["path"]]);
                DB::table("role_sub_sections")->where("role_id", $case["role"])->where("sub_section_id", 45)->update(["status" => "inactive"]);
                RolePermissionService::clearRoleCache($case["role"]);
                CompanySectionService::clearCache();
                AccessScopeService::clearUserCache($case["reader"]);
                $this->getJson($url)->assertForbidden();
                $this->read($source, "complaints")->assertForbidden();
                $this->read($source, "complaints", "/".$case["allowed"])->assertForbidden();
                $this->read($source, "subscriptions")->assertOk();
            }
        }
    }

    private function login(string $source, string $email = "admin@example.test"): void {
        if($this->loggedSource !== null) {
            auth("web")->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, "/logout"))->assertRedirect();
        }
        auth("web")->forgetUser();
        $this->post($this->fixture->url($source, "/login"), ["email" => $email, "password" => "password"])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function read(string $source, string $resource, string $suffix = "") {
        auth("web")->forgetUser();

        return $this->getJson($this->fixture->url($source, "/customers/{$this->customers[$source]}/{$resource}".$suffix));
    }
}
