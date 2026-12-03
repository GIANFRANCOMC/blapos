<?php

declare(strict_types=1);

use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Explicit catalog migration requested with retirement of the standalone customer-history page. */
return new class extends Migration {

    private const CUSTOMERS = 40;
    private const RETIRED_HISTORY = 41;
    private const CUSTOMER_DESCRIPTION = "Administra clientes y consulta su historial de ventas, membresías y asistencias.";
    private const LEGACY_ACTIONS = ["view", "create", "update", "delete", "export", "import", "operate"];

    public function up(): void {

        DB::transaction(function(): void {
            $history = DB::table("sub_sections")->where("id", self::RETIRED_HISTORY)->lockForUpdate()->first();
            $customers = DB::table("sub_sections")->where("id", self::CUSTOMERS)->lockForUpdate()->first();
            if($history === null && $customers === null) return; // Fresh schema, before navigation provisioning.
            if(($history !== null && $history->slug !== "sc_customers-history") || $customers?->slug !== "sc_customers") {
                throw new RuntimeException("El catálogo de Clientes no coincide con los identificadores reservados 40 y 41.");
            }
            DB::table("sub_sections")->where("id", self::CUSTOMERS)->update(["description" => self::CUSTOMER_DESCRIPTION, "updated_at" => now()]);

            // NULL/[] previously meant the seven existing actions, not the newly introduced history capability.
            DB::table("role_sub_sections")->where("sub_section_id", self::CUSTOMERS)->orderBy("id")
                ->chunkById(500, function($permissions): void {
                    foreach($permissions as $permission) {
                        if($permission->actions === null || json_decode($permission->actions, true) === []) {
                            DB::table("role_sub_sections")->where("id", $permission->id)->update(["actions" => json_encode(self::LEGACY_ACTIONS), "updated_at" => now()]);
                        }
                    }
                });

            $historyEnabled = $history !== null && $history->status === "active" && DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->exists();
            if($historyEnabled) {
                if($customers->status !== "active") {
                    $this->deactivateCustomerPermissions();
                    DB::table("sub_sections")->where("id", self::CUSTOMERS)->update(["status" => "active", "updated_at" => now()]);
                }
                $this->moveCompanyAccess($customers);
                $this->moveHistoryPermissions();
            }
            $this->movePreferences();
            // SQL arithmetic retains BIGINT precision and combines existing metrics without reading them into PHP.
            DB::statement("INSERT INTO user_navigation_metrics (user_id, sub_section_id, visit_count)
                SELECT legacy.user_id, ?, legacy.visit_count FROM user_navigation_metrics AS legacy WHERE legacy.sub_section_id = ?
                ON DUPLICATE KEY UPDATE visit_count = user_navigation_metrics.visit_count + VALUES(visit_count)", [self::CUSTOMERS, self::RETIRED_HISTORY]);
            // FK cascades remove only the retired catalog projections, permissions and old metric rows.
            DB::table("sub_sections")->where("id", self::RETIRED_HISTORY)->where("slug", "sc_customers-history")->delete();
        });

    }

    private function moveCompanyAccess(object $customers): void {

        $groupOrder = $customers->menu_group_id === null ? null : DB::table("menu_groups")->where("id", $customers->menu_group_id)->value("order");
        DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->orderBy("id")
            ->chunkById(500, function($records) use ($customers, $groupOrder): void {
                foreach($records as $record) {
                    $target = DB::table("companies_sub_sections")->where("company_id", $record->company_id)->where("sub_section_id", self::CUSTOMERS)->lockForUpdate()->first();
                    if($target === null || $target->status !== "active") {
                        // Enabling the merged entry must not revive CRUD hidden behind the company's disabled module.
                        $this->deactivateCustomerPermissions();
                    }
                    if($target !== null) {
                        DB::table("companies_sub_sections")->where("id", $target->id)->update(["status" => "active", "updated_at" => now()]);
                    }else {
                        DB::table("companies_sub_sections")->insert([
                            "company_id" => $record->company_id, "sub_section_id" => self::CUSTOMERS,
                            "section_order" => $record->section_order,
                            "sub_section_order" => NavigationOrder::item($groupOrder === null ? null : (int) $groupOrder, (int) $customers->order),
                            "status" => "active", "created_at" => now(), "updated_at" => now(),
                        ]);
                    }
                }
            });

    }

    private function deactivateCustomerPermissions(): void {

        DB::table("role_sub_sections")->where("sub_section_id", self::CUSTOMERS)->where("status", "active")->update(["status" => "inactive", "updated_at" => now()]);

    }

    private function moveHistoryPermissions(): void {

        DB::table("role_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->orderBy("id")
            ->chunkById(500, function($permissions): void {
                foreach($permissions as $permission) {
                    $legacy = $this->actions($permission->actions);
                    if(!in_array("view", $legacy, true)) continue;
                    $target = DB::table("role_sub_sections")->where("role_id", $permission->role_id)->where("sub_section_id", self::CUSTOMERS)->lockForUpdate()->first();
                    $actions = $target !== null && $target->status === "active" ? $this->actions($target->actions) : [];
                    $values = ["actions" => json_encode(array_values(array_unique([...$actions, "history"]))), "status" => "active", "updated_at" => now()];
                    if($target !== null) {
                        DB::table("role_sub_sections")->where("id", $target->id)->update($values);
                    }else {
                        DB::table("role_sub_sections")->insert($values + ["role_id" => $permission->role_id, "sub_section_id" => self::CUSTOMERS, "created_at" => now()]);
                    }
                }
            });

    }

    private function actions(?string $value): array {

        $actions = $value === null ? null : json_decode($value, true);
        if($actions === null || $actions === []) return self::LEGACY_ACTIONS;

        return is_array($actions) ? array_values(array_filter($actions, "is_string")) : [];

    }

    private function movePreferences(): void {

        DB::table("user_preferences")->where("slug", "config_companies_sub_sections")->whereNotNull("value")->orderBy("id")
            ->chunkById(500, function($preferences): void {
                foreach($preferences as $preference) {
                    $config = json_decode($preference->value, true);
                    if(!is_array($config) || !is_array($config["sub_sections"] ?? null)) continue;
                    $records = $config["sub_sections"];
                    $legacy = array_filter($records, fn($record) => is_array($record) && (int) ($record["sub_section_id"] ?? 0) === self::RETIRED_HISTORY);
                    if($legacy === []) continue;
                    $current = null;
                    foreach($records as $record) {
                        if(is_array($record) && (int) ($record["sub_section_id"] ?? 0) === self::CUSTOMERS) $current = $record;
                    }
                    $visible = $current !== null && (bool) ($current["visible_in_menu"] ?? true);
                    $favorite = $current !== null && (bool) ($current["is_favorite"] ?? false);
                    foreach($legacy as $record) {
                        $visible = $visible || (bool) ($record["visible_in_menu"] ?? true);
                        $favorite = $favorite || (bool) ($record["is_favorite"] ?? false);
                    }
                    $merged = array_replace($current ?? [], ["sub_section_id" => self::CUSTOMERS, "visible_in_menu" => $visible, "is_favorite" => $favorite]);
                    $targetWritten = false;
                    $updated = [];
                    foreach($records as $record) {
                        $id = is_array($record) ? (int) ($record["sub_section_id"] ?? 0) : 0;
                        if($id === self::RETIRED_HISTORY) {
                            if($current === null && !$targetWritten) {
                                $updated[] = $merged;
                                $targetWritten = true;
                            }
                        }elseif($id === self::CUSTOMERS) {
                            if(!$targetWritten) $updated[] = $merged;
                            $targetWritten = true;
                        }else {
                            $updated[] = $record;
                        }
                    }
                    $config["sub_sections"] = $updated;
                    DB::table("user_preferences")->where("id", $preference->id)->update(["value" => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "updated_at" => now()]);
                }
            });

    }

    public function down(): void {

        // Irreversible catalog consolidation: keep the retired module and its permissions merged.
        // A schema rollback can continue without recreating history or guessing previous grants.

    }

};
