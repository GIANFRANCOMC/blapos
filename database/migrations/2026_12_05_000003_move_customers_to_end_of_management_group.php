<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

return new class extends Migration {
    private const OPERATIONS = 2;
    private const MANAGEMENT_GROUP = 11;
    private const CUSTOMERS = 40;

    public function up(): void {
        DB::transaction(function(): void {
            $group = DB::table("menu_groups")->where("id", self::MANAGEMENT_GROUP)
                ->lockForUpdate()->first(["slug", "section_id", "order"]);
            if($group === null) return;
            if($group->slug !== "customer_management" || (int) $group->section_id !== self::OPERATIONS) {
                throw new RuntimeException("El grupo Gestión de clientes no coincide con el catálogo de Operaciones.");
            }

            $items = DB::table("sub_sections")->where("menu_group_id", self::MANAGEMENT_GROUP)
                ->orderBy("order")->orderBy("id")->lockForUpdate()->get(["id", "section_id", "slug", "dom_route", "order"]);
            $customers = $items->firstWhere("id", self::CUSTOMERS);
            if($customers === null) return;
            if($customers->slug !== "sc_customers" || $customers->dom_route !== "customers.index"
                || $items->contains(fn($item) => (int) $item->section_id !== self::OPERATIONS)) {
                throw new RuntimeException("Las páginas de Gestión de clientes no coinciden con el catálogo de Operaciones.");
            }

            $ordered = $items->reject(fn($item) => (int) $item->id === self::CUSTOMERS)->values()->push($customers);
            $timestamp = now();
            $changed = 0;
            foreach($ordered as $index => $item) {
                $order = $index + 1;
                if((int) $item->order !== $order) {
                    $changed += DB::table("sub_sections")->where("id", $item->id)
                        ->update(["order" => $order, "updated_at" => $timestamp]);
                }

                $projectedOrder = NavigationOrder::item((int) $group->order, $order);
                $changed += DB::table("companies_sub_sections")->where("sub_section_id", $item->id)
                    ->where(fn($query) => $query->whereNull("sub_section_order")->orWhere("sub_section_order", "!=", $projectedOrder))
                    ->update(["sub_section_order" => $projectedOrder, "updated_at" => $timestamp]);
            }
            if($changed > 0) {
                DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
            }
        });
    }

    public function down(): void {
        // The original ordering may differ between tenants.
    }
};
