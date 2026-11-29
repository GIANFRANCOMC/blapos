<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Branches\{SerieService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Sales\{SaleDeliveryService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class WorkspaceWorkTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private const MODULES = [
        "sales.deliveries.index",
        "purchases.receipts.index",
        "accounts_receivable.index",
        "branches.index",
        "stocks_management.stock.index",
        "cash_registers.index",
    ];

    private int $currencyId;
    private int $customerId;
    private int $userId;
    private int $sequential = 88000;

    public function test_home_work_only_indicates_pending_records_and_resources_in_scope(): void {

        $this->provisionSystemDatabase();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $user = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->userId = (int) $user->id;
        $this->currencyId = (int) DB::table("currencies")->where("code", "PEN")->value("id");
        $this->customerId = DB::table("customers")->insertGetId([
            "identity_document_type_id" => DB::table("identity_document_types")->where("code", "dni")->value("id"),
            "document_number" => "70000392", "name" => "Cliente de prueba",
        ]);
        $branch = (int) DB::table("branches")->where("name", "Sede Principal")->value("id");
        $warehouse = (int) DB::table("warehouses")->where("branch_id", $branch)->value("id");
        $otherBranch = DB::table("branches")->insertGetId([
            "company_id" => 1, "internal_code" => "SUC-FUERA", "name" => "Sede fuera de alcance",
        ]);
        SerieService::createForBranch($otherBranch);
        $blockedWarehouse = DB::table("warehouses")->insertGetId(["branch_id" => $branch, "name" => "Almacén fuera de alcance"]);
        DB::table("cash_registers")->insert([
            ["branch_id" => $branch, "name" => "Caja de trabajo"],
            ["branch_id" => $otherBranch, "name" => "Caja fuera de alcance"],
        ]);

        $moduleIds = DB::table("sub_sections")->whereIn("dom_route", self::MODULES)->pluck("id", "dom_route");
        $this->assertCount(count(self::MODULES), $moduleIds);
        DB::table("companies_sub_sections")->whereIn("sub_section_id", $moduleIds->values())->update(["status" => "active"]);
        $role = DB::table("roles")->insertGetId([
            "slug" => "operador-inicio", "name" => "Operador de Inicio", "is_full_access" => false,
            "branch_scope_mode" => "restricted", "warehouse_scope_mode" => "restricted", "status" => "active",
        ]);
        DB::table("role_branches")->insert(["role_id" => $role, "branch_id" => $branch]);
        DB::table("role_warehouses")->insert(["role_id" => $role, "warehouse_id" => $warehouse]);
        foreach($moduleIds->except("cash_registers.index") as $moduleId) {
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $moduleId, "actions" => '["view"]', "status" => "active"]);
        }
        $user->update(["role_id" => $role]);
        CompanySectionService::clearTenantCache();
        $this->actingAs($user->fresh());

        $this->delivery($otherBranch, null);
        $this->delivery($branch, $blockedWarehouse);
        $supplier = DB::table("suppliers")->insertGetId(["name" => "Proveedor de prueba"]);
        $this->purchase($supplier, $blockedWarehouse, "FUERA", "approved");
        $this->purchase($supplier, $warehouse, "REVISAR", "pending");
        $this->receivable($otherBranch);
        $this->receivable($branch, "canceled");

        $home = $this->getJson(route("home.data"))->assertOk();
        $this->assertSame([
            "deliveries" => "clear", "purchase_receipts" => "clear", "overdue_receivables" => "clear",
        ], collect($home->json("pending"))->pluck("state", "key")->all());
        $resources = collect($home->json("resources"))->keyBy("key");
        $this->assertSame([$branch], array_column($resources["branches"]["items"], "id"));
        $this->assertSame([$warehouse], array_column($resources["warehouses"]["items"], "id"));
        $this->assertFalse($resources->has("cash_registers"));
        $this->assertFalse(SaleDeliveryService::queryPending([], $this->userId)->exists());

        $this->delivery($branch, $warehouse, "partial");
        $this->purchase($supplier, $warehouse, "LISTA", "approved");
        $this->receivable($branch);
        $home = $this->getJson(route("home.data"))->assertOk();
        $pending = collect($home->json("pending"))->keyBy("key");
        $this->assertSame(["pending", "pending", "pending"], $pending->pluck("state")->all());
        $this->assertSame(route("accounts_receivable.index", ["status" => "overdue"]), $pending["overdue_receivables"]["url"]);
        $this->assertArrayNotHasKey("count", $pending["deliveries"]);
        $this->assertSame(1, SaleDeliveryService::queryPending([], $this->userId)->count());

        DB::table("companies_sub_sections")->where("sub_section_id", $moduleIds["purchases.receipts.index"])->update(["status" => "inactive"]);
        CompanySectionService::clearTenantCache();
        $home = $this->getJson(route("home.data"))->assertOk();
        $this->assertNotContains("purchase_receipts", array_column($home->json("pending"), "key"));

    }

    private function sale(int $branch, string $status): int {

        return DB::table("sales_header")->insertGetId([
            "serie_id" => DB::table("series")->where("branch_id", $branch)->value("id"),
            "sequential" => ++$this->sequential,
            "holder_id" => $this->customerId,
            "seller_id" => $this->userId,
            "currency_id" => $this->currencyId,
            "issue_date" => now()->subDays(2)->toDateString(),
            "total" => 50,
            "status" => "active",
            "delivery_status" => $status,
        ]);

    }

    private function delivery(int $branch, ?int $warehouse, string $status = "pending"): void {

        DB::table("sale_deliveries")->insert([
            "sale_header_id" => $this->sale($branch, $status), "warehouse_id" => $warehouse,
            "total_quantity" => 2, "pending_quantity" => 1, "status" => $status,
        ]);

    }

    private function purchase(int $supplier, int $warehouse, string $reference, string $approval): void {

        DB::table("purchase_headers")->insert([
            "supplier_id" => $supplier, "warehouse_id" => $warehouse, "currency_id" => $this->currencyId,
            "reference" => $reference, "issue_date" => now()->toDateString(), "status" => "confirmed",
            "approval_status" => $approval,
        ]);

    }

    private function receivable(int $branch, string $status = "pending"): void {

        $account = DB::table("sale_accounts_receivable")->insertGetId([
            "sale_header_id" => $this->sale($branch, "pending"), "customer_id" => $this->customerId,
            "currency_id" => $this->currencyId, "issue_date" => now()->subDays(2)->toDateString(),
            "payment_modality" => "installments", "status" => $status, "pending_amount" => 50,
        ]);
        DB::table("sale_receivable_installments")->insert([
            "sale_account_receivable_id" => $account, "installment_number" => 1,
            "due_date" => now()->subDay()->toDateString(), "pending_amount" => 50, "status" => "pending",
        ]);

    }

}
