<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

/** Public navigation is configured separately; keep all three internal permission identities active. */
return new class extends Migration {
    private const MODULES = [
        100 => ["sc_cash-registers", "cash_registers.index", "Gestiona cajas, resumen, aperturas, cierres, arqueos, movimientos y gastos con caja o sin caja."],
        109 => ["sc_misc-expenses", "misc_expenses.index", "Permite consultar y registrar gastos con caja o sin caja desde Movimientos."],
    ];

    public function up(): void {
        DB::transaction(function(): void {
            $modules = DB::table("sub_sections")->whereIn("id", array_keys(self::MODULES))->lockForUpdate()->get()->keyBy("id");
            if($modules->isEmpty()) return; // Fresh tenants are provisioned from the current navigation seeder.
            foreach(self::MODULES as $id => [$slug, $route, $description]) {
                $module = $modules->get($id);
                if($module === null || $module->slug !== $slug || $module->dom_route !== $route || (int) $module->section_id !== 2) {
                    throw new RuntimeException("El módulo reservado {$id} no coincide con el catálogo de Operaciones y clientes.");
                }
            }
            foreach(self::MODULES as $id => [$slug, $route, $description]) {
                if($modules->get($id)->description !== $description) {
                    DB::table("sub_sections")->where("id", $id)->update(["description" => $description, "updated_at" => now()]);
                }
            }
            DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
        });
    }

    public function down(): void {
        // Keep searchable descriptions; no permission, local placement or historical transaction is reversed.
    }
};
