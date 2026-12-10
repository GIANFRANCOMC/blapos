<?php

declare(strict_types=1);

namespace App\Http\Controllers\System\Essentials;

use App\Http\Controllers\System\Base\{BaseController};
use App\Http\Requests\System\Essentials\Account\{UpdateAccountRequest};
use App\Models\System\Organizations\User;
use App\Services\System\Essentials\{AccountService};
use App\Services\System\Organizations\Companies\CompanyLogomarkService;
use App\Services\System\Tenancy\TenantCompanyContext;
use Illuminate\Contracts\View\{View};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};

final class AccountController extends BaseController {

    public function index(): View {

        return view("system.page", [
            "entry" => "resources/js/System/Pages/Essentials/account/main.js",
            "mountData" => ["endpoint" => route("account.data")],
        ]);

    }

    public function data(CompanyLogomarkService $logomarkService): JsonResponse {

        $account = $this->getAuthUser()->loadMissing("role", "identityDocumentType");
        $company = app(TenantCompanyContext::class)->get()->loadMissing("identityDocumentType");
        return response()->json([
            "account" => $this->accountData($account),
            "validation" => UpdateAccountRequest::validationContract(),
            "company" => [
                "name" => $company->legal_name ?: $company->commercial_name ?: "Empresa",
                "document_type" => $company->identityDocumentType?->name,
                "document_number" => $company->document_number,
                "logomark_url" => $logomarkService->url($company->logomark),
            ],
        ]);

    }

    public function update(UpdateAccountRequest $request, AccountService $accountService): RedirectResponse|JsonResponse {

        $account = $accountService->update($this->getAuthUser(), $request->validated());

        if($request->expectsJson()) {

            return response()->json([
                "bool" => true,
                "msg" => "Tus datos personales se actualizaron correctamente.",
                "account" => $this->accountData($account->loadMissing("role", "identityDocumentType")),
            ]);

        }

        return redirect()
            ->route("account.index")
            ->with("status", "Tus datos personales se actualizaron correctamente.");

    }

    private function accountData(User $account): array {

        return [
            "name" => $account->name,
            "document_type" => $account->identityDocumentType?->code,
            "document_number" => $account->document_number,
            "email" => $account->email,
            "phone_number" => $account->phone_number,
            "gender" => $account->gender,
            "birthdate" => $account->birthdate,
            "role" => $account->role?->name,
        ];

    }

    protected function getTranslationNamespace(): string {

        return "System.Essentials.account";

    }

}
