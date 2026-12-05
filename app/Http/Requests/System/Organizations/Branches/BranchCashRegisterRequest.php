<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Finance\{CashWorkspaceRequest};
use App\Services\System\Organizations\Branches\{BranchCashRegisterService};

class BranchCashRegisterRequest extends CashWorkspaceRequest {
    public function authorize(): bool {
        if(!parent::authorize()) return false;
        $action = match($this->method()) {
            "POST" => "create", "PATCH" => "update", default => "view"
        };
        if(!BranchCashRegisterService::actions($this->user())[$action]) return false;
        $branch = (int) $this->route("branchId");
        BranchCashRegisterService::branch((int) $this->user()->id, $branch);
        if($this->route("registerId") !== null) BranchCashRegisterService::register((int) $this->user()->id, $branch, (int) $this->route("registerId"));

        return true;
    }
}
