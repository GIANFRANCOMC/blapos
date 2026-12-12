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

    public function test_directory_accepts_the_assigned_cash_modules_without_transferring_the_cash_grant(): void {
        $this->getJson("/cash-registers/list")->assertForbidden();
        foreach([102, 103, 109, 100] as $module) {
            $this->grant($module);
            foreach(["cash_registers.index", "cash_registers.initParams", "cash_registers.list"] as $route) {
                $this->assertTrue(RolePermissionService::canAccessRoute($this->actor, $route), $route);
            }
            $this->getJson("/cash-registers/list")->assertOk();
            $this->assertSame($module === 100, RolePermissionService::canAccessModule($this->actor, "cash_registers.index"));
            $this->grant($module, false);
            $this->getJson("/cash-registers/list")->assertForbidden();
        }
    }

    public function test_navigation_adds_only_the_enabled_directory_and_keeps_source_and_target_permissions_separate(): void {
        $this->grant(102);
        $this->assertNotContains(100, RolePermissionService::allowedSubSectionIds($this->role));
        $this->assertTrue(CompanySectionService::getNavigationSections($this->role)->flatMap->subSections->contains("id", 100));
        $this->get("/cash-registers")->assertOk();
        $params = $this->getJson("/cash-registers/init-params")->assertOk()
            ->assertJsonPath("config.tabs", ["summary" => false, "history" => false, "movements" => true])
            ->assertJsonPath("config.movementSources", ["ledger" => true, "expenses" => false])
            ->assertJsonPath("config.actions", ["view" => false, "history" => false, "create" => false, "operate" => false]);
        $params->assertJsonPath("config.paymentMethods", []);
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonMissingPath("data.0.current_amount")->assertJsonMissingPath("data.0.open_session")->assertJsonMissingPath("data.0.is_open");
        $this->getJson($this->path("movements")."/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => true, "export" => true, "createExpense" => false]);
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

    public function test_lazy_capabilities_refresh_outside_cached_directory_metadata_and_keep_cross_module_forms_disabled(): void {
        $this->grant(109);
        $cache = CashRegisterConfigService::getInitParams("directory", (int) $this->actor->id);
        $this->assertFalse(property_exists($cache->config, "tabs"));
        $this->assertFalse(property_exists($cache->config, "actions"));
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.tabs", ["summary" => false, "history" => false, "movements" => true])->assertJsonPath("config.movementSources", ["ledger" => false, "expenses" => true]);
        $this->postJson($this->path("miscExpenses"), [])->assertUnprocessable();
        $this->postJson($this->path("movements"), [])->assertForbidden();
        $this->getJson($this->path("movements")."/export")->assertForbidden();
        $this->getJson($this->path("miscExpenses")."/init-params")->assertOk()->assertJsonPath("data.actions", ["create" => true, "operate" => true])
            ->assertJsonStructure(["data" => ["currencies", "categories", "users", "paymentMethods", "openSession"]])->assertJsonMissingPath("data.branches")->assertJsonMissingPath("data.cashSessions");
        $this->assertFalse(property_exists($cache->config, "tabs"));
        $this->assertFalse(property_exists($cache->config, "actions"));
        $this->assertFalse(RolePermissionService::canAccessModule($this->actor, "cash_registers.index"));
    }

    public function test_every_profile_read_rejects_body_context_overrides_and_keeps_the_path_authoritative(): void {
        foreach([100, 102, 109] as $module) $this->grant($module);
        $branch = (int) DB::table("cash_registers")->where("id", $this->register)->value("branch_id");
        foreach(["sessions", "movements", "miscExpenses"] as $panel) {
            foreach(["company_id" => 1, "tenant_id" => 1, "cash_register_id" => $this->register, "register_id" => $this->register, "branch_id" => $branch, "cash_source" => "unlinked"] as $field => $value) {
                $this->getJson($this->path($panel)."?".http_build_query([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->getJson($this->path($panel)."/init-params?".http_build_query([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
    }

    public function test_movement_workspace_sources_and_create_buttons_do_not_transfer_read_or_write_permissions(): void {
        $this->grant(109);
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
        $this->assertEqualsCanonicalizing([11, 100], CompanySectionService::getNavigationSections($this->role)->flatMap->subSections->pluck("id")->all());
        $this->assertSame([109], RolePermissionService::allowedSubSectionIds($this->role));
        $this->grant(102);
        $this->getJson("/cash-registers/movements/init-params")->assertOk()
            ->assertJsonPath("data.actions", ["create" => true, "export" => true, "createExpense" => true])
            ->assertJsonPath("data.cashSessions", []);
        $this->grant(109, false);
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.movementActions.createExpense", false)->assertJsonPath("config.movementSources.expenses", false);
        $this->getJson("/cash-registers/movements/expenses")->assertForbidden();
        $this->getJson("/cash-registers/movements/expenses/init-params")->assertForbidden();
    }

    private function path(string $panel): string {
        return "/cash-registers/".$this->register."/".($panel === "miscExpenses" ? "movements/expenses" : $panel);
    }

    private function grant(int $module, bool $allowed = true): void {
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->role, "sub_section_id" => $module], ["status" => $allowed ? "active" : "inactive"]);
        RolePermissionService::clearRoleCache($this->role);
        CompanySectionService::clearCache($this->role);
    }
}
