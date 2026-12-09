<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Validation\{Rule};

final class CashRegisterSessionsRequest extends CashRegisterContextRequest {
    use CashFilterRules;

    public function rules(): array {
        return array_merge(parent::rules(), [
            "filter" => ["nullable", "array:search,status,date_from,date_to,user_id,payment_method_id,sort_direction"],
            "filter.search" => ["nullable", "string", SystemFormLimits::rule("cashRegisterFilters", "filter.search")],
            "filter.sort_direction" => ["nullable", Rule::in(["asc", "desc"])],
            "filter.status" => ["nullable", Rule::in(["open", "closed", "canceled"])],
            "filter.user_id" => ["nullable", "integer", "min:1"],
            "filter.payment_method_id" => ["nullable", "integer", "min:1"],
            ...$this->cashDateFilterRules(),
            "cursor" => ["nullable", "string", "max:4096"],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "page" => ["prohibited"],
        ]);
    }

    public function messages(): array {
        $messages = SystemFormLimits::messages("cashRegisterFilters");

        return array_merge(parent::messages(), $messages, [
            "filter.array" => "Usa los filtros disponibles del historial de esta caja.",
            "filter.date_from.date_format" => $messages["filter.date_from.date"],
            "filter.date_to.date_format" => $messages["filter.date_to.date"],
            "page.prohibited" => "Este historial usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
            "per_page.in" => "El historial muestra diez registros por consulta.",
        ]);
    }
}
