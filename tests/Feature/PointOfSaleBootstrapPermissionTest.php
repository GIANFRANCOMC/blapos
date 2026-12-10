<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class PointOfSaleBootstrapPermissionTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $roleId;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->roleId = (int) DB::table("roles")->insertGetId(["slug" => "pos-bootstrap", "name" => "POS bootstrap", "is_full_access" => false, "status" => "active"]);
        $this->actor->role_id = $this->roleId;
        $this->actor->save();
        $this->actingAs($this->actor);
    }

    public function test_operate_only_loads_pos_and_its_options_without_other_sales_or_restaurant_access(): void {
        $this->grant([32 => ["operate"]]);
        DB::table("quotation_headers")->insert([
            "holder_id" => DB::table("customers")->value("id"), "seller_id" => $this->actor->id,
            "currency_id" => DB::table("currencies")->value("id"), "reference" => "PRIVATE-NORMAL-QUOTATION",
            "issue_date" => now()->toDateString(), "total" => 123, "status" => "draft",
        ]);
        $before = $this->protectedSnapshot();
        $this->get(route("sales.pos"))->assertOk();
        $params = $this->getJson(route("sales.initParams", ["page" => "pos"]))->assertOk();
        $params->assertJsonPath("config.items.records", [])->assertJsonPath("config.quotations.records", [])->assertJsonPath("config.customerHistory.allowed", false);
        $params->assertDontSee("PRIVATE-NORMAL-QUOTATION");
        foreach(["items", "customers"] as $entity) $this->getJson(route("options.sales-pos", ["entity" => $entity]))->assertOk()->assertJsonPath("bool", true);
        foreach(["main", "list", "deliveries", "unknown"] as $page) $this->getJson(route("sales.initParams", ["page" => $page, "source_channel" => "pos"]))->assertForbidden();
        $this->getJson(route("sales.initParams"))->assertForbidden();
        $this->getJson(route("sales.initParams", ["page" => ["pos"]]))->assertForbidden();
        $this->getJson(route("sales.initParams", ["page" => "pos", "source_channel" => "sale"]))->assertOk();
        foreach(["sales.index", "sales.create", "restaurant_pos.index", "sales.deliveries.index"] as $route) $this->getJson(route($route))->assertForbidden();
        foreach(["sales-create", "sales-list", "sales-deliveries", "restaurant"] as $origin) $this->getJson(route("options.".$origin, ["entity" => "customers"]))->assertForbidden();
        $this->postJson(route("sales.store"), ["page" => "pos"])->assertForbidden();
        $this->postJson(route("sales.store"), ["source_channel" => "sale"])->assertForbidden();
        $this->postJson(route("sales.store"), ["source_channel" => "pos"])->assertUnprocessable()
            ->assertJsonPath("msg", "Revisa los datos ingresados.")
            ->assertJsonValidationErrors(["branch", "holder", "details"]);
        $this->assertFalse(RolePermissionService::canAccessRoute($this->actor, "sales.initParams", "POST", "pos"));
        $this->assertSame($before, $this->protectedSnapshot());
    }

    public function test_each_sales_configuration_requires_its_own_screen_and_disabled_pos_stays_denied(): void {
        foreach([
            [32, ["view"], []],
            [31, ["create"], ["main"]],
            [31, ["view"], ["main"]],
            [30, ["view"], ["list"]],
            ["deliveries", ["view"], ["deliveries"]],
        ] as [$moduleId, $actions, $allowedPages]) {
            if($moduleId === "deliveries") $moduleId = (int) DB::table("sub_sections")->where("dom_route", "sales.deliveries.index")->value("id");
            $this->grant([$moduleId => $actions]);
            foreach(["main", "pos", "list", "deliveries"] as $page) {
                $response = $this->getJson(route("sales.initParams", ["page" => $page]));
                if(in_array($page, $allowedPages, true)) $response->assertOk();
                else $response->assertForbidden();
            }
            $this->getJson(route("options.sales-pos", ["entity" => "items"]))->assertForbidden();
        }
        $this->grant([32 => ["operate"]]);
        foreach(["company", "catalog"] as $layer) {
            if($layer === "company") DB::table("companies_sub_sections")->where("sub_section_id", 32)->update(["status" => "inactive"]);
            else {
                DB::table("companies_sub_sections")->where("sub_section_id", 32)->update(["status" => "active"]);
                DB::table("sub_sections")->where("id", 32)->update(["status" => "inactive"]);
            }
            CompanySectionService::clearTenantCache();
            $this->getJson(route("sales.pos"))->assertForbidden();
            $this->getJson(route("sales.initParams", ["page" => "pos"]))->assertForbidden();
            $this->getJson(route("options.sales-pos", ["entity" => "items"]))->assertForbidden();
            $this->postJson(route("sales.store"), ["source_channel" => "pos"])->assertForbidden();
        }
    }

    public function test_pos_starts_with_collapsed_submodules_and_other_screens_keep_their_context(): void {
        $this->grant([32 => ["operate"], 40 => ["view"]]);
        $pos = $this->get(route("sales.pos"))->assertOk();
        $pos->assertSee('class="fg-navigation without-context"', false)
            ->assertSee('id="fg-navigation-context"  inert aria-hidden="true"', false)
            ->assertSee('id="menu-sales-pos"', false)
            ->assertSee('data-navigation-panel="2"  hidden', false);
        $this->get(route("customers.index"))->assertOk()
            ->assertSee('class="fg-navigation has-context"', false);
    }

    private function grant(array $modules): void {
        DB::table("role_sub_sections")->where("role_id", $this->roleId)->delete();
        foreach($modules as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $this->roleId, "sub_section_id" => $module, "actions" => json_encode($actions, JSON_THROW_ON_ERROR), "status" => "active"]);
        RolePermissionService::clearRoleCache($this->roleId);
    }

    private function protectedSnapshot(): array {
        $snapshot = [];
        foreach(["role_sub_sections", "quotation_headers", "sales_header", "sales_body", "sale_payments", "cash_sessions", "cash_movements", "misc_expenses", "inventory_movements"] as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }
}
