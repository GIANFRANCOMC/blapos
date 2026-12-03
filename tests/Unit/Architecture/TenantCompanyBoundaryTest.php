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

            if($file->getFilename() === "2026_12_02_000005_merge_customer_history_navigation.php") {
                // User-authorized catalog consolidation; operational tables remain outside this one exception.
                preg_match_all('/DB::table\("([a-z_]+)"\)/', $content, $tables);
                $allowed = ["sub_sections", "menu_groups", "companies_sub_sections", "role_sub_sections", "user_preferences", "user_navigation_metrics"];
                $this->assertNotEmpty($tables[1]);
                $this->assertSame([], array_values(array_diff($tables[1], $allowed)));
                $this->assertStringContainsString("INSERT INTO user_navigation_metrics", $content);
                $this->assertStringContainsString("private const CUSTOMERS = 40", $content);
                $this->assertStringContainsString("private const RETIRED_HISTORY = 41", $content);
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
