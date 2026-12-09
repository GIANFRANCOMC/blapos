<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Helpers\System\{Numbers};
use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Finance\{CashRegister, CashSession};
use App\Models\System\Organizations\{User};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashRegisterSummaryTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $register;
    private int $other;
    private int $branch;
    private int $responsible;
    private int $payment;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->responsible = (int) $admin->id;
        $role = (int) DB::table("roles")->insertGetId(["slug" => "summary-reader", "name" => "Summary reader", "status" => "active", "is_full_access" => false]);
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 103, "actions" => '["view"]', "status" => "active"]);
        $this->actor = $admin->replicate();
        $this->actor->email = "summary-reader@example.test";
        $this->actor->document_number = "97770004";
        $this->actor->role_id = $role;
        $this->actor->save();
        $this->actor->unsetRelations();
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->register = (int) DB::table("cash_registers")->value("id");
        $this->branch = (int) DB::table("cash_registers")->where("id", $this->register)->value("branch_id");
        $this->other = (int) CashRegister::query()->create(["branch_id" => $this->branch, "code" => "SUMMARY-OTHER", "name" => "Other summary register", "status" => "active"])->id;
        $this->payment = (int) DB::table("payment_methods")->where("code", "CASH")->value("id");
    }

    public function test_summary_preserves_closed_snapshots_live_open_balance_payment_precision_and_all_filters_for_the_selected_register(): void {
        $closed = $this->seedSession($this->register, "closed", "2026-12-01 10:00:00", "115.50");
        $this->movement($closed, null, "100.00", "opening");
        $this->movement($closed, $this->payment, "25.75");
        $this->movement($closed, $this->payment, "-10.25", "expense");
        $this->movement($closed, $this->payment, "99.00", "income", "canceled");
        DB::table("cash_session_payments")->insert(["cash_session_id" => $closed, "payment_method_id" => $this->payment, "payment_method_name" => "Efectivo", "expected_amount" => "15.50", "counted_amount" => "15.50", "difference_amount" => 0]);
        $open = $this->seedSession($this->register, "open", "2026-12-02 10:00:00", "999.00");
        $this->movement($open, null, "100.00", "opening");
        $this->movement($open, $this->payment, "20.00");
        $this->movement($open, $this->payment, "-5.00", "expense");
        $outside = $this->seedSession($this->other, "closed", "2026-12-01 10:00:00", "9000.00");
        $this->movement($outside, null, "9000.00", "opening");
        $first = $this->getJson($this->path())->assertOk()->assertJsonPath("data.session_count", 2)
            ->assertJsonPath("data.totals", ["opening" => "200.00", "expected" => "230.50", "counted" => "115.50", "difference" => "0.00"]);
        $this->assertSame(["session_count", "payments", "totals"], array_keys($first->json("data")));
        $this->assertSame([null => "200.00", $this->payment => "30.50"], collect($first->json("data.payments"))->pluck("amount", "payment_method_id")->all());
        $this->read(["payment_method_id" => $this->payment])->assertOk()->assertJsonPath("data.session_count", 2)
            ->assertJsonPath("data.totals", ["opening" => "0.00", "expected" => "30.50", "counted" => "15.50", "difference" => "0.00"]);
        $this->read(["status" => "closed"])->assertOk()->assertJsonPath("data.session_count", 1)->assertJsonPath("data.totals.expected", "115.50");
        $this->read(["status" => "open"])->assertOk()->assertJsonPath("data.session_count", 1)->assertJsonPath("data.totals.expected", "115.00")->assertJsonPath("data.totals.counted", "0.00");
        $this->read(["date_from" => "2026-12-02", "date_to" => "2026-12-02"])->assertOk()->assertJsonPath("data.session_count", 1)->assertJsonPath("data.totals.expected", "115.00");
        $this->read(["search" => "Unicode Ñ", "user_id" => $this->responsible])->assertOk()->assertJsonPath("data.session_count", 2);
        $this->read(["user_id" => $this->actor->id])->assertOk()->assertJsonPath("data.session_count", 0);
        $this->read(["date_from" => "2026-12-03"])->assertOk()->assertJsonPath("data.session_count", 0)->assertJsonPath("data.payments", [])
            ->assertJsonPath("data.totals", ["opening" => "0.00", "expected" => "0.00", "counted" => "0.00", "difference" => "0.00"]);
        $this->assertSame("999.00", Numbers::storage(DB::table("cash_sessions")->where("id", $open)->value("expected_amount")));
    }

    public function test_summary_rejects_pagination_context_overrides_and_cross_panel_permissions_without_loading_other_register_options(): void {
        $this->getJson($this->path()."/init-params")->assertOk()->assertJsonStructure(["data" => ["paymentMethods", "statuses"]])
            ->assertJsonMissingPath("data.registers")->assertJsonMissingPath("data.branches")->assertJsonMissingPath("data.openSession");
        foreach(["cursor" => "foreign-token", "page" => 1, "per_page" => 10] as $key => $value) $this->getJson($this->path()."?".http_build_query([$key => $value]))->assertUnprocessable()->assertJsonValidationErrors($key);
        foreach([["cash_register_id" => $this->other], ["branch_id" => $this->branch], ["company_id" => 1], ["tenant_id" => 1], ["register_id" => $this->other]] as $override) $this->getJson($this->path()."?".http_build_query($override))->assertUnprocessable();
        $this->read(["cash_register_id" => $this->other])->assertUnprocessable();
        $this->read(["date_from" => "2026-12-03", "date_to" => "2026-12-01"])->assertUnprocessable();
        foreach(["sessions", "movements", "movements/expenses"] as $panel) $this->getJson("/cash-registers/".$this->register."/".$panel)->assertForbidden();
        $this->postJson("/cash-registers", [])->assertStatus(405);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has("cash_registers.store"));
        $this->postJson("/cash-registers/sessions/open", [])->assertForbidden();
    }

    private function read(array $filters) {
        return $this->getJson($this->path()."?".http_build_query(["filter" => $filters]));
    }

    private function path(): string {
        return "/cash-registers/".$this->register."/summary";
    }

    private function seedSession(int $register, string $status, string $date, string $expected): int {
        return (int) CashSession::query()->create(["branch_id" => $this->branch, "cash_register_id" => $register, "opened_by" => $this->responsible, "closed_by" => $status === "closed" ? $this->responsible : null,
            "opened_at" => $date, "closed_at" => $status === "closed" ? $date : null, "opening_amount" => "100.00", "expected_amount" => $expected,
            "counted_amount" => $status === "closed" ? $expected : 0, "difference_amount" => 0, "status" => $status, "observation" => "Unicode Ñ"])->id;
    }

    private function movement(int $session, ?int $method, string $amount, string $type = "income", string $status = "active"): void {
        DB::table("cash_movements")->insert(["branch_id" => $this->branch, "cash_session_id" => $session, "user_id" => $this->responsible, "payment_method_id" => $method, "movement_type" => $type, "origin_type" => "cash_manual", "amount" => $amount, "occurred_at" => "2026-12-02 10:00:00", "status" => $status]);
    }
}
