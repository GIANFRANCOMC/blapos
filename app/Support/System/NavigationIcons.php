<?php

declare(strict_types=1);

namespace App\Support\System;

use App\Models\System\General\{Section, SubSection};
use Illuminate\Support\Facades\{DB, Schema};

final class NavigationIcons {

    /**
     * @param iterable<Section|SubSection> $entries
     * @return array<string, list<string>>
     */
    public static function pathsFor(iterable $entries): array {

        $keys = collect($entries)->pluck("dom_icon")
            ->filter(fn($key) => is_string($key) && preg_match('/\A[a-z][a-z0-9-]{0,99}\z/', $key))
            ->unique()->values()->all();

        if(!$keys || !Schema::hasTable("navigation_icons")) {
            return [];
        }

        $icons = [];
        foreach(DB::table("navigation_icons")->whereIn("key", $keys)->pluck("paths", "key") as $key => $data) {
            $paths = json_decode($data);
            if(is_array($paths) && $paths && count($paths) <= 16 && collect($paths)->every(self::isSvgPath(...))) {
                $icons[$key] = $paths;
            }
        }

        return $icons;

    }

    public static function fallbackClass(?string $value, string $default): string {

        return $value && preg_match('/\Afa-[a-z0-9-]+(?: fa-[a-z0-9-]+)+\z/', $value) ? $value : $default;

    }

    private static function isSvgPath(mixed $path): bool {

        return is_string($path) && strlen($path) <= 4096
            && preg_match('/\A\s*[Mm]\s*[+\-.\d][AaCcEeHhLlMmQqSsTtVvZz\d.,+\-\s]*\z/', $path) === 1;

    }

}
