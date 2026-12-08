<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Validation\{Rule};

final class CashWorkspaceFilterRequest extends CashWorkspaceRequest {
    public function rules(): array {
        $expenses = $this->routeIs("cash_registers.workspace.expenses");
        $keys = $expenses ? "search,status,branch_id,cash_source,date_from,date_to" : "search,branch_id,cash_register_id,cash_session_id,user_id,payment_method_id,movement_type,date_from,date_to";
        $rules = array_merge(parent::rules(), [
            "filter" => ["nullable", "array:".$keys.",sort_direction"],
            "filter.search" => ["nullable", "string", SystemFormLimits::rule("cashRegisterFilters", "filter.search")],
            "filter.sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "filter.branch_id" => ["nullable", "integer", "min:1"],
            "filter.date_from" => ["nullable", "date_format:Y-m-d"],
            "filter.date_to" => array_merge(["nullable", "date_format:Y-m-d"], $this->filled("filter.date_from") ? ["after_or_equal:filter.date_from"] : []),
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "page" => ["prohibited"],
            "cursor" => ["nullable", "string", "max:4096"],
        ]);
        if($expenses) {
            $rules["filter.status"] = ["nullable", Rule::in(["active", "canceled"])];
            $rules["filter.cash_source"] = ["nullable", Rule::in(["register", "unlinked"])];
        }else {
            $rules["filter.movement_type"] = ["nullable", Rule::in(["opening", "sale", "purchase", "income", "expense", "withdrawal", "adjustment", "closing"])];
            foreach(["cash_register_id", "cash_session_id", "user_id", "payment_method_id"] as $field) $rules["filter.".$field] = ["nullable", "integer", "min:1"];
        }

        return $rules;
    }

    public function messages(): array {
        return array_merge(parent::messages(), SystemFormLimits::messages("cashRegisterFilters"), [
            "filter.array" => "Usa los filtros disponibles de Movimientos.",
            "filter.date_to.after_or_equal" => "La fecha hasta debe ser igual o posterior a la fecha desde.",
            "per_page.in" => "La tabla muestra diez registros por consulta.",
            "page.prohibited" => "Esta tabla usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
        ]);
    }
}
