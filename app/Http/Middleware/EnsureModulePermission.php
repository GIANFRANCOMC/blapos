<?php

namespace App\Http\Middleware;

use App\Services\System\Organizations\Roles\{RolePermissionService};
use Closure;
use Illuminate\Http\{Request};

class EnsureModulePermission {

    public function handle(Request $request, Closure $next) {

        $user = $request->user();

        if(!$user) {

            return $next($request);

        }

        $routeName = $request->route()?->getName();
        $routeContext = config("permissions.route_contexts", [])[$routeName] ?? null;
        $context = $routeContext === null
            ? $request->input("source_channel")
            : $request->input($routeContext["input"], $routeContext["default"]);
        $validContext = is_string($context) || ($context === null && $routeContext === null);

        if(!$validContext || !RolePermissionService::canAccessRoute(
            $user,
            $routeName,
            $request->method(),
            $context
        )) {

            if($request->expectsJson()) {

                return response()->json([
                    "bool" => false,
                    "msg" => "No tienes permiso para realizar esta acción en el módulo.",
                ], 403);

            }

            abort(403, "No tienes permiso para realizar esta acción en el módulo.");

        }

        return $next($request);

    }

}
