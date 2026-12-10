<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Auth, DB, URL};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class SystemPublicAttendanceLinkTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->withoutVite();
        $this->freezeSecond();
    }

    public function test_attendance_operator_can_issue_a_signed_link_for_the_selected_branch_without_access_to_branches(): void {
        $selected = $this->branch("SUC-PUBLICA", "Sucursal seleccionada");
        $this->grant([43 => ["view", "create"]], [$selected]);
        $this->get("/tracking-attendances")->assertOk()
            ->assertSee('data-public-attendance-url="/tracking-attendances/public-access/__branch__"', false);
        $this->getJson("/branches/{$selected}/public-attendance-link")->assertForbidden();
        $before = DB::table("attendances")->count();
        $tenantHost = "attendance-fixture.blapos.test";

        $response = $this->get("http://{$tenantHost}/tracking-attendances/public-access/{$selected}")->assertFound();
        $link = $response->headers->get("Location");
        $this->assertSame($tenantHost, parse_url($link, PHP_URL_HOST));
        $this->assertSame("/tests/tracking-attendances/access/{$selected}", parse_url($link, PHP_URL_PATH));
        foreach(["private", "no-store"] as $directive) {
            $this->assertTrue($response->headers->hasCacheControlDirective($directive));
        }
        $response->assertHeader("Pragma", "no-cache");

        Auth::guard()->forgetUser();
        $this->assertGuest();
        $expiresAt = now()->addDay()->timestamp;
        $this->get($link)->assertOk()
            ->assertSessionHas("_public_attendance_access", ["branch_id" => $selected, "expires_at" => $expiresAt])
            ->assertViewHas("publicAttendanceAccess", [
                "branch_id" => $selected, "branch_name" => "Sucursal seleccionada", "branch_address" => null, "expires_at" => $expiresAt,
            ]);
        $this->getJson(str_replace($tenantHost, "other-tenant-fixture.blapos.test", $link))->assertForbidden();

        $legacyExpiry = now()->addMinutes(5);
        $legacyLink = URL::temporarySignedRoute("legacy.guest.tracking_attendances.signed", $legacyExpiry, [
            "company_slug" => "tests", "branch" => $selected,
        ]);
        $this->assertSame("/tests/tracking_attendances/access/{$selected}", parse_url($legacyLink, PHP_URL_PATH));
        $this->get($legacyLink)->assertOk()
            ->assertSee(json_encode("/tests/tracking-attendances/qr-camera"), false)
            ->assertSessionHas("_public_attendance_access", ["branch_id" => $selected, "expires_at" => $legacyExpiry->timestamp]);
        $editedLink = str_replace("/access/{$selected}?", "/access/".($selected + 1)."?", $legacyLink);
        $this->getJson($editedLink)->assertForbidden();
        $this->travel(6)->minutes();
        $this->getJson($legacyLink)->assertForbidden();

        $this->travel(1)->days();
        $this->travel(1)->seconds();
        $this->getJson($link)->assertForbidden();
        $this->assertSame($before, DB::table("attendances")->count());
    }

    public function test_read_only_attendance_role_cannot_issue_links_from_attendance(): void {
        $selected = $this->branch("SUC-CONSULTA", "Sucursal de consulta");
        $this->grant([43 => ["view"], 60 => ["view"]], [$selected]);
        $this->get("/tracking-attendances")->assertOk()
            ->assertDontSee("data-public-attendance-url=", false);
        $this->getJson("/tracking-attendances/public-access/{$selected}")->assertForbidden();

        foreach([1 => 5, 11000 => 10080] as $requested => $minutes) {
            $this->getJson("/branches/{$selected}/public-attendance-link?expires_in_minutes={$requested}")
                ->assertOk()->assertJsonPath("bool", true)
                ->assertJsonPath("data.expires_at", now()->addMinutes($minutes)->toIso8601String())
                ->assertJsonStructure(["data" => ["url", "expires_at"]]);
        }
    }

    public function test_both_issuers_reject_branches_outside_the_actor_scope_or_inactive(): void {
        $selected = $this->branch("SUC-AUTORIZADA", "Sucursal autorizada");
        $outside = $this->branch("SUC-RESTRINGIDA", "Sucursal restringida");
        $inactive = $this->branch("SUC-INACTIVA", "Sucursal inactiva", "inactive");
        $this->grant([43 => ["view", "create"], 60 => ["view"]], [$selected, $inactive]);

        foreach([$outside, $inactive] as $id) {
            $this->getJson("/tracking-attendances/public-access/{$id}")->assertNotFound()->assertHeaderMissing("Location");
            $this->getJson("/branches/{$id}/public-attendance-link")->assertNotFound()->assertJsonMissingPath("data.url");
        }
        $this->getJson("/tracking-attendances/public-access/sede")->assertNotFound();
    }

    private function branch(string $code, string $name, string $status = "active"): int {
        return (int) DB::table("branches")->insertGetId([
            "company_id" => app(TenantCompanyContext::class)->id(),
            "internal_code" => $code,
            "name" => $name,
            "status" => $status,
        ]);
    }

    private function grant(array $modules, array $branches): void {
        $role = DB::table("roles")->insertGetId([
            "slug" => "attendance-operator",
            "name" => "Operador de asistencia",
            "status" => "active",
            "is_full_access" => false,
            "branch_scope_mode" => "restricted",
        ]);
        foreach($modules as $module => $actions) {
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions), "status" => "active"]);
        }
        foreach($branches as $branch) {
            DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $branch, "status" => "active"]);
        }
        $this->actor->update(["role_id" => $role]);
        $this->actor->unsetRelations();
        AccessScopeService::clearUserCache((int) $this->actor->id);
        $this->actingAs($this->actor);
    }
}
