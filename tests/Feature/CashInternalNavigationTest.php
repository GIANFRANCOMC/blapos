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
        $this->assertSame([32, 105, 100], $navigation->where("menu_group_id", 2)->pluck("id")->all());
        $this->assertFalse($navigation->contains("menu_group_id", 7));
        $this->assertDatabaseHas("menu_groups", ["id" => 7, "name" => "Caja y gastos", "section_id" => 2]);
        $this->assertEqualsCanonicalizing([102, 103, 109], $catalog->where("menu_group_id", 7)->pluck("id")->all());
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
}
