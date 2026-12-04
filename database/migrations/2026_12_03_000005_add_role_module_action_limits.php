<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table("roles", function(Blueprint $table): void {
            $table->json("module_action_limits")->nullable()->after("is_full_access");
        });
    }

    public function down(): void {
        if(DB::table("roles")->useWritePdo()->whereNotNull("module_action_limits")->whereRaw("JSON_LENGTH(module_action_limits) > 0")->exists()) {
            throw new RuntimeException("No se puede retirar el límite de acciones: ampliaría permisos conservados al integrar módulos. Conserva esta columna.");
        }
        Schema::table("roles", function(Blueprint $table): void {
            $table->dropColumn("module_action_limits");
        });
    }
};
