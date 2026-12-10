<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Essentials;

use App\Helpers\System\{Utilities};
use App\Http\Controllers\System\Base\{BaseController};
use App\Services\System\Essentials\{DashboardConfigService, DashboardService};
use App\Services\System\Organizations\{AccessScopeService};
use Illuminate\Http\{JsonResponse, Request};

class DashboardController extends BaseController {

    /**
     * Translation namespace for dashboard module
     */
    private const TRANSLATION_NAMESPACE = "System.Essentials.dashboard";

    /**
     * Get initialization parameters for the module
     *
     * @return \stdClass
     */
    public function initParams(Request $request) {

        $params = clone DashboardConfigService::getInitParams($this->getPage($request), $this->getUserId());
        $params->branches = DashboardService::branchOptions(
            AccessScopeService::allowedIds($request->user(), AccessScopeService::BRANCH)
        );

        return $params;

    }

    /**
     * Display the dashboard index page
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Essentials/dashboard/main.js"]);

    }

    /**
     * Get dashboard data for a specific date
     */
    public function initData(Request $request): JsonResponse {

        $date = Utilities::isDefined($request->date) && Utilities::isValidDateFormat($request->date)
                ? $request->date
                : date("Y-m-d");

        $branchId = $request->filled("branch_id") ? (int) $request->input("branch_id") : null;
        $data = DashboardService::getDashboardData(
            $date,
            $branchId,
            AccessScopeService::allowedIds($request->user(), AccessScopeService::BRANCH)
        );

        return $this->successResponse($data, "data_obtained");

    }

    /**
     * Get translation namespace for dashboard module
     */
    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
