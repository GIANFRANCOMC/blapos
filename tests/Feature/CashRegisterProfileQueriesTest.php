<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Finance\{CashRegister, CashSession};
use App\Models\System\Organizations\{User};
use App\Services\System\Finance\{CashMovementService, MiscExpenseService};
use DomainException;
use Illuminate\Database\Eloquent\{ModelNotFoundException};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashRegisterProfileQueriesTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $register;
    private int $other;
    private int $session;
    private int $otherSession;
    private int $branch;
    private int $currency;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = (int) DB::table("roles")->insertGetId(["slug" => "profile-queries-test", "name" => "Profile queries test", "status" => "active", "is_full_access" => false]);
        foreach([100 => ["history"], 102 => ["view"], 109 => ["view"]] as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions), "status" => "active"]);
        $this->actor->update(["role_id" => $role]);
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $this->register = (int) DB::table("cash_registers")->value("id");
        $this->branch = (int) DB::table("cash_registers")->where("id", $this->register)->value("branch_id");
        $this->currency = (int) DB::table("currencies")->where("code", "PEN")->value("id");
        $this->other = (int) CashRegister::query()->create(["branch_id" => $this->branch, "code" => "PROFILE-OTHER", "name" => "Other register", "status" => "active"])->id;
        $this->session = $this->seedSession($this->register);
        $this->otherSession = $this->seedSession($this->other);
    }

    public function test_scoped_queries_keep_all_related_matches_and_ten_row_cursor_without_transporting_the_context_again(): void {
        $movementIds = $expenseIds = [];
        foreach(range(1, 23) as $index) {
            $movementIds[] = $this->seedMovement($this->session);
            $expenseIds[] = $this->seedExpense($this->session, $index === 1 ? null : $this->branch);
        }
        $this->seedMovement($this->otherSession);
        $this->seedExpense($this->otherSession, $this->branch);
        $unassigned = $this->seedExpense(null, $this->branch);
        $filters = ["search" => "Relacionado Ñ", "date_from" => "2026-12-03", "date_to" => "2026-12-03"];
        foreach(["movements" => $movementIds, "miscExpenses" => $expenseIds] as $panel => $expected) {
            DB::enableQueryLog();
            $first = $this->getJson($this->path($panel)."?".http_build_query(["filter" => $filters]))->assertOk()->assertJsonCount(10, "data.data")->assertJsonPath("data.per_page", 10);
            $table = $panel === "movements" ? "cash_movements" : "misc_expenses";
            $queries = collect(DB::getQueryLog())->pluck("query")->filter(fn($sql) => str_contains($sql, "from `".$table."`"));
            DB::disableQueryLog();
            $this->assertTrue($queries->contains(fn($sql) => str_contains($sql, "limit 11")));
            foreach($queries as $sql) {
                $this->assertStringNotContainsString("count(", strtolower($sql));
                $this->assertStringNotContainsString("offset", strtolower($sql));
            }
            foreach(["branch", "branch_id", "register", "created_by", "updated_at", "current_amount"] as $field) $first->assertJsonMissingPath("data.data.0.".$field);
            if($panel === "movements") {
                $first->assertJsonMissingPath("data.data.0.cash_session");
                $this->assertSame(["id", "name"], array_keys($first->json("data.data.0.user")));
            }else {
                $this->assertSame(["id", "status"], array_keys($first->json("data.data.0.cash_session")));
                $this->assertSame(["id", "name"], array_keys($first->json("data.data.0.responsible_user")));
            }
            $second = $this->getJson($first->json("data.next_page_url"))->assertOk()->assertJsonCount(10, "data.data");
            $third = $this->getJson($second->json("data.next_page_url"))->assertOk()->assertJsonCount(3, "data.data");
            $this->assertSame($first->json("data.data"), $this->getJson($second->json("data.prev_page_url"))->assertOk()->json("data.data"));
            $this->assertSame(array_reverse($expected), [...array_column($first->json("data.data"), "id"), ...array_column($second->json("data.data"), "id"), ...array_column($third->json("data.data"), "id")]);
            $this->assertStringNotContainsString("word", $first->json("data.next_page_url"));

            $ascendingFilters = $filters + ["sort_direction" => "asc"];
            $firstAscending = $this->getJson($this->path($panel)."?".http_build_query(["filter" => $ascendingFilters]))->assertOk()->assertJsonCount(10, "data.data");
            $secondAscending = $this->getJson($firstAscending->json("data.next_page_url"))->assertOk()->assertJsonCount(10, "data.data");
            $thirdAscending = $this->getJson($secondAscending->json("data.next_page_url"))->assertOk()->assertJsonCount(3, "data.data");
            $this->assertSame($firstAscending->json("data.data"), $this->getJson($secondAscending->json("data.prev_page_url"))->assertOk()->json("data.data"));
            $this->assertSame($expected, [...array_column($firstAscending->json("data.data"), "id"), ...array_column($secondAscending->json("data.data"), "id"), ...array_column($thirdAscending->json("data.data"), "id")]);
            $this->getJson($this->path($panel)."?".http_build_query(["filter" => $filters, "cursor" => $firstAscending->json("data.next_cursor")]))->assertUnprocessable()->assertJsonValidationErrors("cursor");
            if($panel === "movements") {
                $exported = app(CashMovementService::class)->registerMovementsForExport($this->register, $ascendingFilters, (int) $this->actor->id);
                $this->assertSame($expected, $exported->pluck("id")->all());
            }

            $otherPanel = $panel === "movements" ? "miscExpenses" : "movements";
            $this->getJson($this->path($otherPanel)."?".http_build_query(["filter" => $filters, "cursor" => $first->json("data.next_cursor")]))->assertUnprocessable()->assertJsonValidationErrors("cursor");
        }
        $global = $this->getJson("/cash-registers/movements/expenses?".http_build_query(["filter" => ["search" => "Relacionado Ñ"]]))->assertOk()->assertJsonCount(10, "data.data");
        $ids = array_column($global->json("data.data"), "id");
        while($global->json("data.next_page_url")) {
            $global = $this->getJson($global->json("data.next_page_url"))->assertOk();
            array_push($ids, ...array_column($global->json("data.data"), "id"));
        }
        $this->assertCount(25, $ids);
        $this->assertContains($unassigned, $ids);
    }

    public function test_scoped_financial_services_revalidate_the_path_and_closed_turn_under_their_transaction_lock(): void {
        $before = [DB::table("cash_movements")->count(), DB::table("misc_expenses")->count()];
        $movement = ["cash_session_id" => $this->otherSession, "movement_type" => "income", "amount" => "1.00"];
        try {
            app(CashMovementService::class)->registerMovement((int) $this->actor->id, $movement, $this->register);
            $this->fail("A session from another register must not receive this movement.");
        }catch(ModelNotFoundException) {
            $this->assertSame($before, [DB::table("cash_movements")->count(), DB::table("misc_expenses")->count()]);
        }
        DB::table("cash_sessions")->where("id", $this->session)->update(["status" => "closed", "closed_at" => now()]);
        foreach(["movement", "expense"] as $operation) {
            try {
                if($operation === "movement") app(CashMovementService::class)->registerMovement((int) $this->actor->id, array_replace($movement, ["cash_session_id" => $this->session]), $this->register);
                else MiscExpenseService::create((int) $this->actor->id, ["cash_session_id" => $this->session, "currency_id" => $this->currency, "amount" => "1.00", "expense_date" => "2026-12-03", "concept" => "Closed turn"], $this->register);
                $this->fail("The scoped operation must recheck the turn after locking it.");
            }catch(DomainException $exception) {
                $this->assertStringContainsString("ya se cerró", $exception->getMessage());
                $this->assertSame($before, [DB::table("cash_movements")->count(), DB::table("misc_expenses")->count()]);
            }
        }
    }

    private function seedSession(int $register): int {
        return (int) CashSession::query()->create(["branch_id" => $this->branch, "cash_register_id" => $register, "opened_by" => $this->actor->id, "opened_at" => "2026-12-03 08:00:00", "opening_amount" => 0, "expected_amount" => 0, "counted_amount" => 0, "difference_amount" => 0, "status" => "open"])->id;
    }

    private function seedMovement(int $session): int {
        return (int) DB::table("cash_movements")->insertGetId(["branch_id" => $this->branch, "cash_session_id" => $session, "user_id" => $this->actor->id, "movement_type" => "income", "origin_type" => "cash_manual", "amount" => "1.25", "reference" => "Relacionado Ñ", "occurred_at" => "2026-12-03 12:00:00", "status" => "active"]);
    }

    private function seedExpense(?int $session, ?int $branch): int {
        return (int) DB::table("misc_expenses")->insertGetId(["branch_id" => $branch, "cash_session_id" => $session, "currency_id" => $this->currency, "responsible_user_id" => $this->actor->id, "expense_date" => "2026-12-03", "concept" => "Relacionado Ñ", "amount" => "1.25", "status" => "active"]);
    }

    private function path(string $panel): string {
        return "/cash-registers/".$this->register."/".($panel === "miscExpenses" ? "movements/expenses" : $panel);
    }
}
