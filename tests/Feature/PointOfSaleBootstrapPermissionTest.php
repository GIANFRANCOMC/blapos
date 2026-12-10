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

    public function test_both_pos_screens_start_with_collapsed_submodules_and_other_screens_keep_their_context(): void {
        $this->grant([10 => ["view"], 11 => ["view"], 32 => ["operate"], 40 => ["view"], 100 => ["view"], 105 => ["view"]]);
        $routes = [32 => "sales.pos", 105 => "restaurant_pos.index", 100 => "cash_registers.index"];
        foreach(array_keys($routes) as $id) {
            $this->patchJson(route("favorites.update", $id), [
                "show_actions" => true,
                "show_only_favorites" => false,
                "show_descriptions" => true,
                "is_favorite" => true,
            ])->assertSuccessful();
        }

        $urls = array_values(array_map(fn($route) => route($route), $routes));
        $menu = '//*[@data-navigation-panel="2"]//section[@aria-label="PUNTOS DE VENTA"]//a';
        $search = '//*[@data-fg-search-item and (@data-search-label="POS venta" or @data-search-label="POS restaurante" or @data-search-label="Gestión de cajas")]';
        $favorites = '//*[@id="brFabFavoritesBody"]//a';
        foreach(["sales.pos" => "menu-sales-pos", "restaurant_pos.index" => "menu-restaurant-pos"] as $route => $menuId) {
            $pos = $this->get(route($route))->assertOk()
                ->assertSee('class="fg-navigation without-context"', false)
                ->assertSee('data-navigation-group="PUNTOS DE VENTA"', false);

            $document = new \DOMDocument("1.0", "UTF-8");
            $document->loadHTML('<?xml encoding="UTF-8">'.$pos->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            foreach([
                '//*[@id="fg-navigation-context" and @inert and @aria-hidden="true"]',
                '//*[@data-navigation-panel="2" and @hidden]',
                '//aside[@id="fg-layout-menu"]//button[@data-fg-menu-toggle="desktop" and @aria-controls="fg-navigation-context" and @aria-expanded="false" and @aria-label="Mostrar submódulos"]',
                '//header[@id="layout-navbar"]//button[@data-fg-menu-toggle="mobile" and @aria-controls="fg-layout-menu" and @aria-expanded="false" and @aria-label="Mostrar menú lateral"]',
                '//*[@id="'.$menuId.'" and @aria-current="page"]',
            ] as $selector) {
                $this->assertSame(1, $xpath->query($selector)->length, "$route $selector");
            }
            foreach([$menu, $search, $favorites] as $selector) {
                $links = $xpath->query($selector);
                $this->assertSame($urls, array_map(fn($link) => $link->getAttribute("href"), iterator_to_array($links)), "$route $selector");
            }
        }

        $this->get(route("cash_registers.index"))->assertOk()
            ->assertSee('data-navigation-group="PUNTOS DE VENTA"', false)
            ->assertSee('class="fg-navigation has-context"', false);
        $this->get(route("customers.index"))->assertOk()
            ->assertSee('class="fg-navigation has-context"', false)
            ->assertSee('aria-label="Ocultar submódulos"', false)
            ->assertSee('aria-label="Mostrar menú lateral"', false);
        $home = $this->get(route("home.index"))->assertOk()
            ->assertSee('data-navigation-world="Operaciones y clientes"', false)
            ->assertSee('id="brNavbarSearchInput"', false)
            ->assertSee('data-search-label="POS venta"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//aside[@id="fg-layout-menu" and @class="fg-navigation has-context"]')->length);
        $openContext = '//*[@id="fg-navigation-context" and not(@inert) and not(@aria-hidden="true")]';
        $panel = $openContext.'//*[@data-navigation-panel="2" and not(@hidden)]';
        $this->assertSame(1, $xpath->query($panel)->length);
        $this->assertSame(1, $xpath->query('//nav[@id="brNavigationWorlds"]//button[@id="menu-parent-operations" and @aria-expanded="true"]')->length);
        foreach([
            '//aside[@id="fg-layout-menu"]//button[@data-fg-menu-toggle="desktop" and @aria-controls="fg-navigation-context" and @aria-expanded="true" and @aria-label="Ocultar submódulos" and not(@disabled)]',
            '//header[@id="layout-navbar"]//button[@data-fg-menu-toggle="mobile" and @aria-controls="fg-layout-menu" and @aria-expanded="false" and @aria-label="Mostrar menú lateral" and not(@disabled)]',
        ] as $selector) {
            $this->assertSame(1, $xpath->query($selector)->length, $selector);
        }
        $homeLinks = $xpath->query($panel.'//section[@aria-label="PUNTOS DE VENTA"]//a');
        $this->assertSame($urls, array_map(fn($link) => $link->getAttribute("href"), iterator_to_array($homeLinks)));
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
