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

    public function test_customer_grant_covers_the_page_and_its_endpoints(): void {

        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = RoleService::create((int) $admin->id, [
            "name" => "Acceso a Clientes",
            "is_full_access" => false,
            "status" => "active",
            "sub_section_ids" => [40],
        ]);
        $this->assertSame([40], RolePermissionService::allowedSubSectionIds((int) $role->id));
        $admin->update(["role_id" => $role->id]);
        foreach(["index", "initParams", "list", "show", "history", "historySummary", "store", "update", "export.store", "import", "notifications"] as $suffix) {
            $this->assertTrue(RolePermissionService::canAccessRoute($admin, "customers.".$suffix), $suffix);
        }
        foreach(["products.index", "roles.index", "tracking_subscriptions.index", "customers.subscriptions", "customers.complaints"] as $route) {
            $this->assertFalse(RolePermissionService::canAccessRoute($admin, $route), $route);
        }
        $sections = CompanySectionService::getSections((int) $role->id);
        $this->assertSame([40], $sections->flatMap->subSections->pluck("id")->all());

    }

    public function test_profile_contract_saves_duplicates_validates_and_revokes_module_ids(): void {

        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $payload = ["name" => "Clientes y fichas", "is_full_access" => false, "status" => "active"];
        $this->postJson("/roles", $payload)->assertUnprocessable()->assertJsonValidationErrors("sub_section_ids");
        $this->postJson("/roles", $payload + ["sub_section_ids" => [40, 40]])->assertUnprocessable()
            ->assertJsonValidationErrors(["sub_section_ids.0", "sub_section_ids.1"]);
        $this->postJson("/roles", $payload + ["sub_section_ids" => [["sub_section_id" => 40, "actions" => ["view"]]]])
            ->assertUnprocessable()->assertJsonValidationErrors("sub_section_ids.0");
        $this->postJson("/roles", $payload + ["sub_section_ids" => [11]])->assertUnprocessable();
        DB::table("companies_sub_sections")->where("sub_section_id", 50)->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $this->postJson("/roles", $payload + ["sub_section_ids" => [50]])->assertUnprocessable();

        $roleId = (int) $this->postJson("/roles", $payload + ["sub_section_ids" => [40]])->assertCreated()
            ->assertJsonPath("data.sub_section_ids", [40])->json("data.id");
        $copyId = (int) $this->postJson("/roles/".$roleId."/duplicate", ["name" => "Copia de Clientes"])->assertCreated()
            ->assertJsonPath("data.sub_section_ids", [40])->json("data.id");
        $this->getJson("/roles/".$copyId)->assertOk()->assertJsonPath("sub_section_ids", [40]);

        $this->assertTrue(RolePermissionService::canAccessRoute(new User(["role_id" => $roleId]), "customers.history"));
        $this->patchJson("/roles/".$roleId, $payload + ["sub_section_ids" => []])->assertOk()
            ->assertJsonPath("data.sub_section_ids", []);
        $this->assertFalse(RolePermissionService::canAccessRoute(new User(["role_id" => $roleId]), "customers.history"));
        $this->assertTrue(RolePermissionService::canAccessRoute(new User(["role_id" => $copyId]), "customers.history"));

        $config = RoleConfigService::getInitParams("main", (int) $actor->id);
        $modules = collect($config->config->sections->records)->flatMap->subSections;
        $this->assertNotNull($modules->firstWhere("id", 40));
        $this->assertNull($modules->firstWhere("id", 50));
        $this->assertArrayNotHasKey("available_actions", (array) $modules->firstWhere("id", 40));

    }

    public function test_delegation_grants_only_modules_held_by_the_actor(): void {

        $role = $this->role("Delegación de catálogo");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 50, "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->update(["role_id" => $role]);
        $attributes = ["name" => "Acceso delegado a Productos", "is_full_access" => false, "status" => "active"];
        $delegated = RoleService::create((int) $actor->id, $attributes + ["sub_section_ids" => [50]]);
        $this->assertSame([50], RolePermissionService::allowedSubSectionIds((int) $delegated->id));

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        RoleService::create((int) $actor->id, array_replace($attributes, ["name" => "Acceso fuera de alcance", "sub_section_ids" => [40]]));

    }

    private function role(string $name): int {

        return (int) DB::table("roles")->insertGetId(["name" => $name, "slug" => strtolower(str_replace(" ", "-", $name)), "is_full_access" => false, "status" => "active"]);

    }
}
