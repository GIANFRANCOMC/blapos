<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {

    public function up(): void {

        Schema::create("customer_exports", function(Blueprint $table): void {
            $table->uuid("id")->primary();
            $table->unsignedBigInteger("actor_id");
            $table->unsignedInteger("session_version");
            $table->char("source_namespace", 64);
            $table->char("filter_hash", 64);
            $table->json("filters");
            $table->unsignedBigInteger("snapshot_id");
            $table->string("last_name", 255)->nullable();
            $table->unsignedBigInteger("last_id")->nullable();
            $table->json("writer_state")->nullable();
            $table->unsignedBigInteger("rows")->default(0);
            $table->unsignedBigInteger("bytes")->default(0);
            $table->unsignedBigInteger("reserved_bytes");
            $table->string("status", 16)->default("queued");
            $table->uuid("lease_id")->nullable();
            $table->dateTime("lease_until", 6)->nullable();
            $table->string("failure_code", 32)->nullable();
            $table->uuid("error_id")->nullable();
            $table->dateTime("created_at", 6);
            $table->dateTime("updated_at", 6);
            $table->dateTime("expires_at", 6);
            $table->index(["actor_id", "session_version", "status"], "customer_exports_actor_idx");
            $table->index(["status", "expires_at"], "customer_exports_work_idx");
            $table->index(["expires_at", "id"], "customer_exports_expiry_idx");
        });

    }

    public function down(): void {

        Schema::dropIfExists("customer_exports");

    }

};
