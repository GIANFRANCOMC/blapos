<?php

declare(strict_types=1);

namespace App\Support\Routing;

use Illuminate\Http\{Request};
use Illuminate\Routing\Events\{RouteMatched};
use Illuminate\Routing\{Router};

final class LegacyRouteAliases {

    public const CANONICAL_NAME = "legacy_canonical_name";

    private const SEGMENTS = [
        "accounts-payable" => "accounts_payable",
        "accounts-receivable" => "accounts_receivable",
        "asset-in-branch" => "assetInBranch",
        "assets-management" => "assets_management",
        "assign-asset-to-branch" => "assignAssetToBranch",
        "assign-to-user" => "assignToUser",
        "biometric-devices" => "biometric_devices",
        "book-complaints" => "book_complaints",
        "cash-registers" => "cashRegisters",
        "close-preview" => "closePreview",
        "get-asset-assignments" => "getAssetAssignments",
        "get-subscriptions" => "getSubscriptions",
        "history-summary" => "historySummary",
        "http-errors" => "httpErrors",
        "init-data" => "initData",
        "init-params" => "initParams",
        "qr-camera" => "qrCamera",
        "qr-scanner" => "qrScanner",
        "register-biometric-fingerprint" => "registerBiometricFingerprint",
        "restaurant-layout" => "restaurantLayout",
        "search-document-number" => "searchDocumentNumber",
        "send-email" => "sendEmail",
        "service-operations" => "service_operations",
        "stocks-management" => "stocks_management",
        "tenant-options" => "tenantOptions",
        "tracking-attendances" => "tracking_attendances",
        "tracking-subscriptions" => "tracking_subscriptions",
        "unassign-asset-from-branch" => "unassignAssetFromBranch",
        "unassign-to-user" => "unassignToUser",
        "user-attendances" => "user_attendances",
    ];

    public static function register(Router $router): void {

        $canonicalRoutes = $router->getRoutes();
        $routes = new ApplicationRouteCollection();

        foreach($canonicalRoutes as $route) {
            // Preserve the registration order and prefer canonical URLs by controller action.
            $routes->add($route);
            $name = $route->getName();
            $uri = $route->uri();
            $legacyUri = implode("/", array_map(static fn(string $segment) => self::SEGMENTS[$segment] ?? $segment, explode("/", $uri)));
            if($name === null || $legacyUri === $uri) continue;

            $alias = clone $route;
            $action = $route->getAction();
            // Laravel's route cache reconstructs prefixed routes from their action.
            unset($action["prefix"]);
            $action["as"] = "legacy.".$name;
            $action[self::CANONICAL_NAME] = $name;
            $action["legacy_canonical_uri"] = $uri;
            $alias->setUri($legacyUri)->setBindingFields($route->bindingFields())->setAction($action);
            $routes->add($alias);
        }

        $router->setRoutes($routes);

    }

    public static function restoreRouteIdentity(RouteMatched $event): void {

        $action = $event->route->getAction();
        if(isset($action[self::CANONICAL_NAME])) {
            // Authorization, navigation and FormRequests use the original route name.
            $event->route->setAction(array_replace($action, ["as" => $action[self::CANONICAL_NAME]]));
        }

    }

    public static function canonicalPath(Request $request): string {

        $path = $request->path();
        $uri = $request->route()?->getAction("legacy_canonical_uri");
        if($uri === null) return $path;

        $segments = explode("/", $path);
        foreach(explode("/", $uri) as $index => $segment) {
            if(isset($segments[$index]) && isset(self::SEGMENTS[$segment])) $segments[$index] = $segment;
        }

        return implode("/", $segments);

    }

}
