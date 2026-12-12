<?php

declare(strict_types=1);

namespace App\Services\System\Database;

use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{DB, Schema};

final class NavigationIconCatalog {

    public static function ensureTable(): void {

        if(Schema::hasTable("navigation_icons")) {
            return;
        }

        Schema::create("navigation_icons", function(Blueprint $table): void {

            $table->string("key", 100)->primary();
            $table->json("paths");

        });

    }

    public static function insertDefaults(array $icons): void {

        $rows = [];
        foreach($icons as $key => $icon) {
            $rows[] = [
                "key" => $key,
                "paths" => json_encode($icon["paths"], JSON_THROW_ON_ERROR),
            ];
        }

        DB::table("navigation_icons")->insertOrIgnore($rows);

    }

}
