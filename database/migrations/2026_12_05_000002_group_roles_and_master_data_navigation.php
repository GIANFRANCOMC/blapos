<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

return new class extends Migration {
    private const CONFIGURATION = 7;
    private const BUSINESS_GROUP = 21;
    private const ITEMS = [
        72 => ["sc_configuration-roles", "roles.index", 1],
        73 => ["sc_configuration-master-data", "master_data.index", 2],
    ];

    public function up(): void {
        DB::transaction(function(): void {
            $items = DB::table("sub_sections")->whereIn("id", array_keys(self::ITEMS))
                ->orderBy("id")->lockForUpdate()->get()->keyBy("id");
            if($items->isEmpty()) return;

            $group = DB::table("menu_groups")->where("id", self::BUSINESS_GROUP)
                ->where("section_id", self::CONFIGURATION)->where("slug", "access")
                ->lockForUpdate()->first(["order"]);
            if($group === null) {
                throw new RuntimeException("El grupo Configuración del negocio no coincide con el catálogo de Configuración.");
            }

            $timestamp = now();
            $changed = 0;
            foreach(self::ITEMS as $id => [$slug, $route, $order]) {
                $item = $items->get($id);
                if($item === null || $item->slug !== $slug || $item->dom_route !== $route || (int) $item->section_id !== self::CONFIGURATION) {
                    throw new RuntimeException("La página {$route} no coincide con el catálogo de Configuración.");
                }
                if((int) $item->menu_group_id !== self::BUSINESS_GROUP || (int) $item->order !== $order) {
                    $changed += DB::table("sub_sections")->where("id", $id)->update([
                        "menu_group_id" => self::BUSINESS_GROUP, "order" => $order, "updated_at" => $timestamp,
                    ]);
                }

                $projectedOrder = NavigationOrder::item((int) $group->order, $order);
                $changed += DB::table("companies_sub_sections")->where("sub_section_id", $id)
                    ->where(fn($query) => $query->whereNull("sub_section_order")->orWhere("sub_section_order", "!=", $projectedOrder))
                    ->update(["sub_section_order" => $projectedOrder, "updated_at" => $timestamp]);
            }

            $changed += DB::table("menu_groups")->where("id", 32)->where("section_id", self::CONFIGURATION)
                ->where("slug", "security_access")->where("status", "active")
                ->whereNotExists(fn($query) => $query->selectRaw("1")->from("sub_sections")
                    ->whereColumn("sub_sections.menu_group_id", "menu_groups.id"))
                ->update(["status" => "inactive", "updated_at" => $timestamp]);

            if($changed > 0) {
                DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
            }
        });
    }

    public function down(): void {
        // The former placement and ordering may differ between tenants.
    }
};
