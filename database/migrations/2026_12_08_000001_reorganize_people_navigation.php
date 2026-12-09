<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

return new class extends Migration {
    private const PEOPLE = 11;
    private const ASSETS_GROUP = 19;
    private const FORMER_DEVICES_GROUP = 33;
    private const GROUPS = [
        30 => ["people_access", [
            104 => "user_attendances.index",
            71 => "users.index",
        ]],
        self::ASSETS_GROUP => ["assets", [
            62 => "assets_management.index",
            61 => "assets.index",
            63 => "biometric_devices.index",
        ]],
    ];

    public function up(): void {
        DB::transaction(function(): void {
            $groups = DB::table("menu_groups")->whereIn("id", array_keys(self::GROUPS))
                ->orderBy("id")->lockForUpdate()->get(["id", "section_id", "slug", "order"])->keyBy("id");
            if($groups->isEmpty()) return; // Fresh tenants receive the current navigation seeder.

            $pageIds = array_merge(...array_map(fn(array $group): array => array_keys($group[1]), self::GROUPS));
            $pages = DB::table("sub_sections")
                ->where(fn($query) => $query->whereIn("id", $pageIds)->orWhereIn("menu_group_id", array_keys(self::GROUPS)))
                ->orderBy("order")->orderBy("id")->lockForUpdate()
                ->get(["id", "section_id", "menu_group_id", "dom_route", "order"])->keyBy("id");
            if($pages->contains(fn($page) => (int) $page->section_id !== self::PEOPLE)) {
                throw new RuntimeException("Un acceso de Equipo y activos está asociado a otro mundo.");
            }

            $timestamp = now();
            $changed = 0;
            foreach(self::GROUPS as $groupId => [$slug, $routes]) {
                $group = $groups->get($groupId);
                if($group === null || (int) $group->section_id !== self::PEOPLE || $group->slug !== $slug) {
                    throw new RuntimeException("El grupo {$slug} no coincide con el catálogo de Equipo y activos.");
                }

                $orderedIds = array_keys($routes);
                foreach($routes as $id => $route) {
                    if($pages->get($id)?->dom_route !== $route) {
                        throw new RuntimeException("El acceso {$route} no coincide con el catálogo de Equipo y activos.");
                    }
                }
                $localIds = $pages->filter(fn($page) => (int) $page->menu_group_id === $groupId && !in_array((int) $page->id, $pageIds, true))->keys()->all();
                foreach(array_merge($orderedIds, $localIds) as $index => $id) {
                    $page = $pages->get($id);
                    $order = $index + 1;
                    if((int) $page->menu_group_id !== $groupId || (int) $page->order !== $order) {
                        $changed += DB::table("sub_sections")->where("id", $id)->update([
                            "menu_group_id" => $groupId, "order" => $order, "updated_at" => $timestamp,
                        ]);
                    }

                    $projectedOrder = NavigationOrder::item((int) $group->order, $order);
                    $changed += DB::table("companies_sub_sections")->where("sub_section_id", $id)
                        ->where(fn($query) => $query->whereNull("sub_section_order")->orWhere("sub_section_order", "!=", $projectedOrder))
                        ->update(["sub_section_order" => $projectedOrder, "updated_at" => $timestamp]);
                }
            }

            $changed += DB::table("menu_groups")->where("id", self::ASSETS_GROUP)->where("name", "!=", "Activos y dispositivos")
                ->update(["name" => "Activos y dispositivos", "updated_at" => $timestamp]);
            $changed += DB::table("menu_groups")->where("id", self::FORMER_DEVICES_GROUP)->where("section_id", self::PEOPLE)
                ->where("slug", "access_devices")->where("status", "active")
                ->whereNotExists(fn($query) => $query->selectRaw("1")->from("sub_sections")
                    ->whereColumn("sub_sections.menu_group_id", "menu_groups.id"))
                ->update(["status" => "inactive", "updated_at" => $timestamp]);

            if($changed > 0) {
                DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
            }
        });
    }

    public function down(): void {
        // The previous ordering and group names may differ between tenants.
    }
};
