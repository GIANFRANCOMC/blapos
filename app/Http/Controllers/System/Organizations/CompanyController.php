<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Organizations;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Organizations\Companies\{UpdateCompanyRequest};
use App\Services\System\Organizations\Companies\{CompanyConfigService, CompanyService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Http\{JsonResponse, Request, UploadedFile};
use Illuminate\View\{View};
use stdClass;

class CompanyController extends BaseController {

    public function initParams(Request $request): stdClass {

        $params = clone CompanyConfigService::getInitParams($this->getPage($request), $this->getUserId());
        $params->config = clone $params->config;
        $params->config->company = clone $params->config->company;
        $params->config->company->records = array_map(
            static fn($company) => (clone $company)->makeHidden("token_api_misc"),
            $params->config->company->records
        );
        $params->config->actions = ["update" => RolePermissionService::canAccessRoute($this->getAuthUser(), "companies.update", "PATCH")];
        $params->config->brandingUpload = UpdateCompanyRequest::brandingUpload();

        return $params;
    }

    public function index(): View {

        return view("system.page", [
            "entry" => "resources/js/System/Pages/Organizations/companies/main.js",
            "mountData" => [
                "login-image-url" => route("login.image", [], false),
                "combination-mark-url" => route("login.brand", [], false),
            ],
        ]);
    }

    public function update(UpdateCompanyRequest $request, int $id): JsonResponse {

        try {
            $company = CompanyService::findByIdInTenant($id, null);
            if(!$company) return $this->notFoundResponse();

            $validated = $request->validated();
            $imageFields = array_fill_keys(UpdateCompanyRequest::IMAGE_FIELDS, true);
            $data = array_diff_key($validated, $imageFields);
            $files = array_filter(array_intersect_key($validated, $imageFields), static fn($file) => $file instanceof UploadedFile);
            $company = CompanyService::update($company, $data, $files, $this->getUserId());

            CompanyConfigService::clearAllCache();

            return $this->updatedResponse($company->makeHidden("token_api_misc"), "updated", "company");
        }catch(\Exception $e) {
            return $this->handleException($e, "update");
        }
    }

    protected function getTranslationNamespace(): string {

        return "System.Organizations.company";
    }
}
