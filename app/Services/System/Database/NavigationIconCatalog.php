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

    public static function syncDefaults(array $icons): void {

        self::insertDefaults($icons);

        foreach($icons as $key => $icon) {
            $previous = $icon["previous_paths_sha256"] ?? null;
            if($previous === null) {
                continue;
            }

            $entry = DB::table("navigation_icons")->where("key", $key);
            $storedPaths = json_decode($entry->lockForUpdate()->value("paths") ?? "null", true);
            // Solo se reemplaza el dibujo anterior de fábrica.
            $fingerprint = hash("sha256", json_encode($storedPaths, JSON_THROW_ON_ERROR));

            if($fingerprint === $previous) {
                $entry->update(["paths" => json_encode($icon["paths"], JSON_THROW_ON_ERROR)]);
            }
        }

    }

}
