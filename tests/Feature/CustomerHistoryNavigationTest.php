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

    public function test_history_only_permission_opens_directory_without_gaining_details_or_crud_and_can_be_saved(): void {

        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = RoleService::create((int) $admin->id, ["name" => "History only saved", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 40, "actions" => ["history"]]]]);
        $this->assertSame(["history"], $role->roleSubSections->first()->actions);
        $admin->role_id = $role->id;
        $admin->save();
        foreach(["customers.index", "customers.initParams", "customers.list", "customers.history", "customers.historySummary"] as $route) $this->assertTrue(RolePermissionService::canAccessRoute($admin, $route), $route);
        foreach([["customers.show", "GET"], ["customers.store", "POST"], ["customers.update", "PATCH"], ["customers.export.store", "POST"], ["customers.import", "POST"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($admin, $route, $method), $route);
        $this->assertFalse(RolePermissionService::canAccessRoute($admin, "customers.list", "POST"));
        $sections = CompanySectionService::getSections((int) $role->id);
        $this->assertSame([40], $sections->flatMap->subSections->pluck("id")->all());
        $this->assertNotContains("history", RolePermissionService::actionCodesForModule("products.index"));
        $this->assertContains("history", RolePermissionService::actionCodesForModule("customers.index"));

    }

    public function test_duplicate_copies_explicit_customer_grants_and_other_modules_reject_history(): void {

        $role = $this->role("View without history");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 40, "actions" => '["view"]', "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.show"));
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "customers.history"));
        $actor->role_id = (int) DB::table("roles")->where("is_full_access", true)->value("id");
        $actor->save();
        $copy = RoleService::duplicate($role, (int) $actor->id, "Duplicated customer permissions");
        $this->assertSame(["view"], $copy->roleSubSections->firstOrFail()->actions);
        $this->actingAs($actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->postJson("/roles", ["name" => "Invalid history module", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => 50, "actions" => ["history"]]]])->assertUnprocessable()->assertJsonValidationErrors("permissions.0.actions");
        $this->patchJson("/roles/".$copy->id, ["name" => $copy->name, "is_full_access" => false, "status" => "active"])
            ->assertUnprocessable()->assertJsonValidationErrors("permissions");
        $this->assertSame(["view"], $copy->roleSubSections()->firstOrFail()->actions);
        $config = RoleConfigService::getInitParams("main", (int) $actor->id);
        $modules = collect($config->config->sections->records)->flatMap->subSections;
        $this->assertContains("history", $modules->firstWhere("id", 40)->available_actions);
        $this->assertNotContains("history", $modules->firstWhere("id", 50)->available_actions);

    }

    public function test_delegation_copies_only_requested_product_actions(): void {

        $module = (int) DB::table("sub_sections")->where("dom_route", "products.index")->value("id");
        $this->assertGreaterThan(0, $module);
        $role = $this->role("Product delegation");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => '["view","update"]', "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $actor->save();
        $delegated = RoleService::create((int) $actor->id, ["name" => "Delegated products", "is_full_access" => false, "status" => "active", "permissions" => [["sub_section_id" => $module, "actions" => ["view"]]]]);
        $permission = $delegated->roleSubSections->firstOrFail();
        $this->assertSame($module, (int) $permission->sub_section_id);
        $this->assertSame(["view"], $permission->actions);

    }

    private function role(string $name): int {

        return (int) DB::table("roles")->insertGetId(["name" => $name, "slug" => strtolower(str_replace(" ", "-", $name)), "is_full_access" => false, "status" => "active"]);

    }
}
