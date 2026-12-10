<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Finance\{CashRegister, CashSession};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashRegisterSessionsTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $role;
    private int $register;
    private int $other;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->role = (int) DB::table("roles")->insertGetId(["slug" => "register-history-test", "name" => "Register history", "is_full_access" => false, "status" => "active"]);
        $this->actor->update(["role_id" => $this->role]);
        $this->actingAs($this->actor);
        $this->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->register = (int) DB::table("cash_registers")->value("id");
        $this->other = (int) CashRegister::query()->create(["branch_id" => DB::table("branches")->value("id"), "name" => "Other register", "code" => "HISTORY-OTHER", "status" => "active"])->id;
        $this->grant(["history"]);
    }

    public function test_register_history_keeps_text_date_status_payment_filters_and_exact_cursor_pages(): void {
        $payment = (int) DB::table("payment_methods")->where("code", "CASH")->value("id");
        $ids = [];
        foreach(range(1, 23) as $number) {
            $id = $this->historySession($this->register, "Coincidencia Ñ / % exacta", "closed", "2026-12-01 12:00:00");
            $ids[] = $id;
            DB::table("cash_session_payments")->insert(["cash_session_id" => $id, "payment_method_id" => $payment, "payment_method_name" => "Efectivo", "expected_amount" => "15.50", "counted_amount" => "15.50", "difference_amount" => 0]);
        }
        $this->historySession($this->other, "Coincidencia Ñ / % exacta");
        $this->historySession($this->register, "Coincidencia Ñ / % exacta", "canceled");
        $this->historySession($this->register, "Coincidencia Ñ / % exacta", "closed", "2026-11-01 12:00:00");
        $this->historySession($this->register, "Other observation");
        $filters = ["search" => "Coincidencia Ñ", "status" => "closed", "date_from" => "2026-12-01", "date_to" => "2026-12-01", "payment_method_id" => $payment];
        DB::enableQueryLog();
        $first = $this->getJson($this->path()."?".http_build_query(["filter" => $filters]))->assertOk()
            ->assertJsonPath("data.pagination_type", "cursor")->assertJsonCount(10, "data.data")->assertJsonPath("data.per_page", 10);
        $queries = collect(DB::getQueryLog())->pluck("query")->filter(fn($sql) => str_contains($sql, "from `cash_sessions`"));
        DB::disableQueryLog();
        $this->assertTrue($queries->contains(fn($sql) => str_contains($sql, "limit 11")));
        foreach($queries as $sql) {
            $this->assertStringNotContainsString("count(", strtolower($sql));
            $this->assertStringNotContainsString("offset", strtolower($sql));
        }
        foreach(["register", "branch", "observation", "created_by", "updated_at", "active_movement_total"] as $field) $first->assertJsonMissingPath("data.data.0.".$field);
        $first->assertJsonMissingPath("data.total");
        $second = $this->getJson($first->json("data.next_page_url"))->assertOk()->assertJsonCount(10, "data.data");
        $this->assertSame($first->json("data.data"), $this->getJson($second->json("data.prev_page_url"))->assertOk()->json("data.data"));
        $third = $this->getJson($second->json("data.next_page_url"))->assertOk()->assertJsonCount(3, "data.data")->assertJsonPath("data.has_next_page", false);
        $seen = [...array_column($first->json("data.data"), "id"), ...array_column($second->json("data.data"), "id"), ...array_column($third->json("data.data"), "id")];
        $this->assertSame(array_reverse($ids), $seen);
        $this->assertCount(23, array_unique($seen));
        $this->assertStringNotContainsString("cash_register_id", $first->json("data.next_page_url"));
        $this->getJson($this->path()."?".http_build_query(["filter" => ["status" => "open"]]))->assertOk()->assertJsonCount(0, "data.data")->assertJsonPath("data.next_cursor", null);
    }

    public function test_history_only_directory_hides_balances_and_does_not_grant_cash_mutations(): void {
        $session = $this->historySession($this->register, "Conteo de inventario", "open");
        $inventory = "/cash-registers/sessions/{$session}/inventory-count";
        $this->get("/cash-registers")->assertOk();
        $params = $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.actions", ["view" => false, "history" => true, "create" => false, "operate" => false]);
        $params->assertJsonPath("config.paymentMethods", [])->assertJsonMissingPath("config.inventoryCountRoutes");
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonMissingPath("data.0.open_session")->assertJsonMissingPath("data.0.current_amount")->assertJsonMissingPath("data.0.is_open");
        $this->getJson($this->path()."/init-params")->assertOk()->assertJsonStructure(["data" => ["paymentMethods", "statuses"]]);
        $this->postJson("/cash-registers", [])->assertMethodNotAllowed();
        $this->assertFalse(Route::has("cash_registers.store"));
        foreach(["/cash-registers/sessions/open", "/cash-registers/sessions/close"] as $path) $this->postJson($path, [])->assertForbidden();
        $this->getJson("/cash-registers/sessions/1/close-preview")->assertForbidden();
        $this->getJson($inventory)->assertForbidden();
        $this->grant(["view"]);
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonStructure(["data" => [["current_amount", "is_open", "open_session"]]]);
        $this->getJson($this->path())->assertForbidden();
        $this->getJson($this->path()."/init-params")->assertForbidden();
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonMissingPath("config.inventoryCountRoutes");
        $this->getJson($inventory)->assertForbidden();
        $this->putJson($inventory, [])->assertForbidden();
        $this->postJson($inventory."/use-system-stock")->assertForbidden();
        $this->grant(["operate"]);
        $this->get("/cash-registers")->assertOk();
        $template = "/cash-registers/sessions/__SESSION__/inventory-count";
        $this->getJson("/cash-registers/init-params")->assertOk()->assertJsonPath("config.inventoryCountRoutes", [
            "page" => $template,
            "save" => $template,
            "fill" => $template."/use-system-stock",
        ]);
        $this->getJson($inventory."?pending_only=no")->assertUnprocessable()->assertJsonValidationErrors("pending_only");
        $this->getJson("/cash-registers/list")->assertOk()->assertJsonStructure(["data" => [["is_open", "open_session"]]])->assertJsonMissingPath("data.0.current_amount");
        $this->getJson($this->path())->assertForbidden();
        foreach(["cash_sessions.index", "cash_sessions.initParams", "cash_sessions.list"] as $route) $this->assertFalse(Route::has($route));
    }

    public function test_cursor_is_bound_to_the_register_actor_filters_and_current_operational_scope(): void {
        foreach(range(1, 12) as $number) $this->historySession($this->register, "Bound cursor");
        $first = $this->getJson($this->path())->assertOk();
        $token = $first->json("data.next_cursor");
        $otherActor = $this->actor->replicate();
        $otherActor->email = "another-history-actor@example.test";
        $otherActor->document_number = "98887776";
        $otherActor->save();
        $this->actingAs($otherActor);
        $this->getJson($first->json("data.next_page_url"))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $this->actingAs($this->actor);
        $this->getJson($this->path($this->other)."?".http_build_query(["cursor" => $token]))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $this->getJson($this->path()."?".http_build_query(["cursor" => $token, "filter" => ["status" => "closed"]]))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $this->getJson($this->path()."?cursor=tampered")->assertUnprocessable()->assertJsonValidationErrors("cursor");
        foreach([["per_page" => 11], ["page" => 2], ["filter" => ["cash_register_id" => $this->other]], ["filter" => ["branch_id" => DB::table("cash_registers")->where("id", $this->register)->value("branch_id")]], ["filter" => ["date_from" => "2026-12-02", "date_to" => "2026-12-01"]]] as $bad) $this->getJson($this->path()."?".http_build_query($bad))->assertUnprocessable();
        DB::table("roles")->where("id", $this->role)->update(["cash_register_scope_mode" => "restricted"]);
        DB::table("role_cash_registers")->insert(["role_id" => $this->role, "cash_register_id" => $this->register, "status" => "active"]);
        RolePermissionService::clearRoleCache($this->role);
        $this->getJson($first->json("data.next_page_url"))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        $this->getJson($this->path())->assertOk();
        $this->getJson($this->path($this->other))->assertNotFound();
        $this->getJson($this->path($this->other)."/init-params")->assertNotFound();
        $this->grant(["view"]);
        $this->getJson($first->json("data.next_page_url"))->assertForbidden();
    }

    private function historySession(int $register, string $text, string $status = "closed", string $opened = "2026-12-01 12:00:00"): int {
        return (int) CashSession::query()->create(["branch_id" => DB::table("cash_registers")->where("id", $register)->value("branch_id"), "cash_register_id" => $register, "opened_by" => $this->actor->id, "closed_by" => $this->actor->id, "opened_at" => $opened, "closed_at" => "2026-12-01 13:00:00", "opening_amount" => "10.00", "expected_amount" => "15.50", "counted_amount" => "15.50", "difference_amount" => 0, "status" => $status, "observation" => $text])->id;
    }

    private function path(?int $register = null): string {
        return "/cash-registers/".($register ?? $this->register)."/sessions";
    }

    private function grant(array $actions): void {
        DB::table("role_sub_sections")->updateOrInsert(["role_id" => $this->role, "sub_section_id" => 100], ["actions" => json_encode($actions), "status" => "active"]);
        RolePermissionService::clearRoleCache($this->role);
        CompanySectionService::clearCache($this->role);
    }
}
