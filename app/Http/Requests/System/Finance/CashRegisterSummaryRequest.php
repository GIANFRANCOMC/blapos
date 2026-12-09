<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Validation\{Rule};

final class CashRegisterSummaryRequest extends CashRegisterContextRequest {
    use CashFilterRules;

    public function rules(): array {
        return array_merge(parent::rules(), [
            "filter" => ["nullable", "array:search,status,user_id,payment_method_id,date_from,date_to"],
            "filter.search" => ["nullable", "string", SystemFormLimits::rule("cashRegisterFilters", "filter.search")],
            "filter.status" => ["nullable", Rule::in(["open", "closed", "canceled"])],
            "filter.user_id" => ["nullable", "integer", "min:1"],
            "filter.payment_method_id" => ["nullable", "integer", "min:1"],
            ...$this->cashDateFilterRules(),
            "cursor" => ["prohibited"],
            "page" => ["prohibited"],
            "per_page" => ["prohibited"],
        ]);
    }

    public function messages(): array {
        return array_merge(parent::messages(), SystemFormLimits::messages("cashRegisterFilters"), [
            "filter.array" => "Usa los filtros disponibles del resumen de esta caja.",
            "cursor.prohibited" => "El resumen incluye todo el periodo filtrado y no usa paginación.",
            "page.prohibited" => "El resumen incluye todo el periodo filtrado y no usa paginación.",
            "per_page.prohibited" => "El resumen incluye todo el periodo filtrado y no usa paginación.",
        ]);
    }
}
