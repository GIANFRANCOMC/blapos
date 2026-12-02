<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {

    protected $connection = "landlord";

    public function up(): void {

        Schema::connection($this->connection)->create("http_error_exports", function(Blueprint $table): void {

            $table->uuid("id")->primary();
            $table->unsignedBigInteger("actor_id");
            $table->unsignedInteger("session_version");
            $table->uuid("tenant_uuid")->nullable();
            $table->json("filters");
            $table->json("context");
            $table->char("source_fingerprint", 64);
            $table->unsignedBigInteger("snapshot_id");
            $table->dateTime("last_occurred_at", 6)->nullable();
            $table->unsignedBigInteger("last_id")->nullable();
            $table->unsignedBigInteger("rows")->default(0);
            $table->unsignedBigInteger("byte_offset")->default(0);
            $table->unsignedBigInteger("byte_limit");
            $table->unsignedBigInteger("reserved_bytes");
            $table->string("status", 16)->default("queued");
            $table->uuid("lease_id")->nullable();
            $table->dateTime("lease_until", 6)->nullable();
            $table->string("failure_code", 32)->nullable();
            $table->uuid("error_id")->nullable();
            $table->dateTime("created_at", 6);
            $table->dateTime("updated_at", 6);
            $table->dateTime("expires_at", 6);
            $table->index(["actor_id", "session_version", "status"], "http_error_exports_actor_idx");
            $table->index(["status", "lease_until", "created_at"], "http_error_exports_work_idx");
            $table->index(["expires_at", "id"], "http_error_exports_expiry_idx");

        });

    }

    public function down(): void {

        Schema::connection($this->connection)->dropIfExists("http_error_exports");

    }

};
