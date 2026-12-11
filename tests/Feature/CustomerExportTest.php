<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, ShareTenantAnnouncements, TrustHosts};
use App\Models\System\Customers\{Customer, CustomerExport};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Exports\{StreamingXlsxWriter};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Filesystem\{Filesystem};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{Str};
use PhpOffice\PhpSpreadsheet\{IOFactory};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerExportTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private string $directory;
    private int $documentType;
    private int $documentSequence = 300;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::connection()->selectOne("SELECT DATABASE() AS current_database")->current_database);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->documentType = (int) DB::table("identity_document_types")->where("code", "dni")->value("id");
        $this->directory = storage_path("framework/testing/customer-exports-".bin2hex(random_bytes(8)));
        config(["customer-exports.path" => $this->directory, "customer-exports.chunk_size" => 2]);
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);

    }

    protected function tearDown(): void {

        try {
            app(TenantContext::class)->set(null);
            $base = realpath(storage_path("framework/testing"));
            $directory = realpath($this->directory ?? "");
            if($base !== false && $directory !== false && !is_link($this->directory)
                && str_starts_with($directory, $base.DIRECTORY_SEPARATOR) && preg_match('/\Acustomer-exports-[a-f0-9]{16}\z/D', basename($directory))) {
                (new Filesystem)->deleteDirectory($directory);
            }
        }finally {
            parent::tearDown();
        }

    }

    public function test_preparation_is_bounded_filtered_and_downloads_a_real_text_safe_xlsx(): void {

        $first = $this->customer("Export Alpha Ágata", "active", "00000201");
        $second = $this->customer("Export Alpha Beta", "active", "00000202");
        $third = $this->customer("=SUM(1,1) Export Alpha", "active", "00000203");
        $this->customer("Export Alpha hidden", "inactive");
        $this->customer("Other customer", "active");
        $queries = [];
        DB::listen(static function($event) use (&$queries): void { $queries[] = $event->sql; });
        $response = $this->postJson("/customers/exports", ["filter_by" => "name", "word" => "Export Alpha", "status" => "active", "sort_direction" => "desc"])->assertStatus(202)
            ->assertJsonPath("bool", true)->assertJsonPath("data.status", "queued")->assertJsonPath("data.rows", 0);
        $id = $response->json("data.id");
        $this->assertFalse(array_key_exists("writer_state", $response->json("data")));
        $this->assertFalse(array_key_exists("source_namespace", $response->json("data")));
        $this->getJson("/customers/exports/{$id}/download")->assertStatus(409);
        $step = $this->postJson("/customers/exports/{$id}/advance")->assertOk()->assertJsonPath("data.rows", 2)->assertJsonPath("data.status", "processing");
        $this->assertNull($step->json("data.download_url"));
        $this->customer("Export Alpha newly created", "active");
        $ready = $this->finish($id);
        $this->assertSame(3, $ready["rows"]);
        $download = $this->get("/customers/exports/{$id}/download")->assertOk();
        $this->assertStringContainsString("no-store", $download->headers->get("Cache-Control"));
        $this->assertStringContainsString("attachment", $download->headers->get("Content-Disposition"));
        $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
        $rows = $book->getActiveSheet()->toArray(null, false, false, false);
        $this->assertCount(4, $rows);
        $this->assertCount(8, $rows[0]);
        $actualNames = array_column(array_slice($rows, 1), 2);
        $sqlNames = Customer::query()->whereIn("id", [$first->id, $second->id, $third->id])->orderByDesc("name")->orderByDesc("id")->pluck("name")->all();
        $this->assertSame($sqlNames, $actualNames);
        foreach(array_slice($rows, 1) as $index => $row) {
            $this->assertMatchesRegularExpression('/\A0000020[123]\z/D', $row[1]);
            $this->assertSame("Activo", $row[7]);
            $this->assertNotSame("f", $book->getActiveSheet()->getCell("C".($index + 2))->getDataType());
        }
        $book->disconnectWorksheets();
        unset($download);
        $source = array_values(array_filter($queries, static fn(string $sql) => preg_match('/from [`"]?customers[`"]?(?:\s|$)/i', $sql)));
        $this->assertNotEmpty($source);
        foreach($source as $sql) {
            $this->assertStringNotContainsString("offset", strtolower($sql));
            $this->assertStringNotContainsString("count(", strtolower($sql));
            $this->assertStringNotContainsString("medical_notes", $sql);
            $this->assertStringNotContainsString("emergency_contact", $sql);
        }

    }

    public function test_same_snapshot_reuses_active_job_but_new_filters_do_not_silently_reuse_it(): void {

        $first = $this->postJson("/customers/exports", ["filter_by" => "name", "word" => "Alpha"])->assertStatus(202)->json("data.id");
        $this->postJson("/customers/exports", ["word" => "Alpha", "filter_by" => "name", "sort_direction" => "asc"])->assertStatus(202)->assertJsonPath("duplicate", true)->assertJsonPath("data.id", $first);
        $this->postJson("/customers/exports", ["word" => "Beta", "filter_by" => "name"])->assertStatus(409)->assertJsonPath("active_export.id", $first);
        $this->assertSame(1, CustomerExport::query()->count());
        foreach(["cursor", "page", "per_page"] as $field) $this->postJson("/customers/exports", [$field => "1"])->assertUnprocessable();

    }

    public function test_a_different_actor_session_or_tenant_cannot_read_or_advance_an_export(): void {

        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $other = $this->actor->replicate();
        $other->email = "second-exporter@example.test";
        $other->document_number = "88888888";
        $other->save();
        $this->actingAs($other);
        $this->getJson("/customers/exports/{$id}")->assertNotFound();
        $this->postJson("/customers/exports/{$id}/advance")->assertNotFound();
        $this->actingAs($this->actor);
        $this->withoutMiddleware(ShareTenantAnnouncements::class);
        app(TenantContext::class)->set(new TenantDatabase(["public_id" => (string) Str::uuid(), "database_name" => "blapos_testing"]));
        $this->getJson("/customers/exports/{$id}")->assertNotFound();
        app(TenantContext::class)->set(null);
        DB::table("users")->where("id", $this->actor->id)->update(["session_version" => $this->actor->session_version + 1]);
        $this->getJson("/customers/exports/{$id}")->assertForbidden();
        $this->actingAs($this->actor->fresh());
        $this->getJson("/customers/exports/{$id}")->assertNotFound();

    }

    public function test_revocation_is_checked_even_when_the_export_was_already_prepared(): void {

        $this->customer("Permission customer", "active");
        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->finish($id);
        $role = (int) $this->actor->role_id;
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("roles")->where("id", $role)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", $module)->update(["actions" => '["view"]']);
        // The service must invalidate/check its actor role; callers cannot keep a warmed full-access result.
        RolePermissionService::clearRoleCache($role);
        CompanySectionService::clearTenantCache();
        $this->getJson("/customers/exports/{$id}")->assertForbidden();
        $this->postJson("/customers/exports/{$id}/advance")->assertForbidden();
        $this->deleteJson("/customers/exports/{$id}")->assertForbidden();
        $this->getJson("/customers/exports/{$id}/download")->assertForbidden();
        $this->postJson("/customers/exports", [])->assertForbidden();

    }

    public function test_uncommitted_xml_bytes_are_discarded_before_a_retry_resumes_the_cursor(): void {

        $this->customer("Resume Alpha", "active");
        $this->customer("Resume Beta", "active");
        $this->customer("Resume Gamma", "active");
        $id = $this->postJson("/customers/exports", ["filter_by" => "name", "word" => "Resume"])->assertStatus(202)->json("data.id");
        $this->postJson("/customers/exports/{$id}/advance")->assertOk()->assertJsonPath("data.rows", 2);
        $job = CustomerExport::query()->findOrFail($id);
        $directory = $this->jobDirectory($job);
        StreamingXlsxWriter::append($directory, $job->writer_state, [["DNI", "99999999", "Uncommitted phantom", "", "", "", "", "Activo"]]);
        $this->assertSame(2, $job->rows);
        $this->finish($id);
        $book = IOFactory::load($directory."/customers.xlsx");
        $rows = $book->getActiveSheet()->toArray(null, false, false, false);
        $this->assertCount(4, $rows);
        $this->assertSame(["Resume Alpha", "Resume Beta", "Resume Gamma"], array_column(array_slice($rows, 1), 2));
        $book->disconnectWorksheets();

    }

    public function test_exclusive_file_lock_prevents_duplicate_work_and_cancel_reclaims_storage(): void {

        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->postJson("/customers/exports/{$id}/advance")->assertOk();
        $job = CustomerExport::query()->findOrFail($id);
        $directory = $this->jobDirectory($job);
        $lock = fopen($directory."/.lock", "c+b");
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        try {
            $this->postJson("/customers/exports/{$id}/advance")->assertOk()->assertJsonPath("data.rows", $job->rows);
            $this->deleteJson("/customers/exports/{$id}")->assertOk()->assertJsonPath("data.status", "cancelled");
        }finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->getJson("/customers/exports/{$id}")->assertOk()->assertJsonPath("data.status", "cancelled");
        $this->assertSame(0, CustomerExport::query()->findOrFail($id)->reserved_bytes);
        $this->assertFileDoesNotExist($directory."/sheet-1.xml");
        $this->getJson("/customers/exports/{$id}/download")->assertStatus(409);

    }

    public function test_expiration_uses_utc_reclaims_private_files_and_prevents_download(): void {

        $this->customer("Expires", "active");
        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $ready = $this->finish($id);
        $this->assertStringEndsWith("Z", $ready["expires_at"]);
        $job = CustomerExport::query()->findOrFail($id);
        $file = $this->jobDirectory($job)."/customers.xlsx";
        $this->assertFileExists($file);
        $this->travel(3)->hours();
        $this->getJson("/customers/exports/{$id}")->assertOk()->assertJsonPath("data.status", "expired");
        $this->getJson("/customers/exports/{$id}/download")->assertStatus(410);
        $this->assertFileDoesNotExist($file);
        $this->travelBack();

    }

    public function test_size_limit_fails_without_publishing_a_partial_file(): void {

        $this->customer(str_repeat("A", 100), "active");
        $this->customer(str_repeat("B", 100), "active");
        config(["customer-exports.max_raw_bytes" => 1024]);
        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->postJson("/customers/exports/{$id}/advance")->assertOk()->assertJsonPath("data.status", "failed");
        $job = CustomerExport::query()->findOrFail($id);
        $this->assertSame("size_limit", $job->failure_code);
        $this->assertTrue(Str::isUuid($job->error_id));
        $this->assertSame(0, $job->reserved_bytes);
        $this->getJson("/customers/exports/{$id}/download")->assertStatus(409);
        $this->getJson("/customers/export")->assertNotFound();

    }

    public function test_ready_checkpoint_reclaims_interrupted_xml_cleanup_and_creation_prunes_expired_jobs(): void {

        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->finish($id);
        $job = CustomerExport::query()->findOrFail($id);
        $directory = $this->jobDirectory($job);
        $xlsx = $directory."/customers.xlsx";
        $checksum = hash_file("sha256", $xlsx);
        // Simulate a crash between publishing the ready checkpoint and removing source XML.
        file_put_contents($directory."/sheet-1.xml", "leftover");
        CustomerExport::query()->whereKey($id)->update(["reserved_bytes" => $job->bytes + 8]);
        $lock = fopen($directory."/.lock", "rb");
        $this->assertTrue(flock($lock, LOCK_SH | LOCK_NB));
        try {
            $this->getJson("/customers/exports/{$id}")->assertOk()->assertJsonPath("data.status", "ready");
            $this->assertFileExists($directory."/sheet-1.xml");
        }finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->getJson("/customers/exports/{$id}")->assertOk()->assertJsonPath("data.status", "ready");
        $this->assertFileDoesNotExist($directory."/sheet-1.xml");
        $this->assertSame($job->bytes, CustomerExport::query()->findOrFail($id)->reserved_bytes);
        $this->assertSame($checksum, hash_file("sha256", $xlsx));
        config(["customer-exports.max_retained" => 1]);
        $this->travel(3)->hours();
        try {
            $this->postJson("/customers/exports", [])->assertStatus(202)->assertJsonPath("data.status", "queued");
            $this->assertNull(CustomerExport::query()->find($id));
            $this->assertFileDoesNotExist($xlsx);
            $this->assertSame(1, CustomerExport::query()->count());
        }finally {
            $this->travelBack();
        }

    }

    public function test_task_routes_require_export_without_accidentally_requiring_create_or_delete(): void {

        $role = (int) $this->actor->role_id;
        $module = (int) DB::table("sub_sections")->where("dom_route", "customers.index")->value("id");
        DB::table("roles")->where("id", $role)->update(["is_full_access" => false]);
        DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", $module)->update(["actions" => '["view","export"]']);
        RolePermissionService::clearRoleCache($role);
        CompanySectionService::clearTenantCache();
        $id = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->getJson("/customers/exports/{$id}")->assertOk();
        $this->finish($id);
        $download = $this->get("/customers/exports/{$id}/download")->assertOk();
        unset($download);
        $second = $this->postJson("/customers/exports", [])->assertStatus(202)->json("data.id");
        $this->deleteJson("/customers/exports/{$second}")->assertOk()->assertJsonPath("data.status", "cancelled");
        $this->postJson("/customers", [])->assertForbidden();

    }

    public function test_historical_255_character_names_survive_checkpoint_retry_and_export(): void {

        config(["customer-exports.chunk_size" => 1]);
        $prefix = "Legacy ".str_repeat("Á", 247);
        $names = [$prefix."A", $prefix."B", $prefix."C"];
        $ids = [];
        foreach($names as $name) {
            $this->assertSame(255, mb_strlen($name));
            // Historical data may use the DB's 255-character capacity independently of form limits.
            $ids[] = DB::table("customers")->insertGetId([
                "identity_document_type_id" => $this->documentType,
                "document_number" => str_pad((string) ++$this->documentSequence, 8, "0", STR_PAD_LEFT),
                "name" => $name, "status" => "active", "created_by" => $this->actor->id,
            ]);
        }
        $id = $this->postJson("/customers/exports", ["filter_by" => "name", "word" => "Legacy", "status" => "active"])->assertStatus(202)->json("data.id");
        $this->postJson("/customers/exports/{$id}/advance")->assertOk()->assertJsonPath("data.status", "processing")->assertJsonPath("data.rows", 1);
        $job = CustomerExport::query()->findOrFail($id);
        $this->assertSame($names[0], $job->last_name);
        $this->assertSame($ids[0], (int) $job->last_id);
        $directory = $this->jobDirectory($job);
        // Simulate an interrupted append that did not commit the next cursor/checkpoint to SQL.
        StreamingXlsxWriter::append($directory, $job->writer_state, [["DNI", "99999999", "Uncommitted phantom", "", "", "", "", "Activo"]]);
        $this->assertSame(3, $this->finish($id)["rows"]);
        $job->refresh();
        $this->assertSame($names[2], $job->last_name);
        $this->assertSame($ids[2], (int) $job->last_id);
        $this->assertNull($job->error_id);
        $download = $this->get("/customers/exports/{$id}/download")->assertOk();
        $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
        try {
            $rows = $book->getActiveSheet()->toArray(null, false, false, false);
            $this->assertCount(4, $rows);
            $this->assertSame($names, array_column(array_slice($rows, 1), 2));
        }finally {
            $book->disconnectWorksheets();
        }

    }

    private function customer(string $name, string $status, ?string $document = null): Customer {

        return Customer::query()->create(["identity_document_type_id" => $this->documentType, "document_number" => $document ?? str_pad((string) ++$this->documentSequence, 8, "0", STR_PAD_LEFT),
            "name" => $name, "gender" => null, "status" => $status, "created_by" => $this->actor->id]);

    }

    private function finish(string $id): array {

        for($round = 0; $round < 12; $round++) {
            $data = $this->postJson("/customers/exports/{$id}/advance")->assertOk()->json("data");
            if($data["status"] === "ready") return $data;
            $this->assertContains($data["status"], ["queued", "processing", "finalizing"], json_encode($data));
        }
        $this->fail("The bounded test dataset should complete without an unbounded loop.");

    }

    private function jobDirectory(CustomerExport $job): string {
        return $this->directory."/".$job->source_namespace."/".$job->id;
    }

}
