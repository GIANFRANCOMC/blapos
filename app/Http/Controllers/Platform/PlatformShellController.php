<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
use App\Http\Requests\Platform\{PlatformFormFields};
use App\Models\System\Tenancy\{TenantDatabase};
use Illuminate\Http\{Request};
use Illuminate\View\{View};

final class PlatformShellController extends Controller {

    public function __invoke(Request $request, ?TenantDatabase $tenant = null): View {

        $errors = $request->routeIs("platform.httpErrors.index");
        $context = ["type" => "central", "id" => null, "label" => "Plataforma central", "status" => null];

        if($errors) {

            $data = $request->validate(["tenant" => ["nullable", "uuid"]]);

            if(!empty($data["tenant"])) {

                $selected = TenantDatabase::query()->select(["public_id", "slug", "status"])->where("public_id", $data["tenant"])->firstOrFail();
                $context = ["type" => "tenant", "id" => $selected->public_id, "label" => $selected->slug, "status" => (string) $selected->getRawOriginal("status")];

            }

        }

        $user = $request->attributes->get("platformUser");
        $initialSection = $errors ? "httpErrors" : "tenants";

        return view("platform.page", [
            "initialSection" => $initialSection,
            "platformConfig" => [
                "user" => ["name" => $user->name, "email" => $user->email],
                "brandLogo" => asset("System/assets/img/utils/owner_app/logomark.png"),
                "initialTenantId" => $tenant?->public_id,
                "initialSection" => $initialSection,
                "initialErrorContext" => $context,
                "validation" => PlatformFormFields::forShell(),
                "routes" => [
                    "tenants" => route("platform.tenants.index"),
                    "tenantApi" => route("platform.api.tenants.index"),
                    "httpErrors" => route("platform.httpErrors.index"),
                    "legacyHttpErrors" => route("legacy.platform.httpErrors.index"),
                    "httpErrorApi" => route("platform.api.httpErrors.index"),
                    "httpErrorTenantApi" => route("platform.api.tenants.httpErrors.index", ["tenant" => "__tenant__"]),
                    "httpErrorTenantOptions" => route("platform.api.httpErrors.tenantOptions"),
                    "profile" => route("platform.api.profile.update"),
                    "logout" => route("platform.logout"),
                    "login" => route("platform.login"),
                ],
            ],
        ]);

    }

}
