<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Finance;

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Services\System\Finance\{AccountsReceivableService};
use Illuminate\Http\{JsonResponse, Request};

final class AccountsReceivableController extends BaseController {

    public function __construct(private readonly AccountsReceivableService $service) {

    }

    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Finance/accounts_receivable/main.js"]);

    }

    public function getTranslationNamespace(): string {

        return "accounts_receivable";

    }

    public function list(Request $request): JsonResponse {

        $filters = $this->filters($request);

        return response()->json([
            "bool" => true,
            "data" => $this->service->paginate(
                $this->getUserId(),
                $filters,
                $this->getPerPage($request, Utilities::$per_page_default)
            ),
            "summary" => $this->service->summary($this->getUserId(), $filters),
        ]);

    }

    public function show(int $id): JsonResponse {

        return response()->json([
            "bool" => true,
            "data" => $this->service->find($this->getUserId(), $id),
        ]);

    }

    private function filters(Request $request): array {

        return array_filter([
            "search" => $request->input("search"),
            "status" => $request->input("status"),
            "date_from" => $request->input("date_from"),
            "date_to" => $request->input("date_to"),
            "sort_direction" => $request->input("sort_direction"),
        ], fn($value) => $value !== null && $value !== "");

    }

}
