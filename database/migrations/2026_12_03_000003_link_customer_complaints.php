<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void {
        Schema::table("book_complaints", function(Blueprint $table): void {
            $table->foreignId("customer_id")->nullable()->after("branch_id")->constrained("customers")->nullOnDelete();
            $table->index(["customer_id", "id"], "book_complaints_customer_cursor_idx");
            $table->index(["customer_id", "branch_id", "id"], "book_complaints_customer_branch_cursor_idx");
        });
        Schema::table("subscriptions", function(Blueprint $table): void {
            $table->index(["customer_id", "id"], "subscriptions_customer_cursor_idx");
            $table->index(["customer_id", "branch_id", "id"], "subscriptions_customer_branch_cursor_idx");
        });

        // Preserve the declared snapshot. Only an unambiguous, byte-exact document may establish the stable link.
        DB::statement(<<<'SQL'
UPDATE book_complaints AS complaint
INNER JOIN (
    SELECT customer.identity_document_type_id, BINARY customer.document_number AS document_key, MIN(customer.id) AS customer_id
    FROM customers AS customer
    INNER JOIN identity_document_types AS document_type ON document_type.id = customer.identity_document_type_id
    WHERE TRIM(customer.document_number) <> ''
      AND NOT (document_type.code = 'doc.trib.no.dom.sin.ruc' AND BINARY customer.document_number = BINARY '999999999')
    GROUP BY customer.identity_document_type_id, BINARY customer.document_number
    HAVING COUNT(*) = 1
) AS matched ON matched.identity_document_type_id = complaint.identity_document_type_id
    AND matched.document_key = BINARY complaint.document_number
SET complaint.customer_id = matched.customer_id
WHERE complaint.customer_id IS NULL
SQL);
    }

    public function down(): void {
        Schema::table("subscriptions", function(Blueprint $table): void {
            $table->dropIndex("subscriptions_customer_cursor_idx");
            $table->dropIndex("subscriptions_customer_branch_cursor_idx");
        });
        Schema::table("book_complaints", function(Blueprint $table): void {
            $table->dropForeign(["customer_id"]);
            $table->dropIndex("book_complaints_customer_cursor_idx");
            $table->dropIndex("book_complaints_customer_branch_cursor_idx");
            $table->dropColumn("customer_id");
        });
    }
};
