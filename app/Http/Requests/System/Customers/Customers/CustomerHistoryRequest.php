<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Customers\Customers\{CustomerHistoryService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Validation\{Rule};

final class CustomerHistoryRequest extends CompanyFormRequest {

    public function authorize(): bool {

        return parent::authorize() && RolePermissionService::canAccessRoute($this->user(), "customers.history", "GET");

    }

    public function rules(): array {

        return [
            "type" => ["nullable", Rule::in(CustomerHistoryService::TYPES)],
            "period_type" => ["nullable", Rule::in(CustomerHistoryService::PERIODS)],
            "start_date" => ["nullable", "required_if:period_type,custom", "prohibited_unless:period_type,custom", "date_format:Y-m-d"],
            "end_date" => ["nullable", "required_if:period_type,custom", "prohibited_unless:period_type,custom", "date_format:Y-m-d", "after_or_equal:start_date"],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "sort_direction" => ["sometimes", Rule::in(["asc", "desc"])],
            "cursor" => $this->routeIs("customers.historySummary") ? ["prohibited"] : ["nullable", "string", "max:4096"],
            "company_id" => ["prohibited"],
            "tenant_id" => ["prohibited"],
            "customer_id" => ["prohibited"],
            "customer_document_number" => ["prohibited"],
            "options" => ["prohibited"],
        ];

    }

    public function messages(): array {

        return [
            "end_date.after_or_equal" => "La fecha final no puede ser anterior a la inicial.",
            "start_date.required_if" => "Selecciona la fecha inicial.",
            "end_date.required_if" => "Selecciona la fecha final.",
            "period_type.in" => "Selecciona un periodo válido.",
            "type.in" => "Selecciona un tipo de actividad válido.",
        ];

    }

}
