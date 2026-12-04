<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Navigation layout only: internal module identities and all grants remain intact. */
return new class extends Migration {
    private const TARGET_GROUP = 7;
    private const SOURCE_GROUP = 8;
    private const ORDERS = [100 => 1, 109 => 2, 102 => 3, 103 => 4];
    private const REGISTER_DESCRIPTION = "Consulta el resumen, las aperturas, cierres, arqueos, movimientos y gastos de cada caja.";

    public function up(): void {
        DB::transaction(function(): void {
            $target = DB::table("menu_groups")->where("id", self::TARGET_GROUP)->lockForUpdate()->first();
            $source = DB::table("menu_groups")->where("id", self::SOURCE_GROUP)->lockForUpdate()->first();
            if($target === null && $source === null) return; // Fresh schema is provisioned from the current seeder.
            if($target?->slug !== "cash_operation" || (int) $target->section_id !== 2
                || ($source !== null && ($source->slug !== "financial_control" || (int) $source->section_id !== 2))) {
                throw new RuntimeException("Los grupos reservados de Caja y gastos no coinciden con el catálogo de Operaciones.");
            }
            $expected = [100 => ["sc_cash-registers", "cash_registers.index"], 102 => ["sc_cash-movements", "cash_movements.index"],
                103 => ["sc_cash-summary", "cash_summary.index"], 109 => ["sc_misc-expenses", "misc_expenses.index"]];
            $modules = DB::table("sub_sections")->whereIn("id", array_keys($expected))->lockForUpdate()->get()->keyBy("id");
            foreach($expected as $id => [$slug, $route]) {
                $module = $modules->get($id);
                if($module === null || $module->slug !== $slug || $module->dom_route !== $route || (int) $module->section_id !== 2) {
                    throw new RuntimeException("El módulo reservado {$id} no coincide con el catálogo de Caja y gastos.");
                }
            }
            if($source === null && $target->name === "Caja y gastos" && $modules->get(100)->description === self::REGISTER_DESCRIPTION && $modules->every(fn($module) => (int) $module->menu_group_id === self::TARGET_GROUP && (int) $module->order === self::ORDERS[(int) $module->id])) return;

            $members = DB::table("sub_sections")->where(fn($query) => $query
                ->whereIn("menu_group_id", [self::TARGET_GROUP, self::SOURCE_GROUP])->orWhereIn("id", array_keys(self::ORDERS)))
                ->orderBy("menu_group_id")->orderBy("order")->orderBy("id")->lockForUpdate()->get(["id", "section_id", "order"]);
            if($members->contains(fn($item) => (int) $item->section_id !== 2)) {
                throw new RuntimeException("Un grupo de Caja referencia módulos de otro mundo. Corrige su asociación antes de consolidarlo.");
            }
            $timestamp = now();
            DB::table("menu_groups")->where("id", self::TARGET_GROUP)->update(["name" => "Caja y gastos", "updated_at" => $timestamp]);
            $localOrder = 4;
            foreach($members as $member) {
                $order = self::ORDERS[(int) $member->id] ?? ++$localOrder;
                $changes = ["menu_group_id" => self::TARGET_GROUP, "order" => $order, "updated_at" => $timestamp];
                if((int) $member->id === 100) $changes["description"] = self::REGISTER_DESCRIPTION;
                DB::table("sub_sections")->where("id", $member->id)->update($changes);
                DB::table("companies_sub_sections")->where("sub_section_id", $member->id)->update([
                    "sub_section_order" => NavigationOrder::item((int) $target->order, $order), "updated_at" => $timestamp,
                ]);
            }
            // Every local and standard child has moved before the empty group is removed.
            DB::table("menu_groups")->where("id", self::SOURCE_GROUP)->where("slug", "financial_control")->delete();
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Keep the requested unified layout instead of guessing previous local placement and ordering.
    }
};
