<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Sales;

use App\Services\System\Pagination\{SystemListPagination};
use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Sales\{StoreQuotationRequest};
use App\Services\System\Sales\{QuotationService, SaleConfigService};
use Illuminate\Http\{JsonResponse, Request};

final class QuotationController extends BaseController {

    private const TRANSLATION_NAMESPACE = "System.Sales.quotations";

    public function index() {

        return view("System.page", [
            "entry" => "resources/js/System/Pages/Sales/quotations/main.js",
            "pageGlobals" => ["__BR_QUOTATIONS_PAGE__" => "list"],
        ]);

    }

    public function create() {

        return view("System.page", [
            "entry" => "resources/js/System/Pages/Sales/quotations/main.js",
            "pageGlobals" => ["__BR_QUOTATIONS_PAGE__" => "create"],
        ]);

    }

    public function initParams(Request $request) {

        return SaleConfigService::getInitParams("main", $this->getUserId());

    }

    public function list(Request $request) {

        $query = QuotationService::query(
            [
                "word" => $request->input("word"),
                "status" => $request->input("status"),
                "sort_direction" => $request->input("sort_direction"),
            ]
        );

        return SystemListPagination::paginate($query, $this->getPerPage($request, Utilities::$per_page_default));

    }

    public function show(int $id): JsonResponse {

        return response()->json(QuotationService::find($id));

    }

    public function saleDraft(int $id): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "data" => QuotationService::saleDraft($id),
            ]);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function store(StoreQuotationRequest $request): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "msg" => "Cotización registrada correctamente.",
                "data" => QuotationService::create($this->getUserId(), $request->validated()),
            ], 201);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    public function cancel(int $id): JsonResponse {

        try {

            return response()->json([
                "bool" => true,
                "msg" => "Cotización anulada correctamente.",
                "data" => QuotationService::cancel($id, $this->getUserId()),
            ]);

        }catch(\Throwable $exception) {

            return response()->json(["bool" => false, "msg" => $exception->getMessage()], 422);

        }

    }

    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
