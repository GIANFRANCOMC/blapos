<?php

declare(strict_types=1);

namespace App\Support\System;

final class ModuleRoutes {

    public static function isAuthenticatedRoute(string $routeName): bool {

        return in_array($routeName, self::authenticatedRoutes(), true);

    }

    /** @return list<string> */
    public static function authenticatedRoutes(): array {

        return config("permissions.authenticated_routes", []);

    }

    /** @return list<string> */
    public static function candidates(string $routeName, ?string $context = null): array {

        $contextPolicy = config("permissions.route_contexts")[$routeName] ?? null;
        if($contextPolicy !== null) {
            $module = $contextPolicy["modules"][$context ?? $contextPolicy["default"]] ?? null;

            return $module === null ? [] : [$module];
        }

        $families = config("permissions.module_routes");
        $parts = explode(".", $routeName);
        do {
            $key = implode(".", $parts);
            if(isset($families[$key])) return $families[$key];

            array_pop($parts);
        }while($parts !== []);

        return [];

    }

}
