<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        foreach(["brands", "categories"] as $catalog) {
            Schema::table($catalog, function(Blueprint $table) {
                $table->json("image_urls")->nullable();
            });
        }
    }

    public function down(): void {
        foreach(["brands", "categories"] as $catalog) {
            Schema::table($catalog, fn(Blueprint $table) => $table->dropColumn("image_urls"));
        }
    }
};
