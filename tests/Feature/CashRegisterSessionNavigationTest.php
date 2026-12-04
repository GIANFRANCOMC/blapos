<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Database\{SystemCatalogSyncService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService, RoleService};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use RuntimeException;
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashRegisterSessionNavigationTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
    }

    public function test_fresh_catalog_exposes_sessions_only_from_the_register_and_reserves_the_retired_identifier(): void {
        $this->assertDatabaseMissing("sub_sections", ["id" => 101]);
        $this->assertSame("sc_cash-sessions", SystemNavigationSeeder::layout()["removed_items"][101]);
        $this->assertTrue(Route::has("cash_registers.sessions"));
        $this->assertTrue(Route::has("cash_registers.sessions.initParams"));
        foreach(["cash_sessions.index", "cash_sessions.list", "cash_sessions.initParams"] as $route) $this->assertFalse(Route::has($route));
        foreach(["cash_sessions.open", "cash_sessions.close", "cash_sessions.preview"] as $route) $this->assertTrue(Route::has($route));
        $this->assertContains("history", RolePermissionService::actionCodesForModule("cash_registers.index"));
        $this->assertNotContains("history", RolePermissionService::actionCodesForModule("cash_movements.index"));
    }

    public function test_catalog_merge_moves_only_effective_history_and_operation_without_reviving_dormant_crud(): void {
        $this->legacy();
        DB::table("companies_sub_sections")->where("sub_section_id", 100)->update(["status" => "inactive"]);
        $history = $this->role("History legacy", false);
        $operate = $this->role("Operate legacy", false);
        $dormant = $this->role("Dormant legacy", false);
        $inactive = $this->role("Inactive legacy", false);
        foreach([$history, $operate, $dormant, $inactive] as $role) $this->permission($role->id, 100, ["view", "create", "export", "operate"]);
        $this->permission($history->id, 101, ["view", "create", "export", "import"]);
        $this->permission($operate->id, 101, ["operate"]);
        $this->permission($dormant->id, 101, ["view"], "inactive");
        $this->permission($inactive->id, 101, ["view"]);
        DB::table("roles")->where("id", $inactive->id)->update(["status" => "inactive"]);
        $before = $this->financialSnapshot();
        $this->migration()->up();
        CompanySectionService::clearTenantCache();
        $this->assertSame($before, $this->financialSnapshot());
        $this->assertSame(["history"], $this->actions($history->id));
        $this->assertSame(["operate"], $this->actions($operate->id));
        $this->assertDatabaseHas("role_sub_sections", ["role_id" => $dormant->id, "sub_section_id" => 100, "status" => "inactive"]);
        $actor = $this->actor($history->id);
        foreach(["cash_registers.index", "cash_registers.initParams", "cash_registers.list", "cash_registers.sessions", "cash_registers.sessions.initParams"] as $route) $this->assertTrue(RolePermissionService::canAccessRoute($actor, $route), $route);
        foreach([["cash_registers.store", "POST"], ["cash_sessions.open", "POST"], ["cash_sessions.close", "POST"], ["cash_movements.export", "GET"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($actor, $route, $method), $route);
        $this->assertFalse(RolePermissionService::canAccessRoute($this->actor($inactive->id), "cash_registers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($this->actor($operate->id), "cash_registers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($this->actor($operate->id), "cash_sessions.open", "POST"));
        $this->assertFalse(RolePermissionService::canAccessRoute($this->actor($operate->id), "cash_registers.sessions"));
    }

    /** @dataProvider availabilityCases */
    public function test_full_access_preserves_the_pre_merge_module_availability(bool $registerAvailable, bool $sessionsAvailable, array $expected): void {
        $this->legacy();
        DB::table("companies_sub_sections")->where("sub_section_id", 100)->update(["status" => $registerAvailable ? "active" : "inactive"]);
        DB::table("companies_sub_sections")->where("sub_section_id", 101)->update(["status" => $sessionsAvailable ? "active" : "inactive"]);
        $role = $this->role("Full legacy", true);
        $this->migration()->up();
        CompanySectionService::clearTenantCache();
        $role->refresh();
        $this->assertTrue((bool) $role->is_full_access);
        $actor = $this->actor($role->id);
        foreach(["view", "history", "create", "operate", "export"] as $action) $this->assertSame(in_array($action, $expected, true), RolePermissionService::canPerformAction($actor, "cash_registers.index", $action), $action);
        $this->assertSame($expected !== [], CompanySectionService::getSections((int) $role->id)->flatMap->subSections->contains("id", 100));
        $this->assertDatabaseMissing("sub_sections", ["id" => 101]);
        app(SystemCatalogSyncService::class)->sync();
        CompanySectionService::clearTenantCache();
        foreach(["view", "history", "create", "operate", "export"] as $action) $this->assertSame(in_array($action, $expected, true), RolePermissionService::canPerformAction($actor, "cash_registers.index", $action), "After sync: ".$action);
        $stored = DB::table("roles")->where("id", $role->id)->value("module_action_limits");
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($stored, DB::table("roles")->where("id", $role->id)->value("module_action_limits"));
    }

    public static function availabilityCases(): array {
        $legacy = ["view", "create", "update", "delete", "export", "import", "operate"];

        return ["both enabled" => [true, true, [...$legacy, "history"]], "register disabled" => [false, true, ["history", "operate"]], "sessions disabled" => [true, false, $legacy], "both disabled" => [false, false, []]];
    }

    public function test_existing_null_register_permissions_do_not_gain_history_and_disabled_session_grants_do_not_transfer(): void {
        $this->legacy();
        DB::table("sub_sections")->where("id", 101)->update(["status" => "inactive"]);
        $role = $this->role("Legacy null", false);
        $this->permission($role->id, 100, null);
        $this->permission($role->id, 101, ["view", "operate"]);
        $this->migration()->up();
        CompanySectionService::clearTenantCache();
        $this->assertNotContains("history", $this->actions($role->id));
        $this->assertTrue(RolePermissionService::canPerformAction($this->actor($role->id), "cash_registers.index", "create"));
        $this->assertFalse(RolePermissionService::canPerformAction($this->actor($role->id), "cash_registers.index", "history"));
    }

    public function test_preferences_metrics_and_financial_records_survive_the_consolidation_exactly(): void {
        $this->legacy();
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        DB::table("user_preferences")->updateOrInsert(["user_id" => $actor->id, "slug" => "config_companies_sub_sections"], ["value" => json_encode(["show_actions" => true, "sub_sections" => [["sub_section_id" => 100, "visible_in_menu" => false, "is_favorite" => false, "metadata" => "keep"], ["sub_section_id" => 101, "visible_in_menu" => true, "is_favorite" => true]]])]);
        DB::table("user_navigation_metrics")->insert([["user_id" => $actor->id, "sub_section_id" => 100, "visit_count" => 7], ["user_id" => $actor->id, "sub_section_id" => 101, "visit_count" => "9007199254740993"]]);
        $before = $this->financialSnapshot();
        $this->migration()->up();
        $this->assertSame($before, $this->financialSnapshot());
        $this->assertSame("9007199254741000", (string) DB::table("user_navigation_metrics")->where("user_id", $actor->id)->where("sub_section_id", 100)->value("visit_count"));
        $preferences = json_decode(DB::table("user_preferences")->where("user_id", $actor->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $this->assertSame([["sub_section_id" => 100, "visible_in_menu" => true, "is_favorite" => true, "metadata" => "keep"]], $preferences["sub_sections"]);
        foreach(["sub_sections", "role_sub_sections", "companies_sub_sections", "user_navigation_metrics"] as $table) $this->assertDatabaseMissing($table, [$table === "sub_sections" ? "id" : "sub_section_id" => 101]);
    }

    public function test_limited_full_roles_keep_their_constraints_when_edited_duplicated_or_used_to_delegate(): void {
        $this->legacy();
        DB::table("companies_sub_sections")->where("sub_section_id", 100)->update(["status" => "inactive"]);
        $limited = $this->role("Limited full legacy", true);
        $this->migration()->up();
        CompanySectionService::clearTenantCache();
        $actor = $this->actor($limited->id);
        $actor->save();
        $limits = $limited->refresh()->module_action_limits;
        $saved = RoleService::update((int) $limited->id, (int) $actor->id, ["name" => "Renamed full legacy", "is_full_access" => true, "status" => "active"]);
        $this->assertSame($limits, $saved->module_action_limits);
        $this->assertArrayNotHasKey("module_action_limits", $saved->toArray());
        $copy = RoleService::duplicate((int) $limited->id, (int) $actor->id, "Copy effective permissions");
        $this->assertEqualsCanonicalizing(["history", "operate"], $copy->roleSubSections->firstWhere("sub_section_id", 100)->actions);
        $this->assertFalse(RolePermissionService::canPerformAction($this->actor($copy->id), "cash_registers.index", "view"));
        $unrestricted = $this->role("New unrestricted full", true);
        $this->assertFalse(RolePermissionService::canAssignRole($actor, $unrestricted));
        $this->assertTrue(RolePermissionService::canAssignRole($actor, $copy));
        try {
            RoleService::create((int) $actor->id, ["name" => "Escalation full", "is_full_access" => true, "status" => "active"]);
            $this->fail("Limited full access must not create unrestricted full access.");
        }catch(AuthorizationException $exception) {
            $this->assertStringContainsString("acceso total", $exception->getMessage());
        }
        try {
            RoleService::create((int) $actor->id, ["name" => "Escalation register create", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 100, "actions" => ["create"]]]]);
            $this->fail("Limited full access must not delegate register creation.");
        }catch(AuthorizationException $exception) {
            $this->assertStringContainsString("no posees", $exception->getMessage());
        }
        $unrestricted->update(["status" => "inactive"]);
        RolePermissionService::clearRoleCache((int) $unrestricted->id);
        $this->assertFalse(RolePermissionService::canAssignRole($actor, $unrestricted));
        $this->actingAs($actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->patchJson("/roles/".$unrestricted->id, ["name" => $unrestricted->name, "is_full_access" => true, "status" => "active"])->assertForbidden();
        $this->assertDatabaseHas("roles", ["id" => $unrestricted->id, "status" => "inactive"]);

        $equivalent = $this->role("Equivalent inactive full", true);
        $equivalent->module_action_limits = $limits;
        $equivalent->status = "inactive";
        $equivalent->save();
        $this->assertTrue(RolePermissionService::canAssignRole($actor, $equivalent));
        $this->patchJson("/roles/".$equivalent->id, ["name" => $equivalent->name, "is_full_access" => true, "status" => "active"])->assertOk();
        $this->assertSame($limits, $equivalent->fresh()->module_action_limits);

        $administratorRole = $this->role("Full reactivation administrator", true);
        $administrator = $this->actor((int) $administratorRole->id);
        $administrator->save();
        $this->actingAs($administrator);
        $this->patchJson("/roles/".$unrestricted->id, ["name" => $unrestricted->name, "is_full_access" => true, "status" => "active"])->assertOk();
        $this->assertDatabaseHas("roles", ["id" => $unrestricted->id, "status" => "active"]);
        $this->postJson("/roles", ["name" => "Client limits", "is_full_access" => true, "status" => "active", "module_action_limits" => ["cash_registers.index" => []]])->assertUnprocessable()->assertJsonValidationErrors("module_action_limits");
        $schema = require database_path("migrations/2026_12_03_000005_add_role_module_action_limits.php");
        try {
            $schema->down();
            $this->fail("Rollback must retain security limits.");
        }catch(RuntimeException $exception) {
            $this->assertStringContainsString("ampliaría permisos", $exception->getMessage());
            $this->assertSame($limits, $limited->fresh()->module_action_limits);
        }
    }

    private function legacy(): void {
        DB::table("sub_sections")->insert(["id" => 101, "section_id" => 2, "menu_group_id" => 7, "order" => 2, "slug" => "sc_cash-sessions", "name" => "cash-sessions", "dom_route" => "cash_sessions.index", "dom_label" => "Aperturas y cierres", "status" => "active"]);
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 101, "section_order" => 201, "sub_section_order" => 302, "status" => "active"]);
    }

    private function role(string $name, bool $full): Role {
        return Role::query()->create(["slug" => str_replace(" ", "-", strtolower($name)), "name" => $name, "is_full_access" => $full, "status" => "active"]);
    }

    private function permission(int $role, int $module, ?array $actions, string $status = "active"): void {
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => $actions === null ? null : json_encode($actions), "status" => $status]);
    }

    private function actor(int $role): User {
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;

        return $actor;
    }

    private function actions(int $role): array {
        return json_decode(DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 100)->value("actions"), true);
    }

    private function financialSnapshot(): array {
        $data = [];
        foreach(["cash_registers", "cash_sessions", "cash_movements", "cash_session_payments", "misc_expenses"] as $table) $data[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $data;
    }

    private function migration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_03_000006_merge_cash_session_history_navigation.php");
    }
}
