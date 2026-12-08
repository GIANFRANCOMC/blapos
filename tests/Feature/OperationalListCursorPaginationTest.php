<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Finance\{AccountsPayableService, AccountsReceivableService};
use App\Services\System\Purchases\SupplierService;
use App\Models\System\Tenancy\TenantDatabase;
use App\Services\System\Tenancy\TenantContext;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDO;
use Tests\TestCase;

/** Real services and formatters, with every table confined to an ephemeral database. */
final class OperationalListCursorPaginationTest extends TestCase {

    private Connection $fixture;
    private string $originalConnection;

    protected function setUp(): void {
        parent::setUp();
        if(!in_array("sqlite", PDO::getAvailableDrivers(), true)) self::markTestSkipped("The isolated operational fixture requires PDO SQLite.");
        $this->originalConnection = DB::getDefaultConnection();
        config(["database.connections.operational_cursor_fixture" => ["driver" => "sqlite", "database" => ":memory:", "prefix" => ""]]);
        DB::setDefaultConnection("operational_cursor_fixture");
        $this->fixture = DB::connection();
        self::assertSame(":memory:", $this->fixture->getDatabaseName());
        $this->createFixture();
    }

    protected function tearDown(): void {
        if(isset($this->originalConnection)) DB::setDefaultConnection($this->originalConnection);
        DB::purge("operational_cursor_fixture");
        parent::tearDown();
    }

    public function test_supplier_names_with_ties_keep_purchase_totals_and_navigate_both_directions(): void {
        $filters = ["word" => "Proveedor", "sort_direction" => "desc"];
        $this->useRequest($filters + ["page" => 2], "/suppliers/list");
        $legacy = SupplierService::paginate("Proveedor", 7, "desc")->toArray();
        self::assertSame(28, $legacy["total"]);
        self::assertSame(range(8, 14), array_column($legacy["data"], "id"));

        $filters["pagination"] = "cursor";
        $this->useRequest($filters, "/suppliers/list");
        $first = SupplierService::paginate("Proveedor", 7, "desc")->toArray();
        self::assertSame(range(1, 10), array_column($first["data"], "id"));
        self::assertSame(1, $first["data"][0]["purchases_count"]);
        self::assertSame("12.50", $first["data"][0]["purchase_amounts"][0]["total"]);
        self::assertArrayNotHasKey("total", $first);
        $this->useRequest($filters + ["cursor" => $first["next_cursor"]], "/suppliers/list");
        $second = SupplierService::paginate("Proveedor", 7, "desc")->toArray();
        self::assertSame(range(11, 20), array_column($second["data"], "id"));
        $this->useRequest($filters + ["cursor" => $second["prev_cursor"]], "/suppliers/list");
        self::assertEquals($first["data"], SupplierService::paginate("Proveedor", 7, "desc")->toArray()["data"]);
    }

    public function test_payable_and_receivable_priority_nullable_dates_formatters_and_summaries(): void {
        foreach([new AccountsPayableService(), new AccountsReceivableService()] as $service) {
            $path = $service instanceof AccountsPayableService ? "/accounts-payable/list" : "/accounts-receivable/list";
            foreach(["priority", "asc", "desc"] as $direction) {
                $filters = ["sort_direction" => $direction];
                $expected = $direction === "desc" ? [...range(28, 14), ...range(13, 1)]
                    : ($direction === "asc" ? [...range(13, 1), ...range(28, 14)] : [...range(13, 1), ...range(24, 14), ...range(28, 25)]);
                $this->useRequest($filters + ["page" => 2], $path);
                $legacy = $service->paginate(1, $filters, 7)->toArray();
                self::assertSame(28, $legacy["total"]);
                self::assertSame(array_slice($expected, 7, 7), array_column($legacy["data"], "id"));

                $filters["pagination"] = "cursor";
                $this->useRequest($filters, $path);
                $first = $service->paginate(1, $filters, 7)->toArray();
                self::assertSame(array_slice($expected, 0, 10), array_column($first["data"], "id"));
                self::assertSame(10, $first["per_page"]);
                self::assertArrayNotHasKey("total", $first);
                self::assertArrayNotHasKey("__cursor_priority", $first["data"][0]);
                self::assertSame("PEN", $first["data"][0]["currency"]["code"]);
                self::assertSame(12.5, $first["data"][0]["total_amount"]);
                self::assertCount(1, $first["data"][0]["installments"]);
                $all = $first["data"];
                $last = $first;
                while($last["next_cursor"]) {
                    $this->useRequest($filters + ["cursor" => $last["next_cursor"]], $path);
                    $last = $service->paginate(1, $filters, 7)->toArray();
                    $all = [...$all, ...$last["data"]];
                }
                self::assertSame($expected, array_column($all, "id"), "every account appears once across nullable and tied boundaries");
                $this->useRequest($filters + ["cursor" => $last["prev_cursor"]], $path);
                $back = $service->paginate(1, $filters, 7)->toArray();
                self::assertSame(array_slice($expected, 10, 10), array_column($back["data"], "id"));
                $this->useRequest($filters + ["cursor" => $back["prev_cursor"]], $path);
                self::assertEquals($first["data"], $service->paginate(1, $filters, 7)->toArray()["data"]);
                self::assertSame(28, $service->summary(1, $filters)["accounts"], "summary includes the whole filtered query");
            }
            $this->useRequest(["pagination" => "cursor"], $path, 2);
            self::assertSame([], $service->paginate(2, [], 10)->toArray()["data"], "an actor with no active role receives no accounts");
            self::assertSame(0, $service->summary(2)["accounts"]);
        }
    }

    public function test_supplier_cursor_cannot_be_reused_for_a_different_filter_or_actor(): void {
        $filters = ["pagination" => "cursor", "word" => "Proveedor"];
        $this->useRequest($filters, "/suppliers/list");
        $token = SupplierService::paginate("Proveedor", 10)->toArray()["next_cursor"];
        foreach([[array_replace($filters, ["word" => "Distinto"]), 1], [$filters, 2]] as [$query, $actor]) {
            $this->useRequest($query + ["cursor" => $token], "/suppliers/list", $actor);
            try {
                SupplierService::paginate((string) $query["word"], 10);
                self::fail("Expected context-bound cursor rejection.");
            } catch(ValidationException $failure) {
                self::assertArrayHasKey("cursor", $failure->errors());
            }
        }
        // Switch only the in-memory context object; no landlord connection or tenant rows.
        app(TenantContext::class)->set(new TenantDatabase(["public_id" => "isolated-other-tenant"]));
        $this->useRequest($filters + ["cursor" => $token], "/suppliers/list");
        try {
            SupplierService::paginate("Proveedor", 10);
            self::fail("A token from another tenant must be rejected.");
        } catch(ValidationException $failure) {
            self::assertArrayHasKey("cursor", $failure->errors());
        } finally {
            app(TenantContext::class)->set(null);
        }
    }

    private function useRequest(array $query, string $path, int $actor = 1): void {
        $request = Request::create("https://isolated.test".$path, "GET", $query);
        $this->app->instance("request", $request);
        $request->setUserResolver(fn() => new GenericUser(["id" => $actor, "session_version" => 2]));
    }

    private function table(string $name, array $columns): void {
        $this->fixture->getSchemaBuilder()->create($name, function(Blueprint $table) use ($columns) {
            $table->id();
            foreach($columns as $column) $table->string($column)->nullable();
        });
    }

    private function createFixture(): void {
        $definitions = [
            "roles" => ["status", "is_full_access"], "users" => ["role_id", "name", "status"],
            "suppliers" => ["name", "document_number", "contact_name"], "supplier_contacts" => ["supplier_id", "name"],
            "supplier_bank_accounts" => ["supplier_id", "account_number"], "currencies" => ["code", "sign"],
            "branches" => ["name"], "warehouses" => ["branch_id", "name"], "series" => ["branch_id", "code", "number"],
            "customers" => ["name", "document_number"],
            "purchase_headers" => ["supplier_id", "currency_id", "warehouse_id", "document_type", "document_series", "document_number", "reference", "issue_date", "total", "paid_amount", "balance_due", "payment_status", "status"],
            "sales_header" => ["serie_id", "sequential", "issue_date", "total", "paid_amount", "balance_due", "payment_status", "status"],
        ];
        $accountColumns = ["currency_id", "issue_date", "due_date", "payment_modality", "original_amount", "extra_percentage", "extra_amount", "total_amount", "paid_amount", "pending_amount", "status"];
        $definitions["purchase_accounts_payable"] = ["purchase_header_id", "supplier_id", ...$accountColumns];
        $definitions["sale_accounts_receivable"] = ["sale_header_id", "customer_id", ...$accountColumns];
        foreach(["purchase_payable_installments" => "purchase_account_payable_id", "sale_receivable_installments" => "sale_account_receivable_id"] as $table => $key) {
            $definitions[$table] = [$key, "installment_number", "due_date", "amount", "paid_amount", "pending_amount", "status"];
        }
        foreach($definitions as $table => $columns) $this->table($table, $columns);
        $this->fixture->table("roles")->insert(["id" => 1, "status" => "active", "is_full_access" => 1]);
        $this->fixture->table("users")->insert([["id" => 1, "role_id" => 1], ["id" => 2, "role_id" => 999]]);
        $this->fixture->table("currencies")->insert(["id" => 1, "code" => "PEN", "sign" => "S/"]);
        $this->fixture->table("branches")->insert(["id" => 1, "name" => "Sede de prueba"]);
        $this->fixture->table("warehouses")->insert(["id" => 1, "branch_id" => 1, "name" => "Almacén de prueba"]);
        $this->fixture->table("series")->insert(["id" => 1, "branch_id" => 1, "code" => "B", "number" => "001"]);
        $this->fixture->table("customers")->insert(["id" => 1, "name" => "Cliente de prueba", "document_number" => "00000001"]);
        for($id = 1; $id <= 28; $id++) {
            $this->fixture->table("suppliers")->insert(["id" => $id, "name" => "Proveedor igual", "document_number" => (string) $id]);
            $this->fixture->table("purchase_headers")->insert(["id" => $id, "supplier_id" => $id, "currency_id" => 1, "warehouse_id" => 1, "total" => "12.50", "reference" => "Compra {$id}"]);
            $this->fixture->table("sales_header")->insert(["id" => $id, "serie_id" => 1, "sequential" => $id]);
            $amounts = ["total_amount" => "12.50", "paid_amount" => $id > 24 ? "12.50" : "0", "pending_amount" => $id > 24 ? "0" : "12.50", "status" => $id > 24 ? "paid" : "pending"];
            $account = ["id" => $id, "currency_id" => 1, "issue_date" => "2026-12-01", "due_date" => $id <= 13 ? null : "2099-12-09", ...$amounts];
            $this->fixture->table("purchase_accounts_payable")->insert(["purchase_header_id" => $id, "supplier_id" => $id, ...$account]);
            $this->fixture->table("sale_accounts_receivable")->insert(["sale_header_id" => $id, "customer_id" => 1, ...$account]);
            $installment = ["id" => $id, "installment_number" => 1, "due_date" => $account["due_date"], "amount" => "12.50", "paid_amount" => $amounts["paid_amount"], "pending_amount" => $amounts["pending_amount"], "status" => $amounts["status"]];
            $this->fixture->table("purchase_payable_installments")->insert(["purchase_account_payable_id" => $id, ...$installment]);
            $this->fixture->table("sale_receivable_installments")->insert(["sale_account_receivable_id" => $id, ...$installment]);
        }
    }
}
