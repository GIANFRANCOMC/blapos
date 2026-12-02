<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {

    public function up(): void {

        Schema::create("http_exceptions", function(Blueprint $table): void {

            $table->id();
            // MySQL CHAR CHARACTER SET binary is the fixed-length BINARY data type, not a text UUID.
            $table->char("error_uuid", 16)->charset("binary")->collation("binary");

            $table->char("tenant_uuid", 16)->charset("binary")->collation("binary")->nullable();
            $table->dateTime("occurred_at", 6);
            $table->unsignedSmallInteger("status");
            $table->string("method", 16);
            $table->string("route_name", 160)->nullable();
            $table->string("route_template", 255)->nullable();
            $table->string("exception_class", 191)->nullable();
            $table->string("source_file", 255)->nullable();
            $table->unsignedInteger("source_line")->nullable();
            $table->unique("error_uuid", "http_exceptions_uuid_unique");
            $table->index(["occurred_at", "id"], "http_exceptions_retention_idx");
            $table->index(["status", "occurred_at", "id"], "http_exceptions_status_date_idx");

        });

    }

    public function down(): void {

        Schema::dropIfExists("http_exceptions");

    }

};
