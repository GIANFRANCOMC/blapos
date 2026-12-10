<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CashCloseInventoryBatchTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    public function test_primary_register_resumes_counts_and_closes_only_after_reviewing_all_current_stock(): void {
        $this->provisionSystemDatabase();
        $actor = User::query()->where("email", "admin@example.test")->sole();
        $this->actingAs($actor)->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);

        $register = DB::table("cash_registers")->where("is_main", true)->sole();
        $warehouse = (int) DB::table("warehouses")->where("branch_id", $register->branch_id)->value("id");
        $method = (int) DB::table("payment_methods")->where("code", "CASH")->value("id");
        $this->seedStock($warehouse, 1, 500);

        $base = "/cash-registers/sessions";
        $opened = $this->postJson($base."/open", ["cash_register_id" => $register->id, "opening_amount" => 0])->assertOk();
        $session = (int) $opened->json("data.id");
        $path = $base."/".$session."/inventory-count";
        foreach([["sale", "sale", 8, "Venta QA"], ["withdrawal", "sale_refund", -2, "QA-REF-1"], ["withdrawal", "sale_refund", -2, "QA-REF-2"]] as [$type, $source, $amount, $reference]) {
            DB::table("cash_movements")->insert([
                "branch_id" => $register->branch_id, "cash_session_id" => $session, "payment_method_id" => $method,
                "user_id" => $actor->id, "movement_type" => $type, "origin_type" => $source,
                "amount" => $amount, "reference" => $reference, "status" => "active",
            ]);
        }

        $this->getJson($base."/".$session."/close-preview")->assertOk()->assertJsonCount(500, "data.inventory_counts");
        $this->seedStock($warehouse, 501, 501);
        $this->getJson($base."/".$session."/close-preview")->assertOk()
            ->assertJsonPath("data.inventory_count_batched.total", 501)
            ->assertJsonPath("data.inventory_count_batched.counted", 0)->assertJsonPath("data.inventory_counts", []);
        $first = $this->getJson($path)->assertOk();
        $rows = $first->json("data.data");
        $this->assertLessThan(501, count($rows));
        $next = $first->json("data.next_cursor");
        $this->assertNotEmpty($next);
        $second = $this->getJson($path."?".http_build_query(["cursor" => $next]))->assertOk();
        $this->assertNotSame($rows[0]["item_id"], $second->json("data.data.0.item_id"));
        $previous = $second->json("data.prev_cursor");
        $this->assertNotEmpty($previous);
        $this->getJson($path."?".http_build_query(["cursor" => $previous]))->assertOk()
            ->assertJsonPath("data.data.0.item_id", $rows[0]["item_id"]);

        $entry = [
            "warehouse_id" => $rows[0]["warehouse_id"], "item_id" => $rows[0]["item_id"],
            "system_quantity" => $rows[0]["system_quantity"], "counted_quantity" => 7, "observation" => "Conteo manual",
        ];
        $this->putJson($path, ["inventory_counts" => [$entry, $entry]])->assertUnprocessable();
        $this->putJson($path, ["inventory_counts" => [array_replace($entry, ["system_quantity" => 6])]])->assertUnprocessable();
        $this->assertSame(0, DB::table("cash_session_inventory_counts")->where("cash_session_id", $session)->count());
        for($attempt = 0; $attempt < 2; $attempt++) {
            $this->putJson($path, ["inventory_counts" => [$entry]])->assertOk()->assertJsonPath("data.counted", 1);
        }
        $this->getJson($path)->assertOk()->assertJsonPath("data.data.0.observation", "Conteo manual");
        $this->assertSame(1, DB::table("cash_session_inventory_counts")->where("cash_session_id", $session)->count());
        $this->assertSame(8.0, (float) DB::table("warehouse_items")->where("item_id", $entry["item_id"])->value("quantity"));

        $closure = ["cash_session_id" => $session, "payments" => [["payment_method_id" => $method, "counted_amount" => 4]]];
        $this->postJson($base."/close", $closure + ["inventory_counts" => [$entry]])->assertUnprocessable();
        $closure["inventory_count_batched"] = true;
        $this->postJson($base."/close", $closure)->assertUnprocessable();
        $fractionalItem = $rows[2]["item_id"];
        DB::table("warehouse_items")->where("warehouse_id", $warehouse)->where("item_id", $fractionalItem)->update(["quantity" => "8.005"]);
        $this->postJson($path."/use-system-stock")->assertOk()->assertJsonPath("data.counted", 501);

        $changedItem = $rows[1]["item_id"];
        DB::table("warehouse_items")->where("warehouse_id", $warehouse)->where("item_id", $changedItem)->update(["quantity" => 9]);
        $this->postJson($base."/close", $closure)->assertUnprocessable();
        $this->assertDatabaseHas("cash_sessions", ["id" => $session, "status" => "open"]);
        $this->assertDatabaseMissing("cash_movements", ["cash_session_id" => $session, "movement_type" => "closing"]);
        $this->getJson($path."?pending_only=1")->assertOk()->assertJsonPath("data.counted", 500)
            ->assertJsonCount(1, "data.data")->assertJsonPath("data.data.0.item_id", $changedItem);
        $this->postJson($path."/use-system-stock")->assertOk()->assertJsonPath("data.counted", 501);

        $this->postJson($base."/close", $closure)->assertOk()->assertJsonPath("data.status", "closed");
        $this->assertDatabaseHas("cash_sessions", ["id" => $session, "status" => "closed", "expected_amount" => 4, "counted_amount" => 4, "difference_amount" => 0]);
        $this->assertSame(501, DB::table("cash_session_inventory_counts")->where("cash_session_id", $session)->count());
        $this->assertDatabaseHas("cash_session_inventory_counts", ["cash_session_id" => $session, "item_id" => $entry["item_id"], "counted_quantity" => 7, "difference_quantity" => -1, "status" => "adjusted"]);
        $this->assertDatabaseHas("cash_session_inventory_counts", ["cash_session_id" => $session, "item_id" => $changedItem, "counted_quantity" => 9, "status" => "ignored"]);
        $this->assertDatabaseHas("cash_session_inventory_counts", ["cash_session_id" => $session, "item_id" => $fractionalItem, "counted_quantity" => "8.005", "status" => "ignored"]);
        $this->assertSame(7.0, (float) DB::table("warehouse_items")->where("item_id", $entry["item_id"])->value("quantity"));
        $this->assertSame(1, DB::table("inventory_movements")->where("origin_type", "physical_count")->where("origin_id", $session)->count());
        $this->assertFalse($this->postJson($base."/close", $closure)->isSuccessful());
        $this->assertSame(1, DB::table("cash_movements")->where("cash_session_id", $session)->where("movement_type", "closing")->count());
        $refunds = DB::table("cash_movements")->where("cash_session_id", $session)->where("origin_type", "sale_refund")->where("status", "active")->orderBy("reference")->get();
        $this->assertSame(["QA-REF-1", "QA-REF-2"], $refunds->pluck("reference")->all());
        $this->assertSame(-4.0, (float) $refunds->sum("amount"));
    }

    private function seedStock(int $warehouse, int $first, int $last): void {
        $currency = DB::table("currencies")->value("id");
        foreach(array_chunk(range($first, $last), 150) as $batch) {
            $items = array_map(fn(int $index) => [
                "internal_code" => "BATCH-".$index, "name" => "Producto de conteo ".$index,
                "currency_id" => $currency, "price" => 10, "type" => "product", "status" => "active",
            ], $batch);
            DB::table("items")->insert($items);
            $ids = DB::table("items")->whereIn("internal_code", array_column($items, "internal_code"))->pluck("id");
            DB::table("warehouse_items")->insert($ids->map(fn(int $id) => [
                "warehouse_id" => $warehouse, "item_id" => $id, "quantity" => 8, "average_cost" => 3,
                "inventory_value" => 24, "status" => "active",
            ])->all());
        }
    }
}
