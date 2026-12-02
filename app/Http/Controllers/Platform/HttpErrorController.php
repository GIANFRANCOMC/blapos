<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\{Controller};
use App\Http\Requests\Platform\{HttpErrorTenantOptionsRequest, ListHttpErrorsRequest};
use App\Services\Platform\HttpErrors\{HttpErrorQueryService, HttpErrorQueryUnavailable};
use App\Services\Security\{ErrorReferenceService};
use Closure;
use Illuminate\Http\{JsonResponse, Request};

final class HttpErrorController extends Controller {

    public function index(ListHttpErrorsRequest $request, HttpErrorQueryService $errors): JsonResponse {

        return $this->respond($request, fn() => $errors->paginate($request->attributes->get("platformUser"), $request->validated()));

    }

    public function tenantIndex(ListHttpErrorsRequest $request, string $tenant, HttpErrorQueryService $errors): JsonResponse {

        return $this->respond($request, fn() => $errors->paginate($request->attributes->get("platformUser"), $request->validated(), $tenant));

    }

    public function show(Request $request, string $uuid, HttpErrorQueryService $errors): JsonResponse {

        return $this->respond($request, fn() => $errors->find($request->attributes->get("platformUser"), $uuid));

    }

    public function tenantShow(Request $request, string $tenant, string $uuid, HttpErrorQueryService $errors): JsonResponse {

        return $this->respond($request, fn() => $errors->find($request->attributes->get("platformUser"), $uuid, $tenant));

    }

    public function tenantOptions(HttpErrorTenantOptionsRequest $request, HttpErrorQueryService $errors): JsonResponse {

        return $this->respond($request, fn() => $errors->tenantOptions($request->attributes->get("platformUser"), $request->validated()));

    }

    private function respond(Request $request, Closure $query): JsonResponse {

        try {

            return response()->json($query())->header("Cache-Control", "no-store, private");

        }catch(HttpErrorQueryUnavailable $failure) {

            app(ErrorReferenceService::class)->remember($request, $failure);

            return response()->json(["message" => "No fue posible consultar los errores de este origen. Inténtalo de nuevo."], 503);

        }

    }

}
