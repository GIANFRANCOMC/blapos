<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Database\Seeders\{AccessProfilesSeeder, DemoPeopleSeeder};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Http\{Request};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class DemoPeopleSeederTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    public function test_demo_people_are_unique_inactive_where_appropriate_and_idempotent(): void {

        $this->provisionSystemDatabase();
        $seeder = app(DemoPeopleSeeder::class);
        $adminId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");
        $profileGroups = (new \ReflectionClass(AccessProfilesSeeder::class))
            ->getReflectionConstant("PROFILE_PERMISSIONS")
            ->getValue();

        $routes = array_unique(array_merge(...array_map(
            fn(array $groups): array => array_merge(...array_column($groups, "routes")),
            array_values($profileGroups)
        )));

        $this->assertSame([], array_values(array_diff(
            $routes,
            DB::table("sub_sections")->pluck("dom_route")->all()
        )));

        $seeder->run(25, 25);

        $this->assertSame(25, DB::table("customers")
            ->where("email", "like", "cliente%")
            ->count());

        $this->assertSame(26, DB::table("customers")->count());
        $this->assertSame(25, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->count());

        $this->assertSame(25, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->where("status", "inactive")
            ->count());

        $this->assertDatabaseHas("customers", [
            "document_number" => "50000000",
            "email" => "cliente00001@example.test",
        ]);

        $profileIds = DB::table("roles")
            ->whereIn("slug", ["vendedor", "compras", "gestion", "auditoria", "contador"])
            ->pluck("id", "slug");

        $this->assertCount(5, $profileIds);
        $this->assertDatabaseMissing("roles", ["slug" => "demo-colaborador"]);
        $this->assertSame(5, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->distinct()
            ->count("role_id"));

        $this->assertSame(0, DB::table("roles")
            ->whereIn("id", $profileIds->values())
            ->where("is_full_access", true)
            ->count());

        foreach($profileIds as $roleId) {

            $this->assertGreaterThan(0, DB::table("role_sub_sections")->where("role_id", $roleId)->count());

        }
        $auditorRoleId = $profileIds["auditoria"];

        $auditorSalesActions = DB::table("role_sub_sections")
            ->where("role_id", $auditorRoleId)
            ->where("sub_section_id", DB::table("sub_sections")->where("dom_route", "sales.index")->value("id"))
            ->value("actions");

        $this->assertSame(["view", "export"], json_decode($auditorSalesActions, true));
        $this->assertSame(25, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->distinct()
            ->count("password"));

        $firstCollaboratorRoleId = DB::table("users")
            ->where("email", "usuario00001@example.test")
            ->value("role_id");

        $seeder->run(25, 25);

        $this->assertSame(25, DB::table("customers")
            ->where("email", "like", "cliente%")
            ->count());

        $this->assertSame(26, DB::table("customers")->count());
        $this->assertSame(26, DB::table("users")->count());
        $this->assertDatabaseHas("users", [
            "id" => $adminId,
            "email" => "admin@example.test",
            "status" => "active",
        ]);

        $this->assertSame(5, DB::table("roles")
            ->whereIn("slug", ["vendedor", "compras", "gestion", "auditoria", "contador"])
            ->count());

        $this->assertSame($firstCollaboratorRoleId, DB::table("users")
            ->where("email", "usuario00001@example.test")
            ->value("role_id"));

    }

    public function test_access_profiles_keep_canonical_home_and_preserve_existing_permissions_on_rerun(): void {

        $this->provisionSystemDatabase();
        $slugs = ["vendedor", "compras", "gestion", "auditoria", "contador"];
        $profiles = DB::table("roles")->whereIn("slug", $slugs)->pluck("id", "slug");
        $homeId = (int) DB::table("sub_sections")->where("dom_route", "home.index")->value("id");
        $this->assertSame(11, $homeId);
        $this->assertDatabaseMissing("sub_sections", ["dom_route" => "workspace.index"]);
        $this->assertCount(5, $profiles);

        foreach($profiles as $slug => $roleId) {

            $actions = json_decode(DB::table("role_sub_sections")->where("role_id", $roleId)
                ->where("sub_section_id", $homeId)->value("actions"), true);

            $this->assertSame(in_array($slug, ["vendedor", "compras"], true) ? ["view"] : ["view", "export"], $actions);
            $this->assertSame([], array_values(array_diff($actions, ["view", "export"])));
            $user = new User(["role_id" => $roleId]);
            $this->assertTrue(RolePermissionService::canAccessRoute($user, "home.index"));
            $this->assertTrue(RolePermissionService::canAccessRoute($user, "workspace.index"));

        }
        $legacy = Route::getRoutes()->getByName("workspace.index");

        $this->assertNotNull($legacy);
        $this->assertSame("workspace", $legacy->uri());
        $legacy = clone $legacy;
        $legacy->bind(Request::create(route("workspace.index")));
        $redirect = $legacy->run();
        $this->assertSame(302, $redirect->getStatusCode());
        $this->assertSame(route("home.index"), $redirect->headers->get("Location"));
        $auditorId = (int) $profiles["auditoria"];
        $salesId = (int) DB::table("sub_sections")->where("dom_route", "sales.index")->value("id");
        DB::table("role_sub_sections")->where("role_id", $auditorId)->where("sub_section_id", $salesId)
            ->update(["actions" => json_encode(["view"], JSON_THROW_ON_ERROR), "status" => "inactive"]);
        DB::table("roles")->where("id", $auditorId)->update([
            "name" => "Auditoría personalizada", "branch_scope_mode" => "restricted",
            "cash_register_scope_mode" => "restricted", "warehouse_scope_mode" => "restricted",
        ]);

        $catalogBefore = DB::table("sub_sections")->orderBy("id")->get()->all();
        $rolesBefore = DB::table("roles")->orderBy("id")->get()->all();
        $permissionsBefore = DB::table("role_sub_sections")->orderBy("id")->get()->all();
        $adminId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");

        app(AccessProfilesSeeder::class)->run($adminId);
        app(AccessProfilesSeeder::class)->run($adminId);

        $this->assertEquals($catalogBefore, DB::table("sub_sections")->orderBy("id")->get()->all());
        $this->assertEquals($rolesBefore, DB::table("roles")->orderBy("id")->get()->all());
        $this->assertEquals($permissionsBefore, DB::table("role_sub_sections")->orderBy("id")->get()->all());
        $this->assertSame(0, DB::table("roles")->whereIn("id", $profiles->values())->where("is_full_access", true)->count());
        $this->assertFalse(RolePermissionService::canAccessRoute(new User(["role_id" => $auditorId]), "sales.store", "POST"));

    }

    public function test_default_datasets_create_all_customers_and_inactive_collaborators(): void {

        $this->provisionSystemDatabase();

        app(DemoPeopleSeeder::class)->run();

        $this->assertSame(10001, DB::table("customers")->count());
        $this->assertSame(10001, DB::table("users")->count());
        $this->assertSame(10000, DB::table("users")
            ->where("status", "inactive")
            ->count());

        $this->assertSame(10000, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->distinct()
            ->count("password"));

    }

}
