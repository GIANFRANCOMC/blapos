<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Essentials;

use App\Http\Controllers\System\Base\{BaseController};
use App\Services\System\Essentials\{UserNavigationService, WorkspaceOverviewService};
use App\Services\System\Organizations\Companies\{CompanyCardDataService, CompanySectionService};
use App\Services\System\Tenancy\{PlatformSupportService};
use Illuminate\Contracts\View\{View};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class WorkspaceController extends BaseController {

    public function __construct(
        private readonly UserNavigationService $navigationService,
        private readonly CompanyCardDataService $companyCardDataService,
        private readonly WorkspaceOverviewService $overviewService
    ) {

    }

    public function index(): View {

        return view("system.page", [
            "entry" => "resources/js/System/Pages/Essentials/workspace/main.js",
            "mountData" => ["endpoint" => route("home.data")],
        ]);

    }

    public function data(): JsonResponse {

        $user = $this->getAuthUser();
        $workspace = $this->navigationService->getWorkspace($user);
        $overview = $this->overviewService->forUser($user);
        $firstName = Str::before(trim($user->name), " ");
        $supportContact = app(PlatformSupportService::class)->contact();
        $breadcrumbSection = CompanySectionService::getNavigationSections($user->role?->id)
            ->first(fn($section) => $section->subSections->contains("dom_route", "home.index"));
        $breadcrumbPage = $breadcrumbSection?->subSections->firstWhere("dom_route", "home.index");

        return response()->json([
            "first_name" => $firstName,
            "actions" => $workspace["actions"]->values(),
            "breadcrumb" => [
                "section" => $breadcrumbSection?->dom_label,
                "page" => $breadcrumbPage?->dom_label,
            ],
            "company" => $this->companyCardDataService->current(),
            "support" => $supportContact,
            "pending" => $overview["pending"],
            "resources" => $overview["resources"],
        ]);

    }

    protected function getTranslationNamespace(): string {

        return "System.Essentials.workspace";

    }

}
