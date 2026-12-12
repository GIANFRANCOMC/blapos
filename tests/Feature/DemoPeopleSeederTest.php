<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Database\Seeders\{AccessProfilesSeeder, DemoPeopleSeeder};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class DemoPeopleSeederTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    public function test_demo_people_are_unique_inactive_where_appropriate_and_idempotent(): void {

        $this->provisionSystemDatabase();
        $seeder = app(DemoPeopleSeeder::class);
        $adminId = (int) DB::table("users")->where("email", "admin@example.test")->value("id");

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
            ->where("is_full_access", false)
            ->orderBy("slug")
            ->pluck("id", "slug");

        $this->assertDatabaseCount("roles", 3);
        $this->assertSame(["compras", "vendedor"], $profileIds->keys()->all());
        $this->assertCollaboratorsHaveOnlyOperationalProfiles();

        $buyer = new User(["role_id" => $profileIds["compras"]]);
        $this->assertTrue(RolePermissionService::canAccessModule($buyer, "purchases.index"));
        $this->assertTrue(RolePermissionService::canAccessModule($buyer, "stocks_management.kardex.index"));
        $this->assertFalse(RolePermissionService::canAccessModule($buyer, "sales.pos"));

        $seller = new User(["role_id" => $profileIds["vendedor"]]);
        $this->assertTrue(RolePermissionService::canAccessModule($seller, "sales.pos"));
        $this->assertFalse(RolePermissionService::canAccessModule($seller, "purchases.index"));
        $this->assertFalse(RolePermissionService::canAccessModule($seller, "roles.index"));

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

        $this->assertDatabaseCount("roles", 3);
        $this->assertCollaboratorsHaveOnlyOperationalProfiles();

        $this->assertSame($firstCollaboratorRoleId, DB::table("users")
            ->where("email", "usuario00001@example.test")
            ->value("role_id"));

    }

    public function test_access_profiles_keep_canonical_home_and_preserve_existing_permissions_on_rerun(): void {

        $this->provisionSystemDatabase();
        $slugs = ["vendedor", "compras"];
        $profiles = DB::table("roles")->whereIn("slug", $slugs)->pluck("id", "slug");
        $homeId = (int) DB::table("sub_sections")->where("dom_route", "home.index")->value("id");
        $this->assertSame(11, $homeId);
        $this->assertDatabaseMissing("sub_sections", ["dom_route" => "workspace.index"]);
        $this->assertCount(2, $profiles);

        foreach($profiles as $roleId) {
            $this->assertDatabaseMissing("role_sub_sections", ["role_id" => $roleId, "sub_section_id" => $homeId]);
            $this->assertTrue(RolePermissionService::canAccessRoute(new User(["role_id" => $roleId]), "home.index"));
        }

        $buyerRoleId = (int) $profiles["compras"];
        $kardexId = (int) DB::table("sub_sections")->where("dom_route", "stocks_management.kardex.index")->value("id");
        DB::table("role_sub_sections")->where("role_id", $buyerRoleId)->where("sub_section_id", $kardexId)
            ->update(["status" => "inactive"]);
        DB::table("roles")->where("id", $buyerRoleId)->update([
            "name" => "Compras personalizadas", "branch_scope_mode" => "restricted",
        ]);
        DB::table("roles")->where("is_full_access", true)
            ->update(["slug" => "administracion-personalizada", "name" => "Administración personalizada"]);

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
        $this->assertFalse(RolePermissionService::canAccessRoute(new User(["role_id" => $buyerRoleId]), "sales.store"));

    }

    public function test_default_datasets_create_all_customers_and_inactive_collaborators(): void {

        $this->provisionSystemDatabase();

        app(DemoPeopleSeeder::class)->run();

        $this->assertSame(10001, DB::table("customers")->count());
        $this->assertSame(10001, DB::table("users")->count());
        $this->assertDatabaseCount("roles", 3);
        $this->assertCollaboratorsHaveOnlyOperationalProfiles();
        $this->assertSame(10000, DB::table("users")
            ->where("status", "inactive")
            ->count());

        $this->assertSame(10000, DB::table("users")
            ->where("email", "like", "usuario%@example.test")
            ->distinct()
            ->count("password"));

    }

    private function assertCollaboratorsHaveOnlyOperationalProfiles(): void {

        $this->assertSame(["compras", "vendedor"], DB::table("users")
            ->leftJoin("roles", "roles.id", "=", "users.role_id")
            ->where("users.email", "like", "usuario%@example.test")
            ->orderBy("roles.slug")
            ->distinct()
            ->pluck("roles.slug")
            ->all());

    }

}
