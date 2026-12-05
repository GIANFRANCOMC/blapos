<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Finance\{CashRegisterAccess};

/** The cash register in the URL is the only authority for a profile operation. */
class CashRegisterContextRequest extends CompanyFormRequest {
    public function authorize(): bool {
        if(!parent::authorize()) return false;
        CashRegisterAccess::findVisible((int) $this->user()->id, (int) $this->route("id"));

        return true;
    }

    public function rules(): array {
        return [
            "cash_register_id" => ["prohibited"],
            "register_id" => ["prohibited"],
            "branch_id" => ["prohibited"],
            "tenant_id" => ["prohibited"],
            "company_id" => ["prohibited"],
            "cash_source" => ["prohibited"],
        ];
    }

    public function filters(): array {
        return array_filter($this->validated("filter", []) ?? [], fn($value) => $value !== null && $value !== "");
    }
}
