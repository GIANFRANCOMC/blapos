<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {
    public function up(): void {
        Schema::create("sale_refunds", function(Blueprint $table) {
            $table->id();
            $table->uuid("uuid")->unique();
            $table->unsignedBigInteger("sale_header_id")->unique();
            $table->unsignedBigInteger("service_session_id");
            $table->unsignedBigInteger("branch_id");
            $table->unsignedBigInteger("currency_id");
            $table->unsignedBigInteger("original_cash_session_id")->nullable();
            $table->unsignedBigInteger("cash_session_id");
            $table->string("cash_session_label", 255);
            $table->decimal("amount", 15, 3);
            $table->string("reason", 500);
            $table->unsignedBigInteger("created_by")->nullable();
            $table->string("created_by_name", 255);
            $table->timestamp("created_at")->useCurrent();
            $table->timestamp("updated_at")->nullable();

            $table->foreign("sale_header_id")->references("id")->on("sales_header")->restrictOnDelete();
            $table->foreign("service_session_id")->references("id")->on("service_sessions")->restrictOnDelete();
            $table->foreign("branch_id")->references("id")->on("branches")->restrictOnDelete();
            $table->foreign("currency_id")->references("id")->on("currencies")->restrictOnDelete();
            $table->foreign("original_cash_session_id")->references("id")->on("cash_sessions")->restrictOnDelete();
            $table->foreign("cash_session_id")->references("id")->on("cash_sessions")->restrictOnDelete();
            $table->foreign("created_by")->references("id")->on("users")->nullOnDelete();
            $table->index(["branch_id", "created_at", "id"], "sale_refunds_branch_date_idx");
        });

        Schema::create("sale_refund_payments", function(Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger("sale_refund_id");
            $table->unsignedBigInteger("sale_payment_id")->unique();
            $table->unsignedBigInteger("cash_movement_id")->unique();
            $table->unsignedBigInteger("payment_method_id")->nullable();
            $table->unsignedBigInteger("payment_method_variant_id")->nullable();
            $table->string("name", 255);
            $table->string("variant_name", 255)->nullable();
            $table->string("original_reference", 100)->nullable();
            $table->string("reference", 100)->nullable();
            $table->decimal("amount", 15, 3);
            $table->timestamp("created_at")->useCurrent();

            $table->foreign("sale_refund_id")->references("id")->on("sale_refunds")->restrictOnDelete();
            $table->foreign("sale_payment_id")->references("id")->on("sale_payments")->restrictOnDelete();
            $table->foreign("cash_movement_id")->references("id")->on("cash_movements")->restrictOnDelete();
            $table->foreign("payment_method_id")->references("id")->on("payment_methods")->nullOnDelete();
            $table->foreign("payment_method_variant_id")->references("id")->on("payment_method_variants")->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::dropIfExists("sale_refund_payments");
        Schema::dropIfExists("sale_refunds");
    }
};
