<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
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

        return view("Platform.shell", [
            "initialTenantId" => $tenant?->public_id,
            "initialSection" => $errors ? "httpErrors" : "tenants",
            "initialErrorContext" => $context,
        ]);

    }

}
