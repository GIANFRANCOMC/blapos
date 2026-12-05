<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};

/** The active connection is the only company/tenant authority for the shared cash workspace. */
class CashWorkspaceRequest extends CompanyFormRequest {
    public function rules(): array {
        return [
            "company_id" => ["prohibited"],
            "tenant_id" => ["prohibited"],
            "register_id" => ["prohibited"],
            "cash_register_id" => ["prohibited"],
            "branch_id" => ["prohibited"],
            "cash_session_id" => ["prohibited"],
            "cash_source" => ["prohibited"],
        ];
    }

    public function filters(): array {
        return array_filter($this->validated("filter", []) ?? [], fn($value) => $value !== null && $value !== "");
    }
}
