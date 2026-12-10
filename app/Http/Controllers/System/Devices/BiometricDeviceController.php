<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Devices;

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Devices\BiometricDevices\{StoreBiometricDeviceRequest, UpdateBiometricDeviceRequest};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Devices\BiometricDevices\{BiometricDeviceConfigService, BiometricDeviceService};
use Illuminate\Http\{JsonResponse, Request};

class BiometricDeviceController extends BaseController {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Devices.biometric_device";

    /**
     * Get initialization parameters for the module
     *
     * @return \stdClass
     */
    public function initParams(Request $request) {

        $page = $this->getPage($request);

        return BiometricDeviceConfigService::getInitParams($page, $this->getUserId());

    }

    /**
     * Get paginated list with filters
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function list(Request $request) {

        $filters = $this->getCatalogFilters($request);
        $perPage = $this->getPerPage($request, Utilities::$per_page_default);

        return BiometricDeviceService::getPaginatedList($filters, $perPage);

    }

    /**
     * Display the module index page
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Devices/biometric_devices/main.js"]);

    }

    /**
     * Store a newly created record
     */
    public function store(StoreBiometricDeviceRequest $request): JsonResponse {

        try {

            $device = BiometricDeviceService::create($request->deviceData(), $this->getUserId());

            if(!Utilities::isDefined($device)) {

                return $this->errorResponse("create_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::BIOMETRIC_DEVICES
            );

            return $this->createdResponse($device, "created", "biometric_device");

        }catch(\Exception $e) {

            return $this->handleException($e, "create");

        }

    }

    /**
     * Update the specified record
     *
     * @param  int  $id Biometric Device
     */
    public function update(UpdateBiometricDeviceRequest $request, int $id): JsonResponse {

        try {

            $device = BiometricDeviceService::findByIdInTenant($id, null);

            if(!Utilities::isDefined($device)) {

                return $this->notFoundResponse();

            }

            $device = BiometricDeviceService::update($device, $request->deviceData(), $this->getUserId());

            if(!Utilities::isDefined($device)) {

                return $this->errorResponse("update_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::BIOMETRIC_DEVICES
            );

            return $this->updatedResponse($device, "updated", "biometric_device");

        }catch(\Exception $e) {

            return $this->handleException($e, "update");

        }

    }

    public function rotateCredentials(int $id): JsonResponse {

        try {

            $device = BiometricDeviceService::findByIdInTenant($id, null);

            if(!$device) {

                return $this->notFoundResponse();

            }

            return response()->json([
                "bool" => true,
                "msg" => "Credenciales rotadas correctamente. Guarda el secreto porque no volverá a mostrarse.",
                "data" => BiometricDeviceService::rotateCredentials($device, $this->getUserId()),
            ]);

        }catch(\Throwable $exception) {

            return $this->handleException($exception, "update");

        }

    }

    public function events(Request $request, int $id): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => BiometricDeviceService::getDeviceEvents(
                $id,
                [
                    "processing_status" => $request->input("processing_status"),
                    "event_type" => $request->input("event_type"),
                    "sort_direction" => $this->getSortableFilters($request)["sort_direction"] ?? null,
                ],
                $this->getPerPage($request, Utilities::$per_page_default)
            ),
        ]);

    }

    /**
     * Get translation namespace for module
     */
    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
