<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Helpers\System\{Utilities};

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Branches\{ListBranchesRequest, StoreBranchRequest, UpdateBranchRequest};
use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Customers\Tracking\{PublicAttendanceLinkService};
use App\Services\System\Organizations\Branches\{BranchCashRegisterService, BranchConfigService, BranchRestaurantLayoutService, BranchService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Http\{JsonResponse, Request};

class BranchController extends BaseController {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Organizations.branch";

    /**
     * Get initialization parameters for the module
     *
     * @return \stdClass
     */
    public function initParams(Request $request) {

        $page = $this->getPage($request);

        $params = clone BranchConfigService::getInitParams($page, $this->getUserId());
        $params->config = clone $params->config;
        $params->config->cashRegisterActions = BranchCashRegisterService::actions($this->getAuthUser());
        $params->config->restaurantLayoutActions = BranchRestaurantLayoutService::actions($this->getAuthUser());
        $params->config->restaurantLayoutRoutes = BranchRestaurantLayoutService::routes();
        $attendanceLinkRoute = "branches.public-attendance-link";
        $canIssueAttendanceLink = RolePermissionService::canAccessRoute($this->getAuthUser(), $attendanceLinkRoute);
        $params->config->branchAttendanceLinkRoute = $canIssueAttendanceLink
            ? route($attendanceLinkRoute, ["id" => "__branch__"], false)
            : null;
        $params->config->branchAttendanceLinkValidity = $canIssueAttendanceLink
            ? PublicAttendanceLinkService::validityConfig()
            : null;
        $params->config->actions = array_fill_keys(["create", "update"], $canIssueAttendanceLink);

        return $params;

    }

    /**
     * Get paginated list with filters
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function list(ListBranchesRequest $request) {

        $data = $request->validated();
        $perPage = (int) ($data["per_page"] ?? Utilities::$per_page_default);

        return BranchService::getPaginatedList($data, $perPage, $this->getUserId());

    }

    /**
     * Display the module index page
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index() {

        return view("system.page", ["entry" => "resources/js/System/Pages/Organizations/branches/main.js"]);

    }

    /**
     * Store a newly created record
     */
    public function store(StoreBranchRequest $request): JsonResponse {

        try {

            $branch = BranchService::create($request->validated(), $this->getUserId());

            if(!Utilities::isDefined($branch)) {

                return $this->errorResponse("create_failed");

            }

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::BRANCHES
            );

            return $this->createdResponse($branch, "created", "branch");

        }catch(\Exception $e) {

            return $this->handleException($e, "create");

        }

    }

    /**
     * Update the specified record
     *
     * @param  int  $id Branch ID
     */
    public function update(UpdateBranchRequest $request, int $id): JsonResponse {

        try {

            $branch = BranchService::update($id, $request->validated(), $this->getUserId());
            if($branch === null) return $this->notFoundResponse();

            InitParamsCacheInvalidationService::invalidate(
                InitParamsCacheInvalidationService::BRANCHES
            );

            return $this->updatedResponse($branch, "updated", "branch");

        }catch(\Exception $e) {

            return $this->handleException($e, "update");

        }

    }

    public function publicAttendanceLink(Request $request, int $id): JsonResponse {

        $link = PublicAttendanceLinkService::create(
            $this->getAuthUser(),
            $id,
            (int) $request->input("expires_in_minutes", PublicAttendanceLinkService::DEFAULT_MINUTES)
        );

        if($link === null) {

            return $this->notFoundResponse();

        }

        return response()->json([
            "bool" => true,
            "data" => $link,
        ], 200, ["Cache-Control" => "no-store, private"]);

    }

    /**
     * Get translation namespace for module
     */
    protected function getTranslationNamespace(): string {

        return self::TRANSLATION_NAMESPACE;

    }

}
