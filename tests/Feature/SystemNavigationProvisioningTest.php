<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Catalogs\Categories\{CategoryItemService};
use App\Services\System\Database\{SystemCatalogSyncService};
use App\Services\System\Organizations\Companies\{CompanyProvisioningService, CompanySectionService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Services\System\Warehouses\Warehouses\{WarehouseItemService};
use App\Support\System\{NavigationOrder};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Auth, DB, Hash, Route, Schema};
use RuntimeException;
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class SystemNavigationProvisioningTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();

    }

    public function test_world_names_match_their_navigation_content(): void {

        $this->assertSame([
            "sc_workspace" => "Inicio",
            "sc_operations" => "Operaciones y clientes",
            "sc_sales" => "Ventas",
            "sc_purchases" => "Compras",
            "sc_inventory" => "Inventario y catálogo",
            "sc_configuration" => "Gestión empresarial",
        ], DB::table("sections")
            ->join("menu_categories", "menu_categories.id", "=", "sections.menu_category_id")
            ->orderBy("menu_categories.order")
            ->orderBy("sections.order")
            ->pluck("sections.dom_label", "sections.slug")
            ->all());

    }

    public function test_all_enabled_module_screen_routes_render_the_tenant_shell(): void {

        $this->withoutVite();
        $this->withoutMiddleware([
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\ShareTenantAnnouncements::class,
        ]);
        $admin = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail();
        $routes = DB::table("sub_sections")->where("status", "active")->whereNotIn("dom_route", config("permissions.internal_modules", []))->orderBy("id")->pluck("dom_route");

        $this->actingAs($admin);
        $this->assertCount(42, $routes);
        foreach ($routes as $routeName) {
            $screen = $this->get(route($routeName));
            $this->assertSame(200, $screen->getStatusCode(), $routeName);
            $screen->assertSee('class="fg-topbar"', false);
        }

    }

    public function test_every_submodule_has_its_own_icon_in_the_catalog(): void {

        $pages = DB::table("sub_sections");
        $this->assertSame("fg-submodule-customers", $pages->clone()->where("dom_route", "customers.index")->value("dom_icon"));
        $this->assertSame("fg-submodule-inventory-stock", $pages->clone()->where("dom_route", "stocks_management.stock.index")->value("dom_icon"));
        $this->assertSame($pages->count(), $pages->clone()
            ->join("navigation_icons", "navigation_icons.key", "=", "sub_sections.dom_icon")
            ->distinct()->count("navigation_icons.key"));

    }

    public function test_world_summaries_and_group_icons_are_stored_in_the_navigation_catalog(): void {

        $this->assertSame("Accede a tus funciones frecuentes.", DB::table("sections")->where("slug", "sc_workspace")->value("description"));
        $this->assertSame(0, DB::table("sections")->whereNull("description")->orWhere("description", "")->count());
        $this->assertSame(DB::table("sections")->count(), DB::table("sections")
            ->join("navigation_icons", "navigation_icons.key", "=", "sections.dom_icon")
            ->distinct()->count("navigation_icons.key"));
        $this->assertDatabaseHas("menu_groups", ["id" => 21, "dom_icon" => "fa-solid fa-building"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 34, "dom_icon" => "fa-solid fa-sliders"]);
        $this->assertSame(0, DB::table("menu_groups")->where("dom_icon", "")->count());

    }

    public function test_group_names_describe_their_pages_without_repeating_world_names(): void {

        $this->assertSame([
            1 => "Registro de ventas",
            2 => "PUNTOS DE VENTA",
            5 => "Registro de compras",
            7 => "Caja y gastos",
            9 => "Servicios y asistencias",
            11 => "Gestión de clientes",
            13 => "Oferta comercial",
        ], DB::table("menu_groups")
            ->whereIn("id", [1, 2, 5, 7, 8, 9, 11, 13])
            ->orderBy("id")
            ->pluck("name", "id")
            ->all());

    }

    public function test_daily_operations_appear_before_customer_administration(): void {

        $this->assertDatabaseMissing("menu_groups", ["section_id" => 1]);

        $this->assertSame(
            ["PUNTOS DE VENTA", "Servicios y asistencias", "Caja y gastos", "Gestión de clientes"],
            DB::table("menu_groups")
                ->where("section_id", 2)
                ->orderBy("order")
                ->pluck("name")
                ->all()
        );

        $this->assertSame(
            [
                "sales.pos",
                "restaurant_pos.index",
                "cash_registers.index",
                "service_sessions.index",
                "tracking_attendances.index",
                "misc_expenses.index",
                "cash_movements.index",
                "cash_summary.index",
                "tracking_subscriptions.index",
                "book_complaints.index",
                "customers.index",
            ],
            DB::table("companies_sub_sections as company_modules")
                ->join("sub_sections as modules", "modules.id", "=", "company_modules.sub_section_id")
                ->where("company_modules.company_id", 1)
                ->where("modules.section_id", 2)
                ->orderBy("company_modules.sub_section_order")
                ->pluck("modules.dom_route")
                ->all()
        );

    }

    public function test_new_company_uses_catalog_defaults_and_keeps_the_admin_role_complete(): void {

        $catalogCount = DB::table("sub_sections")->where("status", "active")->count();
        $companyCount = DB::table("companies_sub_sections")
            ->where("company_id", 1)
            ->where("status", "active")
            ->count();

        $adminRoleId = DB::table("roles")
            ->where("is_full_access", true)
            ->value("id");

        $admin = new \App\Models\System\Organizations\User(["role_id" => $adminRoleId]);
        $this->assertDatabaseMissing("role_sub_sections", ["role_id" => $adminRoleId]);
        foreach(DB::table("sub_sections")->where("status", "active")->pluck("dom_route") as $module) {
            $this->assertTrue(\App\Services\System\Organizations\Roles\RolePermissionService::canAccessModule($admin, $module), $module);
        }

        $this->assertSame([
            "administrador" => "Administrador",
            "compras" => "Compras",
            "vendedor" => "Vendedor",
        ], DB::table("roles")->orderBy("slug")->pluck("name", "slug")->all());

        $this->assertDatabaseHas("roles", [
            "id" => $adminRoleId,
            "slug" => "administrador",
            "is_full_access" => true,
            "status" => "active",
        ]);
        $this->assertSame(2, DB::table("roles")
            ->where("is_full_access", false)
            ->where("status", "active")
            ->count());

        $this->assertSame(45, $catalogCount);
        $this->assertSame($catalogCount, $companyCount);

    }

    public function test_every_catalog_module_is_enabled_with_a_public_route_or_an_explicit_internal_identity(): void {

        $modules = DB::table("sub_sections")->where("status", "active")->get();
        $this->assertNotEmpty($modules);
        $this->assertDatabaseHas("sub_sections", ["dom_route" => "sales.pos", "dom_label" => "POS venta"]);
        foreach($modules as $module) {
            if(in_array($module->dom_route, config("permissions.internal_modules", []), true)) {
                $this->assertContains((int) $module->id, [102, 103, 109]);
                $this->assertFalse(Route::has($module->dom_route), $module->dom_route);
            }else {
                $this->assertTrue(Route::has($module->dom_route), $module->dom_route);
            }
            $this->assertTrue((bool) $module->is_enabled_by_default, $module->dom_route);
        }

    }

    public function test_root_company_provisioning_is_idempotent_without_a_company_selector(): void {

        $tables = [
            "company_settings",
            "misc_expense_categories",
            "payment_methods",
            "payment_method_variants",
            "roles",
            "role_sub_sections",
            "users",
        ];

        $before = collect($tables)
            ->mapWithKeys(fn($table) => [$table => DB::table($table)->count()])
            ->all();

        $provisioning = app(CompanyProvisioningService::class);
        $provisioning->enable();
        $provisioning->ensureAdminUser(
            "Administrador de pruebas",
            "admin@example.test",
            "password"
        );

        $after = collect($tables)
            ->mapWithKeys(fn($table) => [$table => DB::table($table)->count()])
            ->all();

        $this->assertSame($before, $after);

    }

    public function test_reprovisioning_does_not_reset_the_initial_administrator(): void {

        $admin = DB::table("users")->where("email", "admin@example.test")->first();
        $passwordHash = Hash::make("changed-password");

        DB::table("users")
            ->where("id", $admin->id)
            ->update([
                "name" => "Administrador personalizado",
                "password" => $passwordHash,
                "status" => "inactive",
            ]);

        DB::table("user_branches")
            ->where("user_id", $admin->id)
            ->update(["status" => "inactive"]);

        $resolvedId = app(CompanyProvisioningService::class)->ensureAdminUser(
            "Administrador inicial",
            "admin@example.test",
            "initial-password"
        );

        $this->assertSame((int) $admin->id, $resolvedId);
        $this->assertDatabaseHas("users", [
            "id" => $admin->id,
            "name" => "Administrador personalizado",
            "password" => $passwordHash,
            "status" => "inactive",
        ]);

        $this->assertDatabaseHas("user_branches", [
            "user_id" => $admin->id,
            "status" => "inactive",
        ]);

    }

    public function test_reprovisioning_does_not_reset_an_issued_document_series(): void {

        $series = DB::table("series")->first();

        DB::table("series")
            ->where("id", $series->id)
            ->update([
                "number" => 24,
                "init" => 318,
                "status" => "inactive",
            ]);

        app(CompanyProvisioningService::class)->enable();

        $this->assertDatabaseHas("series", [
            "id" => $series->id,
            "number" => 24,
            "init" => 318,
            "status" => "inactive",
        ]);

        $this->assertSame(
            1,
            DB::table("series")
                ->where("branch_id", $series->branch_id)
                ->where("document_type_id", $series->document_type_id)
                ->count()
        );

    }

    public function test_reprovisioning_preserves_tenant_preferences_and_restores_missing_defaults(): void {

        $currencyId = (int) DB::table("currencies")->insertGetId([
            "code" => "USD",
            "sign" => "$",
            "singular_name" => "DÓLAR",
            "plural_name" => "DÓLARES",
            "status" => "active",
        ]);

        DB::table("companies")
            ->where("id", 1)
            ->update(["currency_id" => $currencyId]);

        DB::table("company_settings")
            ->where("company_id", 1)
            ->where("group", "inventory")
            ->where("key", "allow_negative_stock_on_sale")
            ->update(["value" => "true"]);

        DB::table("company_settings")
            ->where("company_id", 1)
            ->where("group", "inventory")
            ->where("key", "restore_stock_on_sale_cancellation")
            ->delete();

        DB::table("taxes")
            ->where("code", "SALE-ICBP")
            ->update(["rate" => 0.75]);

        DB::table("payment_methods")
            ->where("code", "CASH")
            ->update(["status" => "inactive"]);

        app(CompanyProvisioningService::class)->enable();

        $this->assertDatabaseHas("company_settings", [
            "company_id" => 1,
            "group" => "inventory",
            "key" => "allow_negative_stock_on_sale",
            "value" => "true",
        ]);

        $this->assertDatabaseHas("company_settings", [
            "company_id" => 1,
            "group" => "inventory",
            "key" => "restore_stock_on_sale_cancellation",
            "value" => "false",
        ]);

        $this->assertDatabaseHas("taxes", [
            "code" => "SALE-ICBP",
            "rate" => 0.75,
        ]);

        $this->assertDatabaseHas("payment_methods", [
            "code" => "CASH",
            "status" => "inactive",
        ]);

        $this->assertDatabaseHas("companies", [
            "id" => 1,
            "currency_id" => $currencyId,
        ]);

    }

    public function test_reprovisioning_company_metadata_does_not_reactivate_an_inactive_company(): void {

        DB::table("companies")->where("id", 1)->update(["status" => "inactive"]);

        app(CompanyProvisioningService::class)->createOrUpdate([
            "slug" => "tests",
            "commercial_name" => "Empresa renombrada",
            "legal_name" => "EMPRESA DE PRUEBAS S.A.C.",
            "document_number" => "20999999999",
            "email" => "admin@example.test",
        ]);

        $this->assertDatabaseHas("companies", [
            "id" => 1,
            "commercial_name" => "Empresa renombrada",
            "status" => "inactive",
        ]);

    }

    public function test_reprovisioning_preserves_operational_resources_after_renaming_the_branch(): void {

        $branchId = (int) DB::table("branches")
            ->where("internal_code", "SUC-PRINCIPAL")
            ->value("id");

        DB::table("branches")
            ->where("id", $branchId)
            ->update(["name" => "Sede Lima"]);

        DB::table("warehouses")
            ->where("branch_id", $branchId)
            ->update(["status" => "inactive"]);

        DB::table("cash_registers")
            ->where("branch_id", $branchId)
            ->update(["status" => "inactive"]);

        DB::table("customers")
            ->where("document_number", "999999999")
            ->update(["status" => "inactive"]);

        $provisioning = app(CompanyProvisioningService::class);
        $provisioning->enable();
        $adminId = $provisioning->ensureAdminUser(
            "Administrador de pruebas",
            "admin@example.test",
            "password"
        );

        $this->assertDatabaseHas("branches", [
            "id" => $branchId,
            "name" => "Sede Lima",
        ]);

        $this->assertSame(1, DB::table("branches")->count());
        $this->assertDatabaseHas("warehouses", ["branch_id" => $branchId, "status" => "inactive"]);
        $this->assertDatabaseHas("cash_registers", ["branch_id" => $branchId, "status" => "inactive"]);
        $this->assertDatabaseHas("customers", ["document_number" => "999999999", "status" => "inactive"]);
        $this->assertDatabaseHas("user_branches", ["user_id" => $adminId, "branch_id" => $branchId]);

    }

    public function test_catalog_sync_preserves_company_choices_and_rebuilds_effective_full_access(): void {

        $subSectionId = (int) DB::table("sub_sections")
            ->where("dom_route", "sales.create")
            ->value("id");

        $roleId = (int) DB::table("roles")
            ->where("is_full_access", true)
            ->value("id");
        $existingRoleModuleId = (int) DB::table("sub_sections")
            ->where("dom_route", "sales.index")
            ->value("id");

        DB::table("companies_sub_sections")
            ->where("company_id", 1)
            ->where("sub_section_id", $subSectionId)
            ->update(["status" => "inactive", "section_order" => 900, "sub_section_order" => 901]);

        DB::table("companies_sub_sections")
            ->where("company_id", 1)
            ->where("sub_section_id", $existingRoleModuleId)
            ->delete();

        app(SystemCatalogSyncService::class)->sync();

        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1,
            "sub_section_id" => $subSectionId,
            "status" => "inactive",
            "section_order" => 900,
            "sub_section_order" => 901,
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1,
            "sub_section_id" => $existingRoleModuleId,
            "status" => "active",
        ]);

        $admin = new \App\Models\System\Organizations\User(["role_id" => $roleId]);
        $this->assertFalse(\App\Services\System\Organizations\Roles\RolePermissionService::canAccessModule($admin, "sales.create"));
        $this->assertTrue(\App\Services\System\Organizations\Roles\RolePermissionService::canAccessModule($admin, "sales.index"));
        $this->assertDatabaseMissing("role_sub_sections", ["role_id" => $roleId]);

    }

    public function test_apply_layout_moves_the_catalog_without_reactivating_disabled_modules(): void {

        DB::table("sections")->where("id", 7)->update(["dom_label" => "Mi negocio"]);
        DB::table("menu_groups")->where("id", 21)->update(["name" => "Configuración del negocio"]);
        DB::table("sub_sections")->whereIn("id", [63, 72, 73])->update(["menu_group_id" => 21]);
        DB::table("menu_groups")->where("id", 34)->delete();
        DB::table("sub_sections")->where("id", 11)->update(["dom_route" => "workspace.index"]);
        DB::table("sub_sections")->where("id", 10)->update(["dom_route" => "home.index"]);
        DB::table("sections")->insert([
            ["id" => 4, "slug" => "sc_customers", "name" => "customers"],
            ["id" => 11, "slug" => "sc_people", "name" => "people"],
            ["id" => 12, "slug" => "sc_equipment", "name" => "equipment"],
        ]);
        DB::table("menu_groups")->insert([
            ["id" => 19, "section_id" => 12, "slug" => "assets", "name" => "Activos y dispositivos", "order" => 6],
            ["id" => 23, "section_id" => 7, "slug" => "personal_workspace", "name" => "Cuenta y empresa", "order" => 7],
            ["id" => 30, "section_id" => 11, "slug" => "people_access", "name" => "Personal", "order" => 1],
        ]);
        DB::table("sub_sections")->insert([
            ["id" => 12, "section_id" => 7, "menu_group_id" => 23, "slug" => "sc_account",
                "name" => "account", "dom_route" => "account.index", "is_enabled_by_default" => false, "status" => "inactive"],
            ["id" => 61, "section_id" => 12, "menu_group_id" => 19, "slug" => "sc_configuration-assets",
                "name" => "configuration-assets", "dom_route" => "assets.index", "is_enabled_by_default" => true, "status" => "active"],
            ["id" => 62, "section_id" => 12, "menu_group_id" => 19, "slug" => "sc_configuration-assets-management",
                "name" => "configuration-assets-management", "dom_route" => "assets_management.index", "is_enabled_by_default" => true, "status" => "active"],
            ["id" => 104, "section_id" => 11, "menu_group_id" => 30, "slug" => "sc_user-attendances",
                "name" => "user-attendances", "dom_route" => "user_attendances.index", "is_enabled_by_default" => true, "status" => "active"],
        ]);
        DB::table("sub_sections")->where("id", 10)->update(["section_id" => 7, "menu_group_id" => 23]);
        DB::table("menu_groups")->where("id", 2)->update(["name" => "Punto de venta"]);
        DB::table("sub_sections")->where("id", 71)->update(["section_id" => 11, "menu_group_id" => 30, "order" => 2]);
        DB::table("sub_sections")->where("id", 100)->update(["menu_group_id" => 7, "order" => 1]);
        DB::table("companies_sub_sections")->where("sub_section_id", 100)->update([
            "status" => "inactive",
            "sub_section_order" => NavigationOrder::item(3, 1),
        ]);
        DB::table("menu_groups")->where("id", 11)->update(["section_id" => 4]);
        DB::table("sub_sections")->where("id", 63)->update(["section_id" => 12, "menu_group_id" => 19, "order" => 3]);
        DB::table("companies_sub_sections")->insert([
            ["company_id" => 1, "sub_section_id" => 61, "status" => "active"],
            ["company_id" => 1, "sub_section_id" => 62, "status" => "active"],
        ]);
        DB::table("menu_groups")->insert([
            ["id" => 12, "section_id" => 4, "slug" => "memberships", "name" => "Membresías"],
            ["id" => 20, "section_id" => 7, "slug" => "organization", "name" => "Empresa y sedes"],
            ["id" => 31, "section_id" => 2, "slug" => "customer_attendance", "name" => "Asistencia de clientes"],
            ["id" => 26, "section_id" => 6, "slug" => "warehouse_logistics", "name" => "Traslados y guías"],
            ["id" => 27, "section_id" => 6, "slug" => "inventory_movements", "name" => "Movimientos y costos"],
            ["id" => 33, "section_id" => 11, "slug" => "access_devices", "name" => "Dispositivos"],
        ]);
        DB::table("sub_sections")->whereIn("id", [40, 41])->update(["section_id" => 4]);
        DB::table("sub_sections")->whereIn("id", [57, 107])->update(["menu_group_id" => 26]);
        DB::table("sub_sections")->whereIn("id", [56, 58])->update(["menu_group_id" => 27]);
        DB::table("sub_sections")->where("id", 42)->update(["section_id" => 4, "menu_group_id" => 12]);
        DB::table("sub_sections")->where("id", 43)->update(["menu_group_id" => 31]);
        DB::table("sub_sections")->where("id", 60)->update(["menu_group_id" => 20]);
        DB::table("sub_sections")->where("id", 70)->update(["menu_group_id" => 23, "order" => 2]);
        DB::table("companies_sub_sections")->where("sub_section_id", 60)->update([
            "status" => "inactive",
            "sub_section_order" => NavigationOrder::item(2, 3),
        ]);
        DB::table("companies_sub_sections")->where("sub_section_id", 70)->update([
            "sub_section_order" => NavigationOrder::item(2, 2),
        ]);
        DB::table("sub_sections")->insert([
            "section_id" => 2,
            "menu_group_id" => 31,
            "slug" => "sc_local-attendance",
            "name" => "attendance-archive",
            "dom_route" => "local.attendance.archive",
            "status" => "inactive",
        ]);
        DB::table("companies_sub_sections")->where("sub_section_id", 40)->update([
            "status" => "inactive",
            "section_order" => 900,
            "sub_section_order" => 901,
        ]);
        $staffRoleId = DB::table("roles")->insertGetId(["slug" => "staff-layout-test", "name" => "Personal de prueba"]);
        DB::table("role_sub_sections")->insert([
            ["role_id" => $staffRoleId, "sub_section_id" => 61, "status" => "active"],
            ["role_id" => $staffRoleId, "sub_section_id" => 63, "status" => "active"],
            ["role_id" => $staffRoleId, "sub_section_id" => 71, "status" => "active"],
        ]);
        $admin = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->sole();
        $preferenceKey = ["user_id" => $admin->id, "slug" => "config_companies_sub_sections"];
        $visitsKey = ["user_id" => $admin->id, "sub_section_id" => 71];
        DB::table("user_preferences")->updateOrInsert($preferenceKey, [
            "status" => "active",
            "value" => json_encode(["sub_sections" => [
                ["sub_section_id" => 71, "is_favorite" => true],
                ["sub_section_id" => 63, "is_favorite" => true],
            ]], JSON_THROW_ON_ERROR),
        ]);
        DB::table("user_navigation_metrics")->updateOrInsert($visitsKey, ["visit_count" => 9]);
        $preferences = DB::table("user_preferences")->where($preferenceKey);
        $visits = DB::table("user_navigation_metrics")->where($visitsKey);
        $personalNavigation = [$preferences->first(), $visits->first()];
        $permissions = DB::table("role_sub_sections")->orderBy("id")->get()->toJson();

        $catalog = app(SystemCatalogSyncService::class);
        $summary = $catalog->applyLayout(SystemNavigationSeeder::layout());
        $this->assertSame($summary, $catalog->applyLayout(SystemNavigationSeeder::layout()));

        $this->assertDatabaseHas("sub_sections", ["id" => 11, "dom_route" => "home.index"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 10, "section_id" => 1, "menu_group_id" => null, "dom_route" => "favorites.index"]);
        $this->assertDatabaseHas("sections", ["id" => 4, "status" => "inactive"]);
        $this->assertDatabaseHas("sections", ["id" => 11, "status" => "inactive"]);
        $this->assertDatabaseHas("sections", ["id" => 12, "status" => "inactive"]);
        $this->assertSame(6, DB::table("sections")->where("status", "active")->count());
        $this->assertDatabaseHas("menu_groups", ["id" => 12, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 20, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 23, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 30, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 19, "section_id" => 12, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 33, "section_id" => 11, "status" => "inactive"]);
        $this->assertDatabaseHas("sections", [
            "id" => 7, "slug" => "sc_configuration", "dom_id" => "menu-parent-configuration", "dom_label" => "Gestión empresarial",
        ]);
        $this->assertSame([71, 60, 70], DB::table("sub_sections")
            ->where("menu_group_id", 21)->where("status", "active")->orderBy("order")->pluck("id")->all());
        $this->assertSame([72, 73, 63], DB::table("sub_sections")
            ->where("menu_group_id", 34)->where("status", "active")->orderBy("order")->pluck("id")->all());
        $this->assertDatabaseHas("sub_sections", [
            "id" => 12, "slug" => "sc_account", "status" => "inactive", "is_enabled_by_default" => false,
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1, "sub_section_id" => 60, "status" => "inactive", "sub_section_order" => NavigationOrder::item(4, 2),
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1, "sub_section_id" => 70, "status" => "active", "sub_section_order" => NavigationOrder::item(4, 3),
        ]);
        $this->assertDatabaseHas("menu_groups", ["id" => 31, "status" => "active"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 26, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 27, "status" => "inactive"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 2, "name" => "PUNTOS DE VENTA", "order" => 1]);
        $this->assertDatabaseHas("sub_sections", ["id" => 100, "section_id" => 2, "menu_group_id" => 2, "order" => 3, "dom_route" => "cash_registers.index"]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1,
            "sub_section_id" => 100,
            "status" => "inactive",
            "sub_section_order" => NavigationOrder::item(1, 3),
        ]);
        $this->assertSame([54, 57, 107, 56, 58], DB::table("sub_sections")
            ->where("menu_group_id", 15)->orderBy("order")->pluck("id")->all());
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "section_id" => 2, "menu_group_id" => 11, "dom_route" => "customers.index"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 42, "section_id" => 2, "menu_group_id" => 11, "order" => 1]);
        $this->assertSame(["tracking_subscriptions.index", "book_complaints.index", "customers.index"], DB::table("sub_sections")
            ->where("menu_group_id", 11)
            ->orderBy("order")
            ->pluck("dom_route")
            ->all());
        $this->assertDatabaseHas("sub_sections", ["id" => 43, "section_id" => 2, "menu_group_id" => 9, "order" => 2]);
        $this->assertDatabaseHas("sub_sections", ["slug" => "sc_local-attendance", "menu_group_id" => 31]);
        foreach([61, 62] as $retiredAssetModule) {
            $this->assertDatabaseHas("sub_sections", [
                "id" => $retiredAssetModule, "menu_group_id" => 19, "status" => "inactive", "is_enabled_by_default" => false,
            ]);
        }
        $this->assertDatabaseHas("sub_sections", ["id" => 63, "section_id" => 7, "menu_group_id" => 34, "dom_route" => "biometric_devices.index"]);
        $this->assertDatabaseHas("sub_sections", [
            "id" => 104, "dom_route" => "user_attendances.index", "status" => "inactive", "is_enabled_by_default" => false,
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "sub_section_id" => 71,
            "status" => "active",
            "section_order" => NavigationOrder::section(4, 1),
            "sub_section_order" => NavigationOrder::item(4, 1),
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "sub_section_id" => 63,
            "status" => "active",
            "section_order" => NavigationOrder::section(4, 1),
            "sub_section_order" => NavigationOrder::item(5, 3),
        ]);
        $this->assertSame($permissions, DB::table("role_sub_sections")->orderBy("id")->get()->toJson());
        $business = CompanySectionService::getNavigationSections($staffRoleId, true)->firstWhere("id", 7);
        $this->assertSame([71, 63], $business->subSections->pluck("id")->all());
        $this->assertEquals($personalNavigation, [$preferences->first(), $visits->first()]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1,
            "sub_section_id" => 40,
            "status" => "inactive",
            "section_order" => 201,
            "sub_section_order" => 4003,
        ]);

    }

    public function test_merged_world_only_exposes_the_page_allowed_by_the_role(): void {

        $roleId = DB::table("roles")->insertGetId([
            "slug" => "customer-reader",
            "name" => "Lector de clientes",
            "is_full_access" => false,
            "status" => "active",
        ]);
        DB::table("role_sub_sections")->insert([
            "role_id" => $roleId,
            "sub_section_id" => 40,
            "status" => "active",
        ]);

        $user = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail();
        $user->update(["role_id" => $roleId]);
        $this->actingAs($user->fresh());

        app(SystemCatalogSyncService::class)->applyLayout(SystemNavigationSeeder::layout());

        $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ]);

        $this->get(route("customers.index"))
            ->assertOk()
            ->assertSee('<a href="'.route("customers.index").'" id="menu-parent-operations"', false)
            ->assertDontSee('data-navigation-panel="2"', false)
            ->assertDontSee('href="'.route("tracking_subscriptions.index").'"', false)
            ->assertDontSee('id="menu-parent-configuration"', false)
            ->assertDontSee("Rendimiento comercial")
            ->assertDontSee("Rotación y reposición");

        $this->getJson(route("tracking_subscriptions.index"))->assertForbidden();
        $this->getJson(route("favorites.index"))->assertForbidden();
        $home = $this->get(route("home.index"))
            ->assertOk()
            ->assertSee('data-navigation-world="Operaciones y clientes"', false)
            ->assertDontSee('id="brFabFavoritesToggle"', false)
            ->assertDontSee('href="'.route("tracking_subscriptions.index").'"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@id="brNavigationWorlds"]//*[@id="menu-parent-workspace"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="layout-navbar"]//a[@id="menu-parent-workspace" and @href="'.route("home.index").'"]')->length);
        $links = $xpath->query('//*[@id="fg-navigation-context" and not(@inert)]//*[@data-navigation-panel="2" and not(@hidden)]//a');
        $this->assertSame([route("customers.index")], array_map(fn($link) => $link->getAttribute("href"), iterator_to_array($links)));

    }

    public function test_apply_layout_leaves_local_pages_visible_in_worlds_marked_for_retirement(): void {

        DB::table("sections")->insert(["id" => 4, "slug" => "sc_customers", "name" => "customers"]);
        DB::table("sub_sections")->insert([
            "section_id" => 4,
            "slug" => "sc_local-customers",
            "name" => "local-customers",
            "dom_route" => "local_customers.index",
        ]);
        DB::table("menu_groups")->where("id", 11)->update(["section_id" => 4]);
        DB::table("sub_sections")->whereIn("id", [40, 41])->update(["section_id" => 4]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("La sección sc_customers conserva grupos o páginas.");

        try {
            app(SystemCatalogSyncService::class)->applyLayout(SystemNavigationSeeder::layout());
        } finally {
            $this->assertDatabaseHas("sections", ["id" => 4, "status" => "active"]);
            $this->assertDatabaseHas("sub_sections", ["section_id" => 4, "dom_route" => "local_customers.index"]);
            $this->assertDatabaseHas("menu_groups", ["id" => 11, "section_id" => 4]);
            $this->assertDatabaseHas("sub_sections", ["id" => 40, "section_id" => 4]);
        }

    }

    public function test_warehouse_inventory_projection_is_idempotent(): void {

        $currencyId = (int) DB::table("currencies")->value("id");
        $warehouseId = (int) DB::table("warehouses")->value("id");
        $timestamp = now();

        $products = collect(range(1, 3))
            ->map(fn(int $number): array => [
                "internal_code" => "BATCH-PRODUCT-{$number}",
                "name" => "Producto por lote {$number}",
                "price" => 10,
                "currency_id" => $currencyId,
                "type" => "product",
                "status" => "active",
                "created_at" => $timestamp,
            ])
            ->all();

        DB::table("items")->insert($products);

        WarehouseItemService::createForWarehouse($warehouseId, 1);

        $productIds = DB::table("items")
            ->where("internal_code", "like", "BATCH-PRODUCT-%")
            ->pluck("id");

        $this->assertSame(
            3,
            DB::table("warehouse_items")
                ->where("warehouse_id", $warehouseId)
                ->whereIn("item_id", $productIds)
                ->count()
        );

        $firstProductId = (int) $productIds->first();

        DB::table("warehouse_items")
            ->where("warehouse_id", $warehouseId)
            ->where("item_id", $firstProductId)
            ->update(["minimum_stock" => 7]);

        WarehouseItemService::createForWarehouse($warehouseId, 1);

        $this->assertSame(
            "7.000",
            DB::table("warehouse_items")
                ->where("warehouse_id", $warehouseId)
                ->where("item_id", $firstProductId)
                ->value("minimum_stock")
        );

        WarehouseItemService::syncProductInventory(
            $firstProductId,
            [[
                "warehouse_id" => $warehouseId,
                "minimum_stock" => 4,
            ]],
            1
        );

        $this->assertSame(
            "4.000",
            DB::table("warehouse_items")
                ->where("warehouse_id", $warehouseId)
                ->where("item_id", $firstProductId)
                ->value("minimum_stock")
        );

    }

    public function test_category_projection_is_deduplicated_and_idempotent(): void {

        $currencyId = (int) DB::table("currencies")->value("id");
        $timestamp = now();

        $itemId = (int) DB::table("items")->insertGetId([
            "internal_code" => "CATEGORY-BATCH-ITEM",
            "name" => "Ítem con categorías",
            "price" => 10,
            "currency_id" => $currencyId,
            "type" => "product",
            "status" => "active",
            "created_at" => $timestamp,
        ]);

        $firstCategoryId = (int) DB::table("categories")->insertGetId([
            "internal_code" => "CATEGORY-BATCH-1",
            "name" => "Categoría por lote 1",
            "status" => "active",
            "created_at" => $timestamp,
        ]);

        $secondCategoryId = (int) DB::table("categories")->insertGetId([
            "internal_code" => "CATEGORY-BATCH-2",
            "name" => "Categoría por lote 2",
            "status" => "active",
            "created_at" => $timestamp,
        ]);

        CategoryItemService::sync($itemId, [
            ["category_id" => $firstCategoryId],
            ["category_id" => $secondCategoryId],
            ["category_id" => $secondCategoryId],
            [],
        ], 1);

        $this->assertSame(
            2,
            DB::table("category_items")
                ->where("item_id", $itemId)
                ->where("status", "active")
                ->count()
        );

        CategoryItemService::sync(
            $itemId,
            [["category_id" => $secondCategoryId]],
            1
        );

        $this->assertDatabaseHas("category_items", [
            "item_id" => $itemId,
            "category_id" => $firstCategoryId,
            "status" => "inactive",
        ]);

        $this->assertDatabaseHas("category_items", [
            "item_id" => $itemId,
            "category_id" => $secondCategoryId,
            "status" => "active",
        ]);

        $this->assertSame(
            2,
            DB::table("category_items")
                ->where("item_id", $itemId)
                ->count()
        );

    }

    public function test_tenant_rejects_more_than_one_root_company(): void {

        $company = DB::table("companies")->where("id", 1)->first();

        DB::table("companies")->insert([
            "slug" => "unexpected-second-company",
            "internal_code" => "SECOND",
            "identity_document_type_id" => $company->identity_document_type_id,
            "document_number" => "99999999998",
            "legal_name" => "SEGUNDA EMPRESA NO VÁLIDA",
            "commercial_name" => "Segunda empresa",
            "currency_id" => $company->currency_id,
            "status" => "active",
            "created_at" => now(),
        ]);

        $context = app(TenantCompanyContext::class);
        $context->forget();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("exactamente una empresa raíz");

        $context->id();

    }

    public function test_full_access_role_cannot_bypass_a_company_disabled_module_by_url(): void {

        $user = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        $disabledIds = DB::table("sub_sections")->whereIn("dom_route", ["dashboard.index", "purchases.create"])->pluck("id");
        DB::table("companies_sub_sections")->whereIn("sub_section_id", $disabledIds)->update(["status" => "inactive"]);

        $this->assertFalse(
            \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute($user, "dashboard.index")
        );

        $this->assertFalse(
            \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute($user, "purchases.create")
        );

        $this->assertTrue(
            \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute($user, "products.index")
        );

    }

    public function test_reseeding_does_not_overwrite_existing_module_preferences(): void {

        $moduleId = DB::table("sub_sections")->where("dom_route", "master_data.index")->value("id");

        DB::table("sub_sections")->where("id", $moduleId)->update(["is_enabled_by_default" => false]);
        DB::table("companies_sub_sections")->where("sub_section_id", $moduleId)->update(["status" => "inactive"]);

        app(SystemNavigationSeeder::class)->run();

        $this->assertDatabaseHas("sub_sections", ["id" => $moduleId, "is_enabled_by_default" => false]);
        $this->assertDatabaseHas("companies_sub_sections", ["company_id" => 1, "sub_section_id" => $moduleId, "status" => "inactive"]);

    }

    public function test_disabling_a_module_revokes_role_permissions_and_cannot_fall_back_to_a_sibling_route(): void {

        $administrator = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        $salesIndexId = (int) DB::table("sub_sections")
            ->where("dom_route", "sales.index")
            ->value("id");

        $salesCreateId = (int) DB::table("sub_sections")
            ->where("dom_route", "sales.create")
            ->value("id");

        DB::table("companies_sub_sections")->where("sub_section_id", $salesCreateId)->update(["status" => "inactive"]);
        $enabledIds = DB::table("companies_sub_sections")->where("status", "active")->pluck("sub_section_id")->all();
        \App\Services\System\Organizations\Companies\CompanySectionService::revokeDisabledRolePermissions($enabledIds);

        $this->assertTrue(
            \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute(
                $administrator,
                "sales.index"
            )
        );

        $this->assertFalse(
            \App\Services\System\Organizations\Roles\RolePermissionService::canAccessRoute(
                $administrator,
                "sales.create"
            )
        );

        $this->assertDatabaseMissing("role_sub_sections", [
            "sub_section_id" => $salesCreateId,
        ]);

        Auth::login($administrator);

        $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("sales.create"))->assertForbidden();

    }

    public function test_customer_attendance_is_in_operations(): void {

        $attendance = DB::table("sub_sections")
            ->join("sections", "sections.id", "=", "sub_sections.section_id")
            ->join("menu_groups", "menu_groups.id", "=", "sub_sections.menu_group_id")
            ->where("sub_sections.dom_route", "tracking_attendances.index")
            ->first([
                "sections.dom_label as section_name",
                "menu_groups.name as group_name",
                "sub_sections.order",
            ]);

        $this->assertNotNull($attendance);
        $this->assertSame("Operaciones y clientes", $attendance->section_name);
        $this->assertSame("Servicios y asistencias", $attendance->group_name);
        $this->assertSame(2, (int) $attendance->order);

    }

    public function test_catalog_masters_share_the_commercial_offer_and_classification_groups(): void {

        $this->assertSame("Oferta comercial", DB::table("menu_groups")->where("id", 13)->value("name"));
        $this->assertDatabaseHas("sub_sections", ["id" => 52, "dom_label" => "Planes de membresía"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 42, "dom_label" => "Membresías de clientes"]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 14]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 29]);

        foreach([59 => [13, 4, 1], 50 => [13, 4, 2], 51 => [13, 4, 3], 52 => [13, 4, 4], 53 => [28, 5, 1], 55 => [28, 5, 2]] as $id => [$groupId, $groupOrder, $order]) {

            $this->assertDatabaseHas("sub_sections", [
                "id" => $id,
                "section_id" => 6,
                "menu_group_id" => $groupId,
                "order" => $order,
            ]);

            $this->assertDatabaseHas("companies_sub_sections", [
                "sub_section_id" => $id,
                "section_order" => NavigationOrder::section(2, 5),
                "sub_section_order" => NavigationOrder::item($groupOrder, $order),
            ]);

        }

    }

    public function test_catalog_page_exposes_its_world_and_group_for_the_breadcrumb(): void {

        $user = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        Auth::login($user);

        $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureModulePermission::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("products.index"))
            ->assertOk()
            ->assertSee("data-navigation-world=\"Inventario y catálogo\"", false)
            ->assertSee("data-navigation-group=\"Oferta comercial\"", false)
            ->assertSee('data-search-label="Productos" data-search-world="Inventario y catálogo"', false)
            ->assertSee('data-navigation-section="6" aria-current="page"', false);

    }

    public function test_inventory_and_catalog_share_one_world_with_inventory_first(): void {

        $this->assertDatabaseHas("sections", ["id" => 6, "slug" => "sc_inventory", "dom_label" => "Inventario y catálogo"]);
        $this->assertDatabaseMissing("sections", ["slug" => "sc_items"]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 16]);
        $this->assertDatabaseHas("menu_groups", ["id" => 15, "section_id" => 6, "name" => "Gestión de inventario", "order" => 1]);

        $routes = DB::table("companies_sub_sections as company_modules")
            ->join("sub_sections as modules", "modules.id", "=", "company_modules.sub_section_id")
            ->join("menu_groups as groups", "groups.id", "=", "modules.menu_group_id")
            ->where("company_modules.company_id", 1)
            ->where("modules.section_id", 6)
            ->where("groups.section_id", 6)
            ->orderBy("company_modules.sub_section_order")
            ->get(["groups.name as group_name", "modules.dom_route"]);

        $this->assertSame([
            "Gestión de inventario" => [
                "stocks_management.stock.index",
                "stocks_management.transfers.index",
                "stocks_management.guides.index",
                "stocks_management.kardex.index",
                "stocks_management.valued.index",
            ],
            "Oferta comercial" => ["recipes.index", "products.index", "services.index", "subscriptions.index"],
            "Clasificación" => ["categories.index", "brands.index"],
        ], $routes->groupBy("group_name")->map(fn($group) => $group->pluck("dom_route")->all())->all());

    }

    public function test_tenant_navigation_renders_only_allowed_modules_and_marks_the_current_route(): void {

        $worldKey = "fg-world-navigation-test";
        $moduleKey = "fg-submodule-navigation-test";
        $worldPath = "M2 3L20 12 2 21Z";
        $modulePath = "M2 4L20 11 2 22Z";
        DB::table("navigation_icons")->insert([
            ["key" => $worldKey, "paths" => json_encode([$worldPath], JSON_THROW_ON_ERROR)],
            ["key" => $moduleKey, "paths" => json_encode([$modulePath], JSON_THROW_ON_ERROR)],
        ]);
        DB::table("sections")->where("slug", "sc_configuration")->update(["dom_icon" => $worldKey]);
        DB::table("sub_sections")->where("dom_route", "restaurant_pos.index")->update(["dom_icon" => $moduleKey]);
        DB::table("sub_sections")->where("dom_route", "brands.index")->update([
            "status" => "inactive",
            "is_enabled_by_default" => false,
        ]);
        CompanySectionService::clearTenantCache();

        $user = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        DB::table("user_preferences")->updateOrInsert(
            ["user_id" => $user->id, "slug" => "config_companies_sub_sections"],
            ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => 105, "is_favorite" => true]]], JSON_THROW_ON_ERROR)]
        );
        DB::table("user_navigation_metrics")->insert([
            "user_id" => $user->id,
            "sub_section_id" => 105,
            "visit_count" => 10,
        ]);
        Auth::login($user);

        $response = $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureModulePermission::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("dashboard.index"));

        $response->assertOk();
        $response->assertSee('class="fg-rail"', false);
        $response->assertSee('class="fg-navigation has-context"', false);
        $response->assertSee('id="menu-parent-workspace"', false);
        $response->assertSee('<span class="fg-user__avatar"', false);
        $response->assertSee('href="'.route("home.index").'"', false);
        $response->assertDontSee('data-navigation-panel="1"', false);
        $response->assertSee('data-navigation-panel="7"', false);
        $response->assertDontSee('data-navigation-panel="8"', false);
        $response->assertDontSee('data-search-label="Inicio"', false);
        $response->assertDontSee("br-navigation__brand", false);
        $response->assertDontSee("Volver a Inicio", false);
        $response->assertSee("id=\"brNavigationContext\"", false);
        $response->assertSee("data-navigation-panel=\"6\"", false);
        $response->assertDontSee("data-navigation-panel=\"5\"", false);
        $response->assertSee("id=\"menu-parent-inventory\"", false);
        $response->assertDontSee("id=\"menu-parent-items\"", false);
        $response->assertSee("id=\"menu-parent-sales\"", false);
        $response->assertSee("id=\"menu-parent-purchases\"", false);
        $response->assertDontSee("id=\"menu-parent-cash\"", false);
        $response->assertSee("id=\"menu-parent-operations\"", false);
        $response->assertDontSee("id=\"brNavigationPreview\"", false);
        $response->assertSee('data-navigation-world="Gestión empresarial"', false);
        $response->assertDontSee('id="menu-parent-people"', false);
        $response->assertDontSee('data-navigation-panel="11"', false);
        $response->assertSee('data-navigation-group="Analítica"', false);
        $response->assertDontSee("br-menu-category__full", false);
        $response->assertDontSee('id="menu-items-brands"', false);
        $response->assertSee('href="'.route("analytics.commercial_performance.index").'"', false);
        $response->assertSee('href="'.route("analytics.stock_turnover_replenishment.index").'"', false);
        $response->assertSee('data-search-label="Rendimiento comercial" data-search-world="Gestión empresarial" data-search-group="Analítica"', false);
        $response->assertSee('data-search-label="Colaboradores" data-search-world="Gestión empresarial" data-search-group="Empresa y equipo"', false);
        $response->assertSee('data-search-label="Dispositivos biométricos" data-search-world="Gestión empresarial" data-search-group="Acceso y configuración"', false);
        $response->assertDontSee('data-search-label="Gestión de activos"', false);
        $response->assertDontSee('data-search-label="Activos"', false);
        $response->assertSee('data-search-label="Rotación y reposición"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $configuration = '//*[@id="brNavigationWorlds"]//*[@id="menu-parent-configuration" and @aria-label="Gestión empresarial"]';
        $configurationIcon = $xpath->query($configuration.'/*[local-name()="svg" and @class="fg-world__icon" and @aria-hidden="true" and @focusable="false"]/*[local-name()="use"]');
        $this->assertSame(1, $configurationIcon->length);
        $this->assertSame("Empresa", $xpath->evaluate('normalize-space('.$configuration.'//*[@class="fg-world__label"])'));
        $worldReference = $configurationIcon->item(0)->getAttribute("href");
        $this->assertSame("#fg-world-icon-7", $worldReference);
        $worldPaths = $xpath->query('//*[@id="fg-world-icon-sprite"]//*[local-name()="symbol" and @id="'.substr($worldReference, 1).'"]/*[local-name()="path"]');
        $this->assertSame([$worldPath], array_map(fn($path) => $path->getAttribute("d"), iterator_to_array($worldPaths)));
        $this->assertSame(0, $xpath->query('//*[@id="brNavigationWorlds"]//*[@data-navigation-section and (@title or @data-bs-toggle or @data-fg-desktop-tooltip)]')->length);
        $analyticsGroup = '//*[@data-navigation-panel="7"]//section[@aria-label="Analítica"]';
        $rows = $xpath->query($analyticsGroup.'//li');
        $this->assertSame([
            "Resumen del negocio",
            "Rendimiento comercial",
            "Rotación y reposición",
            "Reportes",
        ], array_map(fn($row) => preg_replace('/\s+/u', ' ', trim($row->textContent)), iterator_to_array($rows)));
        $this->assertSame(4, $xpath->query($analyticsGroup.'//a')->length);

        $businessPanel = '//*[@data-navigation-panel="7"]';
        $groups = $xpath->query($businessPanel.'//section[@aria-label]');
        $this->assertSame(
            ["Analítica", "Empresa y equipo", "Acceso y configuración"],
            array_map(fn($group) => $group->getAttribute("aria-label"), iterator_to_array($groups))
        );
        $teamLinks = $xpath->query($businessPanel.'//section[@aria-label="Empresa y equipo"]//a');
        $this->assertSame(
            ["menu-configuration-users", "menu-configuration-branches", "menu-configuration-my-company"],
            array_map(fn($link) => $link->getAttribute("id"), iterator_to_array($teamLinks))
        );
        $settingsLinks = $xpath->query($businessPanel.'//section[@aria-label="Acceso y configuración"]//a');
        $this->assertSame(
            ["menu-configuration-roles", "menu-configuration-master-data", "menu-configuration-biometric-devices"],
            array_map(fn($link) => $link->getAttribute("id"), iterator_to_array($settingsLinks))
        );

        $operations = '//*[@data-navigation-panel="2"]';
        $groups = $xpath->query($operations.'//section[@aria-label]');
        $this->assertSame(
            ["PUNTOS DE VENTA", "Servicios y asistencias", "Gestión de clientes"],
            array_map(fn($group) => $group->getAttribute("aria-label"), iterator_to_array($groups))
        );
        $posLinks = $xpath->query($operations.'//section[@aria-label="PUNTOS DE VENTA"]//a');
        $this->assertSame(
            ["menu-sales-pos", "menu-restaurant-pos", "menu-cash-registers"],
            array_map(fn($link) => $link->getAttribute("id"), iterator_to_array($posLinks))
        );
        $submoduleIcons = [];
        $submoduleLinks = $xpath->query('//*[@id="fg-navigation-context"]//a');
        $icon = './span[@class="fg-context__page-icon" and @aria-hidden="true"]';
        $svgUse = '/*[local-name()="svg" and @focusable="false"]/*[local-name()="use"]';
        $sprite = '//*[@id="fg-submodule-icon-sprite" and @aria-hidden="true"]';
        $this->assertSame(1, $xpath->query($sprite)->length);
        $search = '//*[@id="brNavbarSearchResults"]//a[@data-fg-search-item';
        foreach($submoduleLinks as $link) {
            $linkId = $link->getAttribute("id");
            $use = $xpath->query($icon.$svgUse, $link);
            $this->assertSame(1, $use->length, $linkId);
            $reference = $use->item(0)->getAttribute("href");
            $this->assertMatchesRegularExpression('/^#fg-submodule-icon-\d+$/', $reference, $linkId);
            $symbol = $xpath->query($sprite.'//*[local-name()="symbol" and @id="'.substr($reference, 1).'"]');
            $this->assertSame(1, $symbol->length, $linkId);
            $paths = $xpath->query('.//*[local-name()="path" and @d]', $symbol->item(0));
            $this->assertGreaterThan(0, $paths->length, $linkId);
            $submoduleIcons[] = implode(' ', array_map(fn($path) => $path->getAttribute("d"), iterator_to_array($paths)));

            $url = $link->getAttribute("href");
            if($url !== "#") {
                $searchIcon = $xpath->query($search.' and @href="'.$url.'"]/span[@class="fg-topbar__module-icon" and @aria-hidden="true"]'.$svgUse);
                $this->assertSame(1, $searchIcon->length, $linkId);
                $this->assertSame($reference, $searchIcon->item(0)->getAttribute("href"), $linkId);
            }
        }
        $this->assertCount($submoduleLinks->length, array_unique($submoduleIcons));
        $favorite = '//*[@id="brFabFavoritesBody"]//a[@href="'.route("restaurant_pos.index").'"]/span[@class="fg-topbar__module-icon" and @aria-hidden="true"]'.$svgUse;
        $this->assertSame(1, $xpath->query($favorite)->length);
        $this->assertSame('#fg-submodule-icon-105', $xpath->query($favorite)->item(0)->getAttribute("href"));
        $modulePaths = $xpath->query($sprite.'//*[local-name()="symbol" and @id="fg-submodule-icon-105"]/*[local-name()="path"]');
        $this->assertSame([$modulePath], array_map(fn($path) => $path->getAttribute("d"), iterator_to_array($modulePaths)));
        $this->assertSame(0, $xpath->query($sprite.'//*[local-name()="symbol" and @id="fg-submodule-icon-55"]')->length);

        $links = $xpath->query('//*[@data-navigation-panel="6"]//section[@aria-label="Gestión de inventario"]//a');
        $this->assertSame([
            "menu-inventory-stock",
            "menu-inventory-transfers",
            "menu-inventory-guides",
            "menu-inventory-kardex",
            "menu-inventory-valued",
        ], array_map(fn($link) => $link->getAttribute("id"), iterator_to_array($links)));

        $this->get(route("home.data"))
            ->assertOk()
            ->assertJsonPath("actions.0.url", route("restaurant_pos.index"))
            ->assertJsonPath("actions.0.icon", $moduleKey);

    }

    public function test_configuration_links_directly_for_a_role_with_only_the_business_overview(): void {

        $role = DB::table("roles")->insertGetId(["slug" => "analytics-only", "name" => "Solo resumen", "is_full_access" => false, "status" => "active"]);
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 20, "status" => "active"]);
        $user = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail();
        $user->update(["role_id" => $role]);
        $this->actingAs($user->fresh());

        $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("dashboard.index"))
            ->assertOk()
            ->assertDontSee('data-navigation-panel="7"', false)
            ->assertSee('<a href="'.route("dashboard.index").'" id="menu-parent-configuration"', false)
            ->assertDontSee('id="menu-parent-analytics"', false)
            ->assertDontSee("Rotación y reposición")
            ->assertDontSee("Rendimiento comercial")
            ->assertDontSee('href="'.route("roles.index").'"', false)
            ->assertDontSee('href="'.route("reports.index").'"', false);

        $home = $this->get(route("home.index"))
            ->assertOk()
            ->assertSee('data-navigation-world="Gestión empresarial"', false)
            ->assertSee('data-search-label="Resumen del negocio"', false)
            ->assertDontSee('data-navigation-panel="2"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $links = $xpath->query('//*[@id="fg-navigation-context" and not(@inert)]//*[@data-navigation-panel="7" and not(@hidden)]//a');
        $this->assertSame([route("dashboard.index")], array_map(fn($link) => $link->getAttribute("href"), iterator_to_array($links)));
        $symbols = $xpath->query('//*[@id="fg-submodule-icon-sprite"]//*[local-name()="symbol"]');
        $this->assertSame(["fg-submodule-icon-11", "fg-submodule-icon-20"], array_map(fn($symbol) => $symbol->getAttribute("id"), iterator_to_array($symbols)));
        $worldSymbols = $xpath->query('//*[@id="fg-world-icon-sprite"]//*[local-name()="symbol"]');
        $this->assertSame(["fg-world-icon-1", "fg-world-icon-7"], array_map(fn($symbol) => $symbol->getAttribute("id"), iterator_to_array($worldSymbols)));
        $this->assertSame(1, $xpath->query('//button[@data-fg-menu-toggle="desktop" and @aria-expanded="true" and not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-fg-menu-toggle="mobile" and @aria-expanded="false" and not(@disabled)]')->length);

        DB::table("user_preferences")->updateOrInsert(
            ["user_id" => $user->id, "slug" => "config_companies_sub_sections"],
            ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => 20, "visible_in_menu" => false]]], JSON_THROW_ON_ERROR)]
        );

        $home = $this->get(route("home.index"))
            ->assertOk()
            ->assertSee('data-navigation-section-id=""', false)
            ->assertDontSee('data-search-label="Resumen del negocio"', false);

        $document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@id="fg-navigation-context" and @inert and @aria-hidden="true"]')->length);
        $this->assertSame(2, $xpath->query('//button[@data-fg-menu-toggle and @aria-expanded="false" and @disabled]')->length);

    }

    public function test_home_uses_company_order_to_open_the_first_visible_enabled_world(): void {

        $roleId = DB::table("roles")->insertGetId(["slug" => "home-world-order", "name" => "Orden de Inicio", "is_full_access" => false, "status" => "active"]);
        $moduleIds = DB::table("sub_sections")
            ->whereIn("dom_route", ["home.index", "customers.index", "suppliers.index", "dashboard.index", "products.index"])
            ->pluck("id", "dom_route");

        foreach($moduleIds as $moduleId) {
            DB::table("role_sub_sections")->insert(["role_id" => $roleId, "sub_section_id" => $moduleId, "status" => "active"]);
        }

        foreach([2 => 101, 9 => 102, 7 => 103, 6 => 104] as $sectionId => $order) {
            DB::table("companies_sub_sections")
                ->where("company_id", 1)
                ->whereIn("sub_section_id", DB::table("sub_sections")->where("section_id", $sectionId)->select("id"))
                ->update(["section_order" => $order]);
        }
        DB::table("companies_sub_sections")->where("company_id", 1)->where("sub_section_id", $moduleIds["suppliers.index"])->update(["status" => "inactive"]);

        $user = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail();
        $user->update(["role_id" => $roleId]);
        DB::table("user_preferences")->updateOrInsert(
            ["user_id" => $user->id, "slug" => "config_companies_sub_sections"],
            ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => $moduleIds["customers.index"], "visible_in_menu" => false]]], JSON_THROW_ON_ERROR)]
        );
        $this->actingAs($user->fresh());

        $home = $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("home.index"))
            ->assertOk()
            ->assertSee('data-navigation-world="Gestión empresarial"', false)
            ->assertSee('id="menu-parent-inventory"', false)
            ->assertDontSee('id="menu-parent-operations"', false)
            ->assertDontSee('id="menu-parent-purchases"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $selected = $xpath->query('//*[@id="fg-navigation-context" and not(@inert)]//*[@data-navigation-panel and not(@hidden)]');
        $this->assertSame(1, $selected->length);
        $this->assertSame("7", $selected->item(0)->getAttribute("data-navigation-panel"));

    }

    public function test_navigation_seeder_inserts_the_workspace_icon_once(): void {

        $this->assertSame("fg-world-workspace", DB::table("sections")
            ->where("slug", "sc_workspace")
            ->value("dom_icon"));

        $customPaths = ["M2 3L20 12 2 21Z"];
        DB::table("navigation_icons")->where("key", "fg-world-workspace")
            ->update(["paths" => json_encode($customPaths, JSON_THROW_ON_ERROR)]);
        DB::table("sections")->where("slug", "sc_workspace")->update(["dom_icon" => "fg-world-configuration"]);
        DB::table("sub_sections")->where("dom_route", "customers.index")->update(["dom_icon" => "fg-submodule-inventory-stock"]);

        app(SystemNavigationSeeder::class)->run();

        $this->assertSame("fg-world-configuration", DB::table("sections")
            ->where("slug", "sc_workspace")
            ->value("dom_icon"));
        $this->assertSame("fg-submodule-inventory-stock", DB::table("sub_sections")->where("dom_route", "customers.index")->value("dom_icon"));
        $this->assertSame($customPaths, json_decode(DB::table("navigation_icons")->where("key", "fg-world-workspace")->value("paths"), true, flags: JSON_THROW_ON_ERROR));

    }

    public function test_icon_reconciliation_fills_defaults_and_preserves_custom_data(): void {

        $icons = SystemNavigationSeeder::icons();
        DB::table("sections")->where("slug", "sc_workspace")->update(["dom_icon" => $icons["fg-world-workspace"]["previous"]]);
        DB::table("sections")->where("slug", "sc_configuration")->update(["dom_icon" => "fa-solid fa-compass"]);
        DB::table("sub_sections")->where("dom_route", "customers.index")->update(["dom_icon" => $icons["fg-submodule-customers"]["previous"], "is_enabled_by_default" => false]);
        DB::table("sub_sections")->where("dom_route", "stocks_management.stock.index")->update(["dom_icon" => "fg-submodule-customers"]);
        DB::table("companies_sub_sections")->where("sub_section_id", 40)->update(["status" => "inactive"]);

        DB::table("navigation_icons")->where("key", "fg-world-workspace")->delete();
        $customPaths = ["M2 3L20 12 2 21Z"];
        DB::table("navigation_icons")->where("key", "fg-submodule-customers")
            ->update(["paths" => json_encode($customPaths, JSON_THROW_ON_ERROR)]);
        $permissions = DB::table("role_sub_sections")->orderBy("id")->get()->toJson();

        $catalog = app(SystemCatalogSyncService::class);
        $catalog->applyIcons(SystemNavigationSeeder::layout(), $icons);
        $catalog->applyIcons(SystemNavigationSeeder::layout(), $icons);

        $this->assertDatabaseHas("sections", ["slug" => "sc_workspace", "dom_icon" => "fg-world-workspace"]);
        $this->assertDatabaseHas("sections", ["slug" => "sc_configuration", "dom_icon" => "fa-solid fa-compass"]);
        $this->assertDatabaseHas("sub_sections", ["dom_route" => "customers.index", "dom_icon" => "fg-submodule-customers", "is_enabled_by_default" => false]);
        $this->assertDatabaseHas("sub_sections", ["dom_route" => "stocks_management.stock.index", "dom_icon" => "fg-submodule-customers"]);
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 40, "status" => "inactive"]);
        $this->assertDatabaseHas("navigation_icons", ["key" => "fg-world-workspace"]);
        $this->assertSame($customPaths, json_decode(DB::table("navigation_icons")->where("key", "fg-submodule-customers")->value("paths"), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($permissions, DB::table("role_sub_sections")->orderBy("id")->get()->toJson());

    }

    public function test_business_world_replaces_its_previous_default_svg_and_preserves_custom_geometry(): void {
        $key = "fg-world-configuration";
        $icons = SystemNavigationSeeder::icons();
        $layout = SystemNavigationSeeder::layout();
        $icon = DB::table("navigation_icons")->where("key", $key);
        $previousPaths = [
            "M10.35 2.35h3.3l.56 2.13 1.55.64 1.9-1.1 2.33 2.33-1.1 1.9.64 1.55 2.13.56v3.3l-2.13.56-.64 1.55 1.1 1.9-2.33 2.33-1.9-1.1-1.55.64-.56 2.13h-3.3l-.56-2.13-1.55-.64-1.9 1.1-2.33-2.33 1.1-1.9-.64-1.55-2.13-.56v-3.3l2.13-.56.64-1.55-1.1-1.9 2.33-2.33 1.9 1.1 1.55-.64Z",
            "M14.85 12a2.85 2.85 0 1 1-5.7 0 2.85 2.85 0 0 1 5.7 0Z",
        ];
        $customPaths = ["M2 3L20 12 2 21Z"];
        $catalog = app(SystemCatalogSyncService::class);
        $this->assertNotSame($previousPaths, $icons[$key]["paths"]);
        $this->assertSame($icons[$key]["paths"], json_decode($icon->value("paths"), true, flags: JSON_THROW_ON_ERROR));

        $icon->update(["paths" => json_encode($previousPaths, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)]);
        $catalog->applyLayout($layout, $icons);
        $this->assertSame($icons[$key]["paths"], json_decode($icon->value("paths"), true, flags: JSON_THROW_ON_ERROR));

        $icon->update(["paths" => json_encode($previousPaths, JSON_THROW_ON_ERROR)]);
        $catalog->applyIcons($layout, $icons);
        $this->assertSame($icons[$key]["paths"], json_decode($icon->value("paths"), true, flags: JSON_THROW_ON_ERROR));

        $icon->update(["paths" => json_encode($customPaths, JSON_THROW_ON_ERROR)]);
        $catalog->applyLayout($layout, $icons);
        $catalog->applyIcons($layout, $icons);
        $this->assertSame($customPaths, json_decode($icon->value("paths"), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_a_path_with_markup_is_never_rendered_as_an_icon(): void {

        $iconKey = DB::table("sub_sections")->where("dom_route", "restaurant_pos.index")->value("dom_icon");
        $invalidPath = 'M0 0 L1 1" onload="invalid-icon-marker';
        DB::table("navigation_icons")->where("key", $iconKey)->update(["paths" => json_encode([$invalidPath], JSON_THROW_ON_ERROR)]);

        $user = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail();
        $response = $this->actingAs($user)->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
        ])->get(route("home.index"))
            ->assertOk()
            ->assertDontSee("invalid-icon-marker", false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@id="fg-submodule-icon-105"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="menu-restaurant-pos"]//i[@class="fa-regular fa-file"]')->length);

    }

    public function test_start_world_is_direct_and_configuration_groups_analytics_pages(): void {

        $this->assertDatabaseHas("sections", ["id" => 1, "has_sub_menu" => false]);
        $this->assertSame(["home.index", "favorites.index"], DB::table("sub_sections")
            ->where("section_id", 1)->orderBy("order")->pluck("dom_route")->all());
        $this->assertDatabaseHas("sub_sections", ["id" => 11, "section_id" => 1, "menu_group_id" => null]);
        $this->assertDatabaseMissing("sections", ["id" => 8]);
        $this->assertDatabaseHas("menu_groups", ["id" => 24, "section_id" => 7, "name" => "Analítica", "order" => 1]);
        $this->assertSame(
            [
                "dashboard.index" => "Resumen del negocio",
                "analytics.commercial_performance.index" => "Rendimiento comercial",
                "analytics.stock_turnover_replenishment.index" => "Rotación y reposición",
                "reports.index" => "Reportes",
            ],
            DB::table("sub_sections")->where("section_id", 7)->where("menu_group_id", 24)->where("status", "active")
                ->orderBy("order")->pluck("dom_label", "dom_route")->all()
        );

    }

    public function test_layout_moves_analytics_and_preserves_existing_preferences_and_access(): void {
        $ids = [20, 110, 111, 80];
        $admin = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->sole();
        DB::table("sections")->insert([
            "id" => 8, "menu_category_id" => 3, "slug" => "sc_analytics", "name" => "analytics", "order" => 3,
            "dom_label" => "Analítica", "dom_id" => "menu-parent-analytics", "has_sub_menu" => true, "status" => "active",
        ]);
        DB::table("menu_groups")->where("id", 24)->update(["section_id" => 8, "name" => "Indicadores"]);
        DB::table("sub_sections")->whereIn("id", $ids)->update(["section_id" => 8]);
        DB::table("companies_sub_sections")->whereIn("sub_section_id", $ids)->update(["section_order" => 303]);
        DB::table("companies_sub_sections")->where("sub_section_id", 111)->update(["status" => "inactive"]);
        $preferenceKey = ["user_id" => $admin->id, "slug" => "config_companies_sub_sections"];
        $visitKey = ["user_id" => $admin->id, "sub_section_id" => 110];
        DB::table("user_preferences")->updateOrInsert($preferenceKey, ["status" => "active", "value" => json_encode(["sub_sections" => [["sub_section_id" => 110, "is_favorite" => true]]])]);
        DB::table("user_navigation_metrics")->updateOrInsert($visitKey, ["visit_count" => 9]);
        $preferences = DB::table("user_preferences")->where($preferenceKey);
        $visits = DB::table("user_navigation_metrics")->where($visitKey);
        $grants = DB::table("role_sub_sections")->whereIn("sub_section_id", $ids)->orderBy("id");
        $expected = [$preferences->first(), $visits->first(), $grants->get()->all()];

        app(SystemCatalogSyncService::class)->applyLayout(SystemNavigationSeeder::layout());

        $this->assertDatabaseHas("sections", ["id" => 8, "status" => "inactive"]);
        $this->assertSame($ids, DB::table("sub_sections")->where("section_id", 7)->where("menu_group_id", 24)->orderBy("order")->pluck("id")->all());
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 111, "section_order" => 401, "sub_section_order" => 1003, "status" => "inactive"]);
        $this->assertEquals($expected, [$preferences->first(), $visits->first(), $grants->get()->all()]);
    }

    public function test_workspace_pages_keep_their_own_panel_when_the_logo_links_home(): void {

        DB::table("sub_sections")->where("dom_route", "branches.index")->update([
            "section_id" => 1,
            "menu_group_id" => null,
        ]);
        $this->actingAs(\App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->firstOrFail());

        $response = $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ])->get(route("home.index"));

        $response->assertOk()
            ->assertSee('id="menu-parent-workspace"', false)
            ->assertSee('data-navigation-panel="1"', false);

        $document = new \DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//header[@id="layout-navbar"]//a[@class="fg-topbar__brand" and @href="'.route("home.index").'" and @aria-current="page"]')->length);
        $this->assertSame(1, $xpath->query('//nav[@id="brNavigationWorlds"]//button[@id="menu-parent-workspace" and @aria-label="Espacio de trabajo"]')->length);
        $links = $xpath->query('//*[@data-navigation-panel="1" and not(@hidden)]//a');
        $this->assertSame([route("branches.index")], array_map(fn($link) => $link->getAttribute("href"), iterator_to_array($links)));
        $this->assertSame("false", $links->item(0)->getAttribute("aria-current"));

    }

    public function test_layout_releases_stock_turnover_without_overwriting_company_choices(): void {
        $this->assertTrue(Route::has("analytics.commercial_performance.index"));
        $this->assertTrue(Route::has("analytics.stock_turnover_replenishment.index"));
        $this->assertDatabaseHas("sub_sections", ["id" => 110, "status" => "active", "is_enabled_by_default" => true]);
        $this->assertDatabaseHas("sub_sections", ["id" => 111, "status" => "active", "is_enabled_by_default" => true]);

        $this->assertSame(
            ["Resumen del negocio", "Rendimiento comercial", "Rotación y reposición", "Reportes"],
            DB::table("sub_sections")->where("section_id", 7)->where("menu_group_id", 24)
                ->orderBy("order")->pluck("dom_label")->all()
        );
        foreach([110, 111] as $module) {
            $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => $module, "status" => "active"]);
        }
        DB::table("companies_sub_sections")->where("sub_section_id", 111)->delete();

        DB::table("sub_sections")->where("id", 111)->update(["status" => "inactive", "is_enabled_by_default" => false]);
        $catalog = app(SystemCatalogSyncService::class);
        $catalog->applyLayout(SystemNavigationSeeder::layout());

        $this->assertDatabaseHas("sub_sections", ["id" => 111, "status" => "active", "is_enabled_by_default" => true]);
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 111, "status" => "active"]);
        $admin = \App\Models\System\Organizations\User::query()->where("email", "admin@example.test")->sole();
        $this->assertTrue(\App\Services\System\Organizations\Roles\RolePermissionService::canAccessModule($admin, "analytics.stock_turnover_replenishment.index"));

        DB::table("companies_sub_sections")->where("sub_section_id", 111)->update(["status" => "inactive"]);
        $catalog->applyLayout(SystemNavigationSeeder::layout());
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 111, "status" => "inactive"]);
    }

    public function test_cash_pages_use_independent_routes_without_legacy_page_paths(): void {

        $expectedPaths = [
            "cash_registers.index" => "/cash-registers",
            "cash_registers.workspace.movements" => "/cash-registers/movements",
            "cash_registers.workspace.expenses" => "/cash-registers/movements/expenses",
        ];

        foreach($expectedPaths as $routeName => $path) {

            $this->assertTrue(Route::has($routeName));
            $this->assertSame($path, parse_url(route($routeName), PHP_URL_PATH));

        }

        $this->assertFalse(Route::has("cash_registers.registers.index"));

        $this->assertFalse(Route::has("cash_registers.sessions.index"));
        $this->assertFalse(Route::has("cash_registers.movements.index"));
        $this->assertFalse(Route::has("cash_registers.summary.index"));
        $this->assertFalse(Route::has("cash_sessions.index"));
        $this->assertFalse(Route::has("cash_sessions.list"));
        $this->assertSame("/cash-registers/init-params", parse_url(route("cash_registers.initParams"), PHP_URL_PATH));
        $this->assertFalse(Route::has("cash_sessions.initParams"));
        $this->assertSame("/cash-registers/42/sessions/init-params", parse_url(route("cash_registers.sessions.initParams", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/42/movements/init-params", parse_url(route("cash_registers.movements.initParams", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/42/summary/init-params", parse_url(route("cash_registers.summary.initParams", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/movements/expenses/init-params", parse_url(route("cash_registers.workspace.expenses.initParams"), PHP_URL_PATH));
        $this->assertSame("/cash-registers/sessions/42/close-preview", parse_url(route("cash_sessions.preview", ["id" => 42]), PHP_URL_PATH));
        $this->assertTrue(Route::has("cash_sessions.open"));
        $this->assertTrue(Route::has("cash_sessions.close"));
        foreach(["cash_movements.index", "cash_movements.list", "cash_movements.store", "cash_movements.export", "cash_summary.index", "cash_summary.data", "misc_expenses.index", "misc_expenses.initParams", "misc_expenses.list", "misc_expenses.store", "misc_expenses.cancel", "cash_registers.miscExpenses"] as $removed) $this->assertFalse(Route::has($removed));
        $this->assertSame("/cash-registers/42/sessions", parse_url(route("cash_registers.sessions", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/42/movements", parse_url(route("cash_registers.movements", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/42/movements/expenses", parse_url(route("cash_registers.movements.expenses", ["id" => 42]), PHP_URL_PATH));
        $this->assertSame("/cash-registers/42/summary", parse_url(route("cash_registers.summary", ["id" => 42]), PHP_URL_PATH));

        $legacyPaths = array_filter(
            array_map(fn($route) => $route->uri(), Route::getRoutes()->getRoutes()),
            fn($uri) => preg_match("~^(cajas|cash_registers|cash-sessions|cash-movements|cash-summary|misc_expenses)(/|$)~", $uri)
        );
        $this->assertSame([], array_values($legacyPaths));

    }

    public function test_misc_expenses_initialization_is_available(): void {

        $user = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        Auth::login($user);
        $withoutTenantMiddleware = [
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureModulePermission::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ];

        $this->withoutMiddleware($withoutTenantMiddleware)
            ->get(route("cash_registers.workspace.expenses.initParams"))
            ->assertOk()
            ->assertJsonPath("bool", true)
            ->assertJsonCount(5, "data.categories")
            ->assertJsonCount(1, "data.currencies");

    }

    public function test_customer_communications_stay_with_customers(): void {

        $customerSections = DB::table("sub_sections")
            ->join("sections", "sections.id", "=", "sub_sections.section_id")
            ->whereIn("sub_sections.dom_route", [
                "customers.index",
                "book_complaints.index",
            ])
            ->pluck("sections.dom_label")
            ->unique()
            ->values()
            ->all();

        $this->assertSame(["Operaciones y clientes"], $customerSections);
        $this->assertDatabaseHas("sub_sections", ["id" => 45, "menu_group_id" => 11, "order" => 2, "dom_route" => "book_complaints.index"]);
        $this->assertDatabaseMissing("sub_sections", ["id" => 44]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 10]);
        $this->assertFalse(DB::table("sections")->where("dom_label", "Atención al cliente")->exists());
        $this->assertFalse(DB::table("sections")->where("dom_label", "Colaboradores")->exists());

    }

    public function test_business_world_groups_analytics_company_and_system_settings(): void {

        $this->assertDatabaseMissing("sections", ["slug" => "sc_infrastructure"]);
        $this->assertSame(1, DB::table("sections")->where("menu_category_id", 4)->count());
        $this->assertDatabaseMissing("menu_groups", ["id" => 17]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 18]);

        $groups = DB::table("menu_groups")
            ->where("section_id", 7)
            ->orderBy("order")
            ->pluck("name")
            ->all();

        $this->assertSame(["Analítica", "Empresa y equipo", "Acceso y configuración"], $groups);
        $this->assertDatabaseMissing("menu_groups", ["id" => 19]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 20]);
        $this->assertDatabaseMissing("sub_sections", ["id" => 12]);
        $this->assertDatabaseMissing("sub_sections", ["id" => 104]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 23]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 30]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 22]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 32]);
        $this->assertDatabaseMissing("sections", ["id" => 11]);
        $this->assertDatabaseMissing("menu_groups", ["section_id" => 11]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 33]);

        $this->assertSame(
            [
                "dashboard.index",
                "analytics.commercial_performance.index",
                "analytics.stock_turnover_replenishment.index",
                "reports.index",
                "users.index",
                "branches.index",
                "companies.index",
                "roles.index",
                "master_data.index",
                "biometric_devices.index",
            ],
            DB::table("companies_sub_sections as company_modules")
                ->join("sub_sections as modules", "modules.id", "=", "company_modules.sub_section_id")
                ->where("company_modules.company_id", 1)
                ->where("modules.section_id", 7)
                ->orderBy("company_modules.sub_section_order")
                ->pluck("modules.dom_route")
                ->all()
        );

    }

    public function test_new_tenants_exclude_asset_management_and_keep_biometric_devices(): void {
        foreach(["asset_assignment_logs", "asset_assignments", "branch_assets", "assets", "asset_categories"] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        foreach(["branches", "biometric_devices", "customer_biometric_fingerprints"] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        foreach(Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/^assets(?:_management)?\./', $route->getName() ?? "");
            $this->assertDoesNotMatchRegularExpression('#^assets(?:-management)?(?:/|$)#', $route->uri());
        }
        $this->assertTrue(Route::has("biometric_devices.index"));
        $this->assertTrue(Route::has("customers.registerBiometricFingerprint"));
        $this->assertDatabaseMissing("sub_sections", ["id" => 61]);
        $this->assertDatabaseMissing("sub_sections", ["id" => 62]);
        $this->assertDatabaseMissing("navigation_icons", ["key" => "fg-submodule-configuration-assets"]);
        $this->assertDatabaseMissing("navigation_icons", ["key" => "fg-submodule-configuration-assets-management"]);
        $this->assertDatabaseMissing("company_settings", ["group" => "internal_code_prefixes", "key" => "asset"]);
    }

    public function test_company_and_system_access_are_inserted_in_their_final_groups(): void {

        $this->assertDatabaseHas("menu_groups", [
            "id" => 21,
            "section_id" => 7,
            "slug" => "access",
            "name" => "Empresa y equipo",
            "order" => 4,
        ]);
        $this->assertDatabaseHas("menu_groups", [
            "id" => 34,
            "section_id" => 7,
            "slug" => "system_settings",
            "name" => "Acceso y configuración",
            "order" => 5,
        ]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 22]);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable("business_industries"));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable("business_industry_module_sets"));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn("companies", "business_industry_id"));
        $this->assertFalse(Route::has("business_profile.index"));
        $modules = DB::table("sub_sections")->whereIn("menu_group_id", [21, 34])->orderBy("menu_group_id")->orderBy("order")->get();
        $this->assertSame([71, 60, 70, 72, 73, 63], $modules->pluck("id")->all());
        $this->assertSame(["users.index", "branches.index", "companies.index", "roles.index", "master_data.index", "biometric_devices.index"], $modules->pluck("dom_route")->all());
        $this->assertSame([1, 2, 3, 1, 2, 3], $modules->pluck("order")->all());
        $this->assertSame([7, 7, 7, 7, 7, 7], $modules->pluck("section_id")->all());

        foreach($modules as $module) {
            $this->assertDatabaseHas("companies_sub_sections", [
                "company_id" => 1,
                "sub_section_id" => $module->id,
                "sub_section_order" => NavigationOrder::item($module->menu_group_id === 21 ? 4 : 5, $module->order),
            ]);
        }

        $this->assertDatabaseHas("sub_sections", [
            "id" => 10,
            "section_id" => 1,
            "menu_group_id" => null,
            "dom_route" => "favorites.index",
            "dom_label" => "Mis favoritos",
            "order" => 2,
            "is_enabled_by_default" => true,
        ]);
        $this->assertDatabaseHas("companies_sub_sections", [
            "company_id" => 1,
            "sub_section_id" => 10,
            "status" => "active",
            "sub_section_order" => NavigationOrder::item(null, 2),
        ]);

    }

    public function test_my_favorites_keeps_its_route_without_a_sidebar_or_search_entry(): void {

        Auth::login(\App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail());

        $this->withoutMiddleware([
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ]);

        $favoritesUrl = route("favorites.index");
        $this->get($favoritesUrl)
            ->assertOk()
            ->assertSee('id="brFabFavoritesToggle"', false)
            ->assertSee('href="'.$favoritesUrl.'"', false)
            ->assertSee("Configurar mis favoritos")
            ->assertDontSee('data-search-label="Mis favoritos"', false)
            ->assertDontSee('id="menu-home"', false);

        $this->get(route("home.index"))
            ->assertOk()
            ->assertSee("data-fg-favorites-settings", false)
            ->assertSee('href="'.$favoritesUrl.'"', false)
            ->assertDontSee('data-search-label="Mis favoritos"', false)
            ->assertDontSee('id="menu-home"', false);

    }

    public function test_purchase_receipts_and_payables_have_independent_routes_and_navigation(): void {

        $this->assertTrue(Route::has("purchases.receipts.index"));
        $this->assertTrue(Route::has("accounts_payable.index"));
        $this->assertTrue(Route::has("accounts_payable.list"));
        $this->assertSame("/purchases/pending-receipts", parse_url(route("purchases.receipts.index"), PHP_URL_PATH));
        $this->assertSame("/accounts-payable", parse_url(route("accounts_payable.index"), PHP_URL_PATH));

        $items = DB::table("sub_sections")
            ->whereIn("sub_sections.dom_route", ["purchases.receipts.index", "accounts_payable.index"])
            ->orderBy("sub_sections.order")
            ->get(["sub_sections.menu_group_id", "sub_sections.dom_route"]);

        $this->assertCount(2, $items);
        $this->assertSame([25], $items->pluck("menu_group_id")->unique()->values()->all());
        $this->assertSame(["purchases.receipts.index", "accounts_payable.index"], $items->pluck("dom_route")->all());

        $user = \App\Models\System\Organizations\User::query()
            ->where("email", "admin@example.test")
            ->firstOrFail();

        Auth::login($user);
        $middleware = [
            \App\Http\Middleware\ResolveTenant::class,
            \App\Http\Middleware\TrustHosts::class,
            \App\Http\Middleware\EnsureTenantSession::class,
            \App\Http\Middleware\EnsureAuthenticatedSession::class,
            \App\Http\Middleware\EnsureModulePermission::class,
            \App\Http\Middleware\EnsureOperationalScope::class,
        ];

        $this->withoutMiddleware($middleware)
            ->get(route("purchases.receipts.index"))
            ->assertOk();

        $this->withoutMiddleware($middleware)
            ->get(route("accounts_payable.list"))
            ->assertOk()
            ->assertJsonPath("bool", true)
            ->assertJsonPath("summary.accounts", 0);

    }
}
