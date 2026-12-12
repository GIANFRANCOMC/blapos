<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\General\{IdentityDocumentType};
use App\Models\System\Organizations\{User};
use App\Services\System\General\{AutomaticMasterDataService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Auth, DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class AutomaticMasterDataTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();

        Auth::login(User::query()->where("email", "admin@example.test")->firstOrFail());

        $this->withoutMiddleware([
            ResolveTenant::class,
            TrustHosts::class,
            EnsureTenantSession::class,
            EnsureAuthenticatedSession::class,
            EnsureOperationalScope::class,
        ]);

    }

    public function test_editable_master_data_paginates_the_applied_search_and_keeps_legacy_collection(): void {
        $this->withSession([])->withCookie(config("session.cookie"), session()->getId())->withCredentials();
        $companyId = DB::table("companies")->value("id");
        foreach(range(1, 15) as $number) {
            DB::table("company_settings")->insert([
                "company_id" => $companyId, "group" => "qa_system_cursor", "key" => sprintf("setting_%02d", $number),
                "value" => "1", "value_type" => "string", "status" => $number <= 13 ? "active" : "inactive",
                "description" => $number === 13 ? "cursor QA similar" : "cursor QA % real",
            ]);
        }

        $route = route("master_data.list", ["resource" => "company-settings"]);
        $this->getJson($route)->assertOk()->assertJsonMissingPath("data.pagination_type");
        $first = $this->getJson($route."?".http_build_query([
            "pagination" => "cursor", "sort_direction" => "desc", "word" => "cursor QA %", "status" => "active",
        ]))->assertOk()->assertJsonPath("data.pagination_type", "cursor")->assertJsonPath("data.count", 10)
            ->assertJsonPath("data.data.0.key", "setting_12")->json("data");
        $this->getJson($first["next_page_url"])->assertOk()->assertJsonPath("data.count", 2)
            ->assertJsonPath("data.data.0.key", "setting_02")->assertJsonPath("data.data.1.key", "setting_01")
            ->assertJsonPath("data.next_page_url", null);

        $this->getJson(str_replace("status=active", "status=inactive", $first["next_page_url"]))
            ->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $this->getJson($route."?".http_build_query(["word" => " cursor QA % ", "status" => "inactive", "sort_direction" => "asc"]))
            ->assertOk()->assertJsonCount(2, "data")->assertJsonPath("data.0.key", "setting_14");
        $this->getJson($route."?status=pending")->assertUnprocessable()->assertJsonValidationErrors("status");
        $this->getJson($route."?".http_build_query(["word" => str_repeat("a", 256)]))
            ->assertUnprocessable()->assertJsonValidationErrors("word");
    }

    public function test_record_rules_return_field_errors_without_changing_saved_masters(): void {
        $document = IdentityDocumentType::query()->where("code", "ruc")->firstOrFail();
        $payload = [
            "code" => $document->code, "name" => $document->name, "status" => "inactive",
            "is_searchable" => (bool) $document->is_searchable, "min_length" => $document->min_length,
            "max_length" => $document->max_length,
        ];

        $this->patchJson(route("master_data.update", ["resource" => "identity-documents", "id" => $document->id]), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors("status");
        $this->postJson(route("master_data.store", ["resource" => "identity-documents"]), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors("code");
        $this->assertDatabaseHas("identity_document_types", ["id" => $document->id, "status" => $document->status]);

        $this->postJson(route("master_data.store", ["resource" => "company-settings"]), [
            "group" => "qa_config", "key" => "api_token", "value" => "invalid", "value_type" => "string", "status" => "active",
        ])->assertUnprocessable()->assertJsonValidationErrors("key");
        $this->assertDatabaseMissing("company_settings", ["group" => "qa_config", "key" => "api_token"]);
    }

    public function test_company_settings_search_matches_the_display_label_and_preserves_status_filter(): void {
        $this->withSession([])->withCookie(config("session.cookie"), session()->getId())->withCredentials();
        DB::table("company_settings")->insert([
            "company_id" => DB::table("companies")->value("id"),
            "group" => "qa_config", "key" => "allow_automatic_checkout",
            "value" => "false", "value_type" => "boolean", "status" => "active",
        ]);
        $route = route("master_data.list", ["resource" => "company-settings"]);
        $filters = ["pagination" => "cursor", "word" => "SALIDA AUTOMATICA DE CLIENTES", "sort_direction" => "desc"];

        $this->getJson($route."?".http_build_query($filters + ["status" => "active"]))
            ->assertOk()->assertJsonPath("data.pagination_type", "cursor")->assertJsonPath("data.count", 1)
            ->assertJsonPath("data.data.0.group", "customer_attendance")
            ->assertJsonPath("data.data.0.key", "allow_automatic_checkout");
        $this->getJson($route."?".http_build_query($filters + ["status" => "inactive"]))
            ->assertOk()->assertJsonPath("data.count", 0);
    }

    public function test_fingerprint_setting_follows_the_tenant_module_without_persisting_a_manual_value(): void {

        $key = AutomaticMasterDataService::CUSTOMER_FINGERPRINT_REGISTRATION;
        $moduleId = (int) DB::table("sub_sections")
            ->where("dom_route", "tracking_attendances.index")
            ->value("id");

        $this->setModuleStatus($moduleId, "inactive");
        $this->assertFalse(AutomaticMasterDataService::enabled($key));

        $this->getJson(route("master_data.list", ["resource" => "automatic"]))
            ->assertOk()
            ->assertJsonPath("data.0.code", $key)
            ->assertJsonPath("data.0.value", false);
        $this->getJson(route("master_data.list", ["resource" => "automatic", "status" => "inactive", "word" => "huella"]))
            ->assertOk()->assertJsonCount(1, "data")->assertJsonPath("data.0.code", $key);
        $this->getJson(route("master_data.list", ["resource" => "automatic", "status" => "active", "word" => "huella"]))
            ->assertOk()->assertJsonCount(0, "data");

        $this->postJson(route("master_data.store", ["resource" => "automatic"]), [
            "code" => $key,
            "name" => "Valor manual",
            "status" => "active",
        ])->assertForbidden();

        $this->getJson(route("customers.initParams"))
            ->assertOk()
            ->assertJsonPath("config.automatic.{$key}", false)
            ->assertJsonPath("config.biometricDevices.records", []);

        $this->postJson(route("customers.registerBiometricFingerprint", ["id" => 1]), [])
            ->assertForbidden();

        $this->setModuleStatus($moduleId, "active");

        $this->assertTrue(AutomaticMasterDataService::enabled($key));

        $this->getJson(route("master_data.list", ["resource" => "automatic"]))
            ->assertOk()
            ->assertJsonPath("data.0.value", true);

        $this->getJson(route("customers.initParams"))
            ->assertOk()
            ->assertJsonPath("config.automatic.{$key}", true);

        $this->postJson(route("customers.registerBiometricFingerprint", ["id" => 1]), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["biometric_device_id"]);

        $this->setModuleStatus($moduleId, "inactive");

        $this->assertFalse(AutomaticMasterDataService::enabled($key));

    }

    public function test_favorites_follow_the_tenant_module_and_disappear_when_it_is_disabled(): void {

        $key = AutomaticMasterDataService::MENU_FAVORITES;
        $moduleId = (int) DB::table("sub_sections")
            ->where("dom_route", "favorites.index")
            ->value("id");

        $this->setModuleStatus($moduleId, "inactive");
        $this->assertFalse(AutomaticMasterDataService::enabled($key));
        $this->get(route("home.index"))
            ->assertOk()
            ->assertDontSee('id="brFabFavoritesToggle"', false);
        $this->get(route("favorites.index"))->assertForbidden();

        $this->setModuleStatus($moduleId, "active");

        $this->assertTrue(AutomaticMasterDataService::enabled($key));
        $this->assertTrue(collect(AutomaticMasterDataService::list())
            ->firstWhere("code", $key)["value"]);

        $this->get(route("home.index"))
            ->assertOk()
            ->assertSee('id="brFabFavoritesToggle"', false);
        $this->get(route("favorites.index"))
            ->assertOk()
            ->assertSee('data-fg-favorites-settings', false)
            ->assertDontSee('data-search-label="Mis favoritos"', false)
            ->assertDontSee('data-navigation-group="Mi cuenta"', false);

        $this->setModuleStatus($moduleId, "inactive");

        $this->assertFalse(AutomaticMasterDataService::enabled($key));
        $this->assertFalse(RolePermissionService::canAccessRoute(Auth::user(), "favorites.index"));
        $this->assertFalse(collect(AutomaticMasterDataService::list())
            ->firstWhere("code", $key)["value"]);

        $this->get(route("home.index"))
            ->assertOk()
            ->assertDontSee('id="brFabFavoritesToggle"', false)
            ->assertDontSee('id="brFabFavoritesPanel"', false);
        $this->get(route("favorites.index"))->assertForbidden();
        $this->getJson(route("favorites.initParams"))->assertForbidden();
        $this->patchJson(route("favorites.update", ["id" => 0]), [])->assertForbidden();

    }

    public function test_favorites_accept_analytics_without_adding_home_or_the_preferences_page(): void {

        $modules = DB::table("sub_sections")
            ->whereIn("dom_route", ["home.index", "favorites.index", "dashboard.index"])
            ->pluck("id", "dom_route");
        $preference = [
            "show_only_favorites" => false,
            "show_descriptions" => true,
            "is_favorite" => true,
        ];

        $this->patchJson(route("favorites.update", $modules["dashboard.index"]), $preference)
            ->assertSuccessful()
            ->assertJsonPath("data.preferences.config_companies_sub_sections", [
                "show_only_favorites" => false,
                "show_descriptions" => true,
                "sub_sections" => [[
                    "sub_section_id" => (int) $modules["dashboard.index"],
                    "visible_in_menu" => true,
                    "is_favorite" => true,
                ]],
            ]);

        foreach(["home.index", "favorites.index"] as $route) {
            $this->patchJson(route("favorites.update", $modules[$route]), $preference)
                ->assertForbidden();
        }

    }

    private function setModuleStatus(int $moduleId, string $status): void {

        $this->assertGreaterThan(0, $moduleId);
        DB::table("companies_sub_sections")
            ->where("company_id", 1)
            ->where("sub_section_id", $moduleId)
            ->update(["status" => $status]);
        CompanySectionService::clearTenantCache();

    }

}
