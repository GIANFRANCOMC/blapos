<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\Users\{UserAttendanceConfigService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class UserAttendanceActionsTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);
    }

    public function test_init_params_projects_current_route_permissions_outside_the_cached_config(): void {
        $this->provisionSystemDatabase();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($actor);

        $params = route("user_attendances.initParams");
        $this->getJson($params)->assertOk()
            ->assertJsonPath("bool", true)
            ->assertJsonPath("config.actions", ["operate" => true, "update" => true, "export" => true]);

        $roleId = DB::table("roles")->insertGetId([
            "slug" => "staff-attendance-permission", "name" => "Asistencia de prueba", "status" => "active", "is_full_access" => false,
        ]);
        $permissionId = DB::table("role_sub_sections")->insertGetId([
            "role_id" => $roleId,
            "sub_section_id" => DB::table("sub_sections")->where("dom_route", "user_attendances.index")->value("id"),
            "actions" => json_encode(["view"], JSON_THROW_ON_ERROR),
            "status" => "active",
        ]);
        $actor->update(["role_id" => $roleId]);
        $actor->unsetRelations();

        $this->getJson($params)->assertOk()
            ->assertJsonPath("config.actions", ["operate" => false, "update" => false, "export" => false]);
        $this->postJson(route("user_attendances.checkin"))->assertForbidden();
        $this->postJson(route("user_attendances.corrections.store", 1))->assertForbidden();
        $this->getJson(route("user_attendances.export"))->assertForbidden();

        DB::table("role_sub_sections")->where("id", $permissionId)
            ->update(["actions" => json_encode(["view", "operate", "export"], JSON_THROW_ON_ERROR)]);
        RolePermissionService::clearRoleCache((int) $roleId);

        $this->getJson($params)->assertOk()
            ->assertJsonPath("config.actions", ["operate" => true, "update" => false, "export" => true]);
        $this->postJson(route("user_attendances.checkin"))->assertUnprocessable()->assertJsonValidationErrors("branch_id");
        $this->postJson(route("user_attendances.corrections.store", 1))->assertForbidden();
        $this->get(route("user_attendances.export"))->assertOk()->assertHeader("Content-Type", "text/csv; charset=UTF-8");
        $this->assertFalse(property_exists(UserAttendanceConfigService::getInitParams("main", (int) $actor->id)->config, "actions"));
    }
}
