<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Relocate navigation only: cash data, routes and module identifiers remain unchanged. */
return new class extends Migration {
    private const OPERATIONS = 2;
    private const CASH = 10;

    public function up(): void {
        DB::transaction(function(): void {
            $cash = DB::table("sections")->where("id", self::CASH)->lockForUpdate()->first();
            if($cash === null) return; // Fresh schema is provisioned afterwards from the current seeder.
            $operations = DB::table("sections")->where("id", self::OPERATIONS)->lockForUpdate()->first();
            if($cash->slug !== "sc_cash" || $operations?->slug !== "sc_operations") {
                throw new RuntimeException("Los identificadores de Caja y Operaciones no coinciden con el catálogo de navegación.");
            }

            $groups = DB::table("menu_groups")->where("section_id", self::CASH)->orderBy("order")->orderBy("id")->lockForUpdate()->get(["id", "order"]);
            $groupIds = $groups->pluck("id")->all();
            $items = DB::table("sub_sections")->where(function($query) use ($groupIds): void {
                $query->where("section_id", self::CASH);
                if($groupIds !== []) $query->orWhereIn("menu_group_id", $groupIds);
            })->orderBy("id")->lockForUpdate()->get(["id", "menu_group_id", "order"]);
            $referencedGroups = $items->pluck("menu_group_id")->filter()->unique()->all();
            if(DB::table("menu_groups")->whereIn("id", $referencedGroups)->whereNotIn("section_id", [self::CASH, self::OPERATIONS])->exists()) {
                throw new RuntimeException("Una página de Caja referencia un grupo de otro mundo. Corrige su asociación antes de trasladarla.");
            }

            // Retain local target groups and their order; source groups are appended as one block.
            $groupOrder = (int) DB::table("menu_groups")->where("section_id", self::OPERATIONS)->max("order");
            $timestamp = now();
            foreach($groups as $group) {
                DB::table("menu_groups")->where("id", $group->id)->update([
                    "section_id" => self::OPERATIONS, "order" => ++$groupOrder, "updated_at" => $timestamp,
                ]);
            }
            $categoryOrder = (int) DB::table("menu_categories")->where("id", $operations->menu_category_id)->value("order");
            $sectionOrder = NavigationOrder::section($categoryOrder, (int) $operations->order);
            $orders = DB::table("menu_groups")->whereIn("id", $referencedGroups)->pluck("order", "id");
            foreach($items as $item) {
                $changes = ["section_id" => self::OPERATIONS, "updated_at" => $timestamp];
                // Preserve the effective denial of an inactive ancestor without changing company or role grants.
                if($cash->status !== "active") $changes["status"] = "inactive";
                DB::table("sub_sections")->where("id", $item->id)->update($changes);
                DB::table("companies_sub_sections")->where("sub_section_id", $item->id)->update([
                    "section_order" => $sectionOrder,
                    "sub_section_order" => NavigationOrder::item($item->menu_group_id === null ? null : (int) $orders->get($item->menu_group_id), (int) $item->order),
                    "updated_at" => $timestamp,
                ]);
            }
            DB::table("sections")->where("id", self::OPERATIONS)->update([
                "description" => "Gestiona servicios, clientes y la operación de caja.", "updated_at" => $timestamp,
            ]);
            // Every child was moved first: deleting the empty world cannot cascade into modules or their grants.
            DB::table("sections")->where("id", self::CASH)->where("slug", "sc_cash")->delete();
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Keep the requested unified world; do not guess old ordering or recreate a retired navigation entry.
    }
};
