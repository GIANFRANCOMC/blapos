<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\{TestCase};

final class TenantCompanyBoundaryTest extends TestCase {

    private const BACKEND_COMPANY_ID_USAGE = [
        "app/Http/Requests/System/Customers/Customers/CustomerHistoryRequest.php" => 1,
        "app/Http/Requests/System/Customers/Customers/CustomerNotificationRequest.php" => 1,
        "app/Http/Requests/System/Customers/Customers/CustomerRelatedRequest.php" => 1,
        "app/Http/Requests/System/Finance/CashRegisterContextRequest.php" => 1,
        "app/Http/Requests/System/Finance/CashWorkspaceRequest.php" => 1,
        "app/Http/Requests/System/Organizations/Branches/BranchRestaurantLayoutRequest.php" => 1,
        "app/Models/Guest/Branch.php" => 2,
        "app/Models/Guest/Company.php" => 1,
        "app/Models/Guest/CompanySocialMedia.php" => 2,
        "app/Models/System/Organizations/Branch.php" => 2,
        "app/Models/System/Organizations/Company.php" => 4,
        "app/Models/System/Organizations/CompanySetting.php" => 2,
        "app/Models/System/Organizations/CompanySocialMedia.php" => 2,
        "app/Models/System/Organizations/CompanySubSection.php" => 2,
        "app/Services/System/Database/SystemCatalogSyncService.php" => 2,
        "app/Services/System/Essentials/UserNavigationService.php" => 1,
        "app/Services/System/Organizations/Branches/BranchService.php" => 1,
        "app/Services/System/Organizations/Companies/CompanyProvisioningService.php" => 3,
        "app/Services/System/Organizations/Companies/CompanySectionService.php" => 5,
        "app/Services/System/Organizations/Companies/CompanyService.php" => 2,
        "app/Services/System/Organizations/Companies/CompanySettingService.php" => 1,
        "app/Services/System/Organizations/Roles/RolePermissionService.php" => 2,
        "app/Services/System/Tenancy/PlatformTenantService.php" => 3,
    ];

    private const STRUCTURAL_COMPANY_TABLES = [
        "branches",
        "companies_sub_sections",
        "company_settings",
        "company_socials_media",
    ];

    public function test_only_structural_tenant_tables_define_company_id(): void {

        $tables = [];

        foreach($this->phpFiles(database_path("migrations")) as $file) {

            if(str_contains($file->getPathname(), DIRECTORY_SEPARATOR."landlord".DIRECTORY_SEPARATOR)) {

                continue;

            }

            $content = file_get_contents($file->getPathname());

            $blocks = preg_split("/(?=Schema::create\\(\")/", $content) ?: [];

            foreach($blocks as $block) {

                if(!str_contains($block, "\$table->unsignedBigInteger(\"company_id\")")) {

                    continue;

                }

                if(preg_match("/Schema::create\\(\"([^\"]+)\"/", $block, $matches) === 1) {

                    $tables[] = $matches[1];

                }

            }

        }

        sort($tables);

        $this->assertSame(self::STRUCTURAL_COMPANY_TABLES, array_values(array_unique($tables)));

    }

    public function test_landlord_registry_does_not_duplicate_the_tenant_company_id(): void {

        foreach($this->phpFiles(database_path("migrations/landlord")) as $file) {

            $this->assertStringNotContainsString(
                "\"company_id\"",
                file_get_contents($file->getPathname()),
                $file->getPathname()
            );

        }

    }

    public function test_legacy_company_scoping_primitives_do_not_return(): void {

        $legacyPatterns = [
            "BelongsToCompany",
            "UniqueInCompany",
            "->forCompany(",
            "findByIdAndCompany",
            "findByIpAndCompany",
        ];

        foreach($this->phpFiles(app_path()) as $file) {

            $content = file_get_contents($file->getPathname());

            foreach($legacyPatterns as $pattern) {

                $this->assertStringNotContainsString($pattern, $content, $file->getPathname());

            }

        }

    }

    public function test_tenant_commands_do_not_accept_a_company_selector(): void {

        foreach($this->phpFiles(app_path("Console/Commands")) as $file) {

            $this->assertStringNotContainsString(
                "{--company=",
                file_get_contents($file->getPathname()),
                $file->getPathname()
            );

        }

    }

    public function test_backend_methods_do_not_accept_a_company_selector(): void {

        $paths = [app_path(), database_path("migrations")];

        foreach($paths as $path) {

            foreach($this->phpFiles($path) as $file) {

                $relativePath = $this->relativePath($file->getPathname());
                $content = file_get_contents($file->getPathname());
                preg_match_all(
                    "/(?:public|protected|private)\\s+(?:static\\s+)?function\\s+\\w+\\s*\\((.*?)\\)\\s*(?::[^\\{]+)?\\{/s",
                    $content,
                    $matches
                );

                foreach($matches[1] as $parameters) {

                    $this->assertStringNotContainsString(
                        "\$companyId",
                        $parameters,
                        "El método {$relativePath} no debe recibir el selector redundante de empresa."
                    );

                }

            }

        }

    }

    public function test_tenant_migrations_do_not_seed_runtime_reference_data(): void {

        foreach($this->phpFiles(database_path("migrations")) as $file) {

            if(str_contains($file->getPathname(), DIRECTORY_SEPARATOR."landlord".DIRECTORY_SEPARATOR)) {

                continue;

            }

            $content = file_get_contents($file->getPathname());

            if($file->getFilename() === "2026_12_08_000001_reorganize_people_navigation.php") {
                // Reorder existing menu metadata and retire the former group when empty.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["menu_groups", "sub_sections", "sub_sections", "companies_sub_sections", "menu_groups", "menu_groups"], $tables[1]);

                preg_match_all('/->update\(\[([^\[\]]*)\]\)/s', $content, $updates);
                $updatedColumns = array_map(static function(string $fields): array {
                    preg_match_all('/"([a-z_]+)"\s*=>/', $fields, $columns);
                    return $columns[1];
                }, $updates[1]);
                $this->assertSame([
                    ["menu_group_id", "order", "updated_at"],
                    ["sub_section_order", "updated_at"],
                    ["name", "updated_at"],
                    ["status", "updated_at"],
                ], $updatedColumns);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|insertGetId|insertOrIgnore|insertUsing|updateOrInsert|delete|truncate|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_05_000004_enable_system_modules.php") {
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["companies", "companies", "sub_sections", "sub_sections", "companies_sub_sections", "companies_sub_sections"], $tables[1]);
                $this->assertStringContainsString('->where("sub_sections.status", "active")', $content);
                $this->assertStringContainsString('["company_id", "sub_section_id"], ["status", "updated_at"]', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_05_000003_move_customers_to_end_of_management_group.php") {
                // Reorder the customer group and its projection within the current tenant.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["menu_groups", "sub_sections", "sub_sections", "companies_sub_sections"], $tables[1]);
                $this->assertStringContainsString('private const MANAGEMENT_GROUP = 11;', $content);
                $this->assertStringContainsString('NavigationOrder::item((int) $group->order, $order)', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_05_000002_group_roles_and_master_data_navigation.php") {
                // Group existing pages without granting access or seeding records.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["sub_sections", "menu_groups", "sub_sections", "companies_sub_sections", "menu_groups"], $tables[1]);
                $this->assertStringContainsString('72 => ["sc_configuration-roles", "roles.index", 1]', $content);
                $this->assertStringContainsString('73 => ["sc_configuration-master-data", "master_data.index", 2]', $content);
                $this->assertStringContainsString('NavigationOrder::item((int) $group->order, $order)', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_04_000011_reorder_cash_before_customer_management.php") {
                // Only reorder existing navigation and its projection; never change access or business data.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["menu_groups", "sub_sections", "menu_groups", "companies_sub_sections"], $tables[1]);
                $this->assertStringContainsString('[7 => "cash_operation", 11 => "customer_management"]', $content);
                $this->assertStringContainsString('NavigationOrder::item($changed[(int) $item->menu_group_id], (int) $item->order)', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_04_000010_move_points_of_sale_to_operations.php") {
                // Authorized POS relocation keeps identities and all permission and preference tables intact.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], ["menu_groups", "sections", "sub_sections", "menu_categories", "companies_sub_sections"])));
                $this->assertStringContainsString("private const POS_GROUP = 2", $content);
                $this->assertStringContainsString('[32 => ["sc_sales-pos", "sales.pos"], 105 => ["sc_restaurant-pos", "restaurant_pos.index"]]', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_03_000005_add_role_module_action_limits.php") {
                // Read-only guard before dropping security constraints; never seed or rewrite roles.
                $this->assertSame(1, substr_count($content, 'DB::table("roles")'));
                $this->assertStringContainsString('DB::table("roles")->useWritePdo()->whereNotNull("module_action_limits")->whereRaw("JSON_LENGTH(module_action_limits) > 0")->exists()', $content);
                $this->assertLessThan(strpos($content, '$table->dropColumn("module_action_limits")'), strpos($content, 'DB::table("roles")'));
                $this->assertSame(2, substr_count($content, 'Schema::table("roles"'));
                $this->assertDoesNotMatchRegularExpression('/\bDB::(?:statement|unprepared|insert|update|delete|affectingStatement)\s*\(|->(?:insert|update|delete|upsert|insertOrIgnore)\s*\(/', $content);

                continue;
            }

            if($file->getFilename() === "2026_12_03_000003_link_customer_complaints.php") {
                // Authorized stable historical association, limited to this exact backfill.
                preg_match_all("/DB::statement\\(<<<'SQL'\\R(.*?)\\RSQL\\);/s", $content, $backfill);
                $this->assertCount(1, $backfill[1]);
                $expected = "UPDATE book_complaints AS complaint INNER JOIN ( SELECT customer.identity_document_type_id, BINARY customer.document_number AS document_key, MIN(customer.id) AS customer_id FROM customers AS customer INNER JOIN identity_document_types AS document_type ON document_type.id = customer.identity_document_type_id WHERE TRIM(customer.document_number) <> '' AND NOT (document_type.code = 'doc.trib.no.dom.sin.ruc' AND BINARY customer.document_number = BINARY '999999999') GROUP BY customer.identity_document_type_id, BINARY customer.document_number HAVING COUNT(*) = 1 ) AS matched ON matched.identity_document_type_id = complaint.identity_document_type_id AND matched.document_key = BINARY complaint.document_number SET complaint.customer_id = matched.customer_id WHERE complaint.customer_id IS NULL";
                $this->assertSame($expected, preg_replace('/\s+/', ' ', trim($backfill[1][0])));
                $this->assertSame(1, substr_count($content, "DB::statement("));
                $this->assertDoesNotMatchRegularExpression('/\bDB::(?:table|insert|update|delete|unprepared|affectingStatement)\s*\(/', $content);

                continue;
            }

            if($file->getFilename() === "2026_12_03_000004_merge_cash_navigation.php") {
                // Explicitly requested relocation of menu metadata; never cash transactions or grants.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], ["sections", "menu_groups", "sub_sections", "menu_categories", "companies_sub_sections"])));
                $this->assertStringContainsString("private const OPERATIONS = 2", $content);
                $this->assertStringContainsString("private const CASH = 10", $content);
                $this->assertStringContainsString('->where("slug", "sc_cash")->delete()', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement)|Schema::)/', $content);

                continue;
            }

            $catalogConsolidations = [
                "2026_12_02_000005_merge_customer_history_navigation.php" => ["RETIRED_HISTORY", 41],
                "2026_12_03_000002_merge_customer_notifications_navigation.php" => ["RETIRED_NOTIFICATIONS", 44],
            ];
            if($file->getFilename() === "2026_12_04_000009_move_cash_register_configuration_to_branches.php") {
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["sub_sections", "sub_sections"], $tables[1]);
                $this->assertSame(2, substr_count($content, '->where("id", 100)'));
                $this->assertStringContainsString('->update(["name" => "cash-management", "dom_label" => "Gestión de cajas", "updated_at" => now()])', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_04_000008_integrate_expenses_into_cash_movements_navigation.php") {
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertSame(["sub_sections", "sub_sections"], $tables[1]);
                $this->assertStringContainsString('100 => ["sc_cash-registers", "cash_registers.index"', $content);
                $this->assertStringContainsString('109 => ["sc_misc-expenses", "misc_expenses.index"', $content);
                $this->assertSame(1, substr_count($content, '->update(["description" => $description, "updated_at" => now()])'));
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)|->(?:insert|delete|upsert)\s*\(/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_03_000007_consolidate_cash_and_expenses_navigation.php") {
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], ["menu_groups", "sub_sections", "companies_sub_sections"])));
                $this->assertStringContainsString("private const TARGET_GROUP = 7", $content);
                $this->assertStringContainsString("private const SOURCE_GROUP = 8", $content);
                $this->assertStringContainsString('->where("slug", "financial_control")->delete()', $content);
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:statement|insert|update|delete|unprepared|affectingStatement|raw)|Schema::)/', $content);

                continue;
            }
            if($file->getFilename() === "2026_12_03_000006_merge_cash_session_history_navigation.php") {
                // Only the requested menu/permission consolidation; no financial DML or schema changes.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], ["sub_sections", "menu_groups", "companies_sub_sections", "role_sub_sections", "roles", "user_preferences", "user_navigation_metrics"])));
                $this->assertStringContainsString("private const REGISTERS = 100", $content);
                $this->assertStringContainsString("private const RETIRED_HISTORY = 101", $content);
                $this->assertStringContainsString('->where("slug", "sc_cash-sessions")->delete()', $content);
                $this->assertStringContainsString('"module_action_limits"', $content);
                preg_match_all('/DB::statement\("([^"]+)"/s', $content, $statements);
                $this->assertCount(1, $statements[1]);
                $this->assertSame("INSERT INTO user_navigation_metrics (user_id, sub_section_id, visit_count) SELECT legacy.user_id, ?, legacy.visit_count FROM user_navigation_metrics AS legacy WHERE legacy.sub_section_id = ? ON DUPLICATE KEY UPDATE visit_count = user_navigation_metrics.visit_count + VALUES(visit_count)", preg_replace('/\s+/', ' ', trim($statements[1][0])));
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:insert|update|delete|unprepared|affectingStatement)|Schema::)/', $content);

                continue;
            }
            if(isset($catalogConsolidations[$file->getFilename()])) {
                // Explicitly authorized catalog consolidations, never an allowance for operational DML.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $allowed = ["sub_sections", "menu_groups", "companies_sub_sections", "role_sub_sections", "user_preferences", "user_navigation_metrics"];
                if($file->getFilename() === "2026_12_03_000002_merge_customer_notifications_navigation.php") {
                    $allowed = [...$allowed, "sections", "menu_categories"];
                }
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], $allowed)));
                $this->assertStringContainsString("INSERT INTO user_navigation_metrics", $content);
                $this->assertStringContainsString("private const CUSTOMERS = 40", $content);
                [$constant, $identifier] = $catalogConsolidations[$file->getFilename()];
                $this->assertStringContainsString("private const {$constant} = {$identifier}", $content);
                preg_match_all('/DB::statement\("([^"]+)"/s', $content, $statements);
                $this->assertCount(1, $statements[1]);
                $this->assertSame("INSERT INTO user_navigation_metrics (user_id, sub_section_id, visit_count) SELECT legacy.user_id, ?, legacy.visit_count FROM user_navigation_metrics AS legacy WHERE legacy.sub_section_id = ? ON DUPLICATE KEY UPDATE visit_count = user_navigation_metrics.visit_count + VALUES(visit_count)", preg_replace('/\s+/', ' ', trim($statements[1][0])));
                $this->assertDoesNotMatchRegularExpression('/\b(?:DB::(?:insert|update|delete|unprepared)|Schema::)/', $content);

                continue;
            }

            $this->assertStringNotContainsString(
                "DB::table(",
                $content,
                "La migración {$this->relativePath($file->getPathname())} debe limitarse al esquema; los datos base pertenecen al aprovisionamiento."
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\bDB::(?:(?:insert|update|delete|affectingStatement)\s*\(|(?:statement|unprepared)\s*\(\s*["\']\s*(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE)\b)/i',
                $content,
                "La migración {$this->relativePath($file->getPathname())} contiene una escritura de datos."
            );

        }

    }

    public function test_provisioning_uses_the_root_context_and_batch_writes(): void {

        $content = file_get_contents(
            app_path("Services/System/Organizations/Companies/CompanyProvisioningService.php")
        );

        $this->assertStringContainsString(
            "public function createOrUpdate(array \$attributes): void",
            $content
        );

        $this->assertStringContainsString(
            "public function enable(bool \$enableModules = true): void",
            $content
        );

        $this->assertStringContainsString(
            "public function ensureAdminUser(string \$name, string \$email, string \$password): int",
            $content
        );

        $this->assertStringContainsString("TenantCompanyContext::class", $content);
        $this->assertGreaterThanOrEqual(
            8,
            substr_count($content, "->upsert(") + substr_count($content, "->insertOrIgnore(")
        );

    }

    public function test_catalog_and_inventory_projections_use_batch_writes(): void {

        $catalogSync = file_get_contents(
            app_path("Services/System/Database/SystemCatalogSyncService.php")
        );

        $categoryItems = file_get_contents(
            app_path("Services/System/Catalogs/Categories/CategoryItemService.php")
        );

        $warehouseInventory = file_get_contents(
            app_path("Services/System/Warehouses/Warehouses/WarehouseItemService.php")
        );

        $this->assertStringContainsString('DB::table("companies_sub_sections")->insertOrIgnore($companyModules)', $catalogSync);
        $this->assertStringContainsString('DB::table("role_sub_sections")->insertOrIgnore($roleModules)', $catalogSync);
        $this->assertMatchesRegularExpression(
            '/DB::table\("companies_sub_sections"\)->upsert\(\s*\$reordered,\s*\["company_id", "sub_section_id"\],\s*\["section_order", "sub_section_order"\]\s*\)/',
            $catalogSync
        );
        $this->assertStringNotContainsString("->updateOrInsert(", $catalogSync);


        $this->assertStringContainsString("->upsert(", $categoryItems);
        $this->assertStringNotContainsString("::updateOrInsert(", $categoryItems);

        $this->assertStringContainsString("->upsert(", $warehouseInventory);
        $this->assertStringContainsString("->insertOrIgnore(", $warehouseInventory);
        $this->assertStringContainsString("->chunkById(", $warehouseInventory);
        $this->assertStringNotContainsString("::firstOrNew(", $warehouseInventory);
        $this->assertStringNotContainsString("::firstOrCreate(", $warehouseInventory);

    }

    public function test_backend_company_id_usage_is_limited_to_structural_files(): void {

        $usage = [];

        foreach($this->phpFiles(app_path()) as $file) {

            $content = file_get_contents($file->getPathname());

            if(str_contains($content, "company_id")) {

                $usage[$this->relativePath($file->getPathname())] = substr_count($content, "company_id");

            }

        }

        ksort($usage);

        $this->assertSame(self::BACKEND_COMPANY_ID_USAGE, $usage);
        $this->assertStringContainsString('"company_id" => ["prohibited"]', file_get_contents(app_path("Http/Requests/System/Customers/Customers/CustomerHistoryRequest.php")));
        $this->assertStringContainsString('"company_id" => ["prohibited"]', file_get_contents(app_path("Http/Requests/System/Customers/Customers/CustomerNotificationRequest.php")));
        $this->assertStringContainsString('"company_id" => ["prohibited"]', file_get_contents(app_path("Http/Requests/System/Customers/Customers/CustomerRelatedRequest.php")));

    }

    public function test_frontend_does_not_receive_a_company_selector(): void {

        foreach($this->filesWithExtensions(resource_path(), ["js", "php", "ts", "vue"]) as $file) {

            $content = file_get_contents($file->getPathname());

            $this->assertStringNotContainsString("company_id", $content, $file->getPathname());
            $this->assertStringNotContainsString("companyId", $content, $file->getPathname());

        }

    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function phpFiles(string $path): iterable {

        yield from $this->filesWithExtensions($path, ["php"]);

    }

    /**
     * @param  array<string>  $extensions
     * @return iterable<SplFileInfo>
     */
    private function filesWithExtensions(string $path, array $extensions): iterable {

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach($files as $file) {

            if($file instanceof SplFileInfo
                && $file->isFile()
                && in_array(strtolower($file->getExtension()), $extensions, true)) {

                yield $file;

            }

        }

    }

    private function relativePath(string $path): string {

        $relativePath = str_replace(base_path().DIRECTORY_SEPARATOR, "", $path);

        return str_replace(DIRECTORY_SEPARATOR, "/", $relativePath);

    }

}
