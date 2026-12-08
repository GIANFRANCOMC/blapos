<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
use App\Http\Requests\Platform\{UpdatePlatformProfileRequest};
use App\Services\System\Tenancy\{TenantAdministrationService};
use Illuminate\Http\{JsonResponse};
use Illuminate\Support\Facades\{Hash};
use Illuminate\Validation\{ValidationException};

final class PlatformProfileController extends Controller {

    public function update(UpdatePlatformProfileRequest $request, TenantAdministrationService $administration): JsonResponse {

        $user = $request->attributes->get("platformUser");
        $data = $request->validated();

        if(!Hash::check($data["current_password"], $user->password)) {

            throw ValidationException::withMessages([
                "current_password" => "La contraseña actual no es correcta.",
            ]);

        }

        $attributes = [
            "name" => trim($data["name"]),
            "email" => strtolower($data["email"]),
            "updated_at" => now(),
        ];

        if(!empty($data["password"])) {

            $attributes["password"] = Hash::make($data["password"]);
            $attributes["session_version"] = (int) $user->session_version + 1;

        }

        $user->forceFill($attributes)->save();

        $request->session()->put("platform_session_version", (int) $user->session_version);

        $administration->audit(
            null,
            "platform_profile_updated",
            "success",
            ["password_changed" => !empty($data["password"])],
            $user->email,
            $request->getHost(),
            $request->ip()
        );

        return response()->json([
            "message" => "Perfil actualizado correctamente.",
            "data" => ["name" => $user->name, "email" => $user->email],
        ]);

    }

}
