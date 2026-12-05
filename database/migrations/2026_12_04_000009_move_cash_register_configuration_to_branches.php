<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

return new class extends Migration {
    public function up(): void {
        DB::transaction(function(): void {
            $module = DB::table("sub_sections")->where("id", 100)->lockForUpdate()->first();
            if($module === null) return; // Fresh tenants receive the current navigation seeder.
            if($module->slug !== "sc_cash-registers" || $module->dom_route !== "cash_registers.index" || (int) $module->section_id !== 2) {
                throw new RuntimeException("El módulo reservado100 no coincide con el catálogo de Gestión de cajas.");
            }
            if($module->name !== "cash-management" || $module->dom_label !== "Gestión de cajas") {
                DB::table("sub_sections")->where("id", 100)->update(["name" => "cash-management", "dom_label" => "Gestión de cajas", "updated_at" => now()]);
            }
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Preserve the requested label without recreating a retired configuration endpoint.
    }
};
