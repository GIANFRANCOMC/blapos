<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Auth, DB};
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
        $second = $this->branch("SUC-VIGENCIA", "Sucursal con vigencia breve");
        $this->grant([43], [$selected, $second]);
        $page = $this->get("/tracking-attendances")->assertOk()
            ->assertSee('data-public-attendance-url="/tracking-attendances/public-access/__branch__"', false)
            ->assertSee('data-public-attendance-validity=', false);
        $validity = json_decode($page->viewData("mountData")["public-attendance-validity"], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1440, $validity["defaultMinutes"]);
        $this->assertSame([5, 15, 60, 240, 720, 1440, 2880, 10080], array_column($validity["options"], "minutes"));
        $this->assertSame("24 horas", array_column($validity["options"], "label", "minutes")[1440]);
        $this->getJson("/branches/{$selected}/public-attendance-link")->assertForbidden();
        $this->getJson("/branches/init-params")->assertForbidden()
            ->assertJsonMissingPath("config.branchAttendanceLinkRoute")
            ->assertJsonMissingPath("config.branchAttendanceLinkValidity");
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
        $this->getJson("http://{$tenantHost}/tracking-attendances/public-access/{$selected}?format=json")
            ->assertOk()->assertJsonPath("data.url", $link)
            ->assertJsonPath("data.expires_at", now()->addDay()->toIso8601String());

        $shortIssuer = "http://{$tenantHost}/tracking-attendances/public-access/{$second}";
        foreach(["4", "10081", "15.5", "texto"] as $invalid) {
            $this->getJson("{$shortIssuer}?expires_in_minutes={$invalid}")->assertUnprocessable()
                ->assertJsonValidationErrors("expires_in_minutes")->assertHeaderMissing("Location");
        }
        $shortLink = $this->get("{$shortIssuer}?expires_in_minutes=15")->assertFound()->headers->get("Location");
        $this->assertSame($tenantHost, parse_url($shortLink, PHP_URL_HOST));
        $this->assertSame("/tests/tracking-attendances/access/{$second}", parse_url($shortLink, PHP_URL_PATH));

        $copyExpiry = now()->addMinutes(240);
        $copyResponse = $this->getJson("{$shortIssuer}?expires_in_minutes=240&format=json")
            ->assertOk()->assertJsonPath("bool", true)
            ->assertJsonPath("data.expires_at", $copyExpiry->toIso8601String())
            ->assertHeaderMissing("Location");
        $this->assertTrue($copyResponse->headers->hasCacheControlDirective("private"));
        $this->assertTrue($copyResponse->headers->hasCacheControlDirective("no-store"));
        $copyLink = $copyResponse->json("data.url");
        $this->assertSame($tenantHost, parse_url($copyLink, PHP_URL_HOST));
        $this->assertSame("/tests/tracking-attendances/access/{$second}", parse_url($copyLink, PHP_URL_PATH));
        parse_str(parse_url($copyLink, PHP_URL_QUERY) ?? "", $copyQuery);
        $this->assertSame((string) $copyExpiry->timestamp, $copyQuery["expires"] ?? null);
        $this->assertNotEmpty($copyQuery["signature"] ?? null);
        $this->getJson("{$shortIssuer}?expires_in_minutes=4&format=json")->assertUnprocessable()
            ->assertJsonValidationErrors("expires_in_minutes")->assertJsonMissingPath("data.url");

        Auth::guard()->forgetUser();
        $this->assertGuest();
        $expiresAt = now()->addDay()->timestamp;
        $this->get($link)->assertOk()
            ->assertSee(json_encode("/tests/tracking-attendances/qr-camera"), false)
            ->assertSessionHas("_public_attendance_access", ["branch_id" => $selected, "expires_at" => $expiresAt])
            ->assertViewHas("publicAttendanceAccess", [
                "branch_id" => $selected, "branch_name" => "Sucursal seleccionada", "branch_address" => null, "expires_at" => $expiresAt,
            ]);
        $shortExpiresAt = now()->addMinutes(15)->timestamp;
        $this->get($shortLink)->assertOk()
            ->assertSessionHas("_public_attendance_access", ["branch_id" => $second, "expires_at" => $shortExpiresAt])
            ->assertViewHas("publicAttendanceAccess", [
                "branch_id" => $second, "branch_name" => "Sucursal con vigencia breve", "branch_address" => null, "expires_at" => $shortExpiresAt,
            ]);
        $this->get($copyLink)->assertOk()
            ->assertSessionHas("_public_attendance_access", ["branch_id" => $second, "expires_at" => $copyExpiry->timestamp])
            ->assertViewHas("publicAttendanceAccess", [
                "branch_id" => $second, "branch_name" => "Sucursal con vigencia breve", "branch_address" => null, "expires_at" => $copyExpiry->timestamp,
            ]);
        $this->getJson(str_replace($tenantHost, "other-tenant-fixture.blapos.test", $link))->assertForbidden();

        $editedLink = str_replace("/access/{$selected}?", "/access/".($selected + 1)."?", $link);
        $this->getJson($editedLink)->assertForbidden();

        $this->travel(1)->days();
        $this->travel(1)->seconds();
        $this->getJson($link)->assertForbidden();
        $this->assertSame($before, DB::table("attendances")->count());
    }

    public function test_branches_grant_does_not_authorize_the_attendance_issuer(): void {
        $selected = $this->branch("SUC-CONSULTA", "Sucursal de consulta");
        $this->grant([60], [$selected]);
        $this->getJson("/tracking-attendances")->assertForbidden();
        $this->getJson("/tracking-attendances/public-access/{$selected}?expires_in_minutes=15")->assertForbidden();
        $this->getJson("/tracking-attendances/public-access/{$selected}?expires_in_minutes=15&format=json")
            ->assertForbidden()->assertJsonMissingPath("data.url");
        $init = $this->getJson("/branches/init-params")->assertOk()
            ->assertJsonPath("config.branchAttendanceLinkRoute", "/branches/__branch__/public-attendance-link")
            ->assertJsonPath("config.branchAttendanceLinkValidity.defaultMinutes", 1440);
        $options = $init->json("config.branchAttendanceLinkValidity.options");
        $this->assertSame([5, 15, 60, 240, 720, 1440, 2880, 10080], array_column($options, "minutes"));
        $this->assertSame("24 horas", array_column($options, "label", "minutes")[1440]);

        $signedLinks = [];
        $before = DB::table("attendances")->count();
        $issueUrl = "https://attendance-fixture.blapos.test/branches/{$selected}/public-attendance-link";
        foreach([[null, 1440], [240, 240], [1, 5], [11000, 10080]] as [$requested, $minutes]) {
            $requestUrl = $requested === null ? $issueUrl : "{$issueUrl}?expires_in_minutes={$requested}";
            $issued = $this->getJson($requestUrl)
                ->assertOk()->assertJsonPath("bool", true)
                ->assertJsonPath("data.expires_at", now()->addMinutes($minutes)->toIso8601String())
                ->assertJsonStructure(["data" => ["url", "expires_at"]]);
            $this->assertTrue($issued->headers->hasCacheControlDirective("private"));
            $this->assertTrue($issued->headers->hasCacheControlDirective("no-store"));
            $signedLinks[$minutes] = $issued->json("data.url");
        }

        Auth::guard()->forgetUser();
        $this->assertGuest();
        foreach($signedLinks as $minutes => $link) {
            $this->assertSame("https", parse_url($link, PHP_URL_SCHEME));
            $this->assertSame("attendance-fixture.blapos.test", parse_url($link, PHP_URL_HOST));
            $this->assertSame("/tests/tracking-attendances/access/{$selected}", parse_url($link, PHP_URL_PATH));
            $expiresAt = now()->addMinutes($minutes)->timestamp;
            $this->get($link)->assertOk()
                ->assertSessionHas("_public_attendance_access", ["branch_id" => $selected, "expires_at" => $expiresAt])
                ->assertViewHas("publicAttendanceAccess", [
                    "branch_id" => $selected, "branch_name" => "Sucursal de consulta", "branch_address" => null, "expires_at" => $expiresAt,
                ]);
        }
        $this->assertSame($before, DB::table("attendances")->count());
    }

    public function test_both_issuers_reject_branches_outside_the_actor_scope_or_inactive(): void {
        $selected = $this->branch("SUC-AUTORIZADA", "Sucursal autorizada");
        $outside = $this->branch("SUC-RESTRINGIDA", "Sucursal restringida");
        $inactive = $this->branch("SUC-INACTIVA", "Sucursal inactiva", "inactive");
        $this->grant([43, 60], [$selected, $inactive]);

        foreach([$outside, $inactive] as $id) {
            $this->getJson("/tracking-attendances/public-access/{$id}?expires_in_minutes=15")->assertNotFound()->assertHeaderMissing("Location");
            $this->getJson("/tracking-attendances/public-access/{$id}?expires_in_minutes=15&format=json")
                ->assertNotFound()->assertJsonMissingPath("data.url");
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
        foreach($modules as $module) {
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "status" => "active"]);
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
