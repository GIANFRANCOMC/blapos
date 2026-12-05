<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Models\System\Customers\{Subscription};
use App\Models\System\Organizations\{BookComplaint};
use App\Rules\System\Defaults\{ExistsInTenant};
use Illuminate\Validation\{Rule};

final class ListCustomerRelatedRecordsRequest extends CustomerRelatedRequest {
    public function rules(): array {
        $model = $this->resource() === "subscriptions" ? Subscription::class : BookComplaint::class;

        return parent::rules() + [
            "status" => ["nullable", Rule::in(["all", ...array_column($model::getStatuses(), "code")])],
            "type" => ["nullable", Rule::in(["all", ...array_column($model::getTypes(), "code")])],
            "branch_id" => ["nullable", "integer", new ExistsInTenant("branches")],
            "start_date" => ["nullable", "date_format:Y-m-d"],
            "end_date" => ["nullable", "date_format:Y-m-d", Rule::when($this->filled("start_date"), ["after_or_equal:start_date"])],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "sort_direction" => ["sometimes", Rule::in(["asc", "desc"])],
            "cursor" => ["nullable", "string", "max:4096"],
        ];
    }

    public function messages(): array {
        return parent::messages() + ["end_date.after_or_equal" => "La fecha final no puede ser anterior a la inicial.",
            "status.in" => "Selecciona un estado válido.", "type.in" => "Selecciona un tipo válido.",
            "start_date.date_format" => "Ingresa una fecha inicial válida.", "end_date.date_format" => "Ingresa una fecha final válida."];
    }
}
