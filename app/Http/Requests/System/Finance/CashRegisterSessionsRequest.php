<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Validation\{Rule};

final class CashRegisterSessionsRequest extends CashRegisterContextRequest {
    public function rules(): array {
        return array_merge(parent::rules(), [
            "filter" => ["nullable", "array:search,status,date_from,date_to,user_id,payment_method_id,sort_direction"],
            "filter.search" => ["nullable", "string", SystemFormLimits::rule("cashRegisterFilters", "filter.search")],
            "filter.sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "filter.status" => ["nullable", Rule::in(["open", "closed", "canceled"])],
            "filter.user_id" => ["nullable", "integer", "min:1"],
            "filter.payment_method_id" => ["nullable", "integer", "min:1"],
            "filter.date_from" => ["nullable", "date_format:Y-m-d"],
            "filter.date_to" => array_merge(["nullable", "date_format:Y-m-d"], $this->filled("filter.date_from") ? ["after_or_equal:filter.date_from"] : []),
            "cursor" => ["nullable", "string", "max:4096"],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "page" => ["prohibited"],
        ]);
    }

    public function messages(): array {
        return array_merge(parent::messages(), SystemFormLimits::messages("cashRegisterFilters"), [
            "filter.array" => "Usa los filtros disponibles del historial de esta caja.",
            "filter.date_to.after_or_equal" => "La fecha hasta debe ser igual o posterior a la fecha desde.",
            "filter.date_from.date_format" => "Ingresa una fecha desde válida.",
            "filter.date_to.date_format" => "Ingresa una fecha hasta válida.",
            "page.prohibited" => "Este historial usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
            "per_page.in" => "El historial muestra diez registros por consulta.",
        ]);
    }
}
