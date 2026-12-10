<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Essentials\{UserNavigationService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Support\Facades\{DB};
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
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }


    public function test_fresh_pos_navigation_preserves_grants_and_tenant_isolation(): void {
        $keys = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $this->assertDatabaseHas("menu_groups", ["id" => 2, "section_id" => 2, "slug" => "point_of_sale", "name" => "PUNTOS DE VENTA", "order" => 1]);
            foreach([2 => 1, 9 => 2, 7 => 3, 11 => 4] as $group => $order) {
                $this->assertDatabaseHas("menu_groups", ["id" => $group, "section_id" => 2, "order" => $order]);
            }
            foreach([
                32 => ["sc_sales-pos", "sales.pos", 1],
                105 => ["sc_restaurant-pos", "restaurant_pos.index", 2],
                100 => ["sc_cash-registers", "cash_registers.index", 3],
            ] as $id => [$slug, $route, $order]) {
                $this->assertDatabaseHas("sub_sections", ["id" => $id, "section_id" => 2, "menu_group_id" => 2, "slug" => $slug, "dom_route" => $route, "order" => $order]);
                $this->assertSame(1, DB::table("sub_sections")->where("dom_route", $route)->count());
            }
            $this->assertProjection();
            $keys[$source] = CompanySectionService::cacheKey();
        }
        $betaBefore = $this->snapshot(["sections", "menu_groups", "sub_sections", "companies_sub_sections", "roles", "role_sub_sections", "user_preferences", "user_navigation_metrics"]);

        $this->fixture->connect("a");
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = (int) DB::table("roles")->insertGetId(["slug" => "pos-navigation-partial", "name" => "POS navigation", "status" => "active", "is_full_access" => false]);
        foreach([32 => ["operate"], 105 => ["view"]] as $module => $actions) {
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions), "status" => "active"]);
        }
        $operator = new User;
        $operator->forceFill(["id" => $admin->id, "role_id" => $role]);

        DB::table("user_preferences")->updateOrInsert(
            ["user_id" => $admin->id, "slug" => "config_companies_sub_sections"],
            ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => 32, "is_favorite" => true]]])]
        );
        DB::table("companies_sub_sections")->where("sub_section_id", 105)->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());

        $this->assertSame([true, false, true, false], $this->permissions($operator));
        $navigation = CompanySectionService::getNavigationSections($role);
        $this->assertTrue($navigation->firstWhere("id", 2)->subSections->contains("id", 32));
        $this->assertFalse($navigation->flatMap->subSections->contains("id", 105));
        $this->assertFalse($navigation->flatMap->subSections->contains("id", 100));
        $this->assertSame("Operaciones y clientes", app(UserNavigationService::class)->getWorkspace($operator)["actions"]->firstWhere("id", 32)["world"]);

        $this->fixture->connect("b");
        $this->assertSame($keys["b"], CompanySectionService::cacheKey());
        $this->assertSame($betaBefore, $this->snapshot(array_keys($betaBefore)));
        $betaAdmin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->assertTrue(RolePermissionService::canAccessRoute($betaAdmin, "restaurant_pos.index"));
    }

    private function assertProjection(): void {
        $items = DB::table("sub_sections as item")->join("menu_groups as grouping", "grouping.id", "=", "item.menu_group_id")->join("sections as world", "world.id", "=", "item.section_id")->join("menu_categories as category", "category.id", "=", "world.menu_category_id")->where("item.section_id", 2)->get(["item.id", "item.order as item_order", "grouping.order as group_order", "world.order as world_order", "category.order as category_order"]);
        foreach($items as $item) $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => $item->id, "section_order" => NavigationOrder::section((int) $item->category_order, (int) $item->world_order), "sub_section_order" => NavigationOrder::item((int) $item->group_order, (int) $item->item_order)]);
    }

    private function permissions(User $actor): array {
        return [RolePermissionService::canAccessRoute($actor, "sales.pos"), RolePermissionService::canAccessRoute($actor, "restaurant_pos.index"), RolePermissionService::canAccessRoute($actor, "sales.store", "POST", "pos"), RolePermissionService::canAccessRoute($actor, "sales.store", "POST")];
    }

    private function snapshot(array $tables): array {
        $snapshot = [];
        foreach($tables as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }
}
