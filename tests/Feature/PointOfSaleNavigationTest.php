<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Essentials\{UserNavigationService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use App\Support\System\{NavigationOrder};
use Illuminate\Support\Facades\{DB, Route};
use RuntimeException;
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class PointOfSaleNavigationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
    }

    protected function tearDown(): void {
        try {
            DB::purge("point_of_sale_cli");
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_fresh_and_populated_pos_navigation_preserves_identity_permissions_projection_and_tenant_isolation(): void {
        $keys = $tenants = [];
        foreach(["a", "b"] as $source) {
            $tenants[$source] = $this->fixture->connect($source);
            $this->assertDatabaseHas("menu_groups", ["id" => 2, "section_id" => 2, "slug" => "point_of_sale", "order" => 1]);
            foreach([2 => 1, 9 => 2, 7 => 3, 11 => 4] as $group => $order) $this->assertDatabaseHas("menu_groups", ["id" => $group, "section_id" => 2, "order" => $order]);
            foreach([32 => ["sc_sales-pos", "sales.pos", 1], 105 => ["sc_restaurant-pos", "restaurant_pos.index", 2]] as $id => [$slug, $route, $order]) {
                $this->assertDatabaseHas("sub_sections", ["id" => $id, "section_id" => 2, "menu_group_id" => 2, "slug" => $slug, "dom_route" => $route, "order" => $order]);
                $this->assertSame(1, DB::table("sub_sections")->where("dom_route", $route)->count());
            }
            $this->assertProjection();
            $this->legacy();
            CompanySectionService::clearTenantCache();
            $keys[$source] = CompanySectionService::cacheKey();
            $this->assertTrue(CompanySectionService::getSections()->firstWhere("id", 3)->subSections->contains("id", 32));
        }
        $this->fixture->connect("b");
        $betaBefore = $this->snapshot(["sections", "menu_groups", "sub_sections", "companies_sub_sections", "roles", "role_sub_sections", "user_preferences", "user_navigation_metrics"]);

        $this->fixture->connect("a");
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->extensions();
        DB::table("companies_sub_sections")->where("sub_section_id", 105)->update(["status" => "inactive"]);
        DB::table("role_sub_sections")->where("role_id", $admin->role_id)->where("sub_section_id", 105)->update(["status" => "inactive"]);
        DB::table("user_preferences")->updateOrInsert(["user_id" => $admin->id, "slug" => "config_companies_sub_sections"], ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => 32, "is_favorite" => true], ["sub_section_id" => 105, "visible_in_menu" => false]]])]);
        DB::table("user_navigation_metrics")->updateOrInsert(["user_id" => $admin->id, "sub_section_id" => 32], ["visit_count" => "9007199254740993"]);
        $role = (int) DB::table("roles")->insertGetId(["slug" => "pos-navigation-partial", "name" => "POS navigation", "status" => "active", "is_full_access" => false]);
        foreach([32 => ["operate"], 105 => ["view"]] as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions), "status" => "active"]);
        $operator = new User;
        $operator->forceFill(["id" => $admin->id, "role_id" => $role]);
        CompanySectionService::clearTenantCache();
        $keys["a"] = CompanySectionService::cacheKey();
        $permissionBefore = $this->permissions($operator);
        $this->assertSame([true, false, true, false], $permissionBefore);
        $roleKey = RolePermissionService::cacheKey($role);
        $workspace = app(UserNavigationService::class)->getWorkspace($operator)["actions"];
        $this->assertSame("Ventas", $workspace->firstWhere("id", 32)["world"]);
        $protectedTables = ["roles", "role_sub_sections", "user_preferences", "user_navigation_metrics", "cash_registers", "cash_sessions", "cash_movements", "cash_session_payments", "misc_expenses", "sales_header", "sales_body", "sale_payments", "warehouse_items", "inventory_movements", "service_sessions", "service_session_items", "service_session_events"];
        $protected = $this->snapshot($protectedTables);
        $companyBefore = $this->companyIdentity();
        $moduleBefore = DB::table("sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["section_id", "updated_at"])->all())->all();
        $unrelated = DB::table("companies_sub_sections")->whereNotIn("sub_section_id", DB::table("sub_sections")->select("id")->whereIn("menu_group_id", [2, 9, 11, 7, 500]))->orderBy("id")->get()->toJson();
        $urls = [Route::getRoutes()->getByName("sales.pos")->uri(), Route::getRoutes()->getByName("restaurant_pos.index")->uri()];

        // The normal CLI connection alias must invalidate the HTTP UUID namespace of this same database only.
        config(["database.connections.point_of_sale_cli" => config("database.connections.tenant")]);
        DB::purge("point_of_sale_cli");
        DB::setDefaultConnection("point_of_sale_cli");
        app(TenantContext::class)->set(null);
        app(TenantCompanyContext::class)->forget();
        $this->migration()->up();
        $this->fixture->connect("a");
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());
        $this->assertNotSame($roleKey, RolePermissionService::cacheKey($role));
        $this->assertSame($protected, $this->snapshot($protectedTables));
        $this->assertSame($companyBefore, $this->companyIdentity());
        $this->assertSame($moduleBefore, DB::table("sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["section_id", "updated_at"])->all())->all());
        $this->assertSame($permissionBefore, $this->permissions($operator));
        $this->assertSame($urls, [Route::getRoutes()->getByName("sales.pos")->uri(), Route::getRoutes()->getByName("restaurant_pos.index")->uri()]);
        $this->assertSame([2, 9, 11, 7, 500], DB::table("menu_groups")->where("section_id", 2)->orderBy("order")->pluck("id")->all());
        $this->assertDatabaseHas("sub_sections", ["id" => 501, "section_id" => 2, "menu_group_id" => 2, "order" => 8, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 500, "section_id" => 2, "order" => 5, "status" => "inactive"]);
        $this->assertProjection();
        $this->assertSame($unrelated, DB::table("companies_sub_sections")->whereNotIn("sub_section_id", DB::table("sub_sections")->select("id")->whereIn("menu_group_id", [2, 9, 11, 7, 500]))->orderBy("id")->get()->toJson());
        $nav = CompanySectionService::getNavigationSections($role);
        $this->assertTrue($nav->firstWhere("id", 2)->subSections->contains("id", 32));
        $this->assertFalse($nav->flatMap->subSections->contains("id", 105));
        $this->assertSame("Operaciones y clientes", app(UserNavigationService::class)->getWorkspace($operator)["actions"]->firstWhere("id", 32)["world"]);
        $stable = $this->snapshot(["sections", "menu_groups", "sub_sections", "companies_sub_sections"]);
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($stable, $this->snapshot(["sections", "menu_groups", "sub_sections", "companies_sub_sections"]));
        DB::table("menu_groups")->where("id", 2)->update(["slug" => "local-reserved-conflict"]);
        $conflict = $this->snapshot(["menu_groups", "sub_sections", "companies_sub_sections"]);
        try {
            $this->migration()->up();
            $this->fail("Reserved group conflicts must not change navigation.");
        }catch(RuntimeException) {
            $this->assertSame($conflict, $this->snapshot(["menu_groups", "sub_sections", "companies_sub_sections"]));
        }
        DB::table("menu_groups")->where("id", 2)->update(["slug" => "point_of_sale"]);

        $cashRevision = CompanySectionService::cacheKey();
        $this->cashOrderingMigration()->up();
        $this->assertNotSame($cashRevision, CompanySectionService::cacheKey());
        $this->assertSame([2, 9, 7, 11, 500], DB::table("menu_groups")->where("section_id", 2)->orderBy("order")->pluck("id")->all());
        $this->assertProjection();
        $this->assertSame($moduleBefore, DB::table("sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["section_id", "updated_at"])->all())->all());
        $this->assertSame($protected, $this->snapshot($protectedTables));
        $this->assertSame($companyBefore, $this->companyIdentity());
        $this->assertSame($permissionBefore, $this->permissions($operator));
        $cashStable = $this->snapshot(["menu_groups", "sub_sections", "companies_sub_sections"]);
        $stableRevision = CompanySectionService::cacheKey();
        $this->cashOrderingMigration()->up();
        $this->cashOrderingMigration()->down();
        $this->assertSame($cashStable, $this->snapshot(array_keys($cashStable)));
        $this->assertSame($stableRevision, CompanySectionService::cacheKey());
        DB::table("menu_groups")->where("id", 7)->update(["slug" => "local-reserved-conflict"]);
        $cashConflict = $this->snapshot(["menu_groups", "companies_sub_sections"]);
        try {
            $this->cashOrderingMigration()->up();
            $this->fail("Reserved cash group conflicts must not change navigation.");
        }catch(RuntimeException) {
            $this->assertSame($cashConflict, $this->snapshot(array_keys($cashConflict)));
        }
        DB::table("menu_groups")->where("id", 7)->update(["slug" => "cash_operation"]);

        $this->fixture->connect("b");
        $this->assertSame($keys["b"], CompanySectionService::cacheKey());
        $this->assertSame($betaBefore, $this->snapshot(array_keys($betaBefore)));
        DB::table("sections")->where("id", 3)->update(["status" => "inactive"]);
        DB::table("menu_groups")->where("id", 2)->update(["status" => "inactive"]);
        $betaGrants = $this->snapshot(["roles", "role_sub_sections"]);
        $betaCompany = $this->companyIdentity();
        $this->migration()->up();
        $this->assertSame($betaGrants, $this->snapshot(["roles", "role_sub_sections"]));
        $this->assertSame($betaCompany, $this->companyIdentity());
        $this->assertDatabaseHas("menu_groups", ["id" => 2, "section_id" => 2, "status" => "inactive"]);
        foreach([32, 105] as $id) $this->assertDatabaseHas("sub_sections", ["id" => $id, "section_id" => 2, "status" => "inactive"]);
        $betaAdmin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->assertFalse(RolePermissionService::canAccessRoute($betaAdmin, "sales.pos"));
        $this->assertFalse(RolePermissionService::canAccessRoute($betaAdmin, "restaurant_pos.index"));
        $betaNavigation = CompanySectionService::getNavigationSections((int) $betaAdmin->role_id)->flatMap->subSections;
        foreach([32, 105] as $id) $this->assertFalse($betaNavigation->contains("id", $id));
        DB::table("menu_groups")->where("id", 7)->update(["status" => "inactive"]);
        $betaCashBefore = $this->snapshot(["sub_sections", "roles", "role_sub_sections", "user_preferences", "user_navigation_metrics"]);
        $this->cashOrderingMigration()->up();
        $this->assertSame([2, 9, 7, 11], DB::table("menu_groups")->where("section_id", 2)->orderBy("order")->pluck("id")->all());
        $this->assertDatabaseHas("menu_groups", ["id" => 7, "status" => "inactive"]);
        $this->assertSame($betaCashBefore, $this->snapshot(array_keys($betaCashBefore)));
        $this->assertProjection();
        $this->fixture->connect("a");
        $this->assertDatabaseHas("sub_sections", ["id" => 32, "section_id" => 2, "status" => "active"]);
        $this->assertSame($permissionBefore, $this->permissions($operator));
        $this->assertSame($protected, $this->snapshot($protectedTables));
    }

    private function legacy(): void {
        DB::table("menu_groups")->where("id", 2)->update(["section_id" => 3, "order" => 2]);
        DB::table("sub_sections")->whereIn("id", [32, 105])->update(["section_id" => 3]);
        DB::table("companies_sub_sections")->whereIn("sub_section_id", [32, 105])->update(["section_order" => 202]);
        foreach([9 => 1, 11 => 2, 7 => 3] as $group => $order) {
            DB::table("menu_groups")->where("id", $group)->update(["order" => $order]);
            foreach(DB::table("sub_sections")->where("menu_group_id", $group)->get(["id", "order"]) as $item) DB::table("companies_sub_sections")->where("sub_section_id", $item->id)->update(["sub_section_order" => NavigationOrder::item($order, (int) $item->order)]);
        }
    }

    private function extensions(): void {
        DB::table("menu_groups")->insert(["id" => 500, "section_id" => 2, "slug" => "local-operations", "name" => "Local operations", "order" => 10, "status" => "inactive"]);
        DB::table("sub_sections")->insert([
            ["id" => 501, "section_id" => 3, "menu_group_id" => 2, "slug" => "sc_local-pos", "name" => "local-pos", "dom_route" => "local.pos", "order" => 8, "status" => "inactive"],
            ["id" => 502, "section_id" => 2, "menu_group_id" => 500, "slug" => "sc_local-operations", "name" => "local-operations", "dom_route" => "local.operations", "order" => 1, "status" => "inactive"],
        ]);
        DB::table("companies_sub_sections")->insert([["company_id" => 1, "sub_section_id" => 501, "section_order" => 202, "sub_section_order" => 2008, "status" => "inactive"], ["company_id" => 1, "sub_section_id" => 502, "section_order" => 201, "sub_section_order" => 10001, "status" => "inactive"]]);
    }

    private function assertProjection(): void {
        $items = DB::table("sub_sections as item")->join("menu_groups as grouping", "grouping.id", "=", "item.menu_group_id")->join("sections as world", "world.id", "=", "item.section_id")->join("menu_categories as category", "category.id", "=", "world.menu_category_id")->where("item.section_id", 2)->get(["item.id", "item.order as item_order", "grouping.order as group_order", "world.order as world_order", "category.order as category_order"]);
        foreach($items as $item) $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => $item->id, "section_order" => NavigationOrder::section((int) $item->category_order, (int) $item->world_order), "sub_section_order" => NavigationOrder::item((int) $item->group_order, (int) $item->item_order)]);
    }

    private function permissions(User $actor): array {
        return [RolePermissionService::canAccessRoute($actor, "sales.pos"), RolePermissionService::canAccessRoute($actor, "restaurant_pos.index"), RolePermissionService::canAccessRoute($actor, "sales.store", "POST", "pos"), RolePermissionService::canAccessRoute($actor, "sales.store", "POST")];
    }

    private function companyIdentity(): array {
        return DB::table("companies_sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["section_order", "sub_section_order", "updated_at"])->all())->all();
    }

    private function snapshot(array $tables): array {
        $snapshot = [];
        foreach($tables as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }

    private function migration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_04_000010_move_points_of_sale_to_operations.php");
    }

    private function cashOrderingMigration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_04_000011_reorder_cash_before_customer_management.php");
    }
}
