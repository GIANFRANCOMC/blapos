<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Finance\{CashRegisterConfigService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashRegisterProfileAccessTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $role;
    private int $register;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->role = (int) DB::table("roles")->insertGetId(["slug" => "profile-access-test", "name" => "Profile access test", "status" => "active", "is_full_access" => false]);
        $this->actor->update(["role_id" => $this->role]);
        $this->register = (int) DB::table("cash_registers")->value("id");
        $this->actingAs($this->actor);
        $this->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
    }

    /** @dataProvider directoryCases */
    public function test_directory_accepts_only_the_module_specific_read_or_operational_grant(int $module, array $actions, bool $allowed): void {
        $this->grant($module, $actions);
        foreach(["cash_registers.index", "cash_registers.initParams", "cash_registers.list"] as $route) {
            $this->assertSame($allowed, RolePermissionService::canAccessRoute($this->actor, $route), $route);
            $this->assertFalse(RolePermissionService::canAccessRoute($this->actor, $route, "POST"), "The shared directory is read-only.");
        }
        $this->getJson("/cash-registers/list")->assertStatus($allowed ? 200 : 403);
        if($module !== 100) {
            foreach(["view", "history", "create", "operate"] as $action) $this->assertFalse(RolePermissionService::canPerformAction($this->actor, "cash_registers.index", $action));
            $this->assertDatabaseMissing("role_sub_sections", ["role_id" => $this->role, "sub_section_id" => 100]);
        }
    }

    public static function directoryCases(): array {
        return ["cash view" => [100, ["view"], true], "cash history" => [100, ["history"], true], "cash operation" => [100, ["operate"], true],
            "movements view" => [102, ["view"], true], "movements operation only" => [102, ["operate"], false], "movements create only" => [102, ["create"], false],
            "expenses view" => [109, ["view"], true], "expenses operation only" => [109, ["operate"], false], "expenses create only" => [109, ["create"], false]];
    }

    public function test_navigation_adds_only_the_enabled_directory_and_keeps_source_and_target_permissions_separate(): void {
        $this->grant(102, ["view"]);
        $this->assertNotContains(100, RolePermissionService::allowedSubSectionIds($this->role));
        $this->assertTrue(CompanySectionService::getNavigationSections($this->role)->flatMap->subSections->contains("id", 100));
        $this->get("/cash-registers")->assertOk();
        $params = $this->getJson("/cash-registers/init-params")->assertOk()
            ->assertJsonPath("config.tabs", ["summary" => false, "history" => false, "movements" => true])
            ->assertJsonPath("config.movementSources", ["ledger" => true, "expenses" => false])
            ->assertJsonPath("config.actions", ["view" => false, "history" => false, "create" => false, "operate" => false]);
        $params->assertJsonPath("config.paymentMethods", []);
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonMissingPath("data.0.current_amount")->assertJsonMissingPath("data.0.open_session")->assertJsonMissingPath("data.0.is_open");
        $this->getJson($this->path("movements")."/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => false, "export" => false, "createExpense" => false])->assertJsonPath("data.openSession", null);
        $this->getJson($this->path("miscExpenses")."/init-params")->assertForbidden();
        $this->getJson($this->path("sessions"))->assertForbidden();
        DB::table("companies_sub_sections")->where("sub_section_id", 100)->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $this->assertFalse(CompanySectionService::getNavigationSections($this->role)->flatMap->subSections->contains("id", 100));
        $this->getJson("/cash-registers/list")->assertOk(); // A chooser already available through the source module's references.
        DB::table("companies_sub_sections")->where("sub_section_id", 102)->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $this->getJson("/cash-registers/list")->assertForbidden();
        $this->getJson($this->path("movements"))->assertForbidden();
    }

    public function test_lazy_capabilities_refresh_outside_cached_directory_metadata_and_hide_unavailable_forms(): void {
        $this->grant(109, ["view"]);
        $cache = CashRegisterConfigService::getInitParams("directory", (int) $this->actor->id);
        $this->assertFalse(property_exists($cache->config, "tabs"));
        $this->assertFalse(property_exists($cache->config, "actions"));
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.tabs", ["summary" => false, "history" => false, "movements" => true])->assertJsonPath("config.movementSources", ["ledger" => false, "expenses" => true]);
        $readOnly = $this->getJson($this->path("miscExpenses")."/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => false, "operate" => false]);
        foreach(["currencies", "categories", "users", "paymentMethods", "cashSessions", "branches"] as $field) $readOnly->assertJsonMissingPath("data.".$field);
        $this->postJson($this->path("miscExpenses"), [])->assertForbidden();
        $this->postJson($this->path("movements"), [])->assertForbidden();
        $this->getJson($this->path("movements")."/export")->assertForbidden();
        $this->patchJson($this->path("miscExpenses")."/1/cancel")->assertForbidden();
        $this->grant(109, ["view", "create", "operate"]);
        $this->getJson($this->path("miscExpenses")."/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => true, "operate" => true])
            ->assertJsonStructure(["data" => ["currencies", "categories", "users", "paymentMethods", "openSession"]])->assertJsonMissingPath("data.branches")->assertJsonMissingPath("data.cashSessions");
        $this->assertFalse(property_exists($cache->config, "tabs"));
        $this->assertFalse(property_exists($cache->config, "actions"));
        foreach(["view", "history", "create", "operate"] as $action) $this->assertFalse(RolePermissionService::canPerformAction($this->actor, "cash_registers.index", $action));
    }

    public function test_every_profile_read_rejects_body_context_overrides_and_keeps_the_path_authoritative(): void {
        foreach([100 => ["history"], 102 => ["view"], 109 => ["view"]] as $module => $actions) $this->grant($module, $actions);
        $branch = (int) DB::table("cash_registers")->where("id", $this->register)->value("branch_id");
        foreach(["sessions", "movements", "miscExpenses"] as $panel) {
            foreach(["company_id" => 1, "tenant_id" => 1, "cash_register_id" => $this->register, "register_id" => $this->register, "branch_id" => $branch, "cash_source" => "unlinked"] as $field => $value) {
                $this->getJson($this->path($panel)."?".http_build_query([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->getJson($this->path($panel)."/init-params?".http_build_query([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
    }

    public function test_movement_workspace_sources_and_create_buttons_do_not_transfer_read_or_write_permissions(): void {
        $this->grant(109, ["view", "create", "operate"]);
        $this->getJson("/cash-registers/init-params")->assertOk()
            ->assertJsonPath("config.workspace", ["registers" => false, "movements" => true])
            ->assertJsonPath("config.movementSources", ["ledger" => false, "expenses" => true])
            ->assertJsonPath("config.movementActions", ["createMovement" => false, "createExpense" => true])
            ->assertJsonPath("config.actions.view", false);
        $this->getJson("/cash-registers/movements")->assertForbidden();
        $this->getJson("/cash-registers/movements/init-params")->assertForbidden();
        $this->getJson("/cash-registers/movements/export")->assertForbidden();
        $this->postJson("/cash-registers/movements", [])->assertForbidden();
        $this->getJson("/cash-registers/movements/expenses")->assertOk();
        $this->getJson("/cash-registers/movements/expenses/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => true, "operate" => true]);
        $this->assertSame([100], CompanySectionService::getNavigationSections($this->role)->flatMap->subSections->pluck("id")->all());
        $this->assertSame([109], RolePermissionService::allowedSubSectionIds($this->role));
        $this->grant(102, ["view"]);
        $this->getJson("/cash-registers/movements/init-params")->assertOk()
            ->assertJsonPath("data.actions", ["create" => false, "export" => false, "createExpense" => true])
            ->assertJsonMissingPath("data.cashSessions");
        $this->grant(109, ["create", "operate"]);
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.movementActions.createExpense", false)->assertJsonPath("config.movementSources.expenses", false);
        $this->getJson("/cash-registers/movements/expenses")->assertForbidden();
        $this->getJson("/cash-registers/movements/expenses/init-params")->assertForbidden();
    }

    private function path(string $panel): string {
        return "/cash-registers/".$this->register."/".($panel === "miscExpenses" ? "movements/expenses" : $panel);
    }

    private function grant(int $module, array $actions): void {
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->role, "sub_section_id" => $module], ["actions" => json_encode($actions), "status" => "active"]);
        RolePermissionService::clearRoleCache($this->role);
        CompanySectionService::clearCache($this->role);
    }
}
