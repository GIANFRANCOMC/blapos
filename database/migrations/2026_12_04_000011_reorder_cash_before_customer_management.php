<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Order the existing cash group before customer administration without changing access. */
return new class extends Migration {
    public function up(): void {
        DB::transaction(function(): void {
            $groups = DB::table("menu_groups")->where("section_id", 2)->orderBy("order")->orderBy("id")->lockForUpdate()->get();
            if($groups->isEmpty()) return; // Fresh tenants receive the current navigation seeder.
            foreach([7 => "cash_operation", 11 => "customer_management"] as $id => $slug) {
                if($groups->firstWhere("id", $id)?->slug !== $slug) {
                    throw new RuntimeException("Los grupos Caja y gastos y Gestión de clientes no coinciden con el catálogo de Operaciones.");
                }
            }
            $ids = $groups->pluck("id")->map(fn($id) => (int) $id)->all();
            $cashIndex = array_search(7, $ids, true);
            $customerIndex = array_search(11, $ids, true);
            if($cashIndex + 1 === $customerIndex) return;
            $ids = array_values(array_filter($ids, fn($id) => $id !== 7));
            array_splice($ids, array_search(11, $ids, true), 0, [7]);
            $changed = [];
            foreach($ids as $index => $id) {
                if((int) $groups->firstWhere("id", $id)->order !== $index + 1) $changed[$id] = $index + 1;
            }
            $items = DB::table("sub_sections")->whereIn("menu_group_id", array_keys($changed))->orderBy("id")->lockForUpdate()->get(["id", "section_id", "menu_group_id", "order"]);
            if($items->contains(fn($item) => (int) $item->section_id !== 2)) {
                throw new RuntimeException("Un grupo de Operaciones referencia páginas de otro mundo.");
            }
            $timestamp = now();
            foreach($changed as $id => $order) DB::table("menu_groups")->where("id", $id)->update(["order" => $order, "updated_at" => $timestamp]);
            foreach($items as $item) {
                DB::table("companies_sub_sections")->where("sub_section_id", $item->id)->update([
                    "sub_section_order" => NavigationOrder::item($changed[(int) $item->menu_group_id], (int) $item->order), "updated_at" => $timestamp,
                ]);
            }
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Previous tenant-specific ordering cannot be reconstructed safely.
    }
};
