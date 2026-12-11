<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\General;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\General\{ListMasterDataRequest, SaveMasterDataRequest};
use App\Services\System\General\{MasterDataService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Http\{JsonResponse};
use Illuminate\Validation\{ValidationException};

final class MasterDataController extends BaseController {

    public function index() {
        $actor = $this->getAuthUser();

        return view("system.page", [
            "entry" => "resources/js/System/Pages/General/master_data/main.js",
            "pageGlobals" => [
                "masterDataPaymentImageValidation" => SaveMasterDataRequest::paymentImageValidation(),
                "masterDataDirectory" => [
                    "route" => route("master_data.list", ["resource" => "__resource__"], false),
                    "wordLimit" => ListMasterDataRequest::WORD_LIMIT,
                    "actions" => [
                        "create" => RolePermissionService::canAccessRoute($actor, "master_data.store", "POST"),
                        "update" => RolePermissionService::canAccessRoute($actor, "master_data.update", "PATCH"),
                    ],
                ],
            ],
        ]);

    }

    public function list(ListMasterDataRequest $request, string $resource): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "data" => MasterDataService::list($resource, $request->validated()),
            ]);

        }catch(ValidationException $e) {
            throw $e;
        }catch(\Throwable $e) {

            return $this->handleException($e, "retrieve");

        }

    }

    public function store(SaveMasterDataRequest $request, string $resource): JsonResponse {

        return $this->save($request, $resource);

    }

    public function update(SaveMasterDataRequest $request, string $resource, int $id): JsonResponse {

        return $this->save($request, $resource, $id);

    }

    protected function getTranslationNamespace(): string {

        return "System.General.master_data";

    }

    private function save(SaveMasterDataRequest $request, string $resource, ?int $id = null): JsonResponse {

        try {

            $record = MasterDataService::save(
                $this->getUserId(),
                $resource,
                $request->validated(),
                $id
            );

            return $id
                ? $this->updatedResponse($record, "updated", "masterData")
                : $this->createdResponse($record, "created", "masterData");

        }catch(ValidationException $e) {

            return response()->json(["bool" => false, "errors" => $e->errors()], 422);

        }catch(\Throwable $e) {

            return $this->handleException($e, $id ? "update" : "create");

        }

    }

}
