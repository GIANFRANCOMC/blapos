<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\{Migration};
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Schema};

return new class extends Migration {

    public function up(): void {

        Schema::table('customers', function(Blueprint $table): void {
            $table->index(['name', 'id', 'email', 'phone_number', 'status'], 'customers_contact_search_idx');
            $table->index(['name', 'id', 'document_number', 'status'], 'customers_document_search_idx');
        });

    }

    public function down(): void {

        Schema::table('customers', function(Blueprint $table): void {
            $table->dropIndex('customers_contact_search_idx');
            $table->dropIndex('customers_document_search_idx');
        });

    }

};
