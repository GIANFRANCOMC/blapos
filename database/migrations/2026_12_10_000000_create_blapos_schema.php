<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {

    public function up(): void {
        if($this->isLandlord()) {
            $this->createLandlordSchema();
            return;
        }

        $this->createTenantSchema();
    }

    public function down(): void {
        if($this->isLandlord()) {
            $this->dropLandlordSchema();
            return;
        }

        $this->dropTenantSchema();
    }

    private function isLandlord(): bool {
        return DB::getDefaultConnection() === config("tenancy.landlord_connection", "landlord");
    }

    private function createLandlordSchema(): void {

        Schema::create("platform_users", function(Blueprint $table): void {

            $table->id();
            $table->string("name", 150);
            $table->string("email", 190)->unique();
            $table->string("password");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->unsignedInteger("session_version")->default(1);
            $table->timestamp("last_login_at")->nullable();
            $table->string("last_login_ip", 45)->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->timestamp("updated_at")->nullable();

        });

        Schema::create("tenant_databases", function(Blueprint $table): void {

            $table->id();
            $table->uuid("public_id")->unique();
            $table->string("slug", 120)->unique();
            $table->string("database_name", 180)->unique();
            $table->enum("status", [
                "provisioning",
                "active",
                "inactive",
                "suspended",
                "provisioning_failed",
                "maintenance",
            ])->default("provisioning");

            $table->text("status_reason")->nullable();
            $table->timestamp("status_changed_at")->nullable();
            $table->timestamp("last_resolved_at")->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->index(["status", "slug"], "tenant_databases_status_slug_index");
            $table->index(["status", "status_changed_at"], "tenant_databases_status_changed_index");

        });

        Schema::create("tenant_domains", function(Blueprint $table): void {

            $table->id();
            $table->unsignedBigInteger("tenant_database_id");
            $table->string("domain", 255)->unique();
            $table->enum("type", ["subdomain"])->default("subdomain");
            $table->boolean("is_primary")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("tenant_database_id")->references("id")->on("tenant_databases")->onDelete("cascade");
            $table->index(["tenant_database_id", "status", "is_primary"], "tenant_domains_tenant_status_index");

        });

        Schema::create("tenant_audit_logs", function(Blueprint $table): void {

            $table->id();
            $table->unsignedBigInteger("tenant_database_id")->nullable();
            $table->string("action", 80);
            $table->enum("result", ["success", "failure", "blocked"])->default("success");
            $table->string("host", 255)->nullable();
            $table->string("ip_address", 45)->nullable();
            $table->string("actor", 150)->nullable();
            $table->json("context")->nullable();
            $table->timestamp("occurred_at")->useCurrent();

            $table->foreign("tenant_database_id")->references("id")->on("tenant_databases")->nullOnDelete();
            $table->index(["tenant_database_id", "occurred_at"], "tenant_audit_logs_timeline_index");
            $table->index(["action", "result", "occurred_at"], "tenant_audit_logs_action_index");

        });

        Schema::create("tenant_announcements", function(Blueprint $table): void {

            $table->id();
            $table->unsignedBigInteger("tenant_database_id")->nullable();
            $table->string("title", 180);
            $table->text("message");
            $table->enum("severity", ["info", "success", "warning", "danger"])->default("info");
            $table->timestamp("starts_at")->nullable();
            $table->timestamp("ends_at")->nullable();
            $table->boolean("dismissible")->default(true);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->unsignedBigInteger("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->unsignedBigInteger("updated_by")->nullable();

            $table->foreign("tenant_database_id")->references("id")->on("tenant_databases")->cascadeOnDelete();
            $table->foreign("created_by")->references("id")->on("platform_users")->nullOnDelete();
            $table->foreign("updated_by")->references("id")->on("platform_users")->nullOnDelete();
            $table->index(["tenant_database_id", "status", "starts_at", "ends_at"], "tenant_announcements_visibility_index");

        });

        Schema::create("platform_settings", function(Blueprint $table): void {

            $table->id();
            $table->string("key", 100)->unique();
            $table->string("value", 255);
            $table->string("description", 255)->nullable();
            $table->timestamps();

        });

        $this->createHttpExceptions();

        Schema::create("http_error_exports", function(Blueprint $table): void {

            $table->uuid("id")->primary();
            $table->unsignedBigInteger("actor_id");
            $table->unsignedInteger("session_version");
            $table->uuid("tenant_uuid")->nullable();
            $table->json("filters");
            $table->json("context");
            $table->char("source_fingerprint", 64);
            $table->unsignedBigInteger("snapshot_id");
            $table->dateTime("last_occurred_at", 6)->nullable();
            $table->unsignedBigInteger("last_id")->nullable();
            $table->unsignedBigInteger("rows")->default(0);
            $table->unsignedBigInteger("byte_offset")->default(0);
            $table->unsignedBigInteger("byte_limit");
            $table->unsignedBigInteger("reserved_bytes");
            $table->string("status", 16)->default("queued");
            $table->uuid("lease_id")->nullable();
            $table->dateTime("lease_until", 6)->nullable();
            $table->string("failure_code", 32)->nullable();
            $table->uuid("error_id")->nullable();
            $table->dateTime("created_at", 6);
            $table->dateTime("updated_at", 6);
            $table->dateTime("expires_at", 6);
            $table->index(["actor_id", "session_version", "status"], "http_error_exports_actor_idx");
            $table->index(["status", "lease_until", "created_at"], "http_error_exports_work_idx");
            $table->index(["expires_at", "id"], "http_error_exports_expiry_idx");

        });

    }

    private function createHttpExceptions(): void {

        Schema::create("http_exceptions", function(Blueprint $table): void {

            $table->id();
            // MySQL almacena estos UUID como binarios de longitud fija.
            $table->char("error_uuid", 16)->charset("binary")->collation("binary");
            $table->char("tenant_uuid", 16)->charset("binary")->collation("binary")->nullable();
            $table->dateTime("occurred_at", 6);
            $table->unsignedSmallInteger("status");
            $table->string("method", 16);
            $table->string("route_name", 160)->nullable();
            $table->string("route_template", 255)->nullable();
            $table->string("exception_class", 191)->nullable();
            $table->string("source_file", 255)->nullable();
            $table->unsignedInteger("source_line")->nullable();
            $table->unique("error_uuid", "http_exceptions_uuid_unique");
            $table->index(["occurred_at", "id"], "http_exceptions_retention_idx");
            $table->index(["status", "occurred_at", "id"], "http_exceptions_status_date_idx");

        });

    }

    private function dropLandlordSchema(): void {

        Schema::dropIfExists("http_error_exports");
        Schema::dropIfExists("http_exceptions");
        Schema::dropIfExists("platform_settings");
        Schema::dropIfExists("tenant_announcements");
        Schema::dropIfExists("tenant_audit_logs");
        Schema::dropIfExists("tenant_domains");
        Schema::dropIfExists("tenant_databases");
        Schema::dropIfExists("platform_users");

    }

    private function createTenantSchema(): void {
        $this->createFrameworkTables();
        $this->createIdentityAndNavigationTables();
        $this->createCompanyTables();
        $this->createCatalogTables();
        $this->createCustomerTables();
        $this->createWarehouseAndCashTables();
        $this->createInventoryTables();
        $this->createRecipeTables();
        $this->createAssetTables();
        $this->createBiometricTables();
        $this->createSalesTables();
        $this->createPurchaseTables();
        $this->createMembershipTables();
        $this->createStaffAttendanceTables();
        $this->createServiceOperationsTables();
        $this->createExpenseAndQuotationTables();
        $this->createLoyaltyTables();
        $this->createAccountSettlementTables();
        $this->createSaleDeliveryTables();
        $this->createSaleRefundTables();
        $this->createTenantLoggingAndExportTables();
    }

    private function dropTenantSchema(): void {
        Schema::table("sales_header", function(Blueprint $table): void {
            $table->dropForeign("sales_header_quotation_header_id_foreign");
        });

        Schema::dropIfExists("http_exceptions");
        Schema::dropIfExists("customer_exports");
        Schema::dropIfExists("external_api_request_logs");

        Schema::dropIfExists("sale_refund_payments");
        Schema::dropIfExists("sale_refunds");

        Schema::dropIfExists("sale_delivery_event_items");
        Schema::dropIfExists("sale_delivery_events");
        Schema::dropIfExists("sale_delivery_items");
        Schema::dropIfExists("sale_deliveries");

        Schema::dropIfExists("purchase_payable_payments");
        Schema::dropIfExists("purchase_payable_installments");
        Schema::dropIfExists("purchase_accounts_payable");
        Schema::dropIfExists("sale_receivable_payments");
        Schema::dropIfExists("sale_receivable_installments");
        Schema::dropIfExists("sale_accounts_receivable");

        Schema::dropIfExists("customer_point_movements");
        Schema::dropIfExists("customer_point_balances");
        Schema::dropIfExists("loyalty_point_rule_items");
        Schema::dropIfExists("loyalty_point_rules");

        Schema::dropIfExists("quotation_taxes");
        Schema::dropIfExists("quotation_items");
        Schema::dropIfExists("quotation_headers");
        Schema::dropIfExists("misc_expenses");
        Schema::dropIfExists("misc_expense_categories");

        Schema::dropIfExists("service_session_events");
        Schema::dropIfExists("service_session_pauses");
        Schema::dropIfExists("service_session_items");
        Schema::dropIfExists("service_sessions");
        Schema::dropIfExists("service_stations");
        Schema::dropIfExists("service_floor_areas");
        Schema::dropIfExists("service_floors");

        Schema::dropIfExists("user_attendance_corrections");
        Schema::dropIfExists("user_attendance_breaks");
        Schema::dropIfExists("user_work_schedules");
        Schema::dropIfExists("user_biometric_fingerprints");
        Schema::dropIfExists("user_attendances");

        Schema::dropIfExists("subscription_emails");
        Schema::dropIfExists("attendance_corrections");
        Schema::dropIfExists("attendances");
        Schema::dropIfExists("subscriptions");

        Schema::dropIfExists("purchase_return_items");
        Schema::dropIfExists("purchase_returns");
        Schema::dropIfExists("purchase_expenses");
        Schema::dropIfExists("purchase_payments");
        Schema::dropIfExists("purchase_taxes");
        Schema::dropIfExists("purchase_receipt_items");
        Schema::dropIfExists("purchase_receipts");
        Schema::dropIfExists("purchase_items");
        Schema::dropIfExists("purchase_headers");
        Schema::dropIfExists("supplier_bank_accounts");
        Schema::dropIfExists("supplier_contacts");
        Schema::dropIfExists("suppliers");

        Schema::dropIfExists("sale_payments");
        Schema::dropIfExists("sale_taxes");
        Schema::dropIfExists("sales_body");
        Schema::dropIfExists("series_correlative_movements");
        Schema::dropIfExists("sales_header");
        Schema::dropIfExists("sale_delivery_methods");

        Schema::dropIfExists("biometric_device_events");
        Schema::dropIfExists("customer_biometric_fingerprints");
        Schema::dropIfExists("biometric_devices");
        Schema::dropIfExists("biometric_device_models");
        Schema::dropIfExists("biometric_device_brands");

        Schema::dropIfExists("asset_assignment_logs");
        Schema::dropIfExists("asset_assignments");
        Schema::dropIfExists("branch_assets");
        Schema::dropIfExists("assets");
        Schema::dropIfExists("asset_categories");

        Schema::dropIfExists("recipe_waste_records");
        Schema::dropIfExists("recipe_dish_option_components");
        Schema::dropIfExists("recipe_dish_options");
        Schema::dropIfExists("recipe_topping_components");
        Schema::dropIfExists("recipe_dish_toppings");
        Schema::dropIfExists("recipe_toppings");
        Schema::dropIfExists("recipe_dish_components");
        Schema::dropIfExists("recipe_dishes");

        Schema::dropIfExists("cash_session_inventory_counts");
        Schema::dropIfExists("inventory_guide_items");
        Schema::dropIfExists("inventory_guides");
        Schema::dropIfExists("inventory_stock_alerts");
        Schema::dropIfExists("inventory_transfer_status_events");
        Schema::dropIfExists("inventory_transfer_operation_items");
        Schema::dropIfExists("inventory_transfer_operations");
        Schema::dropIfExists("inventory_transfer_items");
        Schema::dropIfExists("inventory_transfers");
        Schema::dropIfExists("inventory_movements");
        Schema::dropIfExists("warehouse_items");

        Schema::dropIfExists("cash_movements");
        Schema::dropIfExists("cash_session_payments");
        Schema::dropIfExists("cash_sessions");
        Schema::dropIfExists("user_warehouses");
        Schema::dropIfExists("user_cash_registers");
        Schema::dropIfExists("role_warehouses");
        Schema::dropIfExists("role_cash_registers");
        Schema::dropIfExists("role_branches");
        Schema::dropIfExists("cash_registers");
        Schema::dropIfExists("warehouses");

        Schema::dropIfExists("book_complaint_status_histories");
        Schema::dropIfExists("book_complaint_attachments");
        Schema::dropIfExists("book_complaints");
        Schema::dropIfExists("customers");

        Schema::dropIfExists("category_items");
        Schema::dropIfExists("categories");
        Schema::dropIfExists("items");
        Schema::dropIfExists("brands");
        Schema::dropIfExists("measurement_units");

        Schema::dropIfExists("series");
        Schema::dropIfExists("business_audit_logs");
        Schema::dropIfExists("user_branches");
        Schema::dropIfExists("branches");
        Schema::dropIfExists("company_socials_media");
        Schema::dropIfExists("payment_method_variants");
        Schema::dropIfExists("payment_methods");
        Schema::dropIfExists("taxes");
        Schema::dropIfExists("company_settings");

        Schema::dropIfExists("user_navigation_metrics");
        Schema::dropIfExists("user_preferences");
        Schema::dropIfExists("authentication_events");
        Schema::dropIfExists("users");
        Schema::dropIfExists("role_sub_sections");
        Schema::dropIfExists("roles");
        Schema::dropIfExists("companies_sub_sections");
        Schema::dropIfExists("sub_sections");
        Schema::dropIfExists("menu_groups");
        Schema::dropIfExists("sections");
        Schema::dropIfExists("menu_categories");
        Schema::dropIfExists("companies");
        Schema::dropIfExists("currencies");
        Schema::dropIfExists("document_types");
        Schema::dropIfExists("identity_document_types");

        Schema::dropIfExists("personal_access_tokens");
        Schema::dropIfExists("failed_jobs");
        Schema::dropIfExists("password_reset_tokens");
    }

    private function createFrameworkTables(): void {
        Schema::create("password_reset_tokens", function(Blueprint $table): void {
            $table->string("email", 255)->primary();
            $table->string("token", 255);
            $table->timestamp("created_at")->nullable();

        });

        Schema::create("failed_jobs", function(Blueprint $table): void {
            $table->id();
            $table->string("uuid", 255)->unique();
            $table->text("connection");
            $table->text("queue");
            $table->longText("payload");
            $table->longText("exception");
            $table->timestamp("failed_at")->useCurrent();

        });

        Schema::create("personal_access_tokens", function(Blueprint $table): void {
            $table->id();
            $table->morphs("tokenable");
            $table->string("name", 255);
            $table->string("token", 64)->unique();
            $table->text("abilities")->nullable();
            $table->timestamp("last_used_at")->nullable();
            $table->timestamp("expires_at")->nullable();
            $table->timestamps();

        });
    }

    private function createIdentityAndNavigationTables(): void {
        Schema::create("identity_document_types", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 255);
            $table->string("name", 255);
            $table->boolean("is_searchable")->default(true);
            $table->integer("min_length")->default(1);
            $table->integer("max_length")->default(50);

            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"]);

        });

        Schema::create("document_types", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 255);
            $table->string("name", 255);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"]);

        });

        Schema::create("currencies", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 255);
            $table->string("sign", 255);
            $table->string("singular_name", 255);
            $table->string("plural_name", 255);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"]);

        });

        Schema::create("companies", function(Blueprint $table): void {
            $table->id();
            $table->string("slug", 255)->unique();
            $table->string("internal_code", 255);
            $table->unsignedBigInteger("identity_document_type_id")->nullable();
            $table->string("document_number", 255);
            $table->string("legal_name", 255);
            $table->string("commercial_name", 255);
            $table->unsignedBigInteger("currency_id")->nullable();
            $table->string("tagline", 255)->nullable();
            $table->string("description", 500)->nullable();
            $table->string("address", 255)->nullable();
            $table->string("telephone", 255)->nullable();
            $table->string("email", 255)->nullable();
            $table->string("token_api_misc", 255)->nullable();
            $table->string("logotype", 255)->nullable();
            $table->string("combinationmark", 255)->nullable();
            $table->string("logomark", 255)->nullable();
            $table->string("login_image", 255)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("identity_document_type_id")->references("id")->on("identity_document_types")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();

        });

        Schema::create("menu_categories", function(Blueprint $table): void {
            $table->id();
            $table->string("slug", 100)->unique();
            $table->string("name", 100);
            $table->integer("order")->default(0);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();

        });

        Schema::create("sections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("menu_category_id")->nullable();
            $table->string("slug", 255);
            $table->string("name", 255);
            $table->integer("order")->nullable();
            $table->string("dom_id", 255)->default("");
            $table->string("dom_label", 255)->default("");
            $table->string("dom_icon", 255)->default("");
            $table->string("description", 120)->nullable();
            $table->boolean("has_sub_menu")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("menu_category_id")->references("id")->on("menu_categories")->nullOnDelete();

        });

        Schema::create("menu_groups", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("section_id");
            $table->string("slug", 100);
            $table->string("name", 100);
            $table->string("dom_icon", 255)->default("");
            $table->integer("order")->default(0);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();

            $table->foreign("section_id")->references("id")->on("sections")->cascadeOnDelete();
            $table->unique(["section_id", "slug"]);

        });

        Schema::create("sub_sections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("section_id");
            $table->unsignedBigInteger("menu_group_id")->nullable();
            $table->string("slug", 255);
            $table->string("name", 255);
            $table->string("description", 255)->nullable();
            $table->integer("order")->nullable();
            $table->string("dom_id", 255)->default("");
            $table->string("dom_label", 255)->default("");
            $table->string("dom_icon", 255)->default("");
            $table->string("dom_route", 255)->default("");
            $table->boolean("is_enabled_by_default")->default(true);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("section_id")->references("id")->on("sections")->onDelete("cascade");
            $table->foreign("menu_group_id")->references("id")->on("menu_groups")->nullOnDelete();
            $table->unique("slug", "sub_sections_slug_unique");
            $table->unique("dom_route", "sub_sections_dom_route_unique");

        });

        Schema::create("companies_sub_sections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("company_id");
            $table->unsignedBigInteger("sub_section_id");
            $table->integer("section_order")->nullable()->comment("Orden compuesto de categoría y sección");
            $table->integer("sub_section_order")->nullable()->comment("Orden compuesto de grupo y opción");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("company_id")->references("id")->on("companies")->onDelete("cascade");
            $table->foreign("sub_section_id")->references("id")->on("sub_sections")->onDelete("cascade");
            $table->unique(["company_id", "sub_section_id"], "companies_sub_sections_company_module_unique");
            $table->index(["company_id", "status", "section_order", "sub_section_order"], "companies_sub_sections_navigation_index");

        });

        Schema::create("roles", function(Blueprint $table): void {
            $table->id();
            $table->string("slug", 255);
            $table->string("name", 255);
            $table->boolean("is_full_access")->default(false);
            $table->json("module_action_limits")->nullable();
            $table->enum("branch_scope_mode", ["all", "restricted"])->default("all");
            $table->enum("cash_register_scope_mode", ["all", "restricted"])->default("all");
            $table->enum("warehouse_scope_mode", ["all", "restricted"])->default("all");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

        });

        Schema::create("role_sub_sections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("role_id");
            $table->unsignedBigInteger("sub_section_id");
            $table->json("actions")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("role_id")->references("id")->on("roles")->onDelete("cascade");
            $table->foreign("sub_section_id")->references("id")->on("sub_sections")->onDelete("cascade");
            $table->unique(["role_id", "sub_section_id"]);

        });

        Schema::create("users", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("role_id")->nullable();
            $table->enum("branch_scope_mode", ["inherit", "restricted"])->default("inherit");
            $table->enum("cash_register_scope_mode", ["inherit", "restricted"])->default("inherit");
            $table->enum("warehouse_scope_mode", ["inherit", "restricted"])->default("inherit");
            $table->unsignedBigInteger("identity_document_type_id");
            $table->string("document_number", 255);
            $table->string("name", 255);
            $table->string("email", 255);
            $table->timestamp("email_verified_at")->nullable();
            $table->string("password", 255);
            $table->rememberToken();
            $table->unsignedInteger("session_version")->default(1);
            $table->string("phone_number", 255)->nullable();
            $table->enum("gender", ["male", "female", "other"])->nullable();
            $table->date("birthdate")->nullable();
            $table->enum("status", ["active", "inactive", "blocked"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("role_id")->references("id")->on("roles")->onDelete("cascade");
            $table->foreign("identity_document_type_id")->references("id")->on("identity_document_types")->restrictOnDelete();
            $table->unique(["email"]);

        });

        Schema::create("authentication_events", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("tenant_slug", 120)->nullable();
            $table->string("event_type", 40);
            $table->enum("result", ["success", "failure", "blocked"]);
            $table->string("email", 255)->nullable();
            $table->string("ip_address", 45)->nullable();
            $table->string("user_agent", 500)->nullable();
            $table->string("session_hash", 64)->nullable();
            $table->string("reason", 500)->nullable();
            $table->timestamp("occurred_at")->useCurrent();

            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["occurred_at", "id"], "authentication_events_timeline_idx");
            $table->index(["user_id", "event_type", "occurred_at"], "authentication_events_user_type_idx");
            $table->index(["ip_address", "result", "occurred_at"], "authentication_events_ip_result_idx");

        });

        Schema::create("user_preferences", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->string("slug", 255);
            $table->text("value")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->unique(["user_id", "slug"], "user_preferences_user_slug_uq");
            $table->index(["user_id", "status"], "user_preferences_user_status_idx");

        });

        Schema::create("user_navigation_metrics", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("sub_section_id");
            $table->unsignedBigInteger("visit_count")->default(0);

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("sub_section_id")->references("id")->on("sub_sections")->onDelete("cascade");
            $table->unique(["user_id", "sub_section_id"], "user_navigation_route_unique");
            $table->index(["user_id", "visit_count"], "user_navigation_visits_index");

        });
    }

    private function createCompanyTables(): void {
        Schema::create("company_settings", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("company_id");
            $table->string("group", 255);
            $table->string("key", 255);
            $table->text("value")->nullable();
            $table->text("description")->nullable();
            $table->enum("value_type", ["string", "boolean", "integer", "decimal", "json"])->default("string");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("company_id")->references("id")->on("companies")->onDelete("cascade");
            $table->unique(["company_id", "group", "key"]);

        });

        Schema::create("taxes", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 30);
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("rate", 15, 3)->default(0);
            $table->enum("calculation_type", ["percentage", "fixed"])->default("percentage");
            $table->enum("operation_type", ["addition", "subtraction"])->default("addition");
            $table->unsignedInteger("min_apply_quantity")->nullable();
            $table->unsignedInteger("max_apply_quantity")->nullable();
            $table->enum("scope", ["sale", "purchase", "both"])->default("both");
            $table->boolean("is_required")->default(true);
            $table->boolean("is_default")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"], "taxes_code_uq");
            $table->index(["scope", "status", "name"], "taxes_scope_status_idx");

        });

        Schema::create("payment_methods", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 30);
            $table->string("name", 255);
            $table->string("category", 40)->default("other");
            $table->string("sunat_code", 10)->nullable();
            $table->string("image_path", 500)->nullable();
            $table->text("description")->nullable();
            $table->enum("scope", ["sale", "purchase", "both"])->default("both");
            $table->boolean("requires_reference")->default(false);
            $table->boolean("supports_variants")->default(false);
            $table->boolean("allows_partial_payment")->default(true);
            $table->boolean("is_default")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"], "payment_methods_code_uq");
            $table->index(["scope", "status", "name"], "payment_methods_scope_status_idx");

        });

        Schema::create("payment_method_variants", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("payment_method_id");
            $table->string("code", 40);
            $table->string("name", 150);
            $table->string("sunat_code", 10)->nullable();
            $table->string("image_path", 500)->nullable();
            $table->text("description")->nullable();
            $table->boolean("requires_reference")->default(true);
            $table->boolean("is_default")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->onDelete("cascade");
            $table->unique(["payment_method_id", "code"], "payment_method_variants_method_code_uq");
            $table->index(["payment_method_id", "status", "name"], "payment_method_variants_method_status_idx");

        });

        Schema::create("company_socials_media", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("company_id");
            $table->enum("type", ["web", "facebook", "instagram", "tiktok", "whatsapp", "other"])->default("other");
            $table->text("link");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("company_id")->references("id")->on("companies")->onDelete("cascade");

        });

        Schema::create("branches", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("company_id");
            $table->string("internal_code", 255);
            $table->string("name", 255);
            $table->string("address", 255)->nullable();
            $table->string("reference", 255)->nullable();
            $table->string("telephone", 255)->nullable();
            $table->string("email", 255)->nullable();
            $table->integer("capacity")->nullable();
            $table->text("map_url")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("deleted_at")->nullable();
            $table->integer("deleted_by")->nullable();

            $table->foreign("company_id")->references("id")->on("companies")->onDelete("cascade");
            $table->unique(["company_id", "internal_code"]);

        });

        Schema::create("user_branches", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("branch_id");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->unique(["user_id", "branch_id"]);
            $table->index(["user_id", "status"], "user_branches_access_idx");

        });

        Schema::create("business_audit_logs", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id")->nullable();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("module", 80);
            $table->string("action", 80);
            $table->string("auditable_type", 150)->nullable();
            $table->unsignedBigInteger("auditable_id")->nullable();
            $table->string("summary", 500);
            $table->json("before_data")->nullable();
            $table->json("after_data")->nullable();
            $table->json("context")->nullable();
            $table->string("ip_address", 45)->nullable();
            $table->string("user_agent", 500)->nullable();
            $table->timestamp("occurred_at")->useCurrent();

            $table->foreign("branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["occurred_at", "id"], "business_audit_timeline_idx");
            $table->index(["user_id", "occurred_at", "id"], "business_audit_user_timeline_idx");
            $table->index(["branch_id", "occurred_at", "id"], "business_audit_branch_timeline_idx");
            $table->index(["module", "action", "occurred_at"], "business_audit_module_action_idx");
            $table->index(["auditable_type", "auditable_id", "occurred_at"], "business_audit_record_idx");

        });

        Schema::create("series", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("document_type_id");
            $table->string("code", 255);
            $table->integer("number");
            $table->integer("init")->default(1);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("document_type_id")->references("id")->on("document_types")->onDelete("cascade");
            $table->unique(["branch_id", "document_type_id"], "series_branch_document_type_uq");

        });
    }

    private function createCatalogTables(): void {
        Schema::create("measurement_units", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 50)->unique();
            $table->string("singular_name", 100);
            $table->string("plural_name", 100);
            $table->string("abbreviation", 20);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();

        });

        Schema::create("brands", function(Blueprint $table): void {
            $table->id();
            $table->string("internal_code", 255);
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->string("website_url", 500)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["internal_code"], "brands_code_uq");
            $table->index(["status", "name"], "brands_status_name_idx");
            $table->json("image_urls")->nullable();

        });

        Schema::create("items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("brand_id")->nullable();
            $table->string("internal_code", 255);
            $table->string("barcode", 13)->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("price", 15, 3);
            $table->boolean("price_includes_tax")->default(true);
            $table->boolean("igv_exempt")->default(false);
            $table->decimal("min_price", 15, 3)->nullable();
            $table->decimal("max_price", 15, 3)->nullable();
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("measurement_unit_id")->nullable();
            $table->enum("type", ["product", "service", "subscription"])->default("product");
            $table->enum("duration_type", ["hour", "day", "today", "month", "year"])->nullable();
            $table->integer("duration_value")->nullable();
            $table->unsignedInteger("estimated_duration_minutes")->nullable();
            $table->boolean("capacity_control_enabled")->default(false);
            $table->unsignedInteger("capacity_limit")->nullable();
            $table->unsignedInteger("capacity_used")->default(0);
            $table->dateTime("expires_at")->nullable();
            $table->decimal("commission_rate", 6, 3)->nullable();
            $table->enum("commission_type", ["none", "percentage", "fixed"])->default("none");
            $table->decimal("commission_value", 15, 3)->default(0);
            $table->unsignedSmallInteger("attendance_limit_per_day")->nullable();
            $table->json("benefits")->nullable();
            $table->json("restrictions")->nullable();
            $table->boolean("see_my_web")->nullable()->default(true);
            $table->boolean("see_my_web_price")->nullable()->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("brand_id")->references("id")->on("brands")->nullOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->unique(["type", "internal_code"], "items_type_code_uq");
            $table->unique(["barcode"], "items_barcode_uq");
            $table->index(["status", "type", "name"], "items_status_type_name_idx");
            $table->index(["status", "expires_at"], "items_status_expiration_idx");
            $table->index(["brand_id", "status"], "items_brand_status_idx");
            $table->json("image_urls")->nullable();
            $table->foreign("measurement_unit_id")->references("id")->on("measurement_units")->restrictOnDelete();

        });

        Schema::create("categories", function(Blueprint $table): void {
            $table->id();
            $table->string("internal_code", 255);
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["internal_code"], "categories_code_uq");
            $table->index(["status", "name"], "categories_status_name_idx");
            $table->json("image_urls")->nullable();

        });

        Schema::create("category_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("category_id");
            $table->unsignedBigInteger("item_id");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("category_id")->references("id")->on("categories")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");
            $table->unique(["category_id", "item_id"], "category_items_category_item_uq");
            $table->index(["item_id", "status"], "category_items_item_status_idx");

        });
    }

    private function createCustomerTables(): void {
        Schema::create("customers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("identity_document_type_id");
            $table->string("document_number", 255);
            $table->string("name", 255);
            $table->string("email", 255)->nullable();
            $table->string("phone_number", 255)->nullable();
            $table->string("emergency_contact_name", 255)->nullable();
            $table->string("emergency_contact_phone", 50)->nullable();
            $table->text("medical_notes")->nullable();
            $table->enum("gender", ["male", "female", "other"])->nullable();
            $table->date("birthdate")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("identity_document_type_id")->references("id")->on("identity_document_types")->onDelete("cascade");
            $table->unique(
                ["identity_document_type_id", "document_number"],
                "customers_identity_document_unique"
            );

            $table->index(["status", "name"], "customers_operation_search_index");
            $table->index(["name", "id"], "customers_name_id_idx");
            $table->index(["name", "id", "email", "phone_number", "status"], "customers_contact_search_idx");
            $table->index(["name", "id", "document_number", "status"], "customers_document_search_idx");

        });

        Schema::create("book_complaints", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("customer_id")->nullable();
            $table->unsignedBigInteger("identity_document_type_id");
            $table->string("document_number", 255);
            $table->string("name", 255);
            $table->string("email", 255)->nullable();
            $table->string("phone_number", 255)->nullable();
            $table->enum("type", ["complaint", "claim", "suggestion"]);
            $table->text("description");
            $table->text("request")->nullable();
            $table->string("evidence", 255)->nullable();
            $table->text("admin_response")->nullable();
            $table->text("public_response")->nullable();
            $table->string("tracking_code", 64);
            $table->timestamp("responded_at")->nullable();
            $table->unsignedBigInteger("responded_by")->nullable();
            $table->string("submitted_ip", 45)->nullable();
            $table->text("submitted_user_agent")->nullable();
            $table->string("submitted_platform", 100)->nullable();
            $table->string("submitted_browser", 100)->nullable();
            $table->enum("status", ["pending", "in_progress", "resolved"])->default("pending");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("deleted_at")->nullable();
            $table->integer("deleted_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("identity_document_type_id")->references("id")->on("identity_document_types")->onDelete("cascade");
            $table->foreign("responded_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["tracking_code"]);
            $table->foreign("customer_id")->references("id")->on("customers")->nullOnDelete();
            $table->index(["customer_id", "id"], "book_complaints_customer_cursor_idx");
            $table->index(["customer_id", "branch_id", "id"], "book_complaints_customer_branch_cursor_idx");

        });

        Schema::create("book_complaint_attachments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("book_complaint_id");
            $table->string("file_name", 255);
            $table->string("file_path", 500);
            $table->string("mime_type", 100);
            $table->unsignedBigInteger("file_size")->default(0);
            $table->timestamp("created_at")->useCurrent()->nullable();

            $table->foreign("book_complaint_id")->references("id")->on("book_complaints")->onDelete("cascade");

        });

        Schema::create("book_complaint_status_histories", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("book_complaint_id");
            $table->unsignedBigInteger("changed_by")->nullable();
            $table->string("previous_status", 30)->nullable();
            $table->string("new_status", 30);
            $table->string("note", 500)->nullable();
            $table->timestamp("changed_at")->useCurrent();

            $table->foreign("book_complaint_id")->references("id")->on("book_complaints")->onDelete("cascade");
            $table->foreign("changed_by")->references("id")->on("users")->nullOnDelete();

        });
    }

    private function createWarehouseAndCashTables(): void {
        Schema::create("warehouses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->string("name", 255);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->unique(["branch_id", "name"], "warehouses_branch_name_uq");
            $table->index(["branch_id", "status", "name"], "warehouses_branch_status_idx");

        });

        Schema::create("cash_registers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->string("code", 30)->nullable();
            $table->string("name", 255);
            $table->boolean("is_main")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->unique(["branch_id", "name"], "cash_registers_branch_name_uq");
            $table->index(["branch_id", "status", "name"], "cash_registers_branch_status_idx");

        });

        Schema::create("role_branches", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("role_id");
            $table->unsignedBigInteger("branch_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();
            $table->integer("created_by")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("role_id")->references("id")->on("roles")->onDelete("cascade");
            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->unique(["role_id", "branch_id"]);
            $table->index(["role_id", "status"], "role_branches_access_idx");

        });

        Schema::create("role_cash_registers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("role_id");
            $table->unsignedBigInteger("cash_register_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();
            $table->integer("created_by")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("role_id")->references("id")->on("roles")->onDelete("cascade");
            $table->foreign("cash_register_id")->references("id")->on("cash_registers")->onDelete("cascade");
            $table->unique(["role_id", "cash_register_id"]);
            $table->index(["role_id", "status"], "role_cash_registers_access_idx");

        });

        Schema::create("role_warehouses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("role_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();
            $table->integer("created_by")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("role_id")->references("id")->on("roles")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->onDelete("cascade");
            $table->unique(["role_id", "warehouse_id"]);
            $table->index(["role_id", "status"], "role_warehouses_access_idx");

        });

        Schema::create("user_cash_registers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("cash_register_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();
            $table->integer("created_by")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("cash_register_id")->references("id")->on("cash_registers")->onDelete("cascade");
            $table->unique(["user_id", "cash_register_id"]);
            $table->index(["user_id", "status"], "user_cash_registers_access_idx");

        });

        Schema::create("user_warehouses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamps();
            $table->integer("created_by")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->onDelete("cascade");
            $table->unique(["user_id", "warehouse_id"]);
            $table->index(["user_id", "status"], "user_warehouses_access_idx");

        });

        Schema::create("cash_sessions", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("cash_register_id");
            $table->unsignedBigInteger("opened_by");
            $table->unsignedBigInteger("closed_by")->nullable();
            $table->timestamp("opened_at")->useCurrent();
            $table->timestamp("closed_at")->nullable();
            $table->decimal("opening_amount", 15, 3)->default(0);
            $table->decimal("expected_amount", 15, 3)->default(0);
            $table->decimal("counted_amount", 15, 3)->default(0);
            $table->decimal("difference_amount", 15, 3)->default(0);
            $table->text("observation")->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->string("search_observation_prefix", 512)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable()->virtualAs("LEFT(`observation`, 512)");
            $table->boolean("search_observation_is_long")->virtualAs("CASE WHEN CHAR_LENGTH(`observation`) > 512 THEN 1 ELSE 0 END");
            $table->boolean("search_observation_is_ascii")->virtualAs("CASE WHEN `observation` IS NULL OR LENGTH(`observation`) = CHAR_LENGTH(`observation`) THEN 1 ELSE 0 END");
            $table->string("search_observation_ascii", 512)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_observation_is_ascii` = 1 THEN LOWER(LEFT(`observation`, 512)) ELSE NULL END");
            $table->enum("status", ["open", "closed", "canceled"])->default("open");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("cash_register_id")->references("id")->on("cash_registers")->onDelete("cascade");
            $table->foreign("opened_by")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("closed_by")->references("id")->on("users")->nullOnDelete();
            $table->index(["opened_at", "id"], "cash_sessions_date_idx");
            $table->index(["cash_register_id", "opened_at", "id"], "cash_sessions_register_date_idx");
            $table->index(["cash_register_id", "status", "opened_at", "id"], "cash_sessions_register_open_idx");
            $table->index(["branch_id", "opened_at", "id"], "cash_sessions_branch_date_idx");
            $table->index(["status", "opened_at", "id"], "cash_sessions_status_date_idx");
            $table->rawIndex("status DESC, search_observation_is_ascii DESC, search_observation_is_long DESC, opened_at DESC, id DESC, branch_id DESC, cash_register_id DESC, opened_by DESC, closed_by DESC, search_observation_prefix DESC", "cash_sessions_text_page_idx");
            $table->rawIndex("status DESC, search_observation_is_ascii DESC, search_observation_is_long DESC, opened_at DESC, id DESC, branch_id DESC, cash_register_id DESC, opened_by DESC, closed_by DESC, search_observation_ascii DESC", "cash_sessions_ascii_page_idx");
            $table->rawIndex("opened_by DESC, status DESC, opened_at DESC, id DESC, branch_id DESC, cash_register_id DESC, closed_by DESC", "cash_sessions_opened_text_page_idx");
            $table->rawIndex("closed_by DESC, status DESC, opened_at DESC, id DESC, branch_id DESC, cash_register_id DESC, opened_by DESC", "cash_sessions_closed_text_page_idx");

        });

        Schema::create("cash_session_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("cash_session_id");
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->string("payment_method_name", 255);
            $table->decimal("expected_amount", 15, 3)->default(0);
            $table->decimal("counted_amount", 15, 3)->default(0);
            $table->decimal("difference_amount", 15, 3)->default(0);
            $table->text("note")->nullable();
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->onDelete("cascade");
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();

        });

        Schema::create("cash_movements", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("cash_session_id")->nullable();
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("user_id");
            $table->enum("movement_type", ["opening", "sale", "purchase", "expense", "income", "withdrawal", "adjustment", "closing"])->default("sale");
            $table->string("origin_type", 60)->nullable();
            $table->unsignedBigInteger("origin_id")->nullable();
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("reference", 100)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->text("note")->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->string("search_note_prefix", 512)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable()->virtualAs("LEFT(`note`, 512)");
            $table->boolean("search_note_is_long")->virtualAs("CASE WHEN CHAR_LENGTH(`note`) > 512 THEN 1 ELSE 0 END");
            $table->boolean("search_text_is_ascii")->virtualAs("CASE WHEN (`reference` IS NULL OR LENGTH(`reference`) = CHAR_LENGTH(`reference`)) AND (`note` IS NULL OR LENGTH(`note`) = CHAR_LENGTH(`note`)) THEN 1 ELSE 0 END");
            $table->string("search_reference_ascii", 100)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(`reference`) ELSE NULL END");
            $table->string("search_note_ascii", 512)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(LEFT(`note`, 512)) ELSE NULL END");
            $table->timestamp("occurred_at")->useCurrent();
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->nullOnDelete();
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->index(["status", "occurred_at", "id"], "cash_movements_status_date_idx");
            $table->index(["branch_id", "status", "occurred_at", "id"], "cash_movements_branch_date_idx");
            $table->index(["cash_session_id", "status", "occurred_at", "id"], "cash_movements_session_date_idx");
            $table->index(["cash_session_id", "status", "payment_method_id", "amount"], "cash_movements_session_balance_idx");
            $table->index(["origin_type", "origin_id"], "cash_movements_origin_idx");
            // Forward index traversal follows the normal newest-first history.
            $table->rawIndex("status DESC, search_text_is_ascii DESC, search_note_is_long DESC, occurred_at DESC, id DESC, branch_id DESC, cash_session_id DESC, payment_method_id DESC, user_id DESC, movement_type DESC, reference DESC, search_note_prefix DESC", "cash_movements_text_page_idx");

            $table->rawIndex("status DESC, search_text_is_ascii DESC, search_note_is_long DESC, occurred_at DESC, id DESC, branch_id DESC, cash_session_id DESC, payment_method_id DESC, user_id DESC, movement_type DESC, search_reference_ascii DESC, search_note_ascii DESC", "cash_movements_ascii_page_idx");
            $table->rawIndex("user_id DESC, status DESC, occurred_at DESC, id DESC, branch_id DESC, cash_session_id DESC, payment_method_id DESC, movement_type DESC", "cash_movements_user_text_page_idx");

        });
    }

    private function createInventoryTables(): void {
        Schema::create("warehouse_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("item_id");
            $table->decimal("quantity", 15, 3)->default(0);
            $table->decimal("minimum_stock", 15, 3)->default(0);
            $table->decimal("average_cost", 15, 3)->default(0);
            $table->decimal("inventory_value", 15, 3)->default(0);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->unique(["warehouse_id", "item_id"], "warehouse_items_warehouse_item_uq");
            $table->index(["item_id", "status", "warehouse_id"], "warehouse_items_item_status_idx");

        });

        Schema::create("inventory_movements", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("movement_type", 30);
            $table->string("origin_type", 50);
            $table->unsignedBigInteger("origin_id")->nullable();
            $table->decimal("quantity_before", 15, 3);
            $table->decimal("quantity_change", 15, 3);
            $table->decimal("quantity_after", 15, 3);
            $table->decimal("unit_cost", 15, 3)->default(0);
            $table->decimal("value_before", 15, 3)->default(0);
            $table->decimal("value_change", 15, 3)->default(0);
            $table->decimal("value_after", 15, 3)->default(0);
            $table->string("reason", 255);
            $table->json("metadata")->nullable();
            $table->timestamp("created_at")->useCurrent();

            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["created_at", "id"], "inventory_movements_date_idx");
            $table->index(["warehouse_id", "created_at", "id"], "inventory_movements_warehouse_date_idx");
            $table->index(["item_id", "created_at", "id"], "inventory_movements_item_date_idx");
            $table->index(["origin_type", "origin_id"], "inventory_movements_origin_idx");

        });

        Schema::create("inventory_transfers", function(Blueprint $table): void {
            $table->id();
            $table->string("reference", 40)->unique();
            $table->enum("status", ["awaiting_dispatch", "in_transit", "partially_received", "received", "closed_with_differences", "canceled"])->default("awaiting_dispatch");
            $table->unsignedInteger("version")->default(0);
            $table->foreignId("source_warehouse_id")->constrained("warehouses")->restrictOnDelete();
            $table->foreignId("destination_warehouse_id")->constrained("warehouses")->restrictOnDelete();
            $table->foreignId("user_id")->nullable()->constrained("users")->nullOnDelete();
            $table->string("reason", 255);
            $table->timestamp("created_at")->useCurrent();
            $table->timestamp("canceled_at")->nullable();
            $table->foreignId("canceled_by")->nullable()->constrained("users")->nullOnDelete();
            $table->string("cancellation_reason", 255)->nullable();

            $table->index(["created_at", "id"], "transfers_date_idx");
            $table->index(["source_warehouse_id", "created_at", "id"], "transfers_source_date_idx");
            $table->index(["destination_warehouse_id", "created_at", "id"], "transfers_destination_date_idx");
            $table->index(["status", "created_at", "id"], "transfers_status_date_idx");

        });

        Schema::create("inventory_transfer_items", function(Blueprint $table): void {
            $table->id();
            $table->foreignId("inventory_transfer_id")->constrained()->restrictOnDelete();
            $table->foreignId("item_id")->constrained("items")->restrictOnDelete();
            $table->foreignId("outbound_movement_id")->nullable()->unique()->constrained("inventory_movements")->restrictOnDelete();
            $table->decimal("quantity", 15, 3);
            $table->decimal("received_quantity", 15, 3)->default(0);
            $table->decimal("resolved_quantity", 15, 3)->default(0);
            $table->decimal("transit_value", 15, 3)->default(0);
            $table->enum("status", ["awaiting_dispatch", "awaiting_receipt", "partially_received", "received", "resolved", "canceled"])->default("awaiting_dispatch");
            $table->unique(["inventory_transfer_id", "item_id"], "transfer_items_transfer_item_uq");

        });

        Schema::create("inventory_transfer_operations", function(Blueprint $table): void {
            $table->id();
            $table->foreignId("inventory_transfer_id")->constrained()->restrictOnDelete();
            $table->enum("kind", ["receipt", "return", "loss"]);
            $table->uuid("request_key");
            $table->string("payload_hash", 64);
            $table->foreignId("user_id")->nullable()->constrained("users")->nullOnDelete();
            $table->string("user_name", 255);
            $table->string("reason", 255)->nullable();
            $table->timestamp("occurred_at");
            $table->unique(["inventory_transfer_id", "request_key"], "transfer_operations_request_uq");

        });

        Schema::create("inventory_transfer_operation_items", function(Blueprint $table): void {
            $table->id();
            $table->foreignId("inventory_transfer_operation_id");
            $table->foreignId("inventory_transfer_item_id");
            $table->foreign("inventory_transfer_operation_id", "transfer_operation_items_operation_fk")->references("id")->on("inventory_transfer_operations")->restrictOnDelete();
            $table->foreign("inventory_transfer_item_id", "transfer_operation_items_line_fk")->references("id")->on("inventory_transfer_items")->restrictOnDelete();
            $table->foreignId("movement_id")->nullable()->unique()->constrained("inventory_movements")->restrictOnDelete();
            $table->decimal("quantity", 15, 3);
            $table->decimal("value", 15, 3);
            $table->unique(["inventory_transfer_operation_id", "inventory_transfer_item_id"], "transfer_operation_items_line_uq");

        });

        Schema::create("inventory_transfer_status_events", function(Blueprint $table): void {
            $table->id();
            $table->foreignId("inventory_transfer_id")->constrained()->restrictOnDelete();
            $table->foreignId("operation_id")->nullable()->unique()->constrained("inventory_transfer_operations")->restrictOnDelete();
            $table->enum("status", ["awaiting_dispatch", "in_transit", "partially_received", "received", "closed_with_differences", "canceled"]);
            $table->string("action", 32);
            $table->foreignId("user_id")->nullable()->constrained("users")->nullOnDelete();
            $table->string("user_name", 255);
            $table->timestamp("occurred_at");
            $table->index(["inventory_transfer_id", "id"], "transfer_status_events_order_idx");

        });

        Schema::create("inventory_stock_alerts", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("warehouse_item_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("minimum_stock", 15, 3);
            $table->enum("status", ["open", "resolved"])->default("open");
            $table->timestamp("detected_at")->useCurrent();
            $table->timestamp("resolved_at")->nullable();
            $table->unsignedBigInteger("resolved_by")->nullable();
            $table->timestamps();

            $table->foreign("warehouse_item_id")->references("id")->on("warehouse_items")->restrictOnDelete();
            $table->foreign("resolved_by")->references("id")->on("users")->nullOnDelete();
            $table->index(["status", "detected_at"], "inventory_alerts_status_date_idx");
            $table->index(["warehouse_item_id", "status", "id"], "inventory_alerts_warehouse_item_status_idx");

        });

        Schema::create("inventory_guides", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("warehouse_id");
            $table->string("number", 40);
            $table->enum("guide_type", ["entry", "exit"]);
            $table->date("issue_date");
            $table->string("reason", 255);
            $table->string("reference", 100)->nullable();
            $table->enum("status", ["confirmed", "canceled"])->default("confirmed");
            $table->timestamp("confirmed_at")->useCurrent();
            $table->unsignedBigInteger("confirmed_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->unsignedBigInteger("canceled_by")->nullable();
            $table->timestamps();

            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->foreign("confirmed_by")->references("id")->on("users")->nullOnDelete();
            $table->foreign("canceled_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["number"], "inventory_guides_number_uq");
            $table->index(["warehouse_id", "status", "issue_date", "id"], "inventory_guides_warehouse_status_date_idx");

        });

        Schema::create("inventory_guide_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("inventory_guide_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("unit_cost", 15, 3)->default(0);
            $table->timestamps();

            $table->foreign("inventory_guide_id")->references("id")->on("inventory_guides")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->restrictOnDelete();
            $table->unique(["inventory_guide_id", "item_id"], "inventory_guide_items_guide_item_uq");
            $table->unique("inventory_movement_id", "inventory_guide_items_movement_uq");

        });

        Schema::create("cash_session_inventory_counts", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("cash_session_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id")->nullable();
            $table->decimal("system_quantity", 15, 3)->default(0);
            $table->decimal("counted_quantity", 15, 3)->default(0);
            $table->decimal("difference_quantity", 15, 3)->default(0);
            $table->text("observation")->nullable();
            $table->enum("status", ["pending", "adjusted", "ignored", "canceled"])->default("pending");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->nullOnDelete();

        });
    }

    private function createRecipeTables(): void {
        Schema::create("recipe_dishes", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("item_id");
            $table->decimal("yield_quantity", 15, 3)->default(1);
            $table->decimal("waste_percentage", 15, 3)->default(0);
            $table->text("preparation_notes")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");

        });

        Schema::create("recipe_dish_components", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_dish_id");
            $table->unsignedBigInteger("item_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("waste_percentage", 15, 3)->default(0);
            $table->string("note", 255)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("recipe_dish_id")->references("id")->on("recipe_dishes")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");

        });

        Schema::create("recipe_toppings", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("item_id")->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("price", 15, 3)->default(0);
            $table->unsignedInteger("max_quantity")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("currency_id")->references("id")->on("currencies")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->nullOnDelete();

        });

        Schema::create("recipe_dish_toppings", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_dish_id");
            $table->unsignedBigInteger("recipe_topping_id");
            $table->boolean("is_default")->default(false);
            $table->unsignedInteger("min_quantity")->default(0);
            $table->unsignedInteger("max_quantity")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("recipe_dish_id")->references("id")->on("recipe_dishes")->onDelete("cascade");
            $table->foreign("recipe_topping_id")->references("id")->on("recipe_toppings")->onDelete("cascade");

        });

        Schema::create("recipe_topping_components", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_topping_id");
            $table->unsignedBigInteger("item_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("waste_percentage", 15, 3)->default(0);
            $table->string("note", 255)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("recipe_topping_id")->references("id")->on("recipe_toppings")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");

        });

        Schema::create("recipe_dish_options", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_dish_id");
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->unsignedInteger("max_portions")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("recipe_dish_id")->references("id")->on("recipe_dishes")->onDelete("cascade");

        });

        Schema::create("recipe_dish_option_components", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_dish_option_id");
            $table->unsignedBigInteger("item_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("waste_percentage", 15, 3)->default(0);
            $table->string("note", 255)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("recipe_dish_option_id")->references("id")->on("recipe_dish_options")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");

        });

        Schema::create("recipe_waste_records", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("recipe_dish_id")->nullable();
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id");
            $table->decimal("quantity", 15, 3);
            $table->decimal("unit_cost", 15, 3)->default(0);
            $table->decimal("total_cost", 15, 3)->default(0);
            $table->string("reason", 500);
            $table->timestamp("occurred_at")->useCurrent();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->unsignedBigInteger("created_by")->nullable();

            $table->foreign("recipe_dish_id")->references("id")->on("recipe_dishes")->nullOnDelete();
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->restrictOnDelete();
            $table->foreign("created_by")->references("id")->on("users")->nullOnDelete();

        });
    }

    private function createAssetTables(): void {
        Schema::create("asset_categories", function(Blueprint $table): void {
            $table->id();
            $table->string("name", 150);
            $table->string("description", 500)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

        });

        Schema::create("assets", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("asset_category_id")->nullable();
            $table->string("internal_code", 255);
            $table->string("patrimonial_code", 100)->nullable();
            $table->string("serial_number", 150)->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->enum("management_type", ["unit", "stock"])->default("stock");
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("asset_category_id")->references("id")->on("asset_categories")->nullOnDelete();

        });

        Schema::create("branch_assets", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("asset_id");
            $table->unsignedBigInteger("currency_id");
            $table->decimal("quantity", 15, 3)->nullable()->default(0);
            $table->decimal("acquisition_value", 15, 3)->nullable()->default(0);
            $table->date("acquisition_date")->nullable();
            $table->text("note")->nullable();
            $table->enum("status", ["active", "maintenance", "retired"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("asset_id")->references("id")->on("assets")->onDelete("cascade");
            $table->foreign("currency_id")->references("id")->on("currencies")->onDelete("cascade");
            $table->unique(["branch_id", "asset_id"]);

        });

        Schema::create("asset_assignments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("asset_id");
            $table->unsignedBigInteger("currency_id");
            $table->decimal("quantity", 15, 3)->nullable()->default(0);
            $table->decimal("acquisition_value", 15, 3)->nullable()->default(0);
            $table->date("acquisition_date")->nullable();
            $table->text("note")->nullable();
            $table->enum("status", ["active", "maintenance", "retired"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("cascade");
            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("asset_id")->references("id")->on("assets")->onDelete("cascade");
            $table->foreign("currency_id")->references("id")->on("currencies")->onDelete("cascade");

        });

        Schema::create("asset_assignment_logs", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("action_by")->nullable();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->unsignedBigInteger("branch_id")->nullable();
            $table->unsignedBigInteger("asset_id");
            $table->unsignedBigInteger("from_user_id")->nullable();
            $table->unsignedBigInteger("to_user_id")->nullable();
            $table->unsignedBigInteger("from_branch_id")->nullable();
            $table->unsignedBigInteger("to_branch_id")->nullable();
            $table->enum("action_type", ["assigned", "transferred", "returned", "retired"]);
            $table->decimal("quantity", 15, 3);
            $table->text("note")->nullable();
            $table->timestamp("action_at")->useCurrent();

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("action_by")->references("id")->on("users")->nullOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->foreign("branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("asset_id")->references("id")->on("assets")->restrictOnDelete();
            $table->foreign("from_user_id")->references("id")->on("users")->nullOnDelete();
            $table->foreign("to_user_id")->references("id")->on("users")->nullOnDelete();
            $table->foreign("from_branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("to_branch_id")->references("id")->on("branches")->nullOnDelete();

        });
    }

    private function createBiometricTables(): void {
        Schema::create("biometric_device_brands", function(Blueprint $table): void {
            $table->id();
            $table->string("slug", 120);
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["slug"]);

        });

        Schema::create("biometric_device_models", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("biometric_device_brand_id");
            $table->string("slug", 120);
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("biometric_device_brand_id")->references("id")->on("biometric_device_brands")->onDelete("cascade");
            $table->unique(["biometric_device_brand_id", "slug"], "bdm_brand_slug_unique");

        });

        Schema::create("biometric_devices", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("biometric_device_model_id");
            $table->string("name", 255);
            $table->string("serial_number", 255)->nullable();
            $table->string("ip_address", 255);
            $table->integer("port")->default(4370);
            $table->string("device_id", 255)->nullable();
            $table->string("access_key", 100)->nullable();
            $table->text("secret_encrypted")->nullable();
            $table->timestamp("credentials_rotated_at")->nullable();
            $table->timestamp("last_seen_at")->nullable();
            $table->text("description")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("biometric_device_model_id")->references("id")->on("biometric_device_models")->onDelete("restrict");

        });

        Schema::create("customer_biometric_fingerprints", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("customer_id");
            $table->unsignedBigInteger("biometric_device_id");
            $table->integer("device_user_id")->comment("ID del usuario en el dispositivo biométrico");
            $table->integer("finger_index")->default(0)->comment("Índice del dedo (0-9 típicamente)");
            $table->text("fingerprint_template")->nullable()->comment("Template de la huella (opcional, puede estar solo en el dispositivo)");
            $table->text("description")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("cascade");
            $table->foreign("biometric_device_id")->references("id")->on("biometric_devices")->onDelete("cascade");
            $table->unique(["biometric_device_id", "device_user_id", "finger_index"], "cbf_device_user_finger_unique");

        });

        Schema::create("biometric_device_events", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("biometric_device_id");
            $table->string("event_uuid", 64);
            $table->string("event_type", 40);
            $table->string("subject_type", 20)->nullable();
            $table->integer("device_user_id")->nullable();
            $table->dateTime("occurred_at");
            $table->json("payload")->nullable();
            $table->string("processing_status", 20)->default("pending");
            $table->unsignedSmallInteger("attempts")->default(0);
            $table->text("last_error")->nullable();
            $table->timestamp("processed_at")->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->timestamp("updated_at")->nullable();

            $table->foreign("biometric_device_id")->references("id")->on("biometric_devices")->onDelete("cascade");
            $table->unique(["biometric_device_id", "event_uuid"], "bde_device_event_unique");

        });
    }

    private function createSalesTables(): void {
        Schema::create("sale_delivery_methods", function(Blueprint $table): void {
            $table->id();
            $table->string("code", 50);
            $table->string("name", 100);
            $table->string("description", 300)->nullable();
            $table->unsignedSmallInteger("sort_order")->default(0);
            $table->boolean("is_default")->default(false);
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["code"], "sale_delivery_methods_code_uq");
            $table->index(["status", "sort_order"], "sale_delivery_methods_status_idx");

        });

        Schema::create("sales_header", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("serie_id");
            $table->integer("sequential");
            $table->unsignedBigInteger("holder_id");
            $table->unsignedBigInteger("seller_id");
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("warehouse_id")->nullable();
            $table->unsignedBigInteger("delivery_method_id")->nullable();
            $table->unsignedBigInteger("cash_session_id")->nullable();
            $table->unsignedBigInteger("quotation_header_id")->nullable();
            $table->date("issue_date");
            $table->enum("delivery_mode", ["immediate", "pending"])->default("immediate");
            $table->enum("delivery_status", ["pending", "partial", "delivered", "canceled"])->default("delivered");
            $table->timestamp("delivered_at")->nullable();
            $table->unsignedBigInteger("delivered_by")->nullable();
            $table->string("delivery_observation", 500)->nullable();
            $table->decimal("subtotal", 15, 3)->default(0);
            $table->decimal("tax", 15, 3)->default(0);
            $table->decimal("commission_total", 15, 3)->default(0);
            $table->decimal("total", 15, 3);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("balance_due", 15, 3)->default(0);
            $table->enum("payment_status", ["unpaid", "partial", "paid", "overpaid"])->default("paid");
            $table->enum("payment_modality", ["paid_now", "cash_on_delivery", "installments"])->default("paid_now");
            $table->decimal("installment_extra_percentage", 15, 3)->default(0);
            $table->decimal("installment_extra_amount", 15, 3)->default(0);
            $table->text("observation")->nullable();
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("serie_id")->references("id")->on("series")->restrictOnDelete();
            $table->foreign("holder_id")->references("id")->on("customers")->restrictOnDelete();
            $table->foreign("seller_id")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->nullOnDelete();
            $table->foreign("delivery_method_id", "sales_header_delivery_method_fk")
                ->references("id")
                ->on("sale_delivery_methods")
                ->nullOnDelete();

            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->nullOnDelete();
            $table->foreign("delivered_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["serie_id", "sequential"], "sales_header_serie_sequential_uq");
            $table->index(["status", "issue_date", "id"], "sales_header_status_date_idx");
            $table->index(["holder_id", "status", "issue_date", "id"], "sales_header_holder_status_date_idx");
            $table->index(["seller_id", "status", "issue_date", "id"], "sales_header_seller_status_date_idx");
            $table->index(["warehouse_id", "status", "issue_date", "id"], "sales_header_warehouse_status_date_idx");
            $table->index(["delivery_method_id", "status", "issue_date"], "sales_header_delivery_method_idx");
            $table->index(["delivery_status", "status", "issue_date", "id"], "sales_header_delivery_status_date_idx");
            $table->index(["payment_status", "status", "issue_date", "id"], "sales_header_payment_status_date_idx");
            $table->index(["holder_id", "created_at", "id", "serie_id"], "sales_customer_history_idx");
            $table->index(["holder_id", "serie_id", "created_at", "id"], "sales_customer_serie_history_idx");

        });

        Schema::create("series_correlative_movements", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("serie_id");
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("user_id")->nullable();
            $table->integer("sequential");
            $table->enum("action", ["issued", "canceled"]);
            $table->enum("source", ["sale", "pos"])->default("sale");
            $table->string("note", 500)->nullable();
            $table->json("metadata")->nullable();
            $table->timestamp("occurred_at")->useCurrent();
            $table->timestamp("created_at")->useCurrent()->nullable();

            $table->foreign("serie_id")->references("id")->on("series")->restrictOnDelete();
            $table->foreign("sale_header_id")->references("id")->on("sales_header")->restrictOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->unique(
                ["serie_id", "sequential", "action"],
                "series_corr_company_serie_seq_action_uq"
            );

            $table->index(["sale_header_id", "action", "occurred_at"], "series_corr_sale_action_date_idx");
            $table->index(["serie_id", "action", "sequential"], "series_corr_serie_action_seq_idx");

        });

        Schema::create("sales_body", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("currency_id");
            $table->string("name", 255);
            $table->decimal("quantity", 15, 3);
            $table->decimal("price", 15, 3);
            $table->boolean("price_includes_tax")->default(true);
            $table->boolean("igv_exempt")->default(false);
            $table->decimal("total", 15, 3);
            $table->enum("commission_type", ["none", "percentage", "fixed"])->default("none");
            $table->decimal("commission_value", 15, 3)->default(0);
            $table->decimal("commission_amount", 15, 3)->default(0);
            $table->unsignedBigInteger("customer_id");
            $table->enum("type", ["product", "service", "subscription"])->default("product");
            $table->text("observation")->nullable();
            $table->text("extras");
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("customer_id")->references("id")->on("customers")->restrictOnDelete();
            $table->index(["sale_header_id", "status", "id"], "sales_body_header_status_idx");
            $table->index(["item_id", "status", "created_at", "id"], "sales_body_item_status_date_idx");
            $table->index(["customer_id", "status", "created_at", "id"], "sales_body_customer_status_date_idx");

        });

        Schema::create("sale_taxes", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("tax_id")->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("rate", 15, 3)->default(0);
            $table->enum("calculation_type", ["percentage", "fixed"])->default("percentage");
            $table->enum("operation_type", ["addition", "subtraction"])->default("addition");
            $table->boolean("is_required")->default(true);
            $table->unsignedInteger("quantity")->default(1);
            $table->decimal("base_amount", 15, 3)->default(0);
            $table->decimal("amount", 15, 3)->default(0);
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("tax_id")->references("id")->on("taxes")->nullOnDelete();
            $table->index(["sale_header_id", "status"], "sale_taxes_header_status_idx");

        });

        Schema::create("sale_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->string("name", 255);
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("reference", 100)->nullable();
            $table->text("note")->nullable();
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();
            $table->index(["sale_header_id", "status"], "sale_payments_header_status_idx");
            $table->index(["payment_method_id", "status", "created_at"], "sale_payments_method_status_date_idx");

        });
    }

    private function createPurchaseTables(): void {
        Schema::create("suppliers", function(Blueprint $table): void {
            $table->id();
            $table->string("document_type", 20)->nullable();
            $table->string("document_number", 30)->nullable();
            $table->string("name", 255);
            $table->string("contact_name", 255)->nullable();
            $table->string("telephone", 30)->nullable();
            $table->string("email", 255)->nullable();
            $table->string("address", 255)->nullable();
            $table->unsignedSmallInteger("payment_term_days")->default(0);
            $table->decimal("credit_limit", 15, 3)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->index(["status", "name", "id"], "suppliers_status_name_idx");
            $table->index(["document_number"], "suppliers_document_number_idx");

        });

        Schema::create("supplier_contacts", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("supplier_id");
            $table->string("name", 255);
            $table->string("position", 100)->nullable();
            $table->string("telephone", 30)->nullable();
            $table->string("email", 255)->nullable();
            $table->boolean("is_primary")->default(false);
            $table->string("status", 20)->default("active");
            $table->timestamps();

            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("cascade");
            $table->index(["supplier_id", "status", "is_primary"], "supplier_contacts_access_idx");

        });

        Schema::create("supplier_bank_accounts", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("supplier_id");
            $table->string("bank_name", 150);
            $table->string("currency_code", 10);
            $table->string("account_number", 100);
            $table->string("interbank_code", 100)->nullable();
            $table->boolean("is_primary")->default(false);
            $table->string("status", 20)->default("active");
            $table->timestamps();

            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("cascade");
            $table->index(["supplier_id", "status", "is_primary"], "supplier_accounts_access_idx");

        });

        Schema::create("purchase_headers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("supplier_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("currency_id");
            $table->enum("document_type", ["order", "invoice"])->default("order");
            $table->string("document_series", 20)->nullable();
            $table->string("reference", 40);
            $table->string("document_number", 50)->nullable();
            $table->date("issue_date");
            $table->date("expected_date")->nullable();
            $table->date("due_date")->nullable();
            $table->string("approval_status", 20)->default("approved");
            $table->unsignedBigInteger("approved_by")->nullable();
            $table->timestamp("approved_at")->nullable();
            $table->enum("delivery_mode", ["immediate", "pending"])->default("immediate");
            $table->enum("payment_modality", ["paid_now", "cash_on_delivery", "installments"])->default("paid_now");
            $table->decimal("installment_extra_percentage", 15, 3)->default(0);
            $table->decimal("installment_extra_amount", 15, 3)->default(0);
            $table->decimal("subtotal", 15, 3)->default(0);
            $table->decimal("tax", 15, 3)->default(0);
            $table->decimal("expense_total", 15, 3)->default(0);
            $table->decimal("total", 15, 3)->default(0);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("balance_due", 15, 3)->default(0);
            $table->enum("payment_status", ["unpaid", "partial", "paid", "overpaid"])->default("unpaid");
            $table->text("observation")->nullable();
            $table->enum("status", [
                "confirmed",
                "partial",
                "received",
                "canceled",
            ])->default("confirmed");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->onDelete("restrict");
            $table->foreign("currency_id")->references("id")->on("currencies")->onDelete("restrict");
            $table->foreign("approved_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["reference"], "purchase_headers_reference_uq");
            $table->index(["status", "issue_date", "id"], "purchase_headers_status_date_idx");
            $table->index(["warehouse_id", "status", "expected_date", "id"], "purchase_headers_warehouse_status_date_idx");
            $table->index(["supplier_id", "status", "issue_date", "id"], "purchase_headers_supplier_status_date_idx");
            $table->index(["payment_status", "status", "due_date", "id"], "purchase_headers_payment_status_date_idx");
            $table->index(["approval_status", "status", "id"], "purchase_headers_approval_status_idx");

        });

        Schema::create("purchase_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("item_id");
            $table->string("name", 255);
            $table->decimal("quantity", 15, 3);
            $table->decimal("received_quantity", 15, 3)->default(0);
            $table->decimal("unit_cost", 15, 3);
            $table->decimal("allocated_expense_total", 15, 3)->default(0);
            $table->decimal("inventory_unit_cost", 15, 3)->nullable();
            $table->decimal("subtotal", 15, 3);
            $table->enum("status", ["pending", "partial", "received", "canceled"])->default("pending");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("restrict");
            $table->index(["purchase_header_id", "status", "id"], "purchase_items_header_status_idx");
            $table->index(["item_id", "status", "created_at", "id"], "purchase_items_item_status_date_idx");

        });

        Schema::create("purchase_receipts", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->string("reference", 40);
            $table->dateTime("received_at");
            $table->text("observation")->nullable();
            $table->enum("status", ["received", "canceled"])->default("received");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();
            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->onDelete("restrict");
            $table->unique(["reference"], "purchase_receipts_reference_uq");
            $table->index(["purchase_header_id", "status", "received_at", "id"], "purchase_receipts_header_status_date_idx");
            $table->index(["warehouse_id", "status", "received_at", "id"], "purchase_receipts_warehouse_status_date_idx");

        });

        Schema::create("purchase_receipt_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_receipt_id");
            $table->unsignedBigInteger("purchase_item_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id")->nullable();
            $table->decimal("quantity", 15, 3);
            $table->decimal("unit_cost", 15, 3);
            $table->decimal("total_cost", 15, 3);
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->foreign("purchase_receipt_id")->references("id")->on("purchase_receipts")->onDelete("cascade");
            $table->foreign("purchase_item_id")->references("id")->on("purchase_items")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("restrict");
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->nullOnDelete();
            $table->unique(["purchase_receipt_id", "purchase_item_id"], "purchase_receipt_items_receipt_item_uq");
            $table->index(["inventory_movement_id"], "purchase_receipt_items_movement_idx");

        });

        Schema::create("purchase_taxes", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("tax_id")->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("rate", 15, 3)->default(0);
            $table->enum("calculation_type", ["percentage", "fixed"])->default("percentage");
            $table->enum("operation_type", ["addition", "subtraction"])->default("addition");
            $table->boolean("is_required")->default(true);
            $table->unsignedInteger("quantity")->default(1);
            $table->decimal("base_amount", 15, 3)->default(0);
            $table->decimal("amount", 15, 3)->default(0);
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");
            $table->foreign("tax_id")->references("id")->on("taxes")->nullOnDelete();
            $table->index(["purchase_header_id", "status"], "purchase_taxes_header_status_idx");

        });

        Schema::create("purchase_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->string("name", 255);
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("reference", 100)->nullable();
            $table->text("note")->nullable();
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();
            $table->index(["purchase_header_id", "status"], "purchase_payments_header_status_idx");
            $table->index(["payment_method_id", "status", "created_at"], "purchase_payments_method_status_date_idx");

        });

        Schema::create("purchase_expenses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->string("expense_type", 40);
            $table->string("name", 150);
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("allocation_method", 20)->default("value");
            $table->string("note", 500)->nullable();
            $table->timestamps();

            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");

        });

        Schema::create("purchase_returns", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("purchase_receipt_id")->nullable();
            $table->unsignedBigInteger("warehouse_id");
            $table->string("reference", 50);
            $table->dateTime("returned_at");
            $table->string("reason", 500);
            $table->string("status", 20)->default("confirmed");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->restrictOnDelete();
            $table->foreign("purchase_receipt_id")->references("id")->on("purchase_receipts")->nullOnDelete();
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->unique(["reference"], "purchase_returns_reference_uq");
            $table->index(["purchase_header_id", "status", "returned_at", "id"], "purchase_returns_header_status_date_idx");

        });

        Schema::create("purchase_return_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_return_id");
            $table->unsignedBigInteger("purchase_item_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id")->nullable();
            $table->decimal("quantity", 15, 3);
            $table->decimal("unit_cost", 15, 3);
            $table->decimal("total_cost", 15, 3);
            $table->timestamp("created_at")->useCurrent()->nullable();

            $table->foreign("purchase_return_id")->references("id")->on("purchase_returns")->onDelete("cascade");
            $table->foreign("purchase_item_id")->references("id")->on("purchase_items")->restrictOnDelete();
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->nullOnDelete();

        });
    }

    private function createMembershipTables(): void {
        Schema::create("subscriptions", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("sale_header_id")->nullable();
            $table->unsignedBigInteger("sale_body_id")->nullable();
            $table->unsignedBigInteger("renewed_from_id")->nullable();
            $table->unsignedBigInteger("customer_id");
            $table->enum("duration_type", ["hour", "day", "today", "month", "year"])->nullable();
            $table->integer("duration_value")->nullable();
            $table->dateTime("start_date");
            $table->dateTime("end_date");
            $table->boolean("set_end_of_day")->default(false);
            $table->boolean("force")->default(false);
            $table->integer("attendance_limit_per_day")->nullable();
            $table->text("observation")->nullable();
            $table->text("motive")->nullable();
            $table->enum("type", ["sale", "manual"])->default("sale");
            $table->enum("status", ["active", "canceled", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("sale_body_id")->references("id")->on("sales_body")->onDelete("cascade");
            $table->foreign("renewed_from_id")->references("id")->on("subscriptions")->nullOnDelete();
            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("cascade");
            $table->index(["customer_id", "created_at", "id", "branch_id"], "subscriptions_customer_history_idx");
            $table->index(["customer_id", "branch_id", "created_at", "id"], "subscriptions_customer_branch_history_idx");
            $table->index(["customer_id", "status", "end_date", "start_date", "branch_id"], "subscriptions_customer_validity_idx");
            $table->index(["customer_id", "id"], "subscriptions_customer_cursor_idx");
            $table->index(["customer_id", "branch_id", "id"], "subscriptions_customer_branch_cursor_idx");

        });

        Schema::create("attendances", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("customer_id");
            $table->unsignedBigInteger("biometric_device_id")->nullable();
            $table->string("source_reference", 100)->nullable();
            $table->dateTime("start_date")->nullable();
            $table->dateTime("end_date")->nullable();
            $table->text("observation")->nullable();
            $table->text("motive")->nullable();
            $table->enum("type", ["manual_form", "qr_camera", "qr_scanner", "qr_public", "biometric"])->default("manual_form");
            $table->enum("status", ["active", "canceled", "inactive", "finalized", "absent"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->onDelete("cascade");
            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("cascade");
            $table->index(["customer_id", "created_at", "id", "branch_id"], "attendances_customer_history_idx");
            $table->index(["customer_id", "branch_id", "created_at", "id"], "attendances_customer_branch_history_idx");
            $table->foreign("biometric_device_id")->references("id")->on("biometric_devices")->nullOnDelete();

        });

        Schema::create("attendance_corrections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("attendance_id");
            $table->unsignedBigInteger("requested_by")->nullable();
            $table->dateTime("previous_start_date")->nullable();
            $table->dateTime("previous_end_date")->nullable();
            $table->dateTime("requested_start_date")->nullable();
            $table->dateTime("requested_end_date")->nullable();
            $table->string("reason", 500);
            $table->enum("status", ["pending", "approved", "rejected"])->default("pending");
            $table->unsignedBigInteger("reviewed_by")->nullable();
            $table->string("review_note", 500)->nullable();
            $table->timestamp("reviewed_at")->nullable();
            $table->timestamps();

            $table->foreign("attendance_id")->references("id")->on("attendances")->onDelete("cascade");
            $table->foreign("requested_by")->references("id")->on("users")->nullOnDelete();
            $table->foreign("reviewed_by")->references("id")->on("users")->nullOnDelete();

        });

        Schema::create("subscription_emails", function(Blueprint $table): void {
            $table->id();
            $table->string("to", 255);
            $table->string("subject", 255);
            $table->text("body")->nullable();
            $table->text("extras_json")->nullable();
            $table->string("type", 255)->nullable();
            $table->string("model_id", 255)->nullable();
            $table->string("model_type", 255)->nullable();
            $table->enum("status", ["pending", "sent", "failed"])->default("pending");
            $table->unsignedSmallInteger("attempts")->default(0);
            $table->unsignedSmallInteger("max_attempts")->default(3);
            $table->timestamp("next_attempt_at")->nullable();
            $table->timestamp("sent_at")->nullable();
            $table->timestamp("failed_at")->nullable();
            $table->string("last_error", 500)->nullable();

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->index(["model_type", "model_id", "id"], "subscription_emails_customer_relation_idx");
            $table->index(["model_type", "model_id", "status", "id"], "subscription_emails_customer_status_idx");

        });
    }

    private function createStaffAttendanceTables(): void {
        Schema::create("user_attendances", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("user_id");
            $table->date("work_date");
            $table->dateTime("checked_in_at");
            $table->dateTime("checked_out_at")->nullable();
            $table->unsignedInteger("worked_minutes")->default(0);
            $table->unsignedInteger("ordinary_minutes")->default(0);
            $table->unsignedInteger("late_minutes")->default(0);
            $table->unsignedInteger("overtime_minutes")->default(0);
            $table->unsignedInteger("break_minutes")->default(0);
            $table->string("source_type", 30)->default("manual_form");
            $table->string("source_reference", 100)->nullable();
            $table->string("observation", 500)->nullable();
            $table->string("motive", 500)->nullable();
            $table->string("status", 20)->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->restrictOnDelete();

        });

        Schema::create("user_biometric_fingerprints", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id");
            $table->unsignedBigInteger("biometric_device_id");
            $table->integer("device_user_id");
            $table->unsignedTinyInteger("finger_index")->default(0);
            $table->longText("fingerprint_template")->nullable();
            $table->string("description", 500)->nullable();
            $table->string("status", 20)->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_id")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("biometric_device_id")->references("id")->on("biometric_devices")->restrictOnDelete();
            $table->unique(
                ["biometric_device_id", "device_user_id", "finger_index"],
                "ubf_company_device_user_finger_uq"
            );

        });

        Schema::create("user_work_schedules", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id")->nullable();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("name", 150);
            $table->unsignedTinyInteger("weekday");
            $table->time("starts_at");
            $table->time("ends_at");
            $table->unsignedSmallInteger("tolerance_minutes")->default(0);
            $table->unsignedSmallInteger("rounding_minutes")->default(0);
            $table->boolean("crosses_midnight")->default(false);
            $table->boolean("is_working_day")->default(true);
            $table->string("status", 20)->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();

        });

        Schema::create("user_attendance_breaks", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_attendance_id");
            $table->dateTime("started_at");
            $table->dateTime("ended_at")->nullable();
            $table->unsignedInteger("duration_minutes")->default(0);
            $table->string("reason", 500)->nullable();
            $table->string("status", 20)->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("user_attendance_id")->references("id")->on("user_attendances")->onDelete("cascade");

        });

        Schema::create("user_attendance_corrections", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_attendance_id");
            $table->unsignedBigInteger("requested_by");
            $table->unsignedBigInteger("reviewed_by")->nullable();
            $table->dateTime("requested_check_in_at")->nullable();
            $table->dateTime("requested_check_out_at")->nullable();
            $table->string("reason", 500);
            $table->string("review_note", 500)->nullable();
            $table->string("status", 20)->default("pending");
            $table->timestamp("reviewed_at")->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->timestamp("updated_at")->nullable();

            $table->foreign("user_attendance_id")->references("id")->on("user_attendances")->onDelete("cascade");
            $table->foreign("requested_by")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("reviewed_by")->references("id")->on("users")->nullOnDelete();

        });
    }

    private function createServiceOperationsTables(): void {
        Schema::create("service_floors", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->string("code", 50);
            $table->string("name", 150);
            $table->smallInteger("level_number")->default(1);
            $table->unsignedSmallInteger("sort_order")->default(1);
            $table->string("background_color", 20)->default("#f7f8fa");
            $table->string("description", 500)->nullable();
            $table->string("status", 20)->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->unique(["branch_id", "code"]);
            $table->index(["branch_id", "status", "sort_order"], "service_floors_board_index");

        });

        Schema::create("service_floor_areas", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("service_floor_id");
            $table->string("code", 50);
            $table->string("name", 150);
            $table->unsignedSmallInteger("sort_order")->default(1);
            $table->string("description", 500)->nullable();
            $table->string("status", 20)->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("service_floor_id")->references("id")->on("service_floors")->restrictOnDelete();
            $table->unique(["service_floor_id", "code"], "service_floor_areas_floor_code_unique");
            $table->index(["service_floor_id", "status", "sort_order"], "service_floor_areas_board_index");
        });

        Schema::create("service_stations", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("service_floor_id")->nullable();
            $table->unsignedBigInteger("service_floor_area_id")->nullable();
            $table->string("code", 50);
            $table->string("name", 150);
            $table->string("station_type", 30)->default("table");
            $table->unsignedSmallInteger("capacity")->default(1);
            $table->decimal("position_x", 6, 3)->default(10);
            $table->decimal("position_y", 6, 3)->default(15);
            $table->string("color", 20)->default("#2899e5");
            $table->string("material", 20)->nullable();
            $table->string("shape", 20)->default("round");
            $table->string("description", 500)->nullable();
            $table->string("status", 20)->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->foreign("service_floor_id")->references("id")->on("service_floors")->restrictOnDelete();
            $table->foreign("service_floor_area_id")->references("id")->on("service_floor_areas")->restrictOnDelete();
            $table->unique(["branch_id", "code"]);
            $table->index(["branch_id", "service_floor_id", "status"], "service_stations_board_index");

        });

        Schema::create("service_sessions", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("service_station_id")->nullable();
            $table->unsignedBigInteger("customer_id")->nullable();
            $table->unsignedBigInteger("assigned_user_id")->nullable();
            $table->unsignedBigInteger("sale_header_id")->nullable();
            $table->unsignedBigInteger("opened_by");
            $table->unsignedBigInteger("closed_by")->nullable();
            $table->string("reference", 50);
            $table->string("session_type", 30)->default("catalog_service");
            $table->string("status", 20)->default("pending");
            $table->dateTime("started_at")->nullable();
            $table->dateTime("ended_at")->nullable();
            $table->unsignedInteger("duration_minutes")->default(0);
            $table->dateTime("scheduled_at")->nullable();
            $table->dateTime("expected_end_at")->nullable();
            $table->unsignedSmallInteger("tolerance_minutes")->default(0);
            $table->string("queue_code", 30)->nullable();
            $table->string("observation", 500)->nullable();
            $table->string("cancellation_reason", 500)->nullable();

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->foreign("service_station_id")->references("id")->on("service_stations")->restrictOnDelete();
            $table->foreign("customer_id")->references("id")->on("customers")->nullOnDelete();
            $table->foreign("assigned_user_id")->references("id")->on("users")->nullOnDelete();
            $table->foreign("sale_header_id")->references("id")->on("sales_header")->restrictOnDelete();
            $table->foreign("opened_by")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("closed_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["reference"]);
            $table->index(["service_station_id", "status"], "service_sessions_station_status_index");
            $table->index(["branch_id", "session_type", "status", "created_at"], "service_sessions_list_index");

        });

        Schema::create("service_session_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("service_session_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("assigned_user_id")->nullable();
            $table->string("name", 255);
            $table->string("item_type", 30);
            $table->decimal("quantity", 15, 3)->default(1);
            $table->decimal("unit_price", 15, 3)->default(0);
            $table->string("status", 20)->default("pending");
            $table->dateTime("started_at")->nullable();
            $table->dateTime("ended_at")->nullable();
            $table->unsignedInteger("duration_minutes")->default(0);
            $table->unsignedInteger("paused_minutes")->default(0);
            $table->string("preparation_status", 20)->default("pending");
            $table->dateTime("preparation_started_at")->nullable();
            $table->dateTime("ready_at")->nullable();
            $table->dateTime("delivered_at")->nullable();
            $table->string("observation", 500)->nullable();

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("service_session_id")->references("id")->on("service_sessions")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("assigned_user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["service_session_id", "status"], "service_session_items_status_index");

        });

        Schema::create("service_session_pauses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("service_session_id");
            $table->unsignedBigInteger("service_session_item_id")->nullable();
            $table->unsignedBigInteger("paused_by");
            $table->unsignedBigInteger("resumed_by")->nullable();
            $table->dateTime("paused_at");
            $table->dateTime("resumed_at")->nullable();
            $table->unsignedInteger("duration_minutes")->default(0);
            $table->string("reason", 500)->nullable();
            $table->string("status", 20)->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->timestamp("updated_at")->nullable();

            $table->foreign("service_session_id")->references("id")->on("service_sessions")->onDelete("cascade");
            $table->foreign("service_session_item_id")->references("id")->on("service_session_items")->onDelete("cascade");
            $table->foreign("paused_by")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("resumed_by")->references("id")->on("users")->nullOnDelete();

        });

        Schema::create("service_session_events", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("service_session_id");
            $table->unsignedBigInteger("service_session_item_id")->nullable();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("event_type", 40);
            $table->string("previous_status", 30)->nullable();
            $table->string("new_status", 30)->nullable();
            $table->string("note", 500)->nullable();
            $table->json("metadata")->nullable();
            $table->timestamp("occurred_at")->useCurrent();

            $table->foreign("service_session_id")->references("id")->on("service_sessions")->onDelete("cascade");
            $table->foreign("service_session_item_id")->references("id")->on("service_session_items")->onDelete("cascade");
            $table->foreign("user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["service_session_id", "occurred_at"], "service_session_events_timeline_index");

        });
    }

    private function createExpenseAndQuotationTables(): void {
        Schema::create("misc_expense_categories", function(Blueprint $table): void {
            $table->id();
            $table->string("name", 150);
            $table->string("description", 500)->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->unique(["name"], "misc_expense_categories_name_uq");

        });

        Schema::create("misc_expenses", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id")->nullable();
            $table->unsignedBigInteger("cash_session_id")->nullable();
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("misc_expense_category_id")->nullable();
            $table->unsignedBigInteger("responsible_user_id")->nullable();
            $table->date("expense_date");
            $table->string("reference", 100)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->string("concept", 255)->charset("utf8mb4")->collation("utf8mb4_unicode_ci");
            $table->decimal("amount", 15, 3);
            $table->text("description")->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->text("observation")->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable();
            $table->string("search_description_prefix", 128)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable()->virtualAs("LEFT(`description`, 128)");
            $table->string("search_observation_prefix", 128)->charset("utf8mb4")->collation("utf8mb4_unicode_ci")->nullable()->virtualAs("LEFT(`observation`, 128)");
            $table->boolean("search_details_are_long")->virtualAs("CASE WHEN CHAR_LENGTH(`description`) > 128 OR CHAR_LENGTH(`observation`) > 128 THEN 1 ELSE 0 END");
            $table->boolean("search_text_is_ascii")->virtualAs("CASE WHEN (`reference` IS NULL OR LENGTH(`reference`) = CHAR_LENGTH(`reference`)) AND LENGTH(`concept`) = CHAR_LENGTH(`concept`) AND (`description` IS NULL OR LENGTH(`description`) = CHAR_LENGTH(`description`)) AND (`observation` IS NULL OR LENGTH(`observation`) = CHAR_LENGTH(`observation`)) THEN 1 ELSE 0 END");
            $table->string("search_reference_ascii", 100)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(`reference`) ELSE NULL END");
            $table->string("search_concept_ascii", 255)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(`concept`) ELSE NULL END");
            $table->string("search_description_ascii", 128)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(LEFT(`description`, 128)) ELSE NULL END");
            $table->string("search_observation_ascii", 128)->charset("ascii")->collation("ascii_bin")->nullable()->virtualAs("CASE WHEN `search_text_is_ascii` = 1 THEN LOWER(LEFT(`observation`, 128)) ELSE NULL END");
            $table->enum("status", ["active", "canceled"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->nullOnDelete();
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("misc_expense_category_id")->references("id")->on("misc_expense_categories")->nullOnDelete();
            $table->foreign("responsible_user_id")->references("id")->on("users")->nullOnDelete();
            $table->index(["expense_date", "id", "status"], "misc_expenses_date_idx");
            $table->index(["branch_id", "expense_date", "id"], "misc_expenses_branch_date_idx");
            $table->index(["status", "expense_date", "id"], "misc_expenses_status_date_idx");
            $table->index(["branch_id", "status", "expense_date", "id"], "misc_expenses_branch_status_date_idx");
            $table->rawIndex("status DESC, search_text_is_ascii DESC, search_details_are_long DESC, expense_date DESC, id DESC, branch_id DESC, cash_session_id DESC, concept DESC, reference DESC, search_description_prefix DESC, search_observation_prefix DESC", "misc_expenses_text_page_idx");
            $table->rawIndex("status DESC, search_text_is_ascii DESC, search_details_are_long DESC, expense_date DESC, id DESC, branch_id DESC, cash_session_id DESC, search_concept_ascii DESC, search_reference_ascii DESC, search_description_ascii DESC, search_observation_ascii DESC", "misc_expenses_ascii_page_idx");

        });

        Schema::create("quotation_headers", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("branch_id")->nullable();
            $table->unsignedBigInteger("holder_id");
            $table->unsignedBigInteger("seller_id");
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("sale_header_id")->nullable();
            $table->string("reference", 100);
            $table->date("issue_date");
            $table->date("valid_until")->nullable();
            $table->decimal("subtotal", 15, 3)->default(0);
            $table->decimal("tax", 15, 3)->default(0);
            $table->decimal("total", 15, 3)->default(0);
            $table->text("observation")->nullable();
            $table->enum("status", ["draft", "sent", "accepted", "converted", "canceled", "expired"])->default("draft");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("converted_at")->nullable();
            $table->integer("converted_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("branch_id")->references("id")->on("branches")->nullOnDelete();
            $table->foreign("holder_id")->references("id")->on("customers")->restrictOnDelete();
            $table->foreign("seller_id")->references("id")->on("users")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("sale_header_id")->references("id")->on("sales_header")->nullOnDelete();
            $table->unique(["reference"], "quotation_headers_reference_uq");
            $table->index(["status", "issue_date", "id"], "quotation_headers_status_date_idx");
            $table->index(["holder_id", "status", "issue_date", "id"], "quotation_headers_holder_status_date_idx");

        });

        Schema::create("quotation_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("quotation_header_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("currency_id");
            $table->string("name", 255);
            $table->enum("type", ["product", "service", "subscription"])->default("product");
            $table->decimal("quantity", 15, 3);
            $table->decimal("price", 15, 3);
            $table->boolean("price_includes_tax")->default(true);
            $table->boolean("igv_exempt")->default(false);
            $table->decimal("total", 15, 3);
            $table->text("observation")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("quotation_header_id")->references("id")->on("quotation_headers")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->index(["quotation_header_id", "status", "id"], "quotation_items_header_status_idx");
            $table->index(["item_id", "status", "id"], "quotation_items_item_status_idx");

        });

        Schema::create("quotation_taxes", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("quotation_header_id");
            $table->unsignedBigInteger("tax_id")->nullable();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->decimal("rate", 15, 3)->default(0);
            $table->enum("calculation_type", ["percentage", "fixed"])->default("percentage");
            $table->enum("operation_type", ["addition", "subtraction"])->default("addition");
            $table->boolean("is_required")->default(true);
            $table->unsignedInteger("quantity")->default(1);
            $table->decimal("base_amount", 15, 3)->default(0);
            $table->decimal("amount", 15, 3)->default(0);
            $table->enum("status", ["active", "inactive"])->default("active");

            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("quotation_header_id")->references("id")->on("quotation_headers")->onDelete("cascade");
            $table->foreign("tax_id")->references("id")->on("taxes")->nullOnDelete();
            $table->index(["quotation_header_id", "status"], "quotation_taxes_header_status_idx");

        });

        // Las cotizaciones y las ventas se referencian entre sí.
        Schema::table("sales_header", function(Blueprint $table): void {
            $table->foreign("quotation_header_id")->references("id")->on("quotation_headers")->nullOnDelete();
        });
    }

    private function createLoyaltyTables(): void {
        Schema::create("loyalty_point_rules", function(Blueprint $table): void {
            $table->id();
            $table->string("name", 255);
            $table->text("description")->nullable();
            $table->enum("trigger_type", ["sale_total", "item_quantity", "subscription_sale"])->default("sale_total");
            $table->enum("apply_scope", ["all", "product", "service", "subscription", "selected_items"])->default("all");
            $table->decimal("amount_step", 15, 3)->default(1);
            $table->decimal("points_per_amount", 15, 3)->default(0);
            $table->decimal("points_per_unit", 15, 3)->default(0);
            $table->decimal("minimum_sale_total", 15, 3)->default(0);
            $table->timestamp("starts_at")->nullable();
            $table->timestamp("ends_at")->nullable();
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

        });

        Schema::create("loyalty_point_rule_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("loyalty_point_rule_id");
            $table->unsignedBigInteger("item_id");
            $table->enum("status", ["active", "inactive"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();

            $table->foreign("loyalty_point_rule_id")->references("id")->on("loyalty_point_rules")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->onDelete("cascade");

        });

        Schema::create("customer_point_balances", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("customer_id");
            $table->decimal("points_balance", 15, 3)->default(0);
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("cascade");
            $table->unique(["customer_id"]);

        });

        Schema::create("customer_point_movements", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("customer_id");
            $table->unsignedBigInteger("loyalty_point_rule_id")->nullable();
            $table->unsignedBigInteger("sale_header_id")->nullable();
            $table->unsignedBigInteger("sale_body_id")->nullable();
            $table->enum("movement_type", ["earned", "redeemed", "adjustment", "reversal"])->default("earned");
            $table->enum("basis_type", ["sale_total", "item_quantity", "manual"])->default("sale_total");
            $table->decimal("basis_amount", 15, 3)->default(0);
            $table->decimal("points", 15, 3);
            $table->string("description", 500)->nullable();
            $table->timestamp("occurred_at")->useCurrent();
            $table->enum("status", ["active", "canceled"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("cascade");
            $table->foreign("loyalty_point_rule_id")->references("id")->on("loyalty_point_rules")->nullOnDelete();
            $table->foreign("sale_header_id")->references("id")->on("sales_header")->nullOnDelete();
            $table->foreign("sale_body_id")->references("id")->on("sales_body")->nullOnDelete();

        });
    }

    private function createAccountSettlementTables(): void {
        Schema::create("sale_accounts_receivable", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("customer_id");
            $table->unsignedBigInteger("currency_id");
            $table->date("issue_date");
            $table->date("due_date")->nullable();
            $table->enum("payment_modality", ["cash_on_delivery", "installments"]);
            $table->decimal("original_amount", 15, 3)->default(0);
            $table->decimal("extra_percentage", 15, 3)->default(0);
            $table->decimal("extra_amount", 15, 3)->default(0);
            $table->decimal("total_amount", 15, 3)->default(0);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("pending_amount", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "paid", "overdue", "canceled"])->default("pending");
            $table->string("observation", 500)->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("customer_id")->references("id")->on("customers")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->unique(["sale_header_id"], "sale_receivables_sale_uq");
            $table->index(["customer_id", "status", "issue_date", "id"], "sale_receivables_customer_status_date_idx");
            $table->index(["status", "due_date", "id"], "sale_receivables_status_due_date_idx");

        });

        Schema::create("sale_receivable_installments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_account_receivable_id");
            $table->unsignedInteger("installment_number");
            $table->date("due_date")->nullable();
            $table->decimal("amount", 15, 3)->default(0);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("pending_amount", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "paid", "overdue", "canceled"])->default("pending");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("sale_account_receivable_id", "fk_sale_recv_inst_account")->references("id")->on("sale_accounts_receivable")->onDelete("cascade");
            $table->unique(["sale_account_receivable_id", "installment_number"], "sale_recv_installments_account_number_uq");
            $table->index(["status", "due_date", "id"], "sale_recv_installments_status_due_idx");

        });

        Schema::create("sale_receivable_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_account_receivable_id");
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->dateTime("paid_at");
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("reference", 100)->nullable();
            $table->string("observation", 500)->nullable();
            $table->enum("status", ["active", "canceled"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("sale_account_receivable_id", "fk_sale_recv_pay_account")->references("id")->on("sale_accounts_receivable")->onDelete("cascade");
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();
            $table->index(["sale_account_receivable_id", "status", "paid_at", "id"], "sale_recv_payments_account_status_idx");

        });

        Schema::create("purchase_accounts_payable", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_header_id");
            $table->unsignedBigInteger("supplier_id");
            $table->unsignedBigInteger("currency_id");
            $table->date("issue_date");
            $table->date("due_date")->nullable();
            $table->enum("payment_modality", ["cash_on_delivery", "installments"]);
            $table->decimal("original_amount", 15, 3)->default(0);
            $table->decimal("extra_percentage", 15, 3)->default(0);
            $table->decimal("extra_amount", 15, 3)->default(0);
            $table->decimal("total_amount", 15, 3)->default(0);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("pending_amount", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "paid", "overdue", "canceled"])->default("pending");
            $table->string("observation", 500)->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("purchase_header_id")->references("id")->on("purchase_headers")->onDelete("cascade");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->unique(["purchase_header_id"], "purchase_payables_purchase_uq");
            $table->index(["supplier_id", "status", "issue_date", "id"], "purchase_payables_supplier_status_date_idx");
            $table->index(["status", "due_date", "id"], "purchase_payables_status_due_date_idx");

        });

        Schema::create("purchase_payable_installments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_account_payable_id");
            $table->unsignedInteger("installment_number");
            $table->date("due_date")->nullable();
            $table->decimal("amount", 15, 3)->default(0);
            $table->decimal("paid_amount", 15, 3)->default(0);
            $table->decimal("pending_amount", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "paid", "overdue", "canceled"])->default("pending");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("purchase_account_payable_id", "fk_purchase_pay_inst_account")->references("id")->on("purchase_accounts_payable")->onDelete("cascade");
            $table->unique(["purchase_account_payable_id", "installment_number"], "purchase_pay_installments_account_number_uq");
            $table->index(["status", "due_date", "id"], "purchase_pay_installments_status_due_idx");

        });

        Schema::create("purchase_payable_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("purchase_account_payable_id");
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->dateTime("paid_at");
            $table->decimal("amount", 15, 3)->default(0);
            $table->string("reference", 100)->nullable();
            $table->string("observation", 500)->nullable();
            $table->enum("status", ["active", "canceled"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("purchase_account_payable_id", "fk_purchase_pay_pay_account")->references("id")->on("purchase_accounts_payable")->onDelete("cascade");
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();
            $table->index(["purchase_account_payable_id", "status", "paid_at", "id"], "purchase_pay_payments_account_status_idx");

        });
    }

    private function createSaleDeliveryTables(): void {
        Schema::create("sale_deliveries", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_header_id");
            $table->unsignedBigInteger("warehouse_id")->nullable();
            $table->decimal("total_quantity", 15, 3)->default(0);
            $table->decimal("delivered_quantity", 15, 3)->default(0);
            $table->decimal("pending_quantity", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "delivered", "canceled"])->default("pending");
            $table->timestamp("last_delivered_at")->nullable();
            $table->unsignedBigInteger("last_delivered_by")->nullable();
            $table->string("observation", 500)->nullable();
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();
            $table->timestamp("canceled_at")->nullable();
            $table->integer("canceled_by")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->nullOnDelete();
            $table->foreign("last_delivered_by")->references("id")->on("users")->nullOnDelete();
            $table->unique(["sale_header_id"], "sale_deliveries_sale_uq");
            $table->index(["status", "created_at", "id"], "sale_deliveries_status_date_idx");
            $table->index(["warehouse_id", "status", "id"], "sale_deliveries_warehouse_status_idx");

        });

        Schema::create("sale_delivery_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_delivery_id");
            $table->unsignedBigInteger("sale_body_id");
            $table->unsignedBigInteger("item_id");
            $table->decimal("quantity_ordered", 15, 3)->default(0);
            $table->decimal("quantity_delivered", 15, 3)->default(0);
            $table->decimal("quantity_pending", 15, 3)->default(0);
            $table->enum("status", ["pending", "partial", "delivered", "canceled"])->default("pending");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();
            $table->timestamp("updated_at")->nullable();
            $table->integer("updated_by")->nullable();

            $table->foreign("sale_delivery_id")->references("id")->on("sale_deliveries")->onDelete("cascade");
            $table->foreign("sale_body_id")->references("id")->on("sales_body")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->unique(["sale_delivery_id", "sale_body_id"], "sale_delivery_items_unique_body");
            $table->index(["sale_delivery_id", "status", "id"], "sale_delivery_items_delivery_status_idx");

        });

        Schema::create("sale_delivery_events", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_delivery_id");
            $table->unsignedBigInteger("warehouse_id");
            $table->unsignedBigInteger("delivered_by")->nullable();
            $table->timestamp("delivered_at")->useCurrent();
            $table->decimal("total_quantity", 15, 3)->default(0);
            $table->string("observation", 500)->nullable();
            $table->enum("status", ["active", "canceled"])->default("active");
            $table->timestamp("created_at")->useCurrent()->nullable();
            $table->integer("created_by")->nullable();

            $table->foreign("sale_delivery_id")->references("id")->on("sale_deliveries")->onDelete("cascade");
            $table->foreign("warehouse_id")->references("id")->on("warehouses")->restrictOnDelete();
            $table->foreign("delivered_by")->references("id")->on("users")->nullOnDelete();
            $table->index(["sale_delivery_id", "status", "delivered_at", "id"], "sale_delivery_events_delivery_status_idx");

        });

        Schema::create("sale_delivery_event_items", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_delivery_event_id");
            $table->unsignedBigInteger("sale_delivery_item_id");
            $table->unsignedBigInteger("sale_body_id");
            $table->unsignedBigInteger("item_id");
            $table->unsignedBigInteger("inventory_movement_id")->nullable();
            $table->decimal("quantity", 15, 3)->default(0);
            $table->timestamp("created_at")->useCurrent()->nullable();

            $table->foreign("sale_delivery_event_id")->references("id")->on("sale_delivery_events")->onDelete("cascade");
            $table->foreign("sale_delivery_item_id")->references("id")->on("sale_delivery_items")->onDelete("cascade");
            $table->foreign("sale_body_id")->references("id")->on("sales_body")->onDelete("cascade");
            $table->foreign("item_id")->references("id")->on("items")->restrictOnDelete();
            $table->foreign("inventory_movement_id")->references("id")->on("inventory_movements")->nullOnDelete();
            $table->unique(["sale_delivery_event_id", "sale_delivery_item_id"], "sale_delivery_event_items_event_item_uq");
            $table->index(["inventory_movement_id"], "sale_delivery_event_items_movement_idx");

        });
    }

    private function createSaleRefundTables(): void {
        Schema::create("sale_refunds", function(Blueprint $table): void {
            $table->id();
            $table->uuid("uuid")->unique();
            $table->unsignedBigInteger("sale_header_id")->unique();
            $table->unsignedBigInteger("service_session_id");
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("original_cash_session_id")->nullable();
            $table->unsignedBigInteger("cash_session_id");
            $table->string("cash_session_label", 255);
            $table->decimal("amount", 15, 3);
            $table->string("reason", 500);
            $table->unsignedBigInteger("created_by")->nullable();
            $table->string("created_by_name", 255);
            $table->timestamp("created_at")->useCurrent();
            $table->timestamp("updated_at")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->restrictOnDelete();
            $table->foreign("service_session_id")->references("id")->on("service_sessions")->restrictOnDelete();
            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("original_cash_session_id")->references("id")->on("cash_sessions")->restrictOnDelete();
            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->restrictOnDelete();
            $table->foreign("created_by")->references("id")->on("users")->nullOnDelete();
            $table->index(["branch_id", "created_at", "id"], "sale_refunds_branch_date_idx");

        });

        Schema::create("sale_refund_payments", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("sale_refund_id");
            $table->unsignedBigInteger("sale_payment_id")->unique();
            $table->unsignedBigInteger("cash_movement_id")->unique();
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->string("name", 255);
            $table->string("variant_name", 255)->nullable();
            $table->string("original_reference", 100)->nullable();
            $table->string("reference", 100)->nullable();
            $table->decimal("amount", 15, 3);
            $table->timestamp("created_at")->useCurrent();

            $table->foreign("sale_refund_id")->references("id")->on("sale_refunds")->restrictOnDelete();
            $table->foreign("sale_payment_id")->references("id")->on("sale_payments")->restrictOnDelete();
            $table->foreign("cash_movement_id")->references("id")->on("cash_movements")->restrictOnDelete();
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();

        });
    }

    private function createTenantLoggingAndExportTables(): void {
        Schema::create("external_api_request_logs", function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger("user_id")->nullable();
            $table->string("service", 100);
            $table->string("action", 100);
            $table->string("document_type", 30)->nullable();
            $table->string("document_number", 30)->nullable();
            $table->enum("result", ["success", "failed", "blocked"])->default("failed");
            $table->string("ip_address", 45)->nullable();
            $table->timestamp("requested_at")->useCurrent();

            $table->foreign("user_id")->references("id")->on("users")->onDelete("set null");

        });

        Schema::create("customer_exports", function(Blueprint $table): void {
            $table->uuid("id")->primary();
            $table->unsignedBigInteger("actor_id");
            $table->unsignedInteger("session_version");
            $table->char("source_namespace", 64);
            $table->char("filter_hash", 64);
            $table->json("filters");
            $table->unsignedBigInteger("snapshot_id");
            $table->string("last_name", 255)->nullable();
            $table->unsignedBigInteger("last_id")->nullable();
            $table->json("writer_state")->nullable();
            $table->unsignedBigInteger("rows")->default(0);
            $table->unsignedBigInteger("bytes")->default(0);
            $table->unsignedBigInteger("reserved_bytes");
            $table->string("status", 16)->default("queued");
            $table->uuid("lease_id")->nullable();
            $table->dateTime("lease_until", 6)->nullable();
            $table->string("failure_code", 32)->nullable();
            $table->uuid("error_id")->nullable();
            $table->dateTime("created_at", 6);
            $table->dateTime("updated_at", 6);
            $table->dateTime("expires_at", 6);
            $table->index(["actor_id", "session_version", "status"], "customer_exports_actor_idx");
            $table->index(["status", "expires_at"], "customer_exports_work_idx");
            $table->index(["expires_at", "id"], "customer_exports_expiry_idx");

        });

        $this->createHttpExceptions();
    }
};
