<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{Company, User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CompanySettingsEditorTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private Company $company;
    private User $actor;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->company = Company::query()->sole();
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
    }

    public function test_company_capability_is_current_and_the_editor_exposes_no_api_token(): void {
        $this->company->update(["token_api_misc" => "secreto-de-prueba"]);
        app(TenantCompanyContext::class)->forget();
        $config = route("companies.initParams", [], false);

        $this->getJson($config)->assertOk()->assertJsonPath("config.actions.update", true)
            ->assertJsonPath("config.brandingUpload.extensions", ["png", "jpg", "jpeg"])
            ->assertJsonMissingPath("config.company.records.0.token_api_misc");

        $companyRole = DB::table("roles")->insertGetId([
            "slug" => "company-module-test", "name" => "Configuración de empresa", "status" => "active", "is_full_access" => false,
        ]);
        DB::table("role_sub_sections")->insert([
            "role_id" => $companyRole, "sub_section_id" => 70, "status" => "active",
        ]);
        $this->actor->update(["role_id" => $companyRole]);
        $this->actor->unsetRelations();
        RolePermissionService::clearRoleCache($companyRole);

        $this->getJson($config)->assertOk()->assertJsonPath("config.actions.update", true)
            ->assertJsonMissingPath("config.company.records.0.token_api_misc");
        $this->patchJson($this->updateRoute(), $this->payload())->assertOk();
        DB::table("role_sub_sections")->where("role_id", $companyRole)->update(["status" => "inactive"]);
        RolePermissionService::clearRoleCache($companyRole);
        $this->getJson($config)->assertForbidden();
        $this->patchJson($this->updateRoute(), $this->payload())->assertForbidden();
    }

    public function test_patch_can_clear_optional_fields_and_keeps_omitted_data(): void {
        $this->company->update(["address" => "Miraflores", "telephone" => "999123456", "description" => "Descripción existente"]);
        $this->company->socialsMedia()->create(["type" => "facebook", "link" => "https://example.test/anterior"]);
        $this->company->socialsMedia()->create(["type" => "instagram", "link" => "https://example.test/conservar"]);

        $this->patchJson($this->updateRoute(), $this->payload() + ["address" => "  ", "facebook" => null])
            ->assertOk()
            ->assertJsonPath("company.address", null)
            ->assertJsonMissingPath("company.token_api_misc");
        $this->assertDatabaseHas("companies", ["id" => $this->company->id, "address" => null, "telephone" => "999123456", "description" => "Descripción existente"]);
        $this->assertDatabaseHas("company_socials_media", ["company_id" => $this->company->id, "type" => "facebook", "link" => ""]);
        $this->assertDatabaseHas("company_socials_media", ["company_id" => $this->company->id, "type" => "instagram", "link" => "https://example.test/conservar"]);
        $this->patchJson(route("companies.update", ["id" => $this->company->id + 1], false), $this->payload())->assertNotFound();
    }

    public function test_invalid_document_contact_and_file_are_reported_before_writing(): void {
        $this->patchJson($this->updateRoute(), array_replace($this->payload(), [
            "document_number" => "ruc-no-numérico",
            "email" => "no-es-un-correo",
            "facebook" => "sin-protocolo",
            "instagram" => "https://example.test/".str_repeat("a", 2048),
            "logomark" => "archivo-inválido",
        ]))->assertUnprocessable()->assertJsonValidationErrors(["document_number", "email", "facebook", "instagram", "logomark"]);

        $this->assertDatabaseHas("companies", ["id" => $this->company->id, "document_number" => $this->company->document_number]);
    }

    private function updateRoute(): string {
        return route("companies.update", ["id" => $this->company->id], false);
    }

    private function payload(): array {
        return $this->company->only(["identity_document_type_id", "document_number", "legal_name", "commercial_name", "status"]);
    }
}
