<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Catalogs\Products\{ProductConfigService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** Real tenant sessions and actor projections must never become part of the catalog cache. */
final class ProductPermissionTenantIsolationTest extends TestCase {

    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private array $readers = [];
    private ?string $loggedSource = null;

    protected function setUp(): void {

        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();

        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
            $role = DB::table("roles")->insertGetId(["slug" => "qa-product-reader", "name" => "Product reader", "is_full_access" => false, "status" => "active"]);
            $actions = $source === "a" ? ["view"] : ["view", "import"];
            $module = (int) DB::table("sub_sections")->where("dom_route", "products.index")->value("id");
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions, JSON_THROW_ON_ERROR), "status" => "active"]);
            $reader = $admin->replicate();
            $reader->role_id = $role;
            $reader->email = "reader@example.test";
            $reader->document_number = "90000001";
            $reader->password = "password";
            $reader->save();
            $this->readers[$source] = ["id" => (int) $reader->id, "role_id" => (int) $role];
            DB::table("brands")->insert(["internal_code" => "QA-BRAND", "name" => "Tenant ".$source." brand", "status" => "active"]);
            DB::table("items")->insert(["internal_code" => "QA-PERMISSIONS", "name" => "Tenant ".$source." product", "type" => "product", "price" => 10, "currency_id" => DB::table("currencies")->value("id"), "status" => "active", "image_urls" => json_encode(["https://images.example.test/tenant-{$source}.webp"], JSON_THROW_ON_ERROR)]);
        }

    }

    protected function tearDown(): void {

        try {
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }

    }

    public function test_actions_follow_current_actor_and_tenant_without_polluting_warm_catalogs(): void {

        $all = ["view" => true, "create" => true, "update" => true, "import" => true, "export" => true];
        $view = ["view" => true, "create" => false, "update" => false, "import" => false, "export" => false];
        $this->assertSame($this->readers["a"]["id"], $this->readers["b"]["id"]);

        $this->login("a", "admin@example.test");
        $admin = $this->read("a", "/products/init-params")->assertOk()->assertJsonPath("config.actions", $all);
        $this->assertArrayHasKey("generalConfig", $admin->json("config"));
        $this->assertArrayHasKey("statuses", $admin->json("config"));
        $cachedAdmin = ProductConfigService::getInitParams("main", (int) auth()->id());
        $this->assertFalse(property_exists($cachedAdmin->config, "actions"));

        $this->login("a", "reader@example.test");
        $first = $this->read("a", "/products/init-params")->assertOk()->assertJsonPath("config.actions", $view);
        $this->assertSame("Tenant a brand", $first->json("config.brands.records.0.name"));
        $cachedReader = ProductConfigService::getInitParams("main", $this->readers["a"]["id"]);
        $this->assertFalse(property_exists($cachedReader->config, "actions"));
        $this->read("a", "/products/list")->assertOk()->assertJsonPath("data.0.name", "Tenant a product")
            ->assertJsonPath("data.0.image_urls.0", "https://images.example.test/tenant-a.webp");
        $this->postJson($this->fixture->url("a", "/products"), [])->assertForbidden();
        $this->patchJson($this->fixture->url("a", "/products/1"), [])->assertForbidden();
        $this->postJson($this->fixture->url("a", "/products/import"), [])->assertForbidden();
        $this->read("a", "/products/import")->assertForbidden();
        $this->read("a", "/products/export")->assertForbidden();

        auth("web")->forgetUser();
        $this->getJson($this->fixture->url("b", "/products/init-params"))->assertUnauthorized();
        $this->login("b", "reader@example.test");
        $this->read("b", "/products/init-params")->assertOk()->assertJsonPath("config.actions", [...$view, "import" => true])->assertJsonPath("config.brands.records.0.name", "Tenant b brand");
        $this->read("b", "/products/list")->assertOk()->assertJsonPath("data.0.name", "Tenant b product")
            ->assertJsonPath("data.0.image_urls.0", "https://images.example.test/tenant-b.webp");

        $this->login("a", "reader@example.test");
        $this->read("a", "/products/init-params")->assertOk()->assertJsonPath("config.actions", $view);
        $this->assertSame($cachedReader, ProductConfigService::getInitParams("main", $this->readers["a"]["id"]));
        DB::table("role_sub_sections")->where("role_id", $this->readers["a"]["role_id"])->update(["actions" => '["view","update"]']);
        RolePermissionService::clearRoleCache($this->readers["a"]["role_id"]);
        $this->read("a", "/products/init-params")->assertOk()->assertJsonPath("config.actions", [...$view, "update" => true]);
        $this->assertSame($cachedReader, ProductConfigService::getInitParams("main", $this->readers["a"]["id"]));
        $this->assertFalse(property_exists($cachedReader->config, "actions"));
        $this->assertFalse(property_exists($cachedAdmin->config, "actions"));

        $this->login("a", "admin@example.test");
        $this->read("a", "/products/init-params")->assertOk()->assertJsonPath("config.actions", $all);
        $this->assertSame($cachedAdmin, ProductConfigService::getInitParams("main", (int) auth()->id()));
        foreach(["a", "b"] as $source) $this->assertSame(1, DB::connection("customer_transfer_".$source)->table("items")->count());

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

        return $this->getJson($this->fixture->url($source, $path));

    }

}
