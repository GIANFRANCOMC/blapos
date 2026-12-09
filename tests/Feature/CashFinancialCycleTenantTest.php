<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashFinancialCycleTenantTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $references = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", config("database.connections.mysql.database"));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $admin = User::query()->where("email", "admin@example.test")->firstOrFail();
            $admin->update(["name" => "Finance admin ".$source]);
            $branch = (int) DB::table("branches")->value("id");
            $register = CashRegister::create(["branch_id" => $branch, "code" => "CYCLE-".$source, "name" => "Financial cycle ".$source, "is_main" => false, "status" => "active"]);
            $otherBranch = (array) DB::table("branches")->where("id", $branch)->first();
            unset($otherBranch["id"]);
            $otherBranch["internal_code"] = "OTHER-".$source;
            $otherBranch["name"] = "Restricted branch ".$source;
            $otherBranchId = (int) DB::table("branches")->insertGetId($otherBranch);
            $outside = CashRegister::create(["branch_id" => $otherBranchId, "code" => "OUTSIDE-".$source, "name" => "Outside scope ".$source, "is_main" => false, "status" => "active"]);
            $users = [];
            foreach(["operator" => [100 => ["view", "history", "operate"], 102 => ["view", "create"], 103 => ["view"], 109 => ["view", "create", "operate"]], "viewer" => [100 => ["view"], 102 => ["view"], 109 => ["view"]]] as $kind => $grants) {
                $role = (int) DB::table("roles")->insertGetId(["slug" => "financial-".$kind, "name" => "Financial ".$kind, "is_full_access" => false, "branch_scope_mode" => "restricted", "cash_register_scope_mode" => "restricted", "status" => "active"]);
                foreach($grants as $module => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $module, "actions" => json_encode($actions, JSON_THROW_ON_ERROR), "status" => "active"]);
                DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $branch, "status" => "active"]);
                DB::table("role_cash_registers")->insert(["role_id" => $role, "cash_register_id" => (int) DB::table("cash_registers")->where("is_main", true)->value("id"), "status" => "active"]);
                DB::table("role_cash_registers")->insert(["role_id" => $role, "cash_register_id" => $register->id, "status" => "active"]);
                $user = $admin->replicate();
                $user->role_id = $role;
                $user->email = $kind."@example.test";
                $user->document_number = $kind === "operator" ? "90000771" : "90000772";
                $user->password = "password";
                $user->save();
                $users[$kind] = (int) $user->id;
            }
            $this->references[$source] = ["branch" => $branch, "main" => (int) DB::table("cash_registers")->where("is_main", true)->value("id"), "register" => (int) $register->id, "outside_branch" => $otherBranchId, "outside_register" => (int) $outside->id,
                "currency" => (int) DB::table("currencies")->where("code", "PEN")->value("id"), "method" => (int) DB::table("payment_methods")->where("code", "cash")->value("id"), "users" => $users];
            $this->assertGreaterThan(0, $this->references[$source]["currency"]);
            $this->assertGreaterThan(0, $this->references[$source]["method"]);
            for($i = 0; $i < 23; $i++) {
                $when = now()->subDays(2)->startOfDay()->addMinutes($i);
                $session = (int) DB::table("cash_sessions")->insertGetId(["branch_id" => $branch, "cash_register_id" => $register->id, "opened_by" => $admin->id, "closed_by" => $admin->id, "opened_at" => $when, "closed_at" => $when->copy()->addMinute(), "opening_amount" => "100.00", "expected_amount" => "100.00", "counted_amount" => "100.00", "difference_amount" => "0.00", "status" => "closed", "observation" => "PRIVATE HISTORY ".$source]);
                foreach([["opening", "100.00"], ["closing", "0.00"]] as [$type, $amount]) DB::table("cash_movements")->insert(["branch_id" => $branch, "cash_session_id" => $session, "user_id" => $admin->id, "movement_type" => $type, "origin_type" => "cash_session", "origin_id" => $session, "amount" => $amount, "occurred_at" => $when, "status" => "active"]);
            }
        }
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_open_movements_expense_cancel_and_close_keep_exact_amounts_in_each_tenant(): void {
        $historyQuery = http_build_query(["filter" => ["status" => "closed", "date_from" => now()->subDays(2)->toDateString(), "date_to" => now()->subDays(2)->toDateString()], "per_page" => 10]);
        $historyCursor = null;
        foreach(["a", "b"] as $source) {
            $this->login($source, "operator");
            $path = "/".$this->references[$source]["register"]."/sessions";
            $page = $this->getJson($this->url($source, $path)."?".$historyQuery)->assertOk()->assertJsonCount(10, "data.data");
            $this->assertSame("Finance admin ".$source, $page->json("data.data.0.opened_by.name"));
            $this->assertNotSame("Finance admin ".($source === "a" ? "b" : "a"), $page->json("data.data.0.opened_by.name"));
            if($source === "a") $historyCursor = $page->json("data.next_cursor");
            else $this->getJson($this->url($source, $path)."?".$historyQuery."&cursor=".urlencode($historyCursor))->assertUnprocessable();
            $this->getJson($this->url($source, "/".$this->references[$source]["main"]."/sessions")."?".$historyQuery."&cursor=".urlencode($page->json("data.next_cursor")))->assertUnprocessable();
        }
        $completed = [];
        foreach(["a", "b"] as $source) {
            $this->login($source, "operator");
            $refs = $this->references[$source];
            if($source === "b") {
                $this->postJson($this->url($source, "/".$refs["register"]."/movements"), ["cash_session_id" => $completed["a"]["session"], "movement_type" => "income", "amount" => "1.00"])->assertForbidden();
                $this->assertSame(23, DB::table("cash_sessions")->count());
            }
            $opened = $this->postJson($this->url($source, "/sessions/open"), ["cash_register_id" => $refs["register"], "opening_amount" => "100.00", "observation" => "QA cycle ".$source])->assertOk()->assertJsonPath("bool", true);
            $session = (int) $opened->json("data.id");
            $this->assertAmount(10000, DB::table("cash_movements")->where("cash_session_id", $session)->sole()->amount);
            $this->postJson($this->url($source, "/sessions/open"), ["cash_register_id" => $refs["register"], "opening_amount" => "100.00"])->assertUnprocessable();
            $this->assertSame(24, DB::table("cash_sessions")->count());
            foreach([["income", "25.75", 2575], ["expense", "10.25", -1025]] as [$type, $amount, $expected]) {
                $response = $this->postJson($this->url($source, "/".$refs["register"]."/movements"), ["cash_session_id" => $session, "payment_method_id" => $refs["method"], "movement_type" => $type, "amount" => $amount, "reference" => "CYCLE ".$type])->assertOk()->assertJsonPath("bool", true);
                $this->assertAmount($expected, DB::table("cash_movements")->where("id", $response->json("data.id"))->value("amount"));
            }
            $expense = $this->postJson($this->url($source, "/movements/expenses"), $this->expense($refs, $session, "12.50"))->assertCreated()->assertJsonPath("bool", true)->json("data.id");
            $this->assertAmount(-1250, DB::table("cash_movements")->where("origin_type", "misc_expense")->where("origin_id", $expense)->value("amount"));
            $preview = $this->getJson($this->url($source, "/sessions/{$session}/close-preview"))->assertOk();
            $this->assertAmount(10300, $preview->json("data.expected_amount"));
            $this->patchJson($this->url($source, "/movements/expenses/{$expense}/cancel"), [])->assertOk()->assertJsonPath("data.status", "canceled");
            $this->patchJson($this->url($source, "/movements/expenses/{$expense}/cancel"), [])->assertUnprocessable();
            $preview = $this->getJson($this->url($source, "/sessions/{$session}/close-preview"))->assertOk();
            $this->assertAmount(11550, $preview->json("data.expected_amount"));
            $this->assertCount(2, $preview->json("data.payments"));
            foreach($preview->json("data.payments") as $payment) $this->assertAmount($payment["payment_method_id"] === null ? 10000 : 1550, $payment["expected_amount"]);
            $this->postJson($this->url($source, "/sessions/close"), ["cash_session_id" => $session, "payments" => [["payment_method_id" => null, "counted_amount" => "100.00"], ["payment_method_id" => $refs["method"], "counted_amount" => "15.50"]], "observation" => "QA exact closure"])->assertOk()->assertJsonPath("data.status", "closed");
            $stored = DB::table("cash_sessions")->where("id", $session)->sole();
            $this->assertAmount(10000, $stored->opening_amount);
            $this->assertAmount(11550, $stored->expected_amount);
            $this->assertAmount(11550, $stored->counted_amount);
            $this->assertAmount(0, $stored->difference_amount);
            $this->assertSame($refs["users"]["operator"], (int) $stored->opened_by);
            $this->assertSame($refs["users"]["operator"], (int) $stored->closed_by);
            $this->assertSame("canceled", DB::table("misc_expenses")->where("id", $expense)->value("status"));
            $this->assertSame("canceled", DB::table("cash_movements")->where("origin_type", "misc_expense")->where("origin_id", $expense)->value("status"));
            $this->assertSame(5, DB::table("cash_movements")->where("cash_session_id", $session)->count());
            $this->assertSame(2, DB::table("cash_session_payments")->where("cash_session_id", $session)->count());
            $ledger = DB::table("cash_movements")->where("cash_session_id", $session)->where("status", "active")->pluck("amount");
            $this->assertSame(11550, $ledger->sum(fn($value) => $this->cents($value)));
            $scopedFilters = ["filter" => ["date_from" => now()->toDateString(), "date_to" => now()->toDateString()]];
            $this->getJson($this->url($source, "/".$refs["register"]."/movements")."?".http_build_query($scopedFilters + ["per_page" => 10]))->assertOk()->assertJsonCount(4, "data.data");
            $summary = $this->getJson($this->url($source, "/".$refs["register"]."/summary")."?".http_build_query($scopedFilters))->assertOk();
            $this->assertAmount(11550, $summary->json("data.totals.expected"));
            $this->assertAmount(11550, $summary->json("data.totals.counted"));
            $this->assertAmount(0, $summary->json("data.totals.difference"));
            $this->getJson($this->url($source, "/movements/expenses")."?".http_build_query(["filter" => ["status" => "canceled", "search" => "CYCLE"], "per_page" => 10]))->assertOk()->assertJsonCount(1, "data.data");
            $this->getJson($this->url($source, "/{$refs['register']}/sessions")."?".http_build_query(["filter" => ["status" => "closed", "date_from" => now()->toDateString(), "date_to" => now()->toDateString()], "per_page" => 10]))->assertOk()->assertJsonCount(1, "data.data");
            $completed[$source] = ["session" => $session, "snapshot" => $this->financialSnapshot()];
        }
        foreach(["a", "b"] as $source) {
            $this->fixture->connect($source);
            $this->assertSame($completed[$source]["snapshot"], $this->financialSnapshot());
        }
    }

    public function test_viewer_scope_decimal_and_closed_session_rejections_do_not_write_money(): void {
        $this->login("a", "viewer");
        $this->getJson($this->url("a", "/".$this->references["a"]["register"]."/sessions"))->assertForbidden();
        $before = $this->financialSnapshot();
        foreach(["/sessions/open", "/sessions/close", "/".$this->references["a"]["register"]."/movements", "/movements/expenses"] as $path) $this->postJson($this->url("a", $path), [])->assertForbidden();
        $this->patchJson($this->url("a", "/movements/expenses/1/cancel"), [])->assertForbidden();
        $this->assertSame($before, $this->financialSnapshot());
        $this->login("a", "operator");
        $refs = $this->references["a"];
        $this->postJson($this->url("a", "/sessions/open"), ["cash_register_id" => $refs["outside_register"], "opening_amount" => "100.00"])->assertForbidden();
        $this->postJson($this->url("a", "/sessions/open"), ["cash_register_id" => $refs["register"], "opening_amount" => "-1.00"])->assertUnprocessable();
        $this->assertSame($before, $this->financialSnapshot());
        $session = (int) $this->postJson($this->url("a", "/sessions/open"), ["cash_register_id" => $refs["register"], "opening_amount" => "100.00"])->assertOk()->json("data.id");
        $opened = $this->financialSnapshot();
        $this->postJson($this->url("a", "/".$refs["register"]."/movements"), ["cash_session_id" => $session, "movement_type" => "income", "amount" => "25.7511"])->assertUnprocessable();
        $this->postJson($this->url("a", "/movements/expenses"), array_replace($this->expense($refs, $session, "4.00"), ["cash_source" => "unlinked", "cash_session_id" => null, "branch_id" => $refs["outside_branch"]]))->assertForbidden();
        $this->assertSame($opened, $this->financialSnapshot());
        $expense = (int) $this->postJson($this->url("a", "/movements/expenses"), $this->expense($refs, $session, "4.00"))->assertCreated()->json("data.id");
        $this->postJson($this->url("a", "/sessions/close"), ["cash_session_id" => $session, "counted_amount" => "96.00"])->assertOk();
        $closed = $this->financialSnapshot();
        $this->patchJson($this->url("a", "/movements/expenses/{$expense}/cancel"), [])->assertUnprocessable()->assertJsonPath("bool", false);
        $this->postJson($this->url("a", "/".$refs["register"]."/movements"), ["cash_session_id" => $session, "movement_type" => "income", "amount" => "1.00"])->assertUnprocessable();
        $this->postJson($this->url("a", "/sessions/close"), ["cash_session_id" => $session, "counted_amount" => "96.00"])->assertUnprocessable();
        $this->postJson($this->url("a", "/movements/expenses"), $this->expense($refs, $session, "1.00"))->assertUnprocessable();
        $this->assertSame($closed, $this->financialSnapshot());
    }

    private function expense(array $refs, int $session, string $amount): array {
        return ["cash_source" => "register", "cash_session_id" => $session, "payment_method_id" => $refs["method"], "currency_id" => $refs["currency"], "expense_date" => now()->toDateString(), "concept" => "CYCLE expense", "amount" => $amount];
    }

    private function login(string $source, string $kind): void {
        if($this->loggedSource !== null) {
            auth("web")->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, "/logout"))->assertRedirect();
        }
        auth("web")->forgetUser();
        $this->post($this->fixture->url($source, "/login"), ["email" => $kind."@example.test", "password" => "password"])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function url(string $source, string $suffix): string {
        auth("web")->forgetUser();

        return $this->fixture->url($source, "/cash-registers".$suffix);
    }

    private function financialSnapshot(): array {
        $result = [];
        foreach(["cash_sessions", "cash_movements", "misc_expenses", "cash_session_payments", "cash_session_inventory_counts"] as $table) $result[$table] = DB::table($table)->orderBy("id")->get()->map(static fn($row) => (array) $row)->all();

        return $result;
    }

    private function cents(mixed $value): int {
        $this->assertMatchesRegularExpression('/\A-?[0-9]+(?:\.[0-9]+)?\z/D', (string) $value);
        $negative = str_starts_with((string) $value, "-");
        [$whole, $fraction] = array_pad(explode(".", ltrim((string) $value, "-"), 2), 2, "");
        $this->assertSame("", trim(substr($fraction, 2), "0"), "Unexpected precision beyond cents.");

        return ($negative ? -1 : 1) * ((int) $whole * 100 + (int) substr(str_pad($fraction, 2, "0"), 0, 2));
    }

    private function assertAmount(int $expectedCents, mixed $value): void {
        $this->assertSame($expectedCents, $this->cents($value));
    }
}
