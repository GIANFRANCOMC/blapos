<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Catalogs;

use App\Exports\System\Catalogs\Products\{ProductImportTemplateExport, ProductListExport};
use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Catalogs\{CatalogImportValidation, ProductServiceValidation};
use App\Http\Requests\System\Catalogs\Products\{ImportProductsRequest, StoreProductRequest, UpdateProductRequest};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Http\Requests\System\Concerns\{CatalogImageValidation};
use App\Imports\System\Catalogs\Products\{ProductBasicImport};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Catalogs\Products\{ProductConfigService, ProductService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Services\System\Warehouses\StockManagement\{StockManagementService};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\{ValidationException};
use Maatwebsite\Excel\Facades\{Excel};
use Symfony\Component\HttpFoundation\{BinaryFileResponse};

class ProductController extends BaseController {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Catalogs.product";

    /**
     * Get initialization parameters for the module
     *
     * @return \stdClass
     */
    public function initParams(Request $request) {

        $page = $this->getPage($request);

        $params = clone ProductConfigService::getInitParams($page, $this->getUserId());
        $params->config = clone $params->config;
        $params->config->validation = [
            "store" => ProductServiceValidation::forClient(ProductServiceValidation::productFields(true)),
            "update" => ProductServiceValidation::forClient(ProductServiceValidation::productFields(false)),
        ];
        $params->config->reference_validation = CatalogReferenceValidation::forQuickCreate();
        $params->config->catalog_image_validation = CatalogImageValidation::forClient();
        $params->config->import_validation = CatalogImportValidation::forClient();
        $actor = $this->getAuthUser();
        $params->config->actions = [
            "view" => RolePermissionService::canAccessRoute($actor, "products.index", "GET"),
            "create" => RolePermissionService::canAccessRoute($actor, "products.store", "POST"),
            "update" => RolePermissionService::canAccessRoute($actor, "products.update", "PATCH"),
            "import" => RolePermissionService::canAccessRoute($actor, "products.import", "POST"),
            "export" => RolePermissionService::canAccessRoute($actor, "products.export", "GET"),
        ];

        return $params;

    }

    /**
     * Get paginated list with filters
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\App\Services\System\Catalogs\CatalogCursorPaginator
     */
    public function list(Request $request) {

        $filters = $this->getCatalogFilters($request);
        $cursorOptions = $this->getCatalogCursorOptions($request, "products");
        if($cursorOptions !== null) {
            return ProductService::getCursorList($filters, $cursorOptions["per_page"], $this->getUserId(),
                (int) $this->getAuthUser()->session_version, $cursorOptions["cursor"]);
        }

        return ProductService::getPaginatedList($filters, $this->getPerPage($request, Utilities::$per_page_default));

    }

    protected function getFilters(Request $request): array {

        $validated = $request->validate([
            "sort_direction" => ["sometimes", "in:asc,desc"],
        ]);

        return [...parent::getFilters($request), "sort_direction" => $validated["sort_direction"] ?? "asc"];

    }

    /**
     * Download every product matching the current list filters.
     */
    public function export(Request $request): BinaryFileResponse {

        $fileName = "productos_".now()->format("Y-m-d_His").".xlsx";

        return Excel::download(
            new ProductListExport($this->getCatalogFilters($request)),
            $fileName
        );

    }

    public function importTemplate(): BinaryFileResponse {

        return Excel::download(
            new ProductImportTemplateExport(),
            "plantilla_productos.xlsx"
        );

    }

    public function import(ImportProductsRequest $request): JsonResponse {

        try {

            $warehouse = StockManagementService::validateWarehouse(
                (int) $request->validated("warehouse_id")
            );

            if(!$warehouse) {

                return response()->json([
                    "bool" => false,
                    "msg" => "El almacén seleccionado no está disponible.",
                ], 422);

            }

            $currencyId = (int) app(TenantCompanyContext::class)->get()->currency_id;

            $import = new ProductBasicImport(
                $currencyId,
                (int) $warehouse->id,
                $this->getUserId()
            );

            Excel::import($import, $request->file("file"));

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::ITEMS
            );

            return response()->json([
                "bool" => true,
                "msg" => "{$import->importedCount()} productos importados correctamente.",
                "data" => ["imported" => $import->importedCount()],
            ]);

        }catch(ValidationException $e) {

            throw $e;

        }catch(\Throwable $e) {

            return response()->json([
                "bool" => false,
                "msg" => $e->getMessage(),
            ], 422);

        }

    }

    /**
     * Display the module index page
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Catalogs/products/main.js"]);

    }

    /**
     * Store a newly created record
     */
    public function store(StoreProductRequest $request): JsonResponse {

        try {

            $data = $this->prepareProductData($request);
            $item = ProductService::create($data, $this->getUserId());

            if(!Utilities::isDefined($item)) {

                return $this->errorResponse("create_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::ITEMS
            );

            return $this->createdResponse($item, "created", "item");

        }catch(\Exception $e) {

            return $this->handleException($e, "create");

        }

    }

    /**
     * Update the specified record
     *
     * @param  int  $id Product ID
     */
    public function update(UpdateProductRequest $request, int $id): JsonResponse {

        try {

            $item = ProductService::findByIdInTenant($id, null);

            if(!Utilities::isDefined($item)) {

                return $this->notFoundResponse();

            }

            $data = $this->prepareProductData($request);

            $item = ProductService::update($item, $data, $this->getUserId());

            if(!Utilities::isDefined($item)) {

                return $this->errorResponse("update_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::ITEMS
            );

            return $this->updatedResponse($item, "updated", "item");

        }catch(\Exception $e) {

            return $this->handleException($e, "update");

        }

    }

    /**
     * Prepare record data from request
     *
     * @param  StoreProductRequest|UpdateProductRequest  $request
     */
    private function prepareProductData($request): array {

        return [
            "brand_id" => $request->input("brand_id"),
            "internal_code" => $request->input("internal_code"),
            "barcode" => $request->input("barcode"),
            "name" => $request->input("name"),
            "description" => $request->input("description"),
            ...($request->exists("image_urls") ? ["image_urls" => $request->validated("image_urls")] : []),
            "price" => $request->input("price"),
            "price_includes_tax" => $request->boolean("price_includes_tax"),
            "igv_exempt" => $request->boolean("igv_exempt"),
            "min_price" => $request->input("min_price"),
            "max_price" => $request->input("max_price"),
            "commission_type" => $request->input("commission_type"),
            "commission_value" => $request->input("commission_value"),
            "currency_id" => $request->input("currency_id"),
            "expires_at" => $request->input("expires_at"),
            "see_my_web" => $request->input("see_my_web"),
            "see_my_web_price" => $request->input("see_my_web_price"),
            "status" => $request->input("status"),
            "categories" => $request->input("categories"),
            "inventory" => $request->input("inventory", []),
        ];

    }

    /**
     * Get translation namespace for module
     */
    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
