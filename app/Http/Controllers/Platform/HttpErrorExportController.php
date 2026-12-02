<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
use App\Http\Requests\Platform\{ExportHttpErrorsRequest, HttpErrorExportActionRequest};
use App\Services\Platform\HttpErrors\{HttpErrorExportService, HttpErrorQueryUnavailable};
use App\Services\Security\{ErrorReferenceService};
use Closure;
use Illuminate\Http\{JsonResponse, Request};
use PDOException;
use Symfony\Component\HttpFoundation\{BinaryFileResponse};

final class HttpErrorExportController extends Controller {

    public function store(ExportHttpErrorsRequest $request, HttpErrorExportService $exports): JsonResponse {

        return $this->create($request, $exports);

    }

    public function tenantStore(ExportHttpErrorsRequest $request, string $tenant, HttpErrorExportService $exports): JsonResponse {

        return $this->create($request, $exports, $tenant);

    }

    public function show(HttpErrorExportActionRequest $request, string $uuid, HttpErrorExportService $exports): JsonResponse {

        return $this->respond($request, fn() => $exports->status($request->attributes->get("platformUser"), $uuid));

    }

    public function advance(HttpErrorExportActionRequest $request, string $uuid, HttpErrorExportService $exports): JsonResponse {

        return $this->respond($request, fn() => $exports->advance($request->attributes->get("platformUser"), $uuid));

    }

    public function cancel(HttpErrorExportActionRequest $request, string $uuid, HttpErrorExportService $exports): JsonResponse {

        return $this->respond($request, fn() => $exports->cancel($request->attributes->get("platformUser"), $uuid));

    }

    public function download(HttpErrorExportActionRequest $request, string $uuid, HttpErrorExportService $exports): BinaryFileResponse|JsonResponse {

        try {

            return $exports->download($request->attributes->get("platformUser"), $uuid);

        }catch(HttpErrorQueryUnavailable|PDOException $failure) {

            return $this->unavailable($request, $failure);

        }

    }

    private function create(ExportHttpErrorsRequest $request, HttpErrorExportService $exports, ?string $tenant = null): JsonResponse {

        return $this->respond($request, function() use ($request, $exports, $tenant): array {

            return $exports->create($request->attributes->get("platformUser"), $request->validated(), $tenant);

        }, true);

    }

    private function respond(Request $request, Closure $operation, bool $creating = false): JsonResponse {

        try {

            $result = $operation();
            $duplicate = $result["duplicate"] ?? false;
            unset($result["duplicate"]);
            if($duplicate) $result["message"] = "Ya tienes una exportación en preparación.";

            return response()->json($result, $duplicate ? 409 : ($creating ? 202 : 200))->header("Cache-Control", "no-store, private");

        }catch(HttpErrorQueryUnavailable|PDOException $failure) {

            return $this->unavailable($request, $failure);

        }

    }

    private function unavailable(Request $request, \Throwable $failure): JsonResponse {

        app(ErrorReferenceService::class)->remember($request, $failure);

        return response()->json(["message" => "No fue posible preparar la exportación. Inténtalo de nuevo."], 503)->header("Cache-Control", "no-store, private");

    }

}
