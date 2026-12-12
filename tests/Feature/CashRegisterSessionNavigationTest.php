<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Organizations\Roles\{RolePermissionService, RoleService};
use Database\Seeders\{SystemNavigationSeeder};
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
    }

    public function test_limited_roles_can_reactivate_an_equivalent_profile_and_cannot_grant_more_access(): void {
        $limited = $this->role("Módulos de gestión", false);
        $rolesId = (int) DB::table("sub_sections")->where("dom_route", "roles.index")->value("id");
        foreach([100, $rolesId] as $module) DB::table("role_sub_sections")->insert(["role_id" => $limited->id, "sub_section_id" => $module, "status" => "active"]);
        $actor = $this->actor((int) $limited->id);
        $actor->save();
        $full = $this->role("Acceso total inactivo", true);
        $full->update(["status" => "inactive"]);

        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "cash_registers.sessions"));
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "cash_registers.movements"));
        $this->assertFalse(RolePermissionService::canAssignRole($actor, $full));
        $copy = RoleService::duplicate((int) $limited->id, (int) $actor->id, "Copia de módulos de gestión");
        $this->assertEqualsCanonicalizing([100, $rolesId], RolePermissionService::allowedSubSectionIds((int) $copy->id));
        $this->assertTrue(RolePermissionService::canAssignRole($actor, $copy));
        $copy->update(["status" => "inactive"]);

        $this->actingAs($actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->patchJson("/roles/".$full->id, ["name" => $full->name, "is_full_access" => true, "status" => "active"])->assertForbidden();
        $this->assertDatabaseHas("roles", ["id" => $full->id, "status" => "inactive"]);
        $this->postJson("/roles", ["name" => "Solicita módulos ajenos", "is_full_access" => false, "status" => "active", "sub_section_ids" => [103]])->assertForbidden();
        $this->patchJson("/roles/".$copy->id, ["name" => $copy->name, "is_full_access" => false, "status" => "active", "sub_section_ids" => [100, $rolesId]])->assertOk();
        $this->assertDatabaseHas("roles", ["id" => $copy->id, "status" => "active"]);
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
