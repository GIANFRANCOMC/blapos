<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table("subscription_emails", function(Blueprint $table): void {
            $table->index(["model_type", "model_id", "id"], "subscription_emails_customer_relation_idx");
            $table->index(["model_type", "model_id", "status", "id"], "subscription_emails_customer_status_idx");
        });
    }

    public function down(): void {
        Schema::table("subscription_emails", function(Blueprint $table): void {
            $table->dropIndex("subscription_emails_customer_relation_idx");
            $table->dropIndex("subscription_emails_customer_status_idx");
        });
    }
};
