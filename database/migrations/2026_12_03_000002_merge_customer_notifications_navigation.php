<?php

declare(strict_types=1);

use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Explicit catalog migration requested with retirement of the standalone customer-notifications page. */
return new class extends Migration {

    private const CUSTOMERS = 40;
    private const RETIRED_NOTIFICATIONS = 44;
    private const COMPLAINTS = 45;
    private const CUSTOMER_GROUP = 11;
    private const RETIRED_GROUP = 10;
    private const CUSTOMER_DESCRIPTION = "Administra clientes y consulta su historial de ventas, membresías y asistencias. Revisa sus notificaciones y reintentos.";
    private const LEGACY_ACTIONS = ["view", "create", "update", "delete", "export", "import", "operate"];

    public function up(): void {

        DB::transaction(function(): void {
            $notifications = DB::table("sub_sections")->where("id", self::RETIRED_NOTIFICATIONS)->lockForUpdate()->first();
            $customers = DB::table("sub_sections")->where("id", self::CUSTOMERS)->lockForUpdate()->first();
            if($notifications === null && $customers === null) return; // Fresh schema, before navigation provisioning.
            if(($notifications !== null && $notifications->slug !== "sc_customers-notifications") || $customers?->slug !== "sc_customers") {
                throw new RuntimeException("El catálogo de Clientes no coincide con los identificadores reservados 40 y 44.");
            }
            DB::table("sub_sections")->where("id", self::CUSTOMERS)->update(["description" => self::CUSTOMER_DESCRIPTION, "updated_at" => now()]);

            // NULL/[] previously meant the seven existing actions, not customer history or notification capabilities.
            DB::table("role_sub_sections")->where("sub_section_id", self::CUSTOMERS)->orderBy("id")
                ->chunkById(500, function($permissions): void {
                    foreach($permissions as $permission) {
                        if($permission->actions === null || json_decode($permission->actions, true) === []) {
                            DB::table("role_sub_sections")->where("id", $permission->id)->update(["actions" => json_encode(self::LEGACY_ACTIONS), "updated_at" => now()]);
                        }
                    }
                });

            $notificationsEnabled = $notifications !== null && $notifications->status === "active" && DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_NOTIFICATIONS)->where("status", "active")->exists();
            if($notificationsEnabled) {
                if($customers->status !== "active") {
                    $this->deactivateCustomerPermissions();
                    DB::table("sub_sections")->where("id", self::CUSTOMERS)->update(["status" => "active", "updated_at" => now()]);
                }
                $this->moveCompanyAccess($customers);
                $this->moveNotificationPermissions();
            }
            $this->movePreferences();
            // SQL arithmetic retains BIGINT precision and combines existing metrics without reading them into PHP.
            DB::statement("INSERT INTO user_navigation_metrics (user_id, sub_section_id, visit_count)
                SELECT legacy.user_id, ?, legacy.visit_count FROM user_navigation_metrics AS legacy WHERE legacy.sub_section_id = ?
                ON DUPLICATE KEY UPDATE visit_count = user_navigation_metrics.visit_count + VALUES(visit_count)", [self::CUSTOMERS, self::RETIRED_NOTIFICATIONS]);
            // FK cascades remove only the retired catalog projections, permissions and old metric rows.
            DB::table("sub_sections")->where("id", self::RETIRED_NOTIFICATIONS)->where("slug", "sc_customers-notifications")->delete();
            $this->moveComplaints();
        });

    }

    private function moveCompanyAccess(object $customers): void {

        $groupOrder = $customers->menu_group_id === null ? null : DB::table("menu_groups")->where("id", $customers->menu_group_id)->value("order");
        DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_NOTIFICATIONS)->where("status", "active")->orderBy("id")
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

    private function moveNotificationPermissions(): void {

        DB::table("role_sub_sections")->where("sub_section_id", self::RETIRED_NOTIFICATIONS)->where("status", "active")->orderBy("id")
            ->chunkById(500, function($permissions): void {
                foreach($permissions as $permission) {
                    $legacy = $this->actions($permission->actions);
                    $transferred = [];
                    if(in_array("view", $legacy, true)) $transferred[] = "notifications";
                    if(in_array("operate", $legacy, true)) $transferred[] = "retryNotification";
                    if($transferred === []) continue;
                    $target = DB::table("role_sub_sections")->where("role_id", $permission->role_id)->where("sub_section_id", self::CUSTOMERS)->lockForUpdate()->first();
                    $actions = $target !== null && $target->status === "active" ? $this->actions($target->actions) : [];
                    $values = ["actions" => json_encode(array_values(array_unique([...$actions, ...$transferred]))), "status" => "active", "updated_at" => now()];
                    if($target !== null) {
                        DB::table("role_sub_sections")->where("id", $target->id)->update($values);
                    }else {
                        DB::table("role_sub_sections")->insert($values + ["role_id" => $permission->role_id, "sub_section_id" => self::CUSTOMERS, "created_at" => now()]);
                    }
                }
            });

    }

    private function moveComplaints(): void {

        $complaints = DB::table("sub_sections")->where("id", self::COMPLAINTS)->lockForUpdate()->first();
        if($complaints !== null) {
            $group = DB::table("menu_groups")->where("id", self::CUSTOMER_GROUP)->lockForUpdate()->first();
            if($complaints->slug !== "sc_customers-book_complaints" || $group?->slug !== "customer_management" || (int) $group->section_id !== 2) {
                throw new RuntimeException("El catálogo de Libro de reclamaciones no coincide con los identificadores reservados 45 y 11.");
            }
            $section = DB::table("sections")->where("id", $group->section_id)->first();
            $categoryOrder = DB::table("menu_categories")->where("id", $section->menu_category_id)->value("order");
            DB::table("sub_sections")->where("id", self::COMPLAINTS)->update([
                "section_id" => $group->section_id, "menu_group_id" => self::CUSTOMER_GROUP, "order" => 3, "updated_at" => now(),
            ]);
            DB::table("companies_sub_sections")->where("sub_section_id", self::COMPLAINTS)->update([
                "section_order" => NavigationOrder::section((int) $categoryOrder, (int) $section->order),
                "sub_section_order" => NavigationOrder::item((int) $group->order, 3), "updated_at" => now(),
            ]);
        }
        // Do not retire a locally extended group that still owns another entry.
        DB::table("menu_groups")->where("id", self::RETIRED_GROUP)->where("slug", "communications")
            ->whereNotExists(fn($query) => $query->selectRaw("1")->from("sub_sections")
                ->whereColumn("sub_sections.menu_group_id", "menu_groups.id"))
            ->update(["status" => "inactive", "updated_at" => now()]);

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
                    $legacy = array_filter($records, fn($record) => is_array($record) && (int) ($record["sub_section_id"] ?? 0) === self::RETIRED_NOTIFICATIONS);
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
                        if($id === self::RETIRED_NOTIFICATIONS) {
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
        // A schema rollback can continue without recreating notifications or guessing previous grants.

    }

};
