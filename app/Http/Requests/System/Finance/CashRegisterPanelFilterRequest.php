<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Validation\{Rule};

final class CashRegisterPanelFilterRequest extends CashRegisterContextRequest {
    public function rules(): array {
        $movements = $this->routeIs("cash_registers.movements", "cash_registers.movements.export");
        $keys = $movements ? "search,date_from,date_to,movement_type,payment_method_id,user_id,cash_session_id" : "search,status,date_from,date_to";
        $rules = array_merge(parent::rules(), [
            "filter" => ["nullable", "array:".$keys.",sort_direction"],
            "filter.search" => ["nullable", "string", SystemFormLimits::rule("cashRegisterFilters", "filter.search")],
            "filter.sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "filter.date_from" => ["nullable", "date_format:Y-m-d"],
            "filter.date_to" => array_merge(["nullable", "date_format:Y-m-d"], $this->filled("filter.date_from") ? ["after_or_equal:filter.date_from"] : []),
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "page" => ["prohibited"],
            "cursor" => ["nullable", "string", "max:4096"],
        ]);
        if($movements) {
            $rules["filter.movement_type"] = ["nullable", Rule::in(["opening", "sale", "purchase", "income", "expense", "withdrawal", "adjustment", "closing"])];
            foreach(["payment_method_id", "user_id", "cash_session_id"] as $field) $rules["filter.".$field] = ["nullable", "integer", "min:1"];
        }else {
            $rules["filter.status"] = ["nullable", Rule::in(["active", "canceled"])];
        }

        return $rules;
    }

    public function messages(): array {
        return array_merge(parent::messages(), SystemFormLimits::messages("cashRegisterFilters"), [
            "filter.array" => "Usa los filtros disponibles de esta sección de la caja.",
            "filter.date_to.after_or_equal" => "La fecha hasta debe ser igual o posterior a la fecha desde.",
            "page.prohibited" => "Esta tabla usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
            "per_page.in" => "La ficha muestra diez registros por consulta.",
        ]);
    }
}
