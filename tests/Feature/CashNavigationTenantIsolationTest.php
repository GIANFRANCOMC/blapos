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


    public function test_cli_alias_invalidates_uuid_menu_and_role_caches_without_touching_another_tenant(): void {
        $keys = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
            $this->assertTrue(CompanySectionService::getSections()->firstWhere("id", 2)->subSections->contains("id", 100));
            $this->assertTrue(RolePermissionService::canAccessRoute($admin, "cash_registers.index"));
            $keys[$source] = CompanySectionService::cacheKey();
        }
        $a = $this->fixture->connect("a");
        $this->assertStringStartsWith("tenant:".$a->public_id.":", $keys["a"]);
        $limitedRole = (int) DB::table("roles")->insertGetId(["slug" => "cash_view_test", "name" => "Cash view test", "is_full_access" => false, "status" => "active"]);
        DB::table("role_sub_sections")->insert(["role_id" => $limitedRole, "sub_section_id" => 100, "actions" => '["view"]', "status" => "active"]);
        $limitedActor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $limitedActor->role_id = $limitedRole;
        $this->assertTrue(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));
        $roleBefore = RolePermissionService::cacheKey($limitedRole);

        // A CLI operation can target the same physical tenant database without an HTTP tenant context.
        config(["database.connections.cash_navigation_cli" => config("database.connections.tenant")]);
        DB::purge("cash_navigation_cli");
        DB::setDefaultConnection("cash_navigation_cli");
        app(TenantContext::class)->set(null);
        app(TenantCompanyContext::class)->forget();
        DB::table("role_sub_sections")->where("role_id", $limitedRole)->where("sub_section_id", 100)->update(["actions" => '["update"]']);
        CompanySectionService::clearTenantCache();

        $this->fixture->connect("a");
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());
        $this->assertNotSame($roleBefore, RolePermissionService::cacheKey($limitedRole));
        $this->assertFalse(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));

        $revision = $this->revisionRecordKey();
        Cache::forget($revision);
        app()->forgetInstance(NavigationCacheRevision::class);
        $this->assertNotSame($keys["a"], CompanySectionService::cacheKey());
        $this->assertFalse(RolePermissionService::canAccessRoute($limitedActor, "cash_registers.index"));

        $this->fixture->connect("b");
        $this->assertSame($keys["b"], CompanySectionService::cacheKey());
        $this->assertTrue(CompanySectionService::getSections()->firstWhere("id", 2)->subSections->contains("id", 100));
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->assertTrue(RolePermissionService::canAccessRoute($admin, "cash_registers.index"));
        $this->assertDatabaseMissing("roles", ["slug" => "cash_view_test"]);
    }

    private function revisionRecordKey(): string {
        $connection = DB::connection();
        $identity = [$connection->getDriverName(), $connection->getConfig("host"), $connection->getConfig("port"),
            $connection->getConfig("unix_socket"), $connection->getDatabaseName()];

        return "navigation_revision:v1:".hash("sha256", json_encode($identity, JSON_THROW_ON_ERROR));
    }
}
