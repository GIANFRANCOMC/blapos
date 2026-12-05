<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Relocate the existing POS group; do not recreate modules or their access grants. */
return new class extends Migration {
    private const OPERATIONS = 2;
    private const SALES = 3;
    private const POS_GROUP = 2;

    public function up(): void {
        DB::transaction(function(): void {
            $group = DB::table("menu_groups")->where("id", self::POS_GROUP)->lockForUpdate()->first();
            if($group === null) return; // Fresh tenants receive the current navigation seeder.
            $sections = DB::table("sections")->whereIn("id", [self::OPERATIONS, self::SALES])->lockForUpdate()->get()->keyBy("id");
            $operations = $sections->get(self::OPERATIONS);
            $sales = $sections->get(self::SALES);
            if($group->slug !== "point_of_sale" || !in_array((int) $group->section_id, [self::OPERATIONS, self::SALES], true)
                || $operations?->slug !== "sc_operations" || $sales?->slug !== "sc_sales") {
                throw new RuntimeException("El grupo Punto de venta no coincide con el catálogo de navegación.");
            }
            $expected = [32 => ["sc_sales-pos", "sales.pos"], 105 => ["sc_restaurant-pos", "restaurant_pos.index"]];
            $modules = DB::table("sub_sections")->where("menu_group_id", self::POS_GROUP)->lockForUpdate()->get();
            foreach($expected as $id => [$slug, $route]) {
                $module = $modules->firstWhere("id", $id);
                if($module === null || $module->slug !== $slug || $module->dom_route !== $route) {
                    throw new RuntimeException("El módulo reservado {$id} no coincide con el catálogo de Punto de venta.");
                }
            }
            if($modules->contains(fn($module) => (int) $module->section_id !== (int) $group->section_id)) {
                throw new RuntimeException("Una página de Punto de venta pertenece a otro mundo. Corrige su asociación antes de trasladarla.");
            }
            if((int) $group->section_id === self::OPERATIONS && (int) $group->order === 1) return;

            $groups = DB::table("menu_groups")->where("section_id", self::OPERATIONS)->where("id", "!=", self::POS_GROUP)
                ->orderBy("order")->orderBy("id")->lockForUpdate()->get(["id"]);
            // Put the POS first, preserving the relative order of standard and local target groups.
            $groupOrders = [self::POS_GROUP => 1];
            foreach($groups as $index => $target) $groupOrders[(int) $target->id] = $index + 2;
            $items = DB::table("sub_sections")->whereIn("menu_group_id", array_keys($groupOrders))
                ->orderBy("id")->lockForUpdate()->get(["id", "section_id", "menu_group_id", "order"]);
            if($items->contains(fn($item) => (int) $item->menu_group_id !== self::POS_GROUP && (int) $item->section_id !== self::OPERATIONS)) {
                throw new RuntimeException("Un grupo de Operaciones referencia páginas de otro mundo.");
            }
            $timestamp = now();
            foreach($groupOrders as $id => $order) {
                DB::table("menu_groups")->where("id", $id)->update([
                    "section_id" => self::OPERATIONS, "order" => $order, "updated_at" => $timestamp,
                ]);
            }
            $categoryOrder = (int) DB::table("menu_categories")->where("id", $operations->menu_category_id)->value("order");
            $sectionOrder = NavigationOrder::section($categoryOrder, (int) $operations->order);
            foreach($items as $item) {
                $projection = ["sub_section_order" => NavigationOrder::item($groupOrders[(int) $item->menu_group_id], (int) $item->order), "updated_at" => $timestamp];
                if((int) $item->menu_group_id === self::POS_GROUP) {
                    $changes = ["section_id" => self::OPERATIONS, "updated_at" => $timestamp];
                    // Moving away from an inactive world must not silently grant access.
                    if((int) $group->section_id === self::SALES && $sales->status !== "active") $changes["status"] = "inactive";
                    DB::table("sub_sections")->where("id", $item->id)->update($changes);
                    $projection["section_order"] = $sectionOrder;
                }
                DB::table("companies_sub_sections")->where("sub_section_id", $item->id)->update($projection);
            }
            DB::table("sections")->where("id", self::OPERATIONS)->update([
                "description" => "Gestiona puntos de venta, servicios, clientes y la operación de caja.", "updated_at" => $timestamp,
            ]);
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Keep the requested placement rather than guessing previous tenant-specific ordering.
    }
};
