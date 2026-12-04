<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Consolidate the session directory into each register without changing financial records. */
return new class extends Migration {

    private const REGISTERS = 100;
    private const RETIRED_HISTORY = 101;
    private const REGISTER_DESCRIPTION = "Gestiona las cajas por sucursal y consulta sus aperturas, cierres y arqueos.";
    private const LEGACY_ACTIONS = ["view", "create", "update", "delete", "export", "import", "operate"];

    public function up(): void {

        DB::transaction(function(): void {
            $history = DB::table("sub_sections")->where("id", self::RETIRED_HISTORY)->lockForUpdate()->first();
            $registers = DB::table("sub_sections")->where("id", self::REGISTERS)->lockForUpdate()->first();
            if($history === null) return; // Fresh provisioning and already consolidated tenants need no transfer.
            if(($history !== null && $history->slug !== "sc_cash-sessions") || $registers?->slug !== "sc_cash-registers") {
                throw new RuntimeException("El catálogo de Cajas no coincide con los identificadores reservados 100 y 101.");
            }
            DB::table("sub_sections")->where("id", self::REGISTERS)->update(["description" => self::REGISTER_DESCRIPTION, "updated_at" => now()]);

            $historyEnabled = $history->status === "active" && DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->exists();
            $registersEnabled = $registers->status === "active" && DB::table("companies_sub_sections")->where("sub_section_id", self::REGISTERS)->where("status", "active")->exists();
            $this->preserveFullRoleActions($registersEnabled, $historyEnabled);

            // NULL/[] previously meant the seven existing actions, not the newly introduced history capability.
            DB::table("role_sub_sections")->where("sub_section_id", self::REGISTERS)->orderBy("id")
                ->chunkById(500, function($permissions): void {
                    foreach($permissions as $permission) {
                        if($permission->actions === null || json_decode($permission->actions, true) === []) {
                            DB::table("role_sub_sections")->where("id", $permission->id)->update(["actions" => json_encode(self::LEGACY_ACTIONS), "updated_at" => now()]);
                        }
                    }
                });

            if($historyEnabled) {
                if($registers->status !== "active") {
                    $this->deactivateRegisterPermissions();
                    DB::table("sub_sections")->where("id", self::REGISTERS)->update(["status" => "active", "updated_at" => now()]);
                }
                $this->moveCompanyAccess($registers);
                $this->moveHistoryPermissions();
            }
            $this->movePreferences();
            // SQL arithmetic retains BIGINT precision and combines existing metrics without reading them into PHP.
            DB::statement("INSERT INTO user_navigation_metrics (user_id, sub_section_id, visit_count)
                SELECT legacy.user_id, ?, legacy.visit_count FROM user_navigation_metrics AS legacy WHERE legacy.sub_section_id = ?
                ON DUPLICATE KEY UPDATE visit_count = user_navigation_metrics.visit_count + VALUES(visit_count)", [self::REGISTERS, self::RETIRED_HISTORY]);
            // FK cascades remove only the retired catalog projections, permissions and old metric rows.
            DB::table("sub_sections")->where("id", self::RETIRED_HISTORY)->where("slug", "sc_cash-sessions")->delete();
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });

    }

    private function preserveFullRoleActions(bool $registersEnabled, bool $historyEnabled): void {

        DB::table("roles")->where("is_full_access", true)->orderBy("id")->chunkById(500, function($roles) use ($registersEnabled, $historyEnabled): void {
            foreach($roles as $role) {
                $limits = json_decode($role->module_action_limits ?? "{}", true, 512, JSON_THROW_ON_ERROR);
                $registerActions = $registersEnabled ? self::LEGACY_ACTIONS : [];
                if(array_key_exists("cash_registers.index", $limits)) $registerActions = array_values(array_intersect($registerActions, $limits["cash_registers.index"]));
                $sessionActions = $historyEnabled ? self::LEGACY_ACTIONS : [];
                if(array_key_exists("cash_sessions.index", $limits)) $sessionActions = array_values(array_intersect($sessionActions, $limits["cash_sessions.index"]));
                if(in_array("view", $sessionActions, true)) $registerActions[] = "history";
                if(in_array("operate", $sessionActions, true)) $registerActions[] = "operate";
                $registerActions = array_values(array_unique($registerActions));
                unset($limits["cash_sessions.index"]);
                $all = [...self::LEGACY_ACTIONS, "history"];
                if(array_diff($all, $registerActions) === []) unset($limits["cash_registers.index"]);
                else $limits["cash_registers.index"] = $registerActions;
                DB::table("roles")->where("id", $role->id)->update(["module_action_limits" => $limits === [] ? null : json_encode($limits, JSON_THROW_ON_ERROR)]);
            }
        });

    }

    private function moveCompanyAccess(object $registers): void {

        $groupOrder = $registers->menu_group_id === null ? null : DB::table("menu_groups")->where("id", $registers->menu_group_id)->value("order");
        DB::table("companies_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->orderBy("id")
            ->chunkById(500, function($records) use ($registers, $groupOrder): void {
                foreach($records as $record) {
                    $target = DB::table("companies_sub_sections")->where("company_id", $record->company_id)->where("sub_section_id", self::REGISTERS)->lockForUpdate()->first();
                    if($target === null || $target->status !== "active") {
                        // Enabling the merged entry must not revive CRUD hidden behind the company's disabled module.
                        $this->deactivateRegisterPermissions();
                    }
                    if($target !== null) {
                        DB::table("companies_sub_sections")->where("id", $target->id)->update(["status" => "active", "updated_at" => now()]);
                    }else {
                        DB::table("companies_sub_sections")->insert([
                            "company_id" => $record->company_id, "sub_section_id" => self::REGISTERS,
                            "section_order" => $record->section_order,
                            "sub_section_order" => NavigationOrder::item($groupOrder === null ? null : (int) $groupOrder, (int) $registers->order),
                            "status" => "active", "created_at" => now(), "updated_at" => now(),
                        ]);
                    }
                }
            });

    }

    private function deactivateRegisterPermissions(): void {

        DB::table("role_sub_sections")->where("sub_section_id", self::REGISTERS)->where("status", "active")->update(["status" => "inactive", "updated_at" => now()]);

    }

    private function moveHistoryPermissions(): void {

        DB::table("role_sub_sections")->where("sub_section_id", self::RETIRED_HISTORY)->where("status", "active")->orderBy("id")
            ->chunkById(500, function($permissions): void {
                foreach($permissions as $permission) {
                    $legacy = $this->actions($permission->actions);
                    $transferred = [];
                    if(in_array("view", $legacy, true)) $transferred[] = "history";
                    if(in_array("operate", $legacy, true)) $transferred[] = "operate";
                    if($transferred === []) continue;
                    $target = DB::table("role_sub_sections")->where("role_id", $permission->role_id)->where("sub_section_id", self::REGISTERS)->lockForUpdate()->first();
                    $actions = $target !== null && $target->status === "active" ? $this->actions($target->actions) : [];
                    $values = ["actions" => json_encode(array_values(array_unique([...$actions, ...$transferred]))), "status" => "active", "updated_at" => now()];
                    if($target !== null) {
                        DB::table("role_sub_sections")->where("id", $target->id)->update($values);
                    }else {
                        DB::table("role_sub_sections")->insert($values + ["role_id" => $permission->role_id, "sub_section_id" => self::REGISTERS, "created_at" => now()]);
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
                        if(is_array($record) && (int) ($record["sub_section_id"] ?? 0) === self::REGISTERS) $current = $record;
                    }
                    $visible = $current !== null && (bool) ($current["visible_in_menu"] ?? true);
                    $favorite = $current !== null && (bool) ($current["is_favorite"] ?? false);
                    foreach($legacy as $record) {
                        $visible = $visible || (bool) ($record["visible_in_menu"] ?? true);
                        $favorite = $favorite || (bool) ($record["is_favorite"] ?? false);
                    }
                    $merged = array_replace($current ?? [], ["sub_section_id" => self::REGISTERS, "visible_in_menu" => $visible, "is_favorite" => $favorite]);
                    $targetWritten = false;
                    $updated = [];
                    foreach($records as $record) {
                        $id = is_array($record) ? (int) ($record["sub_section_id"] ?? 0) : 0;
                        if($id === self::RETIRED_HISTORY) {
                            if($current === null && !$targetWritten) {
                                $updated[] = $merged;
                                $targetWritten = true;
                            }
                        }elseif($id === self::REGISTERS) {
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
