<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RoleConfigService, RolePermissionService, RoleService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerHistoryNavigationTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());

    }

    public function test_fresh_navigation_has_one_customer_entry_and_reserves_the_retired_identifier(): void {

        $this->assertDatabaseMissing("sub_sections", ["id" => 41]);
        $this->assertDatabaseMissing("sub_sections", ["dom_route" => "tracking_customers.index"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "dom_route" => "customers.index"]);
        $this->assertFalse(Route::has("tracking_customers.index"));
        $this->assertTrue(Route::has("customers.history"));
        $this->assertSame("sc_customers-history", \Database\Seeders\SystemNavigationSeeder::layout()["removed_items"][41]);

    }

    public function test_navbar_search_discovers_history_through_customers_without_an_independent_history_link(): void {

        $this->withoutVite();
        $this->actingAs(User::query()->where("email", "admin@example.test")->firstOrFail());
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, \App\Http\Middleware\ShareTenantAnnouncements::class]);
        $response = $this->get("/home")->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $entries = $xpath->query('//*[@data-fg-search-item and @data-search-label="Clientes"]');
        $this->assertSame(1, $entries->length);
        $entry = $entries->item(0);
        $this->assertStringContainsString("historial de ventas, membresías y asistencias", $entry->getAttribute("data-search-description"));
        $this->assertSame(route("customers.index"), $entry->getAttribute("href"));
        $this->assertSame(0, $xpath->query('//*[@data-fg-search-item and @data-search-label="Historial"]')->length);
        $response->assertDontSee("/tracking_customers", false);

    }

    public function test_catalog_migration_transfers_only_history_unions_preferences_and_keeps_exact_visit_counts(): void {

        $role = $this->role("History only");
        $viewRole = $this->role("Customer view only");
        $dormant = $this->role("Dormant customer rights");
        $companyDormant = $this->role("Company disabled customer rights");
        $this->legacyHistory();
        DB::table("sub_sections")->where("id", 40)->update(["description" => "Descripción anterior"]);
        DB::table("companies_sub_sections")->where("sub_section_id", 40)->update(["status" => "inactive"]);
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 41, "section_order" => 2001, "sub_section_order" => 2003, "status" => "active"]);
        DB::table("role_sub_sections")->insert([
            ["role_id" => $role, "sub_section_id" => 41, "actions" => '["view"]', "status" => "active"],
            ["role_id" => $viewRole, "sub_section_id" => 40, "actions" => null, "status" => "active"],
            ["role_id" => $dormant, "sub_section_id" => 40, "actions" => '["view","create","update","delete"]', "status" => "inactive"],
            ["role_id" => $dormant, "sub_section_id" => 41, "actions" => '["view"]', "status" => "active"],
            ["role_id" => $companyDormant, "sub_section_id" => 40, "actions" => '["view","create","update","delete"]', "status" => "active"],
            ["role_id" => $companyDormant, "sub_section_id" => 41, "actions" => '["view"]', "status" => "active"],
        ]);
        $permissionActor = User::query()->where("email", "admin@example.test")->firstOrFail();
        foreach([$viewRole, $companyDormant] as $roleId) {
            $permissionActor->role_id = $roleId;
            foreach([["customers.index", "GET"], ["customers.show", "GET"], ["customers.store", "POST"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($permissionActor, $route, $method), "Disabled company module: {$roleId} {$route}");
        }
        $this->assertTrue(RolePermissionService::canAccessRoute($permissionActor, "tracking_customers.index"));
        $user = User::query()->where("email", "admin@example.test")->firstOrFail();
        $second = $user->replicate();
        $second->email = "history-favorite@example.test";
        $second->document_number = "88888123";
        $second->save();
        $third = $user->replicate();
        $third->email = "history-hidden@example.test";
        $third->document_number = "88888124";
        $third->save();
        DB::table("user_preferences")->insert([
            ["user_id" => $user->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["show_actions" => true, "sub_sections" => [["sub_section_id" => 41, "is_favorite" => true], ["sub_section_id" => 40, "is_favorite" => false, "visible_in_menu" => false]]]), "status" => "active"],
            ["user_id" => $second->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["show_descriptions" => false, "sub_sections" => [["sub_section_id" => 41, "is_favorite" => true, "visible_in_menu" => true]]]), "status" => "active"],
            ["user_id" => $third->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["sub_sections" => [["sub_section_id" => 41, "is_favorite" => false, "visible_in_menu" => false], ["sub_section_id" => 40, "is_favorite" => false, "visible_in_menu" => false, "metadata" => "keep"]]]), "status" => "active"],
        ]);
        DB::table("user_navigation_metrics")->insert([
            ["user_id" => $user->id, "sub_section_id" => 40, "visit_count" => 4],
            ["user_id" => $user->id, "sub_section_id" => 41, "visit_count" => 7],
            ["user_id" => $second->id, "sub_section_id" => 41, "visit_count" => "9007199254740993"],
        ]);
        $migration = require database_path("migrations/2026_12_02_000005_merge_customer_history_navigation.php");
        $migration->up();
        CompanySectionService::clearTenantCache(); // A fresh request under the migrated cache version.

        $this->assertDatabaseMissing("sub_sections", ["id" => 41]);
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "description" => "Administra clientes y consulta su historial de ventas, membresías y asistencias."]);
        foreach(["role_sub_sections", "companies_sub_sections", "user_navigation_metrics"] as $table) $this->assertDatabaseMissing($table, ["sub_section_id" => 41]);
        $this->assertSame(["history"], json_decode(DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertSame(["history"], json_decode(DB::table("role_sub_sections")->where("role_id", $dormant)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertSame(["history"], json_decode(DB::table("role_sub_sections")->where("role_id", $companyDormant)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertNotContains("history", json_decode(DB::table("role_sub_sections")->where("role_id", $viewRole)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertDatabaseHas("role_sub_sections", ["role_id" => $viewRole, "sub_section_id" => 40, "status" => "inactive"]);
        $permissionActor->role_id = $viewRole;
        foreach([["customers.index", "GET"], ["customers.show", "GET"], ["customers.store", "POST"], ["customers.history", "GET"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($permissionActor, $route, $method), "No prior effective access: {$route}");
        $permissionActor->role_id = $companyDormant;
        $this->assertTrue(RolePermissionService::canAccessRoute($permissionActor, "customers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($permissionActor, "customers.history"));
        foreach([["customers.show", "GET"], ["customers.store", "POST"], ["customers.update", "PATCH"], ["customers.delete", "DELETE"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($permissionActor, $route, $method), "History must not revive CRUD: {$route}");
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 40, "status" => "active"]);
        $this->assertSame("11", (string) DB::table("user_navigation_metrics")->where("user_id", $user->id)->where("sub_section_id", 40)->value("visit_count"));
        $this->assertSame("9007199254740993", (string) DB::table("user_navigation_metrics")->where("user_id", $second->id)->where("sub_section_id", 40)->value("visit_count"));
        $first = json_decode(DB::table("user_preferences")->where("user_id", $user->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $other = json_decode(DB::table("user_preferences")->where("user_id", $second->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $hidden = json_decode(DB::table("user_preferences")->where("user_id", $third->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $this->assertSame([["sub_section_id" => 40, "is_favorite" => true, "visible_in_menu" => true]], $first["sub_sections"]);
        $this->assertTrue($first["show_actions"]);
        $this->assertSame([["sub_section_id" => 40, "visible_in_menu" => true, "is_favorite" => true]], $other["sub_sections"]);
        $this->assertFalse($other["show_descriptions"]);
        $this->assertSame([["sub_section_id" => 40, "is_favorite" => false, "visible_in_menu" => false, "metadata" => "keep"]], $hidden["sub_sections"]);
        $before = DB::table("role_sub_sections")->orderBy("id")->get()->toJson();
        $migration->up();
        $this->assertSame($before, DB::table("role_sub_sections")->orderBy("id")->get()->toJson());
        $migration->down();
        $this->assertDatabaseMissing("sub_sections", ["id" => 41]);
        $this->assertSame($before, DB::table("role_sub_sections")->orderBy("id")->get()->toJson());

    }

    public function test_history_only_permission_opens_directory_without_gaining_details_or_crud_and_can_be_saved(): void {

        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = RoleService::create((int) $admin->id, ["name" => "History only saved", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 40, "actions" => ["history"]]]]);
        $this->assertSame(["history"], $role->roleSubSections->first()->actions);
        $admin->role_id = $role->id;
        $admin->save();
        foreach(["customers.index", "customers.initParams", "customers.list", "customers.history", "customers.historySummary"] as $route) $this->assertTrue(RolePermissionService::canAccessRoute($admin, $route), $route);
        foreach([["customers.show", "GET"], ["customers.store", "POST"], ["customers.update", "PATCH"], ["customers.export", "GET"], ["customers.import", "POST"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($admin, $route, $method), $route);
        $this->assertFalse(RolePermissionService::canAccessRoute($admin, "customers.list", "POST"));
        $sections = CompanySectionService::getSections((int) $role->id);
        $this->assertSame([40], $sections->flatMap->subSections->pluck("id")->all());
        $this->assertNotContains("history", RolePermissionService::actionCodesForModule("products.index"));
        $this->assertContains("history", RolePermissionService::actionCodesForModule("customers.index"));

    }

    public function test_a_company_disabled_history_grant_is_not_activated_by_the_merge(): void {

        $this->legacyHistory();
        $role = $this->role("Disabled history");
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 41, "status" => "inactive"]);
        DB::table("role_sub_sections")->insert([
            ["role_id" => $role, "sub_section_id" => 40, "actions" => '["view"]', "status" => "active"],
            ["role_id" => $role, "sub_section_id" => 41, "actions" => '["view"]', "status" => "active"],
        ]);
        $migration = require database_path("migrations/2026_12_02_000005_merge_customer_history_navigation.php");
        $migration->up();
        $this->assertSame(["view"], json_decode(DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertDatabaseMissing("sub_sections", ["id" => 41]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "customers.history"));
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.index"));

    }

    public function test_an_inactive_customer_catalog_is_enabled_for_history_without_reviving_its_previous_crud(): void {

        $this->legacyHistory();
        DB::table("sub_sections")->where("id", 40)->update(["status" => "inactive"]);
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 41, "status" => "active"]);
        $role = $this->role("Catalog disabled customer rights");
        DB::table("role_sub_sections")->insert([
            ["role_id" => $role, "sub_section_id" => 40, "actions" => '["view","create","update","delete"]', "status" => "active"],
            ["role_id" => $role, "sub_section_id" => 41, "actions" => '["view"]', "status" => "active"],
        ]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "customers.show"));
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "tracking_customers.index"));
        $migration = require database_path("migrations/2026_12_02_000005_merge_customer_history_navigation.php");
        $migration->up();
        CompanySectionService::clearTenantCache();
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "status" => "active"]);
        $this->assertSame(["history"], json_decode(DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->value("actions"), true));
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.history"));
        foreach([["customers.show", "GET"], ["customers.store", "POST"], ["customers.update", "PATCH"], ["customers.delete", "DELETE"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($actor, $route, $method), "Catalog activation must not revive CRUD: {$route}");

    }

    public function test_customer_view_and_legacy_null_grants_do_not_gain_history_and_wrong_module_assignment_is_rejected(): void {

        $role = $this->role("View without history");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 40, "actions" => null, "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.show"));
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "customers.history"));
        $actor->role_id = (int) DB::table("roles")->where("is_full_access", true)->value("id");
        $actor->save();
        $copy = RoleService::duplicate($role, (int) $actor->id, "Duplicated legacy customer permissions");
        $this->assertSame(RolePermissionService::legacyActionCodes(), $copy->roleSubSections->firstOrFail()->actions);
        $this->actingAs($actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->postJson("/roles", ["name" => "Invalid history module", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 50, "actions" => ["history"]]]])->assertUnprocessable()->assertJsonValidationErrors("permissions.0.actions");
        $config = RoleConfigService::getInitParams("main", (int) $actor->id);
        $modules = collect($config->config->sections->records)->flatMap->subSections;
        $this->assertContains("history", $modules->firstWhere("id", 40)->available_actions);
        $this->assertNotContains("history", $modules->firstWhere("id", 50)->available_actions);

    }

    public function test_legacy_delegation_of_another_module_does_not_require_customer_history(): void {

        $module = (int) DB::table("sub_sections")->where("dom_route", "products.index")->value("id");
        $this->assertGreaterThan(0, $module);
        $role = $this->role("Legacy product delegation");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => null, "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $actor->save();
        $delegated = RoleService::create((int) $actor->id, ["name" => "Delegated products", "is_full_access" => false, "status" => "active", "sub_section_ids" => [$module]]);
        $permission = $delegated->roleSubSections->firstOrFail();
        $this->assertSame($module, (int) $permission->sub_section_id);
        $this->assertSame(RolePermissionService::legacyActionCodes(), $permission->actions);
        $this->assertNotContains("history", $permission->actions);

    }

    private function role(string $name): int {

        return (int) DB::table("roles")->insertGetId(["name" => $name, "slug" => strtolower(str_replace(" ", "-", $name)), "is_full_access" => false, "status" => "active"]);

    }

    private function legacyHistory(): void {

        DB::table("sub_sections")->insert(["id" => 41, "section_id" => 2, "menu_group_id" => 11, "slug" => "sc_customers-history", "name" => "customers-history", "dom_route" => "tracking_customers.index", "dom_label" => "Historial", "dom_id" => "menu-customers-history", "dom_icon" => "fa-solid fa-clock-rotate-left", "order" => 3, "status" => "active"]);

    }
}
