<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Branches\{BranchConfigService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class BranchCashRegisterTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $branch;
    private int $register;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->branch = (int) DB::table("branches")->value("id");
        $this->register = (int) DB::table("cash_registers")->value("id");
        $this->actingAs($this->actor);
        $this->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
    }

    public function test_configuration_lives_only_in_branches_with_minimal_fresh_capabilities(): void {
        $this->assertFalse(Route::has("cash_registers.store"));
        $this->postJson("/cash-registers", [])->assertStatus(405);
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.actions.create", false);
        $this->assertFalse(property_exists(BranchConfigService::getInitParams("main", (int) $this->actor->id)->config, "cashRegisterActions"));
        $this->getJson("/branches/init-params")->assertOk()->assertJsonPath("config.cashRegisterActions", ["view" => true, "create" => true, "update" => true])->assertJsonPath("config.actions", ["create" => true, "update" => true]);
        $page = $this->getJson($this->path())->assertOk()->assertJsonPath("data.branch.id", $this->branch)->assertJsonPath("data.actions", ["create" => true, "update" => true]);
        $this->assertEqualsCanonicalizing(["id", "code", "name", "is_main", "status", "has_open_session"], array_keys($page->json("data.records.0")));
        foreach(["current_amount", "open_session", "created_by", "sessions", "movements"] as $field) $page->assertJsonMissingPath("data.records.0.".$field);
    }

    public function test_branch_cash_configuration_requires_both_modules(): void {
        $money = $this->financialSnapshot();
        foreach([[60], [100], [60, 100]] as $index => $grants) {
            $this->role($grants);
            $navigation = CompanySectionService::getNavigationSections((int) $this->actor->role_id)->flatMap->subSections;
            $this->assertSame(in_array(100, $grants, true), $navigation->contains("id", 100));
            if(in_array(60, $grants, true)) {
                $this->getJson("/branches/init-params")->assertOk()->assertJsonPath("config.actions", ["create" => true, "update" => true]);
            }
            $allowed = count($grants) === 2;
            $this->getJson($this->path())->assertStatus($allowed ? 200 : 403);
            $this->postJson($this->path(), $this->payload("Caja permiso {$index}"))->assertStatus($allowed ? 201 : 403);
            $this->patchJson($this->path($this->register), $this->payload("Principal permiso {$index}", true))->assertStatus($allowed ? 200 : 403);
            $this->assertSame($money, $this->financialSnapshot());
        }
    }

    public function test_path_context_validation_and_tenant_uniqueness_do_not_change_financial_records(): void {
        $before = $this->financialSnapshot();
        foreach(["company_id", "tenant_id", "branch_id", "register_id", "cash_register_id"] as $field) {
            $value = $field === "branch_id" ? $this->branch : ($field === "cash_register_id" || $field === "register_id" ? $this->register : 1);
            $this->postJson($this->path(), $this->payload("Contexto") + [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson($this->path($this->register), $this->payload("Contexto", true) + [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $created = $this->postJson($this->path(), $this->payload("Caja nombre Ñ") + ["code" => "BOX-NAME"])->assertCreated()->json("data.id");
        $this->postJson($this->path(), $this->payload("Caja nombre Ñ"))->assertUnprocessable()->assertJsonValidationErrors("name");
        $this->postJson($this->path(), $this->payload("Otra caja") + ["code" => "BOX-NAME"])->assertUnprocessable()->assertJsonValidationErrors("code");
        $this->patchJson($this->path((int) $created), $this->payload("Caja corregida"))->assertOk()->assertJsonPath("data.code", "BOX-NAME");
        $this->assertDatabaseHas("cash_registers", ["id" => $created, "branch_id" => $this->branch, "created_by" => $this->actor->id, "updated_by" => $this->actor->id]);
        $this->assertSame($before, $this->financialSnapshot());
    }

    public function test_open_turn_allows_identity_corrections_but_protects_state_and_principal(): void {
        $this->seedOpenTurn();
        $before = $this->financialSnapshot();
        $this->patchJson($this->path($this->register), $this->payload("Nombre corregido", true) + ["code" => "CORRECTED"])->assertOk();
        $this->patchJson($this->path($this->register), $this->payload("Nombre corregido", false))->assertUnprocessable()->assertJsonPath("bool", false);
        $secondary = $this->postJson($this->path(), $this->payload("Secundaria"))->assertCreated()->json("data.id");
        $this->patchJson($this->path((int) $secondary), $this->payload("Secundaria", true))->assertUnprocessable();
        $this->patchJson($this->path($this->register), array_replace($this->payload("Nombre corregido", false), ["status" => "inactive"]))->assertUnprocessable();
        $this->assertDatabaseHas("cash_registers", ["id" => $this->register, "is_main" => true, "status" => "active"]);
        $this->assertSame($before, $this->financialSnapshot());
    }

    public function test_scope_blocks_foreign_boxes_and_never_demotes_an_inaccessible_principal(): void {
        $secondary = (int) DB::table("cash_registers")->insertGetId(["branch_id" => $this->branch, "name" => "Secundaria restringida", "is_main" => false, "status" => "active"]);
        $outside = (int) DB::table("branches")->insertGetId(["company_id" => 1, "internal_code" => "SUC-OTHER", "name" => "Sucursal ajena", "status" => "active"]);
        $foreign = (int) DB::table("cash_registers")->insertGetId(["branch_id" => $outside, "name" => "Caja ajena", "status" => "active"]);
        $role = $this->role([60, 100]);
        DB::table("roles")->where("id", $role)->update(["branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $this->branch, "status" => "active"]);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        $this->getJson($this->path())->assertOk()->assertJsonCount(2, "data.records");
        $this->getJson("/branches/list")->assertOk()->assertJsonCount(1, "data");
        $this->getJson("/branches/{$outside}/cash-registers")->assertNotFound();
        $this->patchJson($this->path($foreign), $this->payload("No trasladar"))->assertNotFound();
        $this->postJson($this->path(), $this->payload("Caja de la sucursal"))->assertCreated()->assertJsonPath("data.visible_in_scope", true);
        $this->getJson($this->path())->assertOk()->assertJsonCount(3, "data.records");

        $this->actor->update(["cash_register_scope_mode" => "restricted"]);
        DB::table("user_cash_registers")->insert(["user_id" => $this->actor->id, "cash_register_id" => $secondary, "status" => "active"]);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        $this->patchJson($this->path($secondary), $this->payload("Secundaria restringida", true))->assertForbidden();
        $this->assertDatabaseHas("cash_registers", ["id" => $this->register, "is_main" => true]);
        $this->assertDatabaseHas("cash_registers", ["id" => $secondary, "is_main" => false]);
        $created = $this->postJson($this->path(), $this->payload("Caja pendiente de asignación"))->assertCreated()->assertJsonPath("data.visible_in_scope", false);
        $this->assertStringContainsString("asignarla a tu alcance", $created->json("msg"));
        $this->getJson($this->path())->assertOk()->assertJsonCount(1, "data.records");
        $this->patchJson($this->path((int) $created->json("data.id")), $this->payload("No asignada"))->assertNotFound();
        $this->assertDatabaseMissing("user_cash_registers", ["user_id" => $this->actor->id, "cash_register_id" => $created->json("data.id")]);
    }

    public function test_branch_edit_scopes_the_target_and_validates_nullable_fields_and_status(): void {
        $outside = (int) DB::table("branches")->insertGetId([
            "company_id" => 1, "internal_code" => "SUC-FUERA", "name" => "Sucursal fuera de alcance", "status" => "active",
        ]);
        $role = $this->role([60]);
        DB::table("roles")->where("id", $role)->update(["branch_scope_mode" => "restricted"]);
        DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $this->branch, "status" => "active"]);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        DB::table("branches")->where("id", $this->branch)->update([
            "email" => "sede@example.test", "address" => "Dirección inicial", "capacity" => 20,
        ]);
        $request = [
            "internal_code" => DB::table("branches")->where("id", $this->branch)->value("internal_code"),
            "name" => "Sucursal autorizada", "status" => "active",
        ];
        $route = route("branches.update", ["id" => $this->branch]);

        $this->patchJson(route("branches.update", ["id" => $outside]), [])->assertNotFound();
        $this->assertDatabaseHas("branches", ["id" => $outside, "name" => "Sucursal fuera de alcance"]);
        $this->patchJson($route, $request + ["capacity" => 2_147_483_648])
            ->assertUnprocessable()->assertJsonValidationErrors("capacity");
        $this->patchJson($route, $request + ["email" => null, "company_id" => 999])
            ->assertOk()->assertJsonPath("bool", true);
        $this->assertDatabaseHas("branches", [
            "id" => $this->branch, "company_id" => 1, "name" => "Sucursal autorizada", "email" => null,
            "address" => "Dirección inicial", "capacity" => 20, "updated_by" => $this->actor->id,
        ]);

        $this->patchJson($route, array_replace($request, ["status" => "inactive"]))
            ->assertOk()->assertJsonPath("bool", true);
        $this->assertDatabaseHas("branches", ["id" => $this->branch, "status" => "inactive"]);
    }

    private function role(array $grants): int {
        $role = (int) DB::table("roles")->insertGetId(["slug" => "branch-cash-".bin2hex(random_bytes(3)), "name" => "Branch cash test", "status" => "active", "is_full_access" => false]);
        foreach($grants as $module) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "status" => "active"]);
        $this->actor->update(["role_id" => $role]);
        $this->actor->unsetRelations();
        AccessScopeService::clearUserCache((int) $this->actor->id);
        RolePermissionService::clearRoleCache($role);

        return $role;
    }

    private function payload(string $name, bool $main = false): array {
        return ["name" => $name, "is_main" => $main, "status" => "active"];
    }

    private function path(?int $register = null): string {
        return "/branches/{$this->branch}/cash-registers".($register === null ? "" : "/{$register}");
    }

    private function seedOpenTurn(): void {
        DB::table("cash_sessions")->insert(["branch_id" => $this->branch, "cash_register_id" => $this->register, "opened_by" => $this->actor->id, "opened_at" => now(), "opening_amount" => "100", "status" => "open"]);
    }

    private function financialSnapshot(): array {
        $snapshot = [];
        foreach(["cash_sessions", "cash_movements", "cash_session_payments", "misc_expenses"] as $table) $snapshot[$table] = DB::table($table)->orderBy("id")->get()->toJson();

        return $snapshot;
    }
}
