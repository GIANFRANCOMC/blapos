<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
use App\Http\Requests\Platform\{ListPlatformTenantsRequest, ProvisionPlatformTenantRequest, StorePlatformAnnouncementRequest, UpdatePlatformAnnouncementStatusRequest, UpdatePlatformTenantModulesRequest, UpdatePlatformTenantStatusRequest};
use App\Models\System\Tenancy\{TenantAnnouncement, TenantDatabase};
use App\Services\System\Tenancy\{PlatformTenantProvisioner, PlatformTenantService, TenantAdministrationService, TenantAnnouncementService, TenantProvisioningException};
use Illuminate\Http\{JsonResponse};
use Illuminate\Validation\{ValidationException};
use RuntimeException;

final class TenantController extends Controller {

    public function index(ListPlatformTenantsRequest $request, TenantAdministrationService $administration): JsonResponse {

        $data = $request->validated();

        $tenants = $administration->paginate(
            trim((string) ($data["search"] ?? "")),
            $data["status"] ?? null,
            (int) ($data["per_page"] ?? TenantAdministrationService::LIST_DEFAULT_PER_PAGE),
            $data["sort_direction"] ?? "asc"
        );

        return response()->json([
            "data" => collect($tenants->items())->map(fn(TenantDatabase $tenant) => $administration->serialize($tenant))->values(),
            "meta" => [
                "current_page" => $tenants->currentPage(),
                "last_page" => $tenants->lastPage(),
                "per_page" => $tenants->perPage(),
                "total" => $tenants->total(),
            ],
            "counts" => $administration->counts(),
        ]);

    }

    public function store(
        ProvisionPlatformTenantRequest $request,
        PlatformTenantProvisioner $provisioner,
        TenantAdministrationService $administration
    ): JsonResponse {

        $data = $request->validated();

        $actor = $request->attributes->get("platformUser");

        try {

            $tenant = $provisioner->create($data);

        }catch(RuntimeException $exception) {

            $administration->audit(null, "tenant_provision_failed", "failure", [
                "slug" => $data["slug"],
                "reason" => $exception instanceof TenantProvisioningException
                    ? ($exception->getPrevious()?->getMessage() ?? $exception->getMessage())
                    : $exception->getMessage(),
            ], $actor?->email, $request->getHost(), $request->ip());

            throw ValidationException::withMessages([
                "tenant" => $exception instanceof TenantProvisioningException
                    ? $exception->getMessage()
                    : __("Platform/tenancy.provision_failed"),
            ]);

        }
        $administration->audit($tenant, "tenant_provisioned", "success", [
            "slug" => $tenant->slug,
            "database_name" => $tenant->database_name,
        ], $actor?->email, $request->getHost(), $request->ip());

        return response()->json([
            "message" => "Cliente tenant creado correctamente.",
            "data" => $administration->serialize($tenant),
        ], 201);

    }

    public function show(
        TenantDatabase $tenant,
        PlatformTenantService $platformTenants,
        TenantAdministrationService $administration
    ): JsonResponse {

        return response()->json([
            "data" => [
                "tenant" => $administration->serialize($tenant->load("domains")),
                "modules" => $platformTenants->modules($tenant),
                "announcements" => TenantAnnouncement::query()
                    ->where("tenant_database_id", $tenant->id)
                    ->latest()
                    ->limit(50)
                    ->get(),
            ],
        ]);

    }

    public function status(
        UpdatePlatformTenantStatusRequest $request,
        TenantDatabase $tenant,
        TenantAdministrationService $administration
    ): JsonResponse {

        $data = $request->validated();

        $actor = $request->attributes->get("platformUser");
        $updated = $administration->changeStatus(
            $tenant,
            $data["status"],
            $actor?->email,
            $data["reason"] ?? null
        );

        return response()->json([
            "message" => "Estado del cliente actualizado.",
            "data" => $administration->serialize($updated),
        ]);

    }

    public function modules(
        UpdatePlatformTenantModulesRequest $request,
        TenantDatabase $tenant,
        PlatformTenantService $platformTenants,
        TenantAdministrationService $administration
    ): JsonResponse {

        $data = $request->validated();
        $enabledCount = $platformTenants->updateModules($tenant, $data["modules"] ?? []);
        $actor = $request->attributes->get("platformUser");
        $administration->audit($tenant, "modules_updated", "success", ["enabled_count" => $enabledCount], $actor?->email);

        return response()->json([
            "message" => "Módulos actualizados: {$enabledCount} activos.",
            "data" => ["enabled_count" => $enabledCount],
        ]);

    }

    public function announcement(
        StorePlatformAnnouncementRequest $request,
        TenantDatabase $tenant,
        TenantAnnouncementService $announcements
    ): JsonResponse {

        $data = $request->validated();

        $user = $request->attributes->get("platformUser");
        $announcement = TenantAnnouncement::query()->create($data + [
            "tenant_database_id" => $tenant->id,
            "dismissible" => (bool) ($data["dismissible"] ?? false),
            "status" => "active",
            "created_by" => $user->id,
            "updated_by" => $user->id,
        ]);

        $announcements->forgetFor($tenant);

        return response()->json([
            "message" => "Aviso publicado en el tenant.",
            "data" => $announcement,
        ], 201);

    }

    public function announcementStatus(
        UpdatePlatformAnnouncementStatusRequest $request,
        TenantDatabase $tenant,
        TenantAnnouncement $announcement,
        TenantAnnouncementService $announcements
    ): JsonResponse {

        $data = $request->validated();
        $user = $request->attributes->get("platformUser");
        $announcement->forceFill($data + ["updated_by" => $user->id])->save();
        $announcements->forgetFor($tenant);

        return response()->json([
            "message" => "Estado del aviso actualizado.",
            "data" => $announcement->fresh(),
        ]);

    }

}
