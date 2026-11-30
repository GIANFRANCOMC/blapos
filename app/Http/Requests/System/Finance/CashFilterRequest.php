<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use Illuminate\Validation\{Rule};

final class CashFilterRequest extends CompanyFormRequest {

    public function rules(): array {

        $rules = [
            "filter" => ["nullable", "array"],
            "filter.search" => ["nullable", "string", "max:120"],
            "filter.branch_id" => ["nullable", "integer", "min:1"],
            "filter.cash_register_id" => ["nullable", "integer", "min:1"],
            "filter.cash_session_id" => ["nullable", "integer", "min:1"],
            "filter.payment_method_id" => ["nullable", "integer", "min:1"],
            "filter.user_id" => ["nullable", "integer", "min:1"],
            "filter.status" => ["nullable", Rule::in(["open", "closed", "canceled"])],
            "filter.movement_type" => ["nullable", Rule::in(["opening", "sale", "purchase", "income", "expense", "withdrawal", "adjustment", "closing"])],
            "filter.date_from" => ["nullable", "date_format:Y-m-d"],
            "filter.date_to" => array_merge(["nullable", "date_format:Y-m-d"], $this->filled("filter.date_from") ? ["after_or_equal:filter.date_from"] : []),
            "per_page" => ["nullable", "integer", "min:1", "max:100"],
            "page" => ["nullable", "integer", "min:1"],
        ];

        if(in_array($this->route()?->getName(), ["cash_sessions.list", "cash_movements.list"], true)) {

            $rules["page"] = ["prohibited"];
            $rules["cursor"] = ["nullable", "string", "max:4096"];

        }

        return $rules;

    }

    public function filters(): array {

        return array_filter($this->validated("filter", []) ?? [], fn($value) => $value !== null && $value !== "");

    }

    public function messages(): array {

        return array_merge(parent::messages(), [
            "filter.date_to.after_or_equal" => "La fecha hasta debe ser igual o posterior a la fecha desde.",
            "filter.date_from.date_format" => "Ingresa una fecha desde válida.",
            "filter.date_to.date_format" => "Ingresa una fecha hasta válida.",
            "page.prohibited" => "Este listado usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
        ]);

    }

}
