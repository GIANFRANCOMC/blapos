<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Database\{SystemCatalogSyncService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Support\System\{NavigationOrder};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use RuntimeException;
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashNavigationMigrationTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private const CASH_IDS = [100, 101, 102, 103, 109];

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    public function test_fresh_catalog_places_cash_groups_in_operations_without_a_separate_world(): void {
        $this->assertDatabaseMissing("sections", ["id" => 10]);
        $this->assertSame("sc_cash", SystemNavigationSeeder::layout()["removed_sections"][10]);
        $this->assertSame(["Punto de venta", "Servicios y asistencias", "Caja y gastos", "Gestión de clientes"], DB::table("menu_groups")->where("section_id", 2)->orderBy("order")->pluck("name")->all());
        $this->assertSame([100, 102, 103, 109], DB::table("sub_sections")->whereIn("id", self::CASH_IDS)->where("section_id", 2)->orderBy("id")->pluck("id")->all());
        $this->assertSame(9, DB::table("sections")->count());
        $snapshot = $this->snapshot("sub_sections");
        $this->migration()->up();
        $this->assertSame($snapshot, $this->snapshot("sub_sections"));
    }

    public function test_legacy_move_preserves_ids_permissions_preferences_metrics_flags_and_financial_data(): void {
        $this->legacy();
        DB::table("sub_sections")->where("id", 101)->update(["status" => "inactive"]);
        DB::table("companies_sub_sections")->where("sub_section_id", 109)->update(["status" => "inactive"]);
        DB::table("role_sub_sections")->where("sub_section_id", 103)->update(["status" => "inactive"]);
        $user = (int) DB::table("users")->where("email", "admin@example.test")->value("id");
        DB::table("user_preferences")->updateOrInsert(["user_id" => $user, "slug" => "config_companies_sub_sections"], ["value" => json_encode(["sub_sections" => [["sub_section_id" => 100, "is_favorite" => true], ["sub_section_id" => 101, "visible_in_menu" => false]]])]);
        DB::table("user_navigation_metrics")->updateOrInsert(["user_id" => $user, "sub_section_id" => 100], ["visit_count" => 17]);
        $preserved = [];
        foreach(["role_sub_sections", "user_preferences", "user_navigation_metrics", "cash_registers", "cash_sessions", "cash_movements", "misc_expenses"] as $table) $preserved[$table] = $this->snapshot($table);
        $routes = DB::table("sub_sections")->whereIn("id", self::CASH_IDS)->orderBy("id")->pluck("dom_route", "id")->all();
        $otherWorlds = $this->snapshot("sections", [2, 10]);
        $otherCompanyModules = DB::table("companies_sub_sections")->whereNotIn("sub_section_id", self::CASH_IDS)->orderBy("id")->get()->toJson();
        $this->migration()->up();
        foreach($preserved as $table => $before) $this->assertSame($before, $this->snapshot($table), $table);
        $this->assertSame($routes, DB::table("sub_sections")->whereIn("id", self::CASH_IDS)->orderBy("id")->pluck("dom_route", "id")->all());
        $this->assertSame($otherWorlds, $this->snapshot("sections", [2, 10]));
        $this->assertSame($otherCompanyModules, DB::table("companies_sub_sections")->whereNotIn("sub_section_id", self::CASH_IDS)->orderBy("id")->get()->toJson());
        $this->assertDatabaseHas("sub_sections", ["id" => 101, "status" => "inactive", "section_id" => 2]);
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 109, "status" => "inactive", "section_order" => 201, "sub_section_order" => NavigationOrder::item(6, 2)]);
        $this->assertDatabaseMissing("sections", ["id" => 10]);
        $after = $this->snapshot("sub_sections");
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($after, $this->snapshot("sub_sections"));
    }

    public function test_locally_extended_cash_groups_move_after_existing_target_groups_without_collisions(): void {
        $this->legacy();
        DB::table("menu_groups")->insert([
            ["id" => 500, "section_id" => 2, "slug" => "local_operations", "name" => "Local operation", "order" => 6, "status" => "inactive"],
            ["id" => 501, "section_id" => 10, "slug" => "local_cash", "name" => "Local cash", "order" => 3, "status" => "inactive"],
        ]);
        DB::table("sub_sections")->insert(["id" => 501, "section_id" => 10, "menu_group_id" => 501, "slug" => "sc_local-cash", "name" => "local-cash", "dom_route" => "local.cash", "order" => 1, "status" => "inactive"]);
        $this->migration()->up();
        $this->assertDatabaseHas("menu_groups", ["id" => 500, "section_id" => 2, "order" => 6, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 7, "section_id" => 2, "order" => 7]);
        $this->assertDatabaseHas("menu_groups", ["id" => 8, "section_id" => 2, "order" => 8]);
        $this->assertDatabaseHas("menu_groups", ["id" => 501, "section_id" => 2, "order" => 9, "status" => "inactive"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 501, "section_id" => 2, "menu_group_id" => 501, "status" => "inactive"]);
        $this->assertDatabaseMissing("sections", ["id" => 10]);
    }

    public function test_inactive_ancestors_do_not_enable_cash_pages_or_change_role_and_company_grants(): void {
        $this->legacy();
        DB::table("sections")->where("id", 10)->update(["status" => "inactive"]);
        DB::table("sections")->where("id", 2)->update(["status" => "inactive"]);
        $roles = $this->snapshot("role_sub_sections");
        $companyStates = DB::table("companies_sub_sections")->whereIn("sub_section_id", self::CASH_IDS)->orderBy("id")->pluck("status", "id")->all();
        $this->migration()->up();
        $this->assertSame($roles, $this->snapshot("role_sub_sections"));
        $this->assertSame($companyStates, DB::table("companies_sub_sections")->whereIn("sub_section_id", self::CASH_IDS)->orderBy("id")->pluck("status", "id")->all());
        $this->assertDatabaseHas("sections", ["id" => 2, "status" => "inactive"]);
        $this->assertSame(5, DB::table("sub_sections")->whereIn("id", self::CASH_IDS)->where("status", "inactive")->count());
        CompanySectionService::clearTenantCache();
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->assertFalse(RolePermissionService::canAccessRoute($admin, "cash_registers.index"));
    }

    public function test_explicit_layout_removes_the_empty_reserved_world_and_keeps_module_grants(): void {
        $this->legacy();
        $before = $this->snapshot("role_sub_sections");
        // This test covers the earlier world move, before session navigation was consolidated.
        $layout = SystemNavigationSeeder::layout();
        $layout["groups"][] = ["id" => 8, "section_id" => 2, "code" => "financial_control", "label" => "Resumen y gastos", "dom_icon" => "fa-solid fa-chart-pie", "order" => 4];
        foreach($layout["items"] as &$item) {
            if(in_array($item["id"], [103, 109], true)) {
                $item["menu_group_id"] = 8;
                $item["order"] = $item["id"] === 103 ? 1 : 2;
            }
        }
        unset($item);
        $layout["items"][] = ["id" => 101, "section_id" => 2, "menu_group_id" => 7, "order" => 2, "slug" => "sc_cash-sessions", "name" => "cash-sessions", "dom_id" => "menu-cash-sessions", "dom_label" => "Aperturas y cierres", "dom_route" => "cash_sessions.index", "description" => "Consulta aperturas y cierres.", "dom_icon" => "fa-solid fa-door-open"];
        app(SystemCatalogSyncService::class)->applyLayout($layout);
        $this->assertSame($before, $this->snapshot("role_sub_sections"));
        $this->assertDatabaseMissing("sections", ["id" => 10]);
    }

    public function test_reserved_world_mismatch_fails_atomically_instead_of_deleting_an_unrelated_world(): void {
        $this->legacy();
        DB::table("sections")->where("id", 10)->update(["slug" => "sc_local-world"]);
        $before = $this->snapshot("sub_sections");
        try {
            $this->migration()->up();
            $this->fail("A reserved identifier mismatch must reject the move.");
        }catch(RuntimeException) {
            $this->assertSame($before, $this->snapshot("sub_sections"));
            $this->assertDatabaseHas("sections", ["id" => 10, "slug" => "sc_local-world"]);
        }
    }

    private function legacy(): void {
        DB::table("menu_groups")->insert(["id" => 8, "section_id" => 2, "slug" => "financial_control", "name" => "Resumen y gastos", "order" => 4, "status" => "active"]);
        DB::table("sub_sections")->where("id", 103)->update(["menu_group_id" => 8, "order" => 1]);
        DB::table("sub_sections")->where("id", 109)->update(["menu_group_id" => 8, "order" => 2]);
        DB::table("sub_sections")->insert(["id" => 101, "section_id" => 2, "menu_group_id" => 7, "order" => 2, "slug" => "sc_cash-sessions", "name" => "cash-sessions", "dom_route" => "cash_sessions.index", "status" => "active"]);
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 101, "status" => "active"]);
        foreach(DB::table("roles")->where("is_full_access", true)->pluck("id") as $role) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 101, "status" => "active"]);
        DB::table("sections")->insert(["id" => 10, "menu_category_id" => 2, "slug" => "sc_cash", "name" => "cash", "order" => 4, "dom_id" => "menu-parent-cash", "dom_label" => "Caja", "dom_icon" => "fa-solid fa-cash-register", "description" => "Movimientos de caja", "has_sub_menu" => true, "status" => "active"]);
        foreach([7 => 1, 8 => 2] as $group => $order) DB::table("menu_groups")->where("id", $group)->update(["section_id" => 10, "order" => $order]);
        DB::table("sub_sections")->whereIn("id", self::CASH_IDS)->update(["section_id" => 10]);
        DB::table("companies_sub_sections")->whereIn("sub_section_id", self::CASH_IDS)->update(["section_order" => 204]);
    }

    private function snapshot(string $table, array $exclude = []): string {
        return DB::table($table)->when($exclude !== [], fn($query) => $query->whereNotIn("id", $exclude))->orderBy("id")->get()->toJson();
    }

    private function migration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_03_000004_merge_cash_navigation.php");
    }
}
