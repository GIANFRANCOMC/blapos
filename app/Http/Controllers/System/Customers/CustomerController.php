<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Customers;

use App\Exports\System\Customers\{CustomerImportTemplateExport, CustomerListExport};
use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Customers\Customers\{ImportCustomersRequest, ListCustomersRequest, RegisterCustomerFingerprintRequest, StoreCustomerRequest, UpdateCustomerRequest};
use App\Imports\System\Customers\{CustomerImport};
use App\Models\System\Customers\{Subscription};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Customers\Customers\{CustomerConfigService, CustomerDirectorySearch, CustomerRelatedAccess, CustomerService};
use App\Services\System\Devices\BiometricDevices\{BiometricDeviceService};
use App\Services\System\General\{AutomaticMasterDataService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Facades\{Excel};
use Symfony\Component\HttpFoundation\{BinaryFileResponse};

class CustomerController extends BaseController {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Customers.customer";

    /**
     * Get initialization parameters for the module
     *
     * @param  RegisterCustomerFingerprintRequest  $request
     * @return \stdClass
     */
    public function initParams(Request $request) {

        $page = $this->getPage($request);
        $params = clone CustomerConfigService::getInitParams($page, $this->getUserId());
        $params->config = clone $params->config;
        $fingerprintEnabled = AutomaticMasterDataService::enabled(
            AutomaticMasterDataService::CUSTOMER_FINGERPRINT_REGISTRATION
        );
        $params->config->automatic = [
            AutomaticMasterDataService::CUSTOMER_FINGERPRINT_REGISTRATION => $fingerprintEnabled,
        ];
        $actor = $this->getAuthUser();
        $params->config->actions = [
            "view" => RolePermissionService::canAccessRoute($actor, "customers.show", "GET"),
            "history" => RolePermissionService::canAccessRoute($actor, "customers.history", "GET"),
            "notifications" => RolePermissionService::canAccessRoute($actor, "customers.notifications", "GET"),
            "subscriptions" => CustomerRelatedAccess::allows($actor, "subscriptions"),
            "complaints" => CustomerRelatedAccess::allows($actor, "complaints"),
            "retryNotification" => RolePermissionService::canAccessRoute($actor, "customers.retryNotification", "PATCH"),
            "create" => RolePermissionService::canAccessRoute($actor, "customers.store", "POST"),
            "update" => RolePermissionService::canAccessRoute($actor, "customers.update", "PATCH"),
            "import" => RolePermissionService::canAccessRoute($actor, "customers.import", "POST"),
            "export" => RolePermissionService::canAccessRoute($actor, "customers.export", "GET"),
            "registerBiometricFingerprint" => RolePermissionService::canAccessRoute($actor, "customers.registerBiometricFingerprint", "POST"),
        ];

        $params->config->biometricDevices = (object) ["records" => $fingerprintEnabled && $params->config->actions["registerBiometricFingerprint"]
            ? CustomerConfigService::biometricDeviceOptions($this->getUserId()) : []];

        return $params;

    }

    /**
     * Get paginated list with filters
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function list(ListCustomersRequest $request) {

        $data = $request->validated();
        $filters = array_intersect_key($data, array_flip(["filter_by", "word", "status", "sort_by", "sort_direction"]));
        $perPage = (int) ($data["per_page"] ?? Utilities::$per_page_default);
        $identityOnly = !RolePermissionService::canAccessRoute($this->getAuthUser(), "customers.show", "GET");

        if($identityOnly || ($data["pagination"] ?? null) === "cursor") {

            return CustomerService::getCursorList($filters, $perPage, $this->getUserId(), (int) $this->getAuthUser()->session_version, $data["cursor"] ?? null, $identityOnly);

        }

        return CustomerService::getPaginatedList($filters, $perPage);

    }

    public function export(ListCustomersRequest $request): BinaryFileResponse {

        $filters = array_intersect_key($request->validated(), array_flip(["filter_by", "word", "status", "sort_by", "sort_direction"]));
        $limit = max(1, min(10000, (int) config("customer-exports.sync_max_rows", 10000)));
        $probe = CustomerDirectorySearch::hasSearch($filters)
            ? CustomerDirectorySearch::fetch($filters, ["customers.id"], $limit + 1, ($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc")
            : CustomerService::getFilteredListQuery($filters)->setEagerLoads([])->reorder()->select("customers.id")->limit($limit + 1)->toBase()->get();
        abort_if($probe->count() > $limit, 409, "Este listado requiere preparación por lotes. Usa Exportar clientes desde el listado para preparar el Excel completo.");

        return Excel::download(
            new CustomerListExport($filters, $probe->pluck("id")->all()),
            "clientes_".now()->format("Y-m-d_His").".xlsx"
        );

    }

    public function importTemplate(): BinaryFileResponse {

        return Excel::download(new CustomerImportTemplateExport(), "plantilla_clientes.xlsx");

    }

    public function import(ImportCustomersRequest $request): JsonResponse {

        try {

            $import = new CustomerImport($this->getUserId());

            $readOnly = config("excel.imports.read_only", true);
            try {

                // The birthdate normalizer needs the source cell's date format.
                config(["excel.imports.read_only" => false]);
                Excel::import($import, $request->file("file"));

            }finally {

                config(["excel.imports.read_only" => $readOnly]);

            }
            InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CUSTOMERS);

            return response()->json([
                "bool" => true,
                "msg" => "{$import->importedCount()} clientes importados correctamente.",
                "data" => ["imported" => $import->importedCount()],
            ]);

        }catch(ValidationException $exception) {

            throw $exception;

        }catch(\Exception $exception) {

            return $this->handleException($exception, "create");

        }

    }

    /**
     * Display the module index page
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Customers/customers/main.js"]);

    }

    public function show(int $id): JsonResponse {

        $customer = CustomerService::findDetail($id);

        return $customer === null ? $this->notFoundResponse() : $this->successResponse(["customer" => $customer]);

    }

    /**
     * Store a newly created record
     */
    public function store(StoreCustomerRequest $request): JsonResponse {

        try {

            $data = $this->prepareCustomerData($request);
            $customer = CustomerService::create($data, $this->getUserId());

            if(!Utilities::isDefined($customer)) {

                return $this->errorResponse("create_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::CUSTOMERS
            );

            return $this->createdResponse($customer, "created", "customer");

        }catch(\Exception $e) {

            return $this->handleException($e, "create");

        }

    }

    /**
     * Update the specified record
     *
     * @param  int  $id Customer ID
     */
    public function update(UpdateCustomerRequest $request, int $id): JsonResponse {

        try {

            $data = $request->validated();
            $customer = CustomerService::findByIdInTenant($id, null);

            if(!Utilities::isDefined($customer)) {

                return $this->notFoundResponse();

            }

            $data = $this->prepareCustomerData($request);

            $customer = CustomerService::update($customer, $data, $this->getUserId());

            if(!Utilities::isDefined($customer)) {

                return $this->errorResponse("update_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::CUSTOMERS
            );

            return $this->updatedResponse($customer, "updated", "customer");

        }catch(\Exception $e) {

            return $this->handleException($e, "update");

        }

    }

    /**
     * Prepare record data from request
     *
     * @param  StoreCustomerRequest|UpdateCustomerRequest  $request
     */
    private function prepareCustomerData($request): array {

        $data = $request->validated();

        return $data;

    }

    /**
     * Get translation namespace for module
     */
    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

    /**
     * Get subscriptions for a customer
     *
     * @param  int  $id Customer ID
     */
    public function getSubscriptions(int $id): JsonResponse {

        try {

            $customer = CustomerService::findByIdInTenant($id, null);

            if(!Utilities::isDefined($customer)) {

                return $this->errorResponse("not_found", [], 404);

            }

            $subscriptions = Subscription::query()
                ->where("customer_id", $customer->id)
                ->whereIn("status", ["active"])
                ->get();

            return $this->successResponse(["subscriptions" => $subscriptions], "retrieved");

        }catch(\Exception $e) {

            return $this->handleException($e, "retrieve");

        }

    }

    /**
     * Register biometric fingerprint for customer
     *
     * @param  Request  $request
     * @param  int  $id Customer ID
     */
    public function registerBiometricFingerprint(RegisterCustomerFingerprintRequest $request, int $id): JsonResponse {

        try {

            $data = $request->validated();
            $customer = CustomerService::findByIdInTenant($id, null);

            if(!Utilities::isDefined($customer)) {

                return $this->notFoundResponse();

            }

            $biometricDeviceId = (int) $data["biometric_device_id"];

            $deviceUserId = $data["device_user_id"] ?? null;
            $fingerIndex = (int) ($data["finger_index"] ?? 0);

            if(!Utilities::isDefined($deviceUserId)) {

                $deviceUserId = BiometricDeviceService::getNextDeviceUserId($biometricDeviceId);

            }else {

                if(BiometricDeviceService::deviceUserIdExists($biometricDeviceId, (int) $deviceUserId, $fingerIndex)) {

                    return $this->errorResponse("validation_error", ["msg" => "Ya existe una huella registrada para este usuario y dedo en el dispositivo."], 422);

                }

            }

            $fingerprint = BiometricDeviceService::registerFingerprint(
                $customer->id,
                $biometricDeviceId,
                (int) $deviceUserId,
                $fingerIndex,
                $this->getUserId()
            );

            return $this->createdResponse($fingerprint, "fingerprint_registered", "biometric_fingerprint");

        }catch(\DomainException $e) {

            return response()->json(["bool" => false, "msg" => $e->getMessage()], 422);

        }catch(\Exception $e) {

            return $this->handleException($e, "register_fingerprint");

        }

    }

}
