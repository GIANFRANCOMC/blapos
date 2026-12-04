<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use App\Support\System\{NavigationCacheRevision};
use Illuminate\Support\Facades\{Cache, DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashNavigationTenantIsolationTest extends TestCase {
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
            DB::purge("cash_navigation_cli");
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_cli_alias_migration_invalidates_uuid_menu_and_role_caches_without_touching_another_tenant(): void {
        $keys = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $this->legacy();
            CompanySectionService::clearTenantCache();
            $this->assertTrue(CompanySectionService::getSections()->contains("id", 10));
            $keys[$source] = CompanySectionService::cacheKey();
            $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
            $this->assertTrue(RolePermissionService::canAccessRoute($actor, "cash_registers.index"));
        }
        $a = $this->fixture->connect("a");
        $this->assertTrue(str_starts_with($keys["a"], "tenant:".$a->public_id.":"));
        $limitedRole = (int) DB::table("roles")->insertGetId(["slug" => "cash_view_test", "name" => "Cash view test", "is_full_access" => false, "status" => "active"]);
        DB::table("role_sub_sections")->insert(["role_id" => $limitedRole, "sub_section_id" => 100, "actions" => '["view"]', "status" => "active"]);
        $limitedActor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $limitedActor->role_id = $limitedRole;
        $this->assertTrue(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));
        $before = $this->financialSnapshot();
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->assertTrue(RolePermissionService::canAccessRoute($admin, "cash_registers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));
        $roleBefore = RolePermissionService::cacheKey((int) $admin->role_id);

        // Same physical database through another alias, as a normal CLI migrator without HTTP TenantContext.
        config(["database.connections.cash_navigation_cli" => config("database.connections.tenant")]);
        DB::purge("cash_navigation_cli");
        DB::setDefaultConnection("cash_navigation_cli");
        app(TenantContext::class)->set(null);
        app(TenantCompanyContext::class)->forget();
        $this->migration()->up();
        $this->assertSame($before, $this->financialSnapshot());

        $this->fixture->connect("a");
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());
        $this->assertNotSame($roleBefore, RolePermissionService::cacheKey((int) $admin->role_id));
        $this->assertFalse(CompanySectionService::getSections()->contains("id", 10));
        $this->assertTrue(CompanySectionService::getSections()->firstWhere("id", 2)->subSections->contains("id", 100));
        $this->assertTrue(RolePermissionService::canAccessRoute($admin, "cash_registers.index"));

        // Evict only the revision record while old UUID cache entries remain alive. Never reuse an old generation.
        $revision = $this->revisionRecordKey();
        Cache::forget($revision);
        app()->forgetInstance(NavigationCacheRevision::class); // A subsequent request receives a new scoped service.
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());
        $this->assertFalse(CompanySectionService::getSections()->contains("id", 10));

        $this->fixture->connect("b");
        $this->assertSame($keys["b"], CompanySectionService::cacheKey());
        $this->assertTrue(CompanySectionService::getSections()->contains("id", 10));
        $this->assertDatabaseHas("sub_sections", ["id" => 100, "section_id" => 10]);

        // A formerly disabled ancestor must not leak cached grants when its children move.
        DB::table("sections")->where("id", 10)->update(["status" => "inactive"]);
        $adminB = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->migration()->up();
        $this->assertFalse(RolePermissionService::canAccessRoute($adminB, "cash_registers.index"));
        $this->assertFalse(CompanySectionService::getSections()->flatMap(fn($section) => $section->subSections)->contains("id", 100));
        $this->assertDatabaseHas("sub_sections", ["id" => 100, "section_id" => 2, "status" => "inactive"]);
        $this->fixture->connect("a");
        $this->assertDatabaseHas("sub_sections", ["id" => 100, "section_id" => 2, "status" => "active"]);

        // Revocation through a CLI alias invalidates a previously cached view grant under the HTTP UUID too.
        $this->assertTrue(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));
        DB::table("role_sub_sections")->where("role_id", $limitedRole)->where("sub_section_id", 100)->update(["actions" => '["update"]']);
        DB::setDefaultConnection("cash_navigation_cli");
        app(TenantContext::class)->set(null);
        app(TenantCompanyContext::class)->forget();
        CompanySectionService::clearTenantCache();
        $this->fixture->connect("a");
        $this->assertFalse(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));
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
        DB::table("sub_sections")->whereIn("id", [100, 101, 102, 103, 109])->update(["section_id" => 10]);
    }

    private function financialSnapshot(): array {
        $snapshot = [];
        foreach(["cash_registers", "cash_sessions", "cash_movements", "misc_expenses", "role_sub_sections", "user_preferences", "user_navigation_metrics"] as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }

    private function revisionRecordKey(): string {
        $connection = DB::connection();
        $identity = [$connection->getDriverName(), $connection->getConfig("host"), $connection->getConfig("port"),
            $connection->getConfig("unix_socket"), $connection->getDatabaseName()];

        return "navigation_revision:v1:".hash("sha256", json_encode($identity, JSON_THROW_ON_ERROR));
    }

    private function migration(): \Illuminate\Database\Migrations\Migration {
        return require database_path("migrations/2026_12_03_000004_merge_cash_navigation.php");
    }
}
