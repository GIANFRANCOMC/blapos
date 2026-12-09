<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Finance\{CashPageActions, CashRegisterConfigService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashPageActionsTenantIsolationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private array $readers = [];
    private ?string $loggedSource = null;
    private const PAGES = ["registers" => ["/cash-registers/init-params", CashRegisterConfigService::class, "config.actions"],
        "movements" => ["/cash-registers/{register}/movements/init-params", null, "data.actions"],
        "expenses" => ["/cash-registers/movements/expenses/init-params", null, "data.actions"]];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
            $role = (int) DB::table("roles")->insertGetId(["slug" => "cash-test-reader", "name" => "Cash reader", "is_full_access" => false, "status" => "active"]);
            $grants = $source === "a" ? [100 => ["view", "history"], 102 => ["view"], 109 => ["view"]]
                : [100 => ["view", "history", "operate"], 102 => ["view", "export"], 109 => ["view", "operate"]];
            foreach($grants as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions), "status" => "active"]);
            $reader = $admin->replicate();
            $reader->role_id = $role;
            $reader->email = "reader@example.test";
            $reader->document_number = "90000001";
            $reader->password = "password";
            $reader->save();
            $this->readers[$source] = ["id" => (int) $reader->id, "role_id" => $role, "register_id" => (int) DB::table("cash_registers")->value("id")];
            DB::table("branches")->update(["name" => "Tenant ".$source." branch"]);
            DB::table("cash_registers")->update(["name" => "Tenant ".$source." register"]);
        }
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }
        finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_actor_actions_stay_fresh_outside_warm_metadata_without_crossing_tenants_or_granting_mutations(): void {
        $all = ["registers" => ["view" => true, "history" => true, "create" => false, "operate" => true], "movements" => ["create" => true, "export" => true, "createExpense" => true], "expenses" => ["create" => true, "operate" => true]];
        $view = array_map(static fn($actions) => array_map(static fn() => false, $actions), $all);
        $view["registers"]["view"] = true;
        $view["registers"]["history"] = true;
        foreach($view as $page => $expected) {
            unset($expected["createExpense"]);
            $this->assertSame(array_map(static fn() => false, $expected), CashPageActions::forActor(null, $page));
        }
        $this->assertSame($this->readers["a"]["id"], $this->readers["b"]["id"]);
        $before = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $before[$source] = $this->financialSnapshot();
        }

        $this->login("a", "admin@example.test");
        $adminCache = [];
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $this->read("a", $path)->assertOk()->assertJsonPath($field, $all[$page]);
            if($class === null) continue;
            $adminCache[$page] = $class::getInitParams("main", (int) auth()->id());
            $this->assertFalse(property_exists($adminCache[$page]->config, "actions"));
        }
        $this->login("a", "reader@example.test");
        $readerCache = [];
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $response = $this->read("a", $path)->assertOk()->assertJsonPath($field, $view[$page]);
            if($class === null) {
                $response->assertJsonMissingPath("data.users")->assertJsonMissingPath("data.cashSessions");
                if($page === "movements") $response->assertJsonPath("data.openSession", null);
                if($page === "expenses") $this->assertStringContainsString("Tenant ".$this->loggedSource." branch", $response->getContent());

                continue;
            }
            $this->assertStringContainsString("Tenant a branch", $response->getContent());
            $this->assertStringNotContainsString("Tenant b branch", $response->getContent());
            $readerCache[$page] = $class::getInitParams("main", $this->readers["a"]["id"]);
            $this->assertFalse(property_exists($readerCache[$page]->config, "actions"));
        }
        foreach(["/cash-registers/sessions/open", "/cash-registers/sessions/close", "/cash-registers/{register}/movements", "/cash-registers/movements/expenses"] as $path) {
            auth("web")->forgetUser();
            $this->postJson($this->url("a", $path), [])->assertForbidden();
        }
        auth("web")->forgetUser();
        $this->postJson($this->fixture->url("a", "/cash-registers"), [])->assertStatus(405);
        auth("web")->forgetUser();
        $this->patchJson($this->fixture->url("a", "/cash-registers/movements/expenses/1/cancel"), [])->assertForbidden();
        $this->read("a", "/cash-registers/{register}/movements/export")->assertForbidden();

        auth("web")->forgetUser();
        $this->getJson($this->fixture->url("b", "/cash-registers/init-params"))->assertUnauthorized();
        $this->login("b", "reader@example.test");
        $partial = ["registers" => ["view" => true, "history" => true, "create" => false, "operate" => true], "movements" => ["create" => false, "export" => true, "createExpense" => false], "expenses" => ["create" => false, "operate" => true]];
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $response = $this->read("b", $path)->assertOk()->assertJsonPath($field, $partial[$page]);
            if($class === null) {
                $response->assertJsonMissingPath("data.users")->assertJsonMissingPath("data.cashSessions");
                if($page === "movements") $response->assertJsonPath("data.openSession", null);
                if($page === "expenses") $this->assertStringContainsString("Tenant ".$this->loggedSource." branch", $response->getContent());

                continue;
            }
            $this->assertStringContainsString("Tenant b branch", $response->getContent());
            $this->assertStringNotContainsString("Tenant a branch", $response->getContent());
            $this->assertFalse(property_exists($class::getInitParams("main", $this->readers["b"]["id"])->config, "actions"));
        }

        $this->login("a", "reader@example.test");
        DB::table("role_sub_sections")->where("role_id", $this->readers["a"]["role_id"])->update(["actions" => '["view","create"]']);
        RolePermissionService::clearRoleCache($this->readers["a"]["role_id"]);
        // Scope invalidation legitimately rebuilds CashRegisterConfigService; warm every base payload again first.
        $grantCache = [];
        foreach(self::PAGES as $page => [, $class]) if($class !== null) $grantCache[$page] = $class::getInitParams("main", $this->readers["a"]["id"]);
        $created = ["registers" => ["view" => true, "history" => false, "create" => false, "operate" => false], "movements" => ["create" => true, "export" => false, "createExpense" => true], "expenses" => ["create" => true, "operate" => false]];
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $this->read("a", $path)->assertOk()->assertJsonPath($field, $created[$page]);
            if($class === null) continue;
            $this->assertSame($grantCache[$page], $class::getInitParams("main", $this->readers["a"]["id"]));
            $this->assertFalse(property_exists($grantCache[$page]->config, "actions"));
            $this->assertFalse(property_exists($readerCache[$page]->config, "actions"));
            $this->assertFalse(property_exists($adminCache[$page]->config, "actions"));
        }
        $this->login("a", "admin@example.test");
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $this->read("a", $path)->assertOk()->assertJsonPath($field, $all[$page]);
            if($class === null) continue;
            $this->assertSame($adminCache[$page], $class::getInitParams("main", (int) auth()->id()));
        }
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $this->assertSame($before[$source], $this->financialSnapshot());
        }
    }

    private function financialSnapshot(): array {
        $snapshot = [];
        foreach(["cash_registers", "cash_sessions", "cash_movements", "misc_expenses"] as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }

    private function login(string $source, string $email): void {
        if($this->loggedSource !== null) {
            auth("web")->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, "/logout"))->assertRedirect();
        }
        auth("web")->forgetUser();
        $this->post($this->fixture->url($source, "/login"), ["email" => $email, "password" => "password"])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function read(string $source, string $path) {
        auth("web")->forgetUser();

        return $this->getJson($this->url($source, $path));
    }

    private function url(string $source, string $path): string {
        return $this->fixture->url($source, str_replace("{register}", (string) $this->readers[$source]["register_id"], $path));
    }
}
