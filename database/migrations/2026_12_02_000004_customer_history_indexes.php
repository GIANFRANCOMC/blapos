<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {

    public function up(): void {

        Schema::table("sales_header", function(Blueprint $table): void {
            $table->index(["holder_id", "created_at", "id", "serie_id"], "sales_customer_history_idx");
            $table->index(["holder_id", "serie_id", "created_at", "id"], "sales_customer_serie_history_idx");
        });
        foreach(["subscriptions", "attendances"] as $source) Schema::table($source, function(Blueprint $table) use ($source): void {
            $table->index(["customer_id", "created_at", "id", "branch_id"], $source."_customer_history_idx");
            $table->index(["customer_id", "branch_id", "created_at", "id"], $source."_customer_branch_history_idx");
        });
        Schema::table("subscriptions", function(Blueprint $table): void {
            $table->index(["customer_id", "status", "end_date", "start_date", "branch_id"], "subscriptions_customer_validity_idx");
        });

    }

    public function down(): void {

        Schema::table("sales_header", function(Blueprint $table): void {
            $table->dropIndex("sales_customer_history_idx");
            $table->dropIndex("sales_customer_serie_history_idx");
        });
        foreach(["subscriptions", "attendances"] as $source) {
            $connection = Schema::getConnection();
            $grammar = $connection->getSchemaGrammar();
            $foreignIndex = $source."_customer_id_foreign";
            // InnoDB may replace the original automatic FK index with a new composite.
            // Restore it atomically with the drops, retaining FK checks throughout rollback.
            $hasForeignIndex = $connection->table("information_schema.statistics")
                ->where("table_schema", $connection->getDatabaseName())
                ->where("table_name", $connection->getTablePrefix().$source)
                ->where("index_name", $foreignIndex)->exists();
            $changes = $hasForeignIndex ? [] : ["ADD INDEX ".$grammar->wrap($foreignIndex)." (".$grammar->wrap("customer_id").")"];
            $changes[] = "DROP INDEX ".$grammar->wrap($source."_customer_history_idx");
            $changes[] = "DROP INDEX ".$grammar->wrap($source."_customer_branch_history_idx");
            if($source === "subscriptions") $changes[] = "DROP INDEX ".$grammar->wrap("subscriptions_customer_validity_idx");
            $connection->statement("ALTER TABLE ".$grammar->wrapTable($source)." ".implode(", ", $changes));
        }

    }

};
