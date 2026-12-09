<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class ServiceSessionReportAccessTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private const REPORT_ROUTE = "service_operations.reports";
    private const SERVICES_MODULE = "service_sessions.index";

    private User $actor;
    private int $branchId;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->branchId = (int) DB::table("branches")->where("name", "Sede Principal")->value("id");

    }

    public function test_reader_only_sees_catalog_sessions_in_authorized_branches(): void {

        $otherBranchId = DB::table("branches")->insertGetId([
            "company_id" => 1,
            "internal_code" => "SUC-QA-SERVICE-REPORT",
            "name" => "Sucursal fuera de alcance",
            "status" => "active",
        ]);
        $this->insertServiceSession($this->branchId, "catalog_service", "QA-SERVICE-ALLOWED");
        $this->insertServiceSession($this->branchId, "restaurant", "QA-RESTAURANT-ALLOWED-BRANCH");
        $this->insertServiceSession($otherBranchId, "catalog_service", "QA-SERVICE-OUTSIDE-BRANCH");
        $this->loginWithGrant(self::SERVICES_MODULE, ["view"]);

        $this->getJson(route(self::REPORT_ROUTE))->assertOk()
            ->assertJsonPath("bool", true)
            ->assertJsonPath("data.summary.total_sessions", 1)
            ->assertJsonPath("data.summary.open_sessions", 1)
            ->assertJsonCount(1, "data.by_branch")
            ->assertJsonPath("data.by_branch.0.id", $this->branchId);

        $this->getJson(route(self::REPORT_ROUTE, ["branch_id" => $this->branchId, "session_type" => "catalog_service"]))
            ->assertOk()->assertJsonPath("data.summary.total_sessions", 1);
        $this->getJson(route(self::REPORT_ROUTE, ["branch_id" => $otherBranchId]))->assertForbidden();
        $this->getJson(route(self::REPORT_ROUTE, ["session_type" => "restaurant"]))
            ->assertUnprocessable()->assertJsonValidationErrors("session_type");
        $this->postJson(route("service_operations.sessions.store"), ["branch_id" => $this->branchId])->assertForbidden();

    }

    public function test_report_requires_the_enabled_services_module_and_its_view_permission(): void {

        $this->loginWithGrant("restaurant_pos.index", ["view", "operate"]);
        $this->getJson(route(self::REPORT_ROUTE))->assertForbidden();

        $this->loginWithGrant(self::SERVICES_MODULE, ["operate"]);
        $this->getJson(route(self::REPORT_ROUTE))->assertForbidden();

        $this->loginWithGrant(self::SERVICES_MODULE, ["view"]);
        $this->getJson(route(self::REPORT_ROUTE))->assertOk();
        DB::table("companies_sub_sections")->where("company_id", 1)
            ->where("sub_section_id", $this->moduleId(self::SERVICES_MODULE))->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $this->getJson(route(self::REPORT_ROUTE))->assertForbidden();

    }

    private function loginWithGrant(string $module, array $actions): void {

        $moduleId = $this->moduleId($module);
        $roleId = DB::table("roles")->insertGetId([
            "slug" => "qa-service-report-".$moduleId."-".implode("-", $actions),
            "name" => "Perfil de prueba del resumen",
            "is_full_access" => false,
            "branch_scope_mode" => "restricted",
            "status" => "active",
        ]);
        DB::table("role_branches")->insert(["role_id" => $roleId, "branch_id" => $this->branchId]);
        DB::table("role_sub_sections")->insert([
            "role_id" => $roleId,
            "sub_section_id" => $moduleId,
            "actions" => json_encode($actions, JSON_THROW_ON_ERROR),
            "status" => "active",
        ]);
        $this->actor->update(["role_id" => $roleId]);
        $this->actingAs($this->actor->fresh());

    }

    private function moduleId(string $route): int {

        return (int) DB::table("sub_sections")->where("dom_route", $route)->value("id");

    }

    private function insertServiceSession(int $branchId, string $type, string $reference): void {

        DB::table("service_sessions")->insert([
            "branch_id" => $branchId,
            "opened_by" => $this->actor->id,
            "reference" => $reference,
            "session_type" => $type,
            "status" => "pending",
            "created_at" => now(),
        ]);

    }

}
