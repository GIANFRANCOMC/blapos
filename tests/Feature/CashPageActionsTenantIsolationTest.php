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
            $grants = $source === "a" ? [102] : [100];
            foreach($grants as $module) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "status" => "active"]);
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

    public function test_module_changes_stay_fresh_outside_warm_metadata_and_keep_tenants_separate(): void {
        $all = [
            "registers" => ["view" => true, "history" => true, "create" => false, "operate" => true],
            "movements" => ["create" => true, "export" => true, "createExpense" => true],
            "expenses" => ["create" => true, "operate" => true],
        ];
        foreach($all as $page => $expected) {
            unset($expected["createExpense"]);
            $this->assertSame(array_map(static fn() => false, $expected), CashPageActions::forActor(null, $page));
        }
        $this->assertSame($this->readers["a"]["id"], $this->readers["b"]["id"]);
        $before = [];
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $before[$source] = $this->financialSnapshot();
        }

        $this->login("a", "reader@example.test");
        $this->read("a", "/cash-registers/init-params")->assertOk()
            ->assertJsonPath("config.actions", ["view" => false, "history" => false, "create" => false, "operate" => false])
            ->assertJsonPath("config.movementSources", ["ledger" => true, "expenses" => false]);
        $this->read("a", self::PAGES["movements"][0])->assertOk()->assertJsonPath("data.actions", ["create" => true, "export" => true, "createExpense" => false]);
        $this->read("a", self::PAGES["expenses"][0])->assertForbidden();
        auth("web")->forgetUser();
        $this->postJson($this->url("a", "/cash-registers/sessions/open"), [])->assertForbidden();
        auth("web")->forgetUser();
        $this->postJson($this->url("a", "/cash-registers/movements/expenses"), [])->assertForbidden();

        $cache = CashRegisterConfigService::getInitParams("main", $this->readers["a"]["id"]);
        $this->assertFalse(property_exists($cache->config, "actions"));
        DB::table("role_sub_sections")->insert(["role_id" => $this->readers["a"]["role_id"], "sub_section_id" => 109, "status" => "active"]);
        RolePermissionService::clearRoleCache($this->readers["a"]["role_id"]);
        $this->read("a", self::PAGES["movements"][0])->assertOk()->assertJsonPath("data.actions", $all["movements"]);
        $this->read("a", self::PAGES["expenses"][0])->assertOk()->assertJsonPath("data.actions", $all["expenses"]);
        $this->assertFalse(property_exists(CashRegisterConfigService::getInitParams("main", $this->readers["a"]["id"])->config, "actions"));

        auth("web")->forgetUser();
        $this->getJson($this->fixture->url("b", "/cash-registers/init-params"))->assertUnauthorized();
        $this->login("b", "reader@example.test");
        $response = $this->read("b", "/cash-registers/init-params")->assertOk()->assertJsonPath("config.actions", $all["registers"]);
        $this->assertStringContainsString("Tenant b branch", $response->getContent());
        $this->assertStringNotContainsString("Tenant a branch", $response->getContent());
        $this->read("b", self::PAGES["movements"][0])->assertForbidden();
        $this->read("b", self::PAGES["expenses"][0])->assertForbidden();

        $this->login("a", "admin@example.test");
        foreach(self::PAGES as $page => [$path, $class, $field]) {
            $this->read("a", $path)->assertOk()->assertJsonPath($field, $all[$page]);
            if($class !== null) $this->assertFalse(property_exists($class::getInitParams("main", (int) auth()->id())->config, "actions"));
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
