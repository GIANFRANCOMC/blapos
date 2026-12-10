<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Organizations\Branches\{BranchRestaurantLayoutService};

class BranchRestaurantLayoutRequest extends CompanyFormRequest {
    public function authorize(): bool {
        if(!parent::authorize()) return false;
        $action = match($this->method()) {
            "POST" => "create", "PATCH" => "update", default => "view"
        };
        if(!BranchRestaurantLayoutService::actions($this->user())[$action]) return false;
        $branchId = (int) $this->route("branchId");
        BranchRestaurantLayoutService::branch((int) $this->user()->id, $branchId);
        if($this->route("floorId") !== null) BranchRestaurantLayoutService::floor($branchId, (int) $this->route("floorId"));
        if($this->route("areaId") !== null) BranchRestaurantLayoutService::area($branchId, (int) $this->route("areaId"));
        if($this->route("tableId") !== null) BranchRestaurantLayoutService::table($branchId, (int) $this->route("tableId"));

        return true;
    }

    public function rules(): array {
        return [
            "company_id" => ["prohibited"], "tenant_id" => ["prohibited"], "branch_id" => ["prohibited"],
            "id" => ["prohibited"], "floor_id" => ["prohibited"], "area_id" => ["prohibited"], "table_id" => ["prohibited"], "service_station_id" => ["prohibited"],
            "companyId" => ["prohibited"], "tenantId" => ["prohibited"], "branchId" => ["prohibited"], "floorId" => ["prohibited"], "areaId" => ["prohibited"], "tableId" => ["prohibited"],
        ];
    }
}
