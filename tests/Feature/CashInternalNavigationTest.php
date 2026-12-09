<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Essentials\{UserNavigationService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RoleConfigService, RolePermissionService, RoleService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use RuntimeException;
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashInternalNavigationTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $admin;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($this->admin);
        $this->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
    }

    public function test_public_navigation_has_one_cash_entry_while_permission_administration_keeps_internal_modules(): void {
        $this->assertSame(["cash_movements.index", "cash_summary.index", "misc_expenses.index"], config("permissions.internal_modules"));
        $catalog = CompanySectionService::getSections((int) $this->admin->role_id)->flatMap->subSections;
        $navigation = CompanySectionService::getNavigationSections((int) $this->admin->role_id)->flatMap->subSections;
        $this->assertEqualsCanonicalizing([100, 102, 103, 109], $catalog->whereIn("id", [100, 102, 103, 109])->pluck("id")->all());
        $this->assertSame([100], $navigation->whereIn("id", [100, 102, 103, 109])->pluck("id")->all());
        $this->assertDatabaseHas("menu_groups", ["id" => 7, "name" => "Caja y gastos", "section_id" => 2]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 8]);
        foreach([102, 103, 109] as $id) $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => $id, "status" => "active"]);
        $sections = collect(RoleConfigService::getInitParams("main", (int) $this->admin->id)->config->sections->records)->flatMap->subSections;
        $this->assertTrue($sections->contains("id", 102));
        $this->assertTrue($sections->contains("id", 103));
        $this->assertTrue($sections->contains("id", 109));
        foreach(["cash_movements.index", "cash_movements.initParams", "cash_movements.list", "cash_movements.store", "cash_movements.export", "cash_summary.index", "cash_summary.initParams", "cash_summary.data"] as $route) $this->assertFalse(Route::has($route));
        foreach(["/cash-registers/movements/list", "/cash-registers/summary", "/cash-registers/summary/initParams", "/cash-registers/summary/data", "/cash-registers/miscExpenses", "/cash-registers/miscExpenses/initParams", "/cash-registers/miscExpenses/list"] as $path) $this->getJson($path)->assertNotFound();
        $this->getJson("/cash-registers/movements")->assertOk();
        $this->getJson("/cash-registers/movements/expenses")->assertOk();
        $this->artisan("system:doctor")->assertSuccessful();
    }

    public function test_summary_only_keeps_its_permission_in_the_catalog_without_a_grant_or_dead_favorite_link(): void {
        $role = RoleService::create((int) $this->admin->id, ["name" => "Summary only", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 103, "actions" => ["view"]]]]);
        $actor = $this->admin->replicate();
        $actor->email = "summary-only@example.test";
        $actor->document_number = "97770003";
        $actor->role_id = $role->id;
        $actor->save();
        $actor->unsetRelations();
        $this->assertSame([103], RolePermissionService::allowedSubSectionIds((int) $role->id));
        $this->assertSame([103], CompanySectionService::getSections((int) $role->id)->flatMap->subSections->pluck("id")->all());
        $this->assertSame([100], CompanySectionService::getNavigationSections((int) $role->id)->flatMap->subSections->pluck("id")->all());
        $copy = RoleService::duplicate((int) $role->id, (int) $this->admin->id, "Duplicated summary only");
        $this->assertSame(103, (int) $copy->roleSubSections->sole()->sub_section_id);
        $this->assertSame(["view"], $copy->roleSubSections->sole()->actions);
        DB::table("user_preferences")->insert(["user_id" => $actor->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["sub_sections" => [["sub_section_id" => 102, "is_favorite" => true], ["sub_section_id" => 103, "is_favorite" => true]]]), "status" => "active"]);
        DB::table("user_navigation_metrics")->insert([["user_id" => $actor->id, "sub_section_id" => 102, "visit_count" => 88], ["user_id" => $actor->id, "sub_section_id" => 103, "visit_count" => 99]]);
        $saved = DB::table("user_preferences")->where("user_id", $actor->id)->value("value");
        $workspace = app(UserNavigationService::class)->getWorkspace($actor)["actions"];
        $this->assertSame([100], $workspace->pluck("id")->all());
        $this->assertNotContains("#", $workspace->pluck("url")->all());
        $this->actingAs($actor);
        $this->get("/cash-registers")->assertOk()->assertDontSee('data-search-label="Movimientos"', false)->assertDontSee('data-search-label="Resumen de caja"', false)->assertDontSee('data-search-label="Gastos varios"', false);
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.tabs", ["summary" => true, "history" => false, "movements" => false])
            ->assertJsonPath("config.actions", ["view" => false, "history" => false, "create" => false, "operate" => false]);
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonMissingPath("data.0.current_amount")->assertJsonMissingPath("data.0.open_session");
        $this->assertSame($saved, DB::table("user_preferences")->where("user_id", $actor->id)->value("value"));
        $this->assertDatabaseMissing("role_sub_sections", ["role_id" => $role->id, "sub_section_id" => 100]);
    }

    public function test_legacy_group_migration_preserves_local_extensions_grants_preferences_metrics_and_financial_data(): void {
        $this->legacy();
        DB::table("sub_sections")->where("id", 100)->update(["description" => "Descripción anterior de Cajas"]);
        DB::table("sub_sections")->insert([
            ["id" => 501, "section_id" => 2, "menu_group_id" => 7, "order" => 9, "slug" => "sc_local-cash-a", "name" => "Local A", "dom_route" => "local.cash.a", "status" => "inactive"],
            ["id" => 502, "section_id" => 2, "menu_group_id" => 8, "order" => 1, "slug" => "sc_local-cash-b", "name" => "Local B", "dom_route" => "local.cash.b", "status" => "active"],
        ]);
        DB::table("companies_sub_sections")->insert([["company_id" => 1, "sub_section_id" => 501, "status" => "inactive"], ["company_id" => 1, "sub_section_id" => 502, "status" => "active"]]);
        DB::table("companies_sub_sections")->where("sub_section_id", 103)->update(["status" => "inactive"]);
        DB::table("role_sub_sections")->where("sub_section_id", 102)->update(["status" => "inactive"]);
        DB::table("user_navigation_metrics")->insert(["user_id" => $this->admin->id, "sub_section_id" => 103, "visit_count" => "9007199254740993"]);
        $before = [];
        foreach(["roles", "role_sub_sections", "user_preferences", "user_navigation_metrics", "cash_registers", "cash_sessions", "cash_movements", "cash_session_payments", "misc_expenses"] as $table) $before[$table] = DB::table($table)->orderBy("id")->get()->toJson();
        $companyBefore = DB::table("companies_sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["sub_section_order", "updated_at"])->all())->all();
        $this->migration()->up();
        CompanySectionService::clearTenantCache();
        foreach($before as $table => $snapshot) $this->assertSame($snapshot, DB::table($table)->orderBy("id")->get()->toJson(), $table);
        $this->assertSame($companyBefore, DB::table("companies_sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["sub_section_order", "updated_at"])->all())->all());
        $this->assertDatabaseMissing("menu_groups", ["id" => 8]);
        foreach([100 => 1, 109 => 2, 102 => 3, 103 => 4, 501 => 5, 502 => 6] as $id => $order) $this->assertDatabaseHas("sub_sections", ["id" => $id, "menu_group_id" => 7, "order" => $order]);
        $description = DB::table("sub_sections")->where("id", 100)->value("description");
        foreach(["resumen", "aperturas", "cierres", "movimientos"] as $word) $this->assertStringContainsString($word, $description);
        $this->get("/cash-registers")->assertOk()->assertSee($description);
        $layout = DB::table("sub_sections")->orderBy("id")->get()->toJson();
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($layout, DB::table("sub_sections")->orderBy("id")->get()->toJson());
    }

    public function test_legacy_reserved_group_mismatch_fails_without_partial_layout_changes(): void {
        $this->legacy();
        DB::table("menu_groups")->where("id", 8)->update(["slug" => "local-reserved-conflict"]);
        $before = DB::table("sub_sections")->orderBy("id")->get()->toJson();
        try {
            $this->migration()->up();
            $this->fail("An unrelated reserved group must not be removed.");
        }catch(RuntimeException) {
            $this->assertSame($before, DB::table("sub_sections")->orderBy("id")->get()->toJson());
            $this->assertDatabaseHas("menu_groups", ["id" => 8, "slug" => "local-reserved-conflict"]);
        }
    }

    public function test_expense_integration_migration_preserves_local_layout_grants_favorites_and_all_cash_data(): void {
        DB::table("sub_sections")->whereIn("id", [100, 109])->update(["description" => "Descripción anterior"]);
        DB::table("sub_sections")->where("id", 109)->update(["order" => 19]);
        DB::table("companies_sub_sections")->where("sub_section_id", 109)->update(["status" => "inactive"]);
        DB::table("user_preferences")->insert(["user_id" => $this->admin->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["sub_sections" => [["sub_section_id" => 109, "is_favorite" => true]]]), "status" => "active"]);
        DB::table("user_navigation_metrics")->insert(["user_id" => $this->admin->id, "sub_section_id" => 109, "visit_count" => 37]);
        $before = [];
        foreach(["roles", "role_sub_sections", "companies_sub_sections", "menu_groups", "user_preferences", "user_navigation_metrics", "cash_registers", "cash_sessions", "cash_movements", "cash_session_payments", "misc_expenses"] as $table) $before[$table] = DB::table($table)->orderBy("id")->get()->toJson();
        $modules = DB::table("sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["description", "updated_at"])->all())->all();
        $migration = require database_path("migrations/2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php");
        $migration->up();
        foreach($before as $table => $snapshot) $this->assertSame($snapshot, DB::table($table)->orderBy("id")->get()->toJson(), $table);
        $this->assertSame($modules, DB::table("sub_sections")->orderBy("id")->get()->map(fn($row) => collect((array) $row)->except(["description", "updated_at"])->all())->all());
        $this->assertStringContainsString("gastos con caja o sin caja", DB::table("sub_sections")->where("id", 100)->value("description"));
        $layout = DB::table("sub_sections")->orderBy("id")->get()->toJson();
        $migration->up();
        $migration->down();
        $this->assertSame($layout, DB::table("sub_sections")->orderBy("id")->get()->toJson());
    }

    public function test_expense_integration_migration_rejects_reserved_identity_conflicts_atomically(): void {
        DB::table("sub_sections")->where("id", 100)->update(["description" => "Descripción anterior"]);
        DB::table("sub_sections")->where("id", 109)->update(["dom_route" => "local.expense.index"]);
        $before = DB::table("sub_sections")->orderBy("id")->get()->toJson();
        try {
            (require database_path("migrations/2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php"))->up();
            $this->fail("A different local identity must remain untouched.");
        }catch(RuntimeException) {
            $this->assertSame($before, DB::table("sub_sections")->orderBy("id")->get()->toJson());
        }
    }

    private function legacy(): void {
        DB::table("menu_groups")->where("id", 7)->update(["name" => "Operación de caja"]);
        DB::table("menu_groups")->insert(["id" => 8, "section_id" => 2, "slug" => "financial_control", "name" => "Resumen y gastos", "order" => 4, "status" => "active"]);
        DB::table("sub_sections")->where("id", 103)->update(["menu_group_id" => 8, "order" => 1]);
        DB::table("sub_sections")->where("id", 109)->update(["menu_group_id" => 8, "order" => 2]);
    }

    private function migration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_03_000007_consolidate_cash_and_expenses_navigation.php");
    }
}
