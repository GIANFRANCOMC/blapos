<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\System\Database\{NavigationIconCatalog};
use Illuminate\Database\{Seeder};
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SystemNavigationSeeder extends Seeder {

    public function run(): void {

        $catalogTables = ["menu_categories", "sections", "menu_groups", "sub_sections"];
        $populated = array_map(fn(string $table): bool => DB::table($table)->exists(), $catalogTables);

        if(in_array(true, $populated, true)) {

            if(in_array(false, $populated, true)) {

                throw new RuntimeException("El catálogo de navegación está incompleto; inicialízalo desde una base limpia.");

            }

            return;

        }

        $catalog = self::layout();

        DB::transaction(function() use ($catalog): void {

            NavigationIconCatalog::insertDefaults(self::icons());

            foreach($catalog["categories"] as $record) {

                DB::table("menu_categories")->insert([
                    "id" => $record["id"],
                    "slug" => $record["code"],
                    "name" => $record["label"],
                    "order" => $record["order"],
                    "status" => "active",
                    "created_at" => now(),
                    "updated_at" => now(),
                ]);

            }

            foreach($catalog["sections"] as $record) {

                DB::table("sections")->insert($record + [
                    "status" => "active",
                    "created_at" => now(),
                    "updated_at" => now(),
                ]);

            }

            foreach($catalog["groups"] as $record) {

                DB::table("menu_groups")->insert([
                    "id" => $record["id"],
                    "section_id" => $record["section_id"],
                    "slug" => $record["code"],
                    "name" => $record["label"],
                    "dom_icon" => $record["dom_icon"],
                    "order" => $record["order"],
                    "status" => "active",
                    "created_at" => now(),
                    "updated_at" => now(),
                ]);

            }

            foreach($catalog["items"] as $record) {

                DB::table("sub_sections")->insert($record + [
                    "is_enabled_by_default" => true,
                    "status" => "active",
                    "created_at" => now(),
                    "updated_at" => now(),
                ]);

            }

        });

    }

    public static function icons(): array {

        return json_decode(file_get_contents(__DIR__."/data/navigation-icons.json"), true, 512, JSON_THROW_ON_ERROR);

    }

    public static function layout(): array {

        return [
            "categories" => [
                ["id" => 1, "code" => "principal", "label" => "Principal", "order" => 1],
                ["id" => 2, "code" => "operations", "label" => "Operaciones", "order" => 2],
                ["id" => 3, "code" => "management", "label" => "Gestión", "order" => 3],
                ["id" => 4, "code" => "administration", "label" => "Administración", "order" => 4],
            ],
            "sections" => [
                ["id" => 1, "menu_category_id" => 1, "slug" => "sc_workspace", "name" => "workspace", "order" => 1, "dom_id" => "menu-parent-workspace", "dom_label" => "Inicio", "dom_icon" => "fg-world-workspace", "description" => "Accede a tus funciones frecuentes.", "has_sub_menu" => false],
                ["id" => 2, "menu_category_id" => 2, "slug" => "sc_operations", "name" => "operations", "order" => 1, "dom_id" => "menu-parent-operations", "dom_label" => "Operaciones y clientes", "dom_icon" => "fg-world-operations", "description" => "Gestiona puntos de venta, servicios, clientes y la operación de caja.", "has_sub_menu" => true],
                ["id" => 3, "menu_category_id" => 2, "slug" => "sc_sales", "name" => "sales", "order" => 2, "dom_id" => "menu-parent-sales", "dom_label" => "Ventas", "dom_icon" => "fg-world-sales", "description" => "Ventas, cotizaciones, entregas y cobros.", "has_sub_menu" => true],
                ["id" => 9, "menu_category_id" => 2, "slug" => "sc_purchases", "name" => "purchases", "order" => 3, "dom_id" => "menu-parent-purchases", "dom_label" => "Compras", "dom_icon" => "fg-world-purchases", "description" => "Compras y proveedores", "has_sub_menu" => true],
                ["id" => 6, "menu_category_id" => 2, "slug" => "sc_inventory", "name" => "inventory", "order" => 5, "dom_id" => "menu-parent-inventory", "dom_label" => "Inventario y catálogo", "dom_icon" => "fg-world-inventory", "description" => "Gestiona existencias, movimientos y la oferta de productos, servicios, membresías y platillos.", "has_sub_menu" => true],
                ["id" => 7, "menu_category_id" => 4, "slug" => "sc_configuration", "name" => "configuration", "order" => 1, "dom_id" => "menu-parent-configuration", "dom_label" => "Gestión empresarial", "dom_icon" => "fg-world-configuration", "description" => "Consulta indicadores y administra tu empresa, el equipo y la configuración del sistema.", "has_sub_menu" => true],
            ],
            "retired_sections" => [4 => "sc_customers", 5 => "sc_items", 8 => "sc_analytics", 11 => "sc_people", 12 => "sc_equipment"],
            "removed_sections" => [10 => "sc_cash"],
            "removed_groups" => [8 => "financial_control"],
            "retired_groups" => [10 => "communications", 12 => "memberships", 19 => "assets", 20 => "organization", 23 => "personal_workspace", 26 => "warehouse_logistics", 27 => "inventory_movements", 29 => "kitchen", 30 => "people_access", 31 => "customer_attendance", 32 => "security_access", 33 => "access_devices"],
            "retired_items" => [12 => "sc_account", 61 => "sc_configuration-assets", 62 => "sc_configuration-assets-management", 74 => "sc-configuration-business-profile", 104 => "sc_user-attendances"],
            // Removed IDs stay reserved; later layouts must not recreate standalone customer tools.
            "removed_items" => [41 => "sc_customers-history", 44 => "sc_customers-notifications", 101 => "sc_cash-sessions"],
            "released_items" => [
                110 => "sc_analytics-commercial-performance",
                111 => "sc_analytics-stock-turnover-replenishment",
            ],
            "groups" => [
                ["id" => 28, "section_id" => 6, "code" => "classification", "label" => "Clasificación", "dom_icon" => "fa-solid fa-layer-group", "order" => 5],
                ["id" => 1, "section_id" => 3, "code" => "sales", "label" => "Registro de ventas", "dom_icon" => "fa-regular fa-rectangle-list", "order" => 1],
                ["id" => 2, "section_id" => 2, "code" => "point_of_sale", "label" => "PUNTOS DE VENTA", "dom_icon" => "fa-solid fa-cash-register", "order" => 1],
                ["id" => 3, "section_id" => 3, "code" => "quotations", "label" => "Cotizaciones", "dom_icon" => "fa-regular fa-file-lines", "order" => 3],
                ["id" => 4, "section_id" => 3, "code" => "dispatch_collection", "label" => "Entregas y cobros", "dom_icon" => "fa-solid fa-truck-fast", "order" => 4],
                ["id" => 5, "section_id" => 9, "code" => "purchases", "label" => "Registro de compras", "dom_icon" => "fa-regular fa-rectangle-list", "order" => 1],
                ["id" => 25, "section_id" => 9, "code" => "purchase_control", "label" => "Recepción y pagos", "dom_icon" => "fa-solid fa-box-open", "order" => 2],
                ["id" => 6, "section_id" => 9, "code" => "suppliers", "label" => "Proveedores", "dom_icon" => "fa-solid fa-truck", "order" => 3],
                ["id" => 7, "section_id" => 2, "code" => "cash_operation", "label" => "Caja y gastos", "dom_icon" => "fa-solid fa-coins", "order" => 3],
                ["id" => 11, "section_id" => 2, "code" => "customer_management", "label" => "Gestión de clientes", "dom_icon" => "fa-regular fa-address-card", "order" => 4],
                ["id" => 15, "section_id" => 6, "code" => "inventory", "label" => "Gestión de inventario", "dom_icon" => "fa-solid fa-boxes-stacked", "order" => 1],
                ["id" => 13, "section_id" => 6, "code" => "commercial_offer", "label" => "Oferta comercial", "dom_icon" => "fa-solid fa-tags", "order" => 4],
                ["id" => 21, "section_id" => 7, "code" => "access", "label" => "Empresa y equipo", "dom_icon" => "fa-solid fa-building", "order" => 4],
                ["id" => 34, "section_id" => 7, "code" => "system_settings", "label" => "Acceso y configuración", "dom_icon" => "fa-solid fa-sliders", "order" => 5],
                ["id" => 9, "section_id" => 2, "code" => "services", "label" => "Servicios y asistencias", "dom_icon" => "fa-regular fa-clock", "order" => 2],
                ["id" => 24, "section_id" => 7, "code" => "workspace_analysis", "label" => "Analítica", "dom_icon" => "fa-solid fa-chart-line", "order" => 1],
            ],
            "items" => [
                ["id" => 11, "section_id" => 1, "menu_group_id" => null, "order" => 1, "slug" => "sc_workspace", "name" => "workspace", "dom_id" => "menu-workspace", "dom_label" => "Inicio", "dom_route" => "home.index", "description" => "Accede a las funciones que más utilizas.", "dom_icon" => "fg-submodule-workspace"],
                ["id" => 20, "section_id" => 7, "menu_group_id" => 24, "order" => 1, "slug" => "sc_dashboard", "name" => "dashboard", "dom_id" => "menu-dashboard", "dom_label" => "Resumen del negocio", "dom_route" => "dashboard.index", "description" => "Consulta indicadores y el estado general de la operación.", "dom_icon" => "fg-submodule-dashboard"],
                ["id" => 110, "section_id" => 7, "menu_group_id" => 24, "order" => 2, "slug" => "sc_analytics-commercial-performance", "name" => "analytics-commercial-performance", "dom_id" => "menu-analytics-commercial-performance", "dom_label" => "Rendimiento comercial", "dom_route" => "analytics.commercial_performance.index", "description" => "Consulta la evolución de ventas por sucursal, producto, servicio o plan.", "dom_icon" => "fg-submodule-analytics-commercial-performance"],
                ["id" => 111, "section_id" => 7, "menu_group_id" => 24, "order" => 3, "slug" => "sc_analytics-stock-turnover-replenishment", "name" => "analytics-stock-turnover-replenishment", "dom_id" => "menu-analytics-stock-turnover-replenishment", "dom_label" => "Rotación y reposición", "dom_route" => "analytics.stock_turnover_replenishment.index", "description" => "Consulta las salidas de inventario y qué productos requieren reposición.", "dom_icon" => "fg-submodule-analytics-stock-turnover-replenishment"],
                ["id" => 31, "section_id" => 3, "menu_group_id" => 1, "order" => 1, "slug" => "sc_sales-create", "name" => "sales-create", "dom_id" => "menu-sales-create", "dom_label" => "Nueva venta", "dom_route" => "sales.create", "description" => "Registra una venta de productos, servicios o membresías.", "dom_icon" => "fg-submodule-sales-create"],
                ["id" => 30, "section_id" => 3, "menu_group_id" => 1, "order" => 2, "slug" => "sc_sales-list", "name" => "sales-list", "dom_id" => "menu-sales-list", "dom_label" => "Listado de ventas", "dom_route" => "sales.index", "description" => "Consulta las ventas registradas y sus detalles.", "dom_icon" => "fg-submodule-sales-list"],
                ["id" => 32, "section_id" => 2, "menu_group_id" => 2, "order" => 1, "slug" => "sc_sales-pos", "name" => "sales-pos", "dom_id" => "menu-sales-pos", "dom_label" => "POS venta", "dom_route" => "sales.pos", "description" => "Venta rápida para mostrador vinculada a caja y almacén.", "dom_icon" => "fg-submodule-sales-pos"],
                ["id" => 105, "section_id" => 2, "menu_group_id" => 2, "order" => 2, "slug" => "sc_restaurant-pos", "name" => "restaurant-pos", "dom_id" => "menu-restaurant-pos", "dom_label" => "POS restaurante", "dom_route" => "restaurant_pos.index", "description" => "Gestiona mesas, pedidos y cobros del restaurante.", "dom_icon" => "fg-submodule-restaurant-pos"],
                ["id" => 100, "section_id" => 2, "menu_group_id" => 2, "order" => 3, "slug" => "sc_cash-registers", "name" => "cash-management", "dom_id" => "menu-cash-registers", "dom_label" => "Gestión de cajas", "dom_route" => "cash_registers.index", "description" => "Gestiona cajas, resumen, aperturas, cierres, arqueos, movimientos y gastos con caja o sin caja.", "dom_icon" => "fg-submodule-cash-management"],
                ["id" => 34, "section_id" => 3, "menu_group_id" => 3, "order" => 1, "slug" => "sc_quotations-create", "name" => "quotations-create", "dom_id" => "menu-quotations-create", "dom_label" => "Nueva cotización", "dom_route" => "quotations.create", "description" => "Registra una nueva propuesta comercial.", "dom_icon" => "fg-submodule-quotations-create"],
                ["id" => 33, "section_id" => 3, "menu_group_id" => 3, "order" => 2, "slug" => "sc_quotations-list", "name" => "quotations-list", "dom_id" => "menu-quotations-list", "dom_label" => "Listado de cotizaciones", "dom_route" => "quotations.index", "description" => "Consulta y convierte cotizaciones en ventas.", "dom_icon" => "fg-submodule-quotations-list"],
                ["id" => 35, "section_id" => 3, "menu_group_id" => 4, "order" => 1, "slug" => "sc_sales-deliveries", "name" => "sales-deliveries", "dom_id" => "menu-sales-deliveries", "dom_label" => "Entregas pendientes", "dom_route" => "sales.deliveries.index", "description" => "Controla despachos parciales y totales de ventas pendientes.", "dom_icon" => "fg-submodule-sales-deliveries"],
                ["id" => 36, "section_id" => 3, "menu_group_id" => 4, "order" => 2, "slug" => "sc_sales-accounts-receivable", "name" => "sales-accounts-receivable", "dom_id" => "menu-sales-accounts-receivable", "dom_label" => "Cuentas por cobrar", "dom_route" => "accounts_receivable.index", "description" => "Consulta saldos, vencimientos y cronogramas de ventas a crédito.", "dom_icon" => "fg-submodule-sales-accounts-receivable"],
                ["id" => 92, "section_id" => 9, "menu_group_id" => 5, "order" => 1, "slug" => "sc_purchases-new", "name" => "purchases-new", "dom_id" => "menu-purchases-new", "dom_label" => "Nueva compra", "dom_route" => "purchases.create", "description" => "Registra una compra, sus tributos, pagos y recepción.", "dom_icon" => "fg-submodule-purchases-new"],
                ["id" => 90, "section_id" => 9, "menu_group_id" => 5, "order" => 2, "slug" => "sc_purchases-list", "name" => "purchases-list", "dom_id" => "menu-purchases-list", "dom_label" => "Compras registradas", "dom_route" => "purchases.index", "description" => "Consulta compras, recepción y estado de pago.", "dom_icon" => "fg-submodule-purchases-list"],
                ["id" => 93, "section_id" => 9, "menu_group_id" => 25, "order" => 1, "slug" => "sc_purchases-receipts", "name" => "purchases-receipts", "dom_id" => "menu-purchases-receipts", "dom_label" => "Ingresos pendientes", "dom_route" => "purchases.receipts.index", "description" => "Registra ingresos parciales o totales de compras pendientes y actualiza inventario.", "dom_icon" => "fg-submodule-purchases-receipts"],
                ["id" => 94, "section_id" => 9, "menu_group_id" => 25, "order" => 2, "slug" => "sc_purchases-accounts-payable", "name" => "purchases-accounts-payable", "dom_id" => "menu-purchases-accounts-payable", "dom_label" => "Cuentas por pagar", "dom_route" => "accounts_payable.index", "description" => "Consulta saldos, vencimientos y cronogramas de compras a crédito.", "dom_icon" => "fg-submodule-purchases-accounts-payable"],
                ["id" => 91, "section_id" => 9, "menu_group_id" => 6, "order" => 1, "slug" => "sc_purchases-suppliers", "name" => "purchases-suppliers", "dom_id" => "menu-purchases-suppliers", "dom_label" => "Proveedores", "dom_route" => "suppliers.index", "description" => "Administra proveedores y sus datos comerciales.", "dom_icon" => "fg-submodule-purchases-suppliers"],
                ["id" => 102, "section_id" => 2, "menu_group_id" => 7, "order" => 3, "slug" => "sc_cash-movements", "name" => "cash-movements", "dom_id" => "menu-cash-movements", "dom_label" => "Movimientos", "dom_route" => "cash_movements.index", "description" => "Registra entradas, salidas y ajustes de dinero.", "dom_icon" => "fg-submodule-cash-movements"],
                ["id" => 103, "section_id" => 2, "menu_group_id" => 7, "order" => 4, "slug" => "sc_cash-summary", "name" => "cash-summary", "dom_id" => "menu-cash-summary", "dom_label" => "Resumen de caja", "dom_route" => "cash_summary.index", "description" => "Revisa importes esperados, contados y diferencias dentro de la ficha de cada caja.", "dom_icon" => "fg-submodule-cash-summary"],
                ["id" => 109, "section_id" => 2, "menu_group_id" => 7, "order" => 2, "slug" => "sc_misc-expenses", "name" => "misc-expenses", "dom_id" => "menu-misc-expenses", "dom_label" => "Gastos varios", "dom_route" => "misc_expenses.index", "description" => "Permite consultar y registrar gastos con caja o sin caja desde Movimientos.", "dom_icon" => "fg-submodule-misc-expenses"],
                ["id" => 106, "section_id" => 2, "menu_group_id" => 9, "order" => 1, "slug" => "sc_service-sessions", "name" => "service-sessions", "dom_id" => "menu-service-sessions", "dom_label" => "Servicios en curso", "dom_route" => "service_sessions.index", "description" => "Inicia, asigna y finaliza servicios.", "dom_icon" => "fg-submodule-service-sessions"],
                ["id" => 42, "section_id" => 2, "menu_group_id" => 11, "order" => 1, "slug" => "sc_customers-subscriptions", "name" => "customers-subscriptions", "dom_id" => "menu-customers-subscriptions", "dom_label" => "Membresías de clientes", "dom_route" => "tracking_subscriptions.index", "description" => "Controla vigencias, renovaciones y estados.", "dom_icon" => "fg-submodule-customers-subscriptions"],
                ["id" => 45, "section_id" => 2, "menu_group_id" => 11, "order" => 2, "slug" => "sc_customers-book_complaints", "name" => "customers-book-complaints", "dom_id" => "menu-customers-book-complaints", "dom_label" => "Libro de reclamaciones", "dom_route" => "book_complaints.index", "description" => "Atiende reclamos, quejas y sugerencias.", "dom_icon" => "fg-submodule-customers-book-complaints"],
                ["id" => 40, "section_id" => 2, "menu_group_id" => 11, "order" => 3, "slug" => "sc_customers", "name" => "customers", "dom_id" => "menu-customers", "dom_label" => "Clientes", "dom_route" => "customers.index", "description" => "Administra clientes y consulta su historial de ventas, membresías y asistencias. Revisa sus notificaciones y reintentos.", "dom_icon" => "fg-submodule-customers"],
                ["id" => 43, "section_id" => 2, "menu_group_id" => 9, "order" => 2, "slug" => "sc_customers-attendances", "name" => "customers-attendances", "dom_id" => "menu-customers-attendances", "dom_label" => "Asistencias de clientes", "dom_route" => "tracking_attendances.index", "description" => "Registra ingresos y salidas validados por la membresía vigente del cliente.", "dom_icon" => "fg-submodule-customers-attendances"],
                ["id" => 54, "section_id" => 6, "menu_group_id" => 15, "order" => 1, "slug" => "sc_inventory-stock", "name" => "inventory-stock", "dom_id" => "menu-inventory-stock", "dom_label" => "Control de stock", "dom_route" => "stocks_management.stock.index", "description" => "Consulta existencias, mínimos y alertas.", "dom_icon" => "fg-submodule-inventory-stock"],
                ["id" => 57, "section_id" => 6, "menu_group_id" => 15, "order" => 2, "slug" => "sc_inventory-transfers", "name" => "inventory-transfers", "dom_id" => "menu-inventory-transfers", "dom_label" => "Traslados", "dom_route" => "stocks_management.transfers.index", "description" => "Registra traslados entre almacenes.", "dom_icon" => "fg-submodule-inventory-transfers"],
                ["id" => 107, "section_id" => 6, "menu_group_id" => 15, "order" => 3, "slug" => "sc_inventory-guides", "name" => "inventory-guides", "dom_id" => "menu-inventory-guides", "dom_label" => "Guías", "dom_route" => "stocks_management.guides.index", "description" => "Consulta guías numeradas de entrada y salida.", "dom_icon" => "fg-submodule-inventory-guides"],
                ["id" => 56, "section_id" => 6, "menu_group_id" => 15, "order" => 4, "slug" => "sc_inventory-kardex", "name" => "inventory-kardex", "dom_id" => "menu-inventory-kardex", "dom_label" => "Kardex", "dom_route" => "stocks_management.kardex.index", "description" => "Consulta la trazabilidad de movimientos y saldos.", "dom_icon" => "fg-submodule-inventory-kardex"],
                ["id" => 58, "section_id" => 6, "menu_group_id" => 15, "order" => 5, "slug" => "sc_inventory-valued", "name" => "inventory-valued", "dom_id" => "menu-inventory-valued", "dom_label" => "Kardex valorizado", "dom_route" => "stocks_management.valued.index", "description" => "Consulta costos y saldos valorizados.", "dom_icon" => "fg-submodule-inventory-valued"],
                ["id" => 59, "section_id" => 6, "menu_group_id" => 13, "order" => 1, "slug" => "sc_items-recipes", "name" => "items-recipes", "dom_id" => "menu-items-recipes", "dom_label" => "Recetas y platillos", "dom_route" => "recipes.index", "description" => "Configura recetas, platillos, toppings e insumos.", "dom_icon" => "fg-submodule-items-recipes"],
                ["id" => 50, "section_id" => 6, "menu_group_id" => 13, "order" => 2, "slug" => "sc_items-products", "name" => "items-products", "dom_id" => "menu-items-products", "dom_label" => "Productos", "dom_route" => "products.index", "description" => "Administra productos, precios y disponibilidad.", "dom_icon" => "fg-submodule-items-products"],
                ["id" => 51, "section_id" => 6, "menu_group_id" => 13, "order" => 3, "slug" => "sc_items-services", "name" => "items-services", "dom_id" => "menu-items-services", "dom_label" => "Servicios", "dom_route" => "services.index", "description" => "Configura los servicios ofrecidos.", "dom_icon" => "fg-submodule-items-services"],
                ["id" => 52, "section_id" => 6, "menu_group_id" => 13, "order" => 4, "slug" => "sc_items-subscriptions", "name" => "items-subscriptions", "dom_id" => "menu-items-subscriptions", "dom_label" => "Planes de membresía", "dom_route" => "subscriptions.index", "description" => "Define planes, duración y precio.", "dom_icon" => "fg-submodule-items-subscriptions"],
                ["id" => 53, "section_id" => 6, "menu_group_id" => 28, "order" => 1, "slug" => "sc_items-categories", "name" => "items-categories", "dom_id" => "menu-items-categories", "dom_label" => "Categorías", "dom_route" => "categories.index", "description" => "Organiza la oferta mediante categorías.", "dom_icon" => "fg-submodule-items-categories"],
                ["id" => 55, "section_id" => 6, "menu_group_id" => 28, "order" => 2, "slug" => "sc_items-brands", "name" => "items-brands", "dom_id" => "menu-items-brands", "dom_label" => "Marcas", "dom_route" => "brands.index", "description" => "Administra las marcas del catálogo.", "dom_icon" => "fg-submodule-items-brands"],
                ["id" => 71, "section_id" => 7, "menu_group_id" => 21, "order" => 1, "slug" => "sc_configuration-users", "name" => "configuration-users", "dom_id" => "menu-configuration-users", "dom_label" => "Colaboradores", "dom_route" => "users.index", "description" => "Administra colaboradores internos.", "dom_icon" => "fg-submodule-configuration-users"],
                ["id" => 60, "section_id" => 7, "menu_group_id" => 21, "order" => 2, "slug" => "sc_configuration-branches", "name" => "configuration-branches", "dom_id" => "menu-configuration-branches", "dom_label" => "Sucursales", "dom_route" => "branches.index", "description" => "Administra sedes y datos de contacto.", "dom_icon" => "fg-submodule-configuration-branches"],
                ["id" => 70, "section_id" => 7, "menu_group_id" => 21, "order" => 3, "slug" => "sc_configuration-my-company", "name" => "configuration-my-company", "dom_id" => "menu-configuration-my-company", "dom_label" => "Mi empresa", "dom_route" => "companies.index", "description" => "Actualiza la identidad y datos de la empresa.", "dom_icon" => "fg-submodule-configuration-my-company"],
                ["id" => 72, "section_id" => 7, "menu_group_id" => 34, "order" => 1, "slug" => "sc_configuration-roles", "name" => "configuration-roles", "dom_id" => "menu-configuration-roles", "dom_label" => "Perfiles de acceso", "dom_route" => "roles.index", "description" => "Define perfiles, permisos y módulos.", "dom_icon" => "fg-submodule-configuration-roles"],
                ["id" => 73, "section_id" => 7, "menu_group_id" => 34, "order" => 2, "slug" => "sc_configuration-master-data", "name" => "configuration-master-data", "dom_id" => "menu-configuration-master-data", "dom_label" => "Maestros internos", "dom_route" => "master_data.index", "description" => "Administra tributos, pagos y maestros internos.", "dom_icon" => "fg-submodule-configuration-master-data"],
                ["id" => 63, "section_id" => 7, "menu_group_id" => 34, "order" => 3, "slug" => "sc_configuration-biometric-devices", "name" => "configuration-biometric-devices", "dom_id" => "menu-configuration-biometric-devices", "dom_label" => "Dispositivos biométricos", "dom_route" => "biometric_devices.index", "description" => "Configura dispositivos de control biométrico.", "dom_icon" => "fg-submodule-configuration-biometric-devices"],
                ["id" => 10, "section_id" => 1, "menu_group_id" => null, "order" => 2, "slug" => "sc_home", "name" => "home", "dom_id" => "menu-home", "dom_label" => "Mis favoritos", "dom_route" => "favorites.index", "description" => "Organiza tus accesos favoritos.", "dom_icon" => "fg-submodule-home"],
                ["id" => 80, "section_id" => 7, "menu_group_id" => 24, "order" => 4, "slug" => "sc_reports", "name" => "reports", "dom_id" => "menu-reports", "dom_label" => "Reportes", "dom_route" => "reports.index", "description" => "Genera reportes para análisis operativo.", "dom_icon" => "fg-submodule-reports"],
            ],
        ];

    }

}
