<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService, RoleService};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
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

    public function test_limited_full_roles_keep_their_constraints_when_edited_duplicated_or_used_to_delegate(): void {
        $limited = $this->role("Limited full access", true);
        $limited->module_action_limits = ["cash_registers.index" => ["history", "operate"]];
        $limited->save();
        CompanySectionService::clearTenantCache();
        $actor = $this->actor($limited->id);
        $actor->save();
        $limits = $limited->refresh()->module_action_limits;
        $saved = RoleService::update((int) $limited->id, (int) $actor->id, ["name" => "Renamed limited full access", "is_full_access" => true, "status" => "active"]);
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
        $this->assertSame($limits, $limited->fresh()->module_action_limits);
    }

    private function role(string $name, bool $full): Role {
        return Role::query()->create(["slug" => str_replace(" ", "-", strtolower($name)), "name" => $name, "is_full_access" => $full, "status" => "active"]);
    }

    private function actor(int $role): User {
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;

        return $actor;
    }
}
