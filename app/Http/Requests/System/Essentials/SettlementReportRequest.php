<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Essentials;

use App\Http\Requests\System\Validation\{EssentialsFormLimits, SystemFormLimits};
use Illuminate\Foundation\Http\FormRequest;

final class SettlementReportRequest extends FormRequest {

    public function rules(): array {

        $fields = EssentialsFormLimits::FORMS["settlementReport"];

        return [
            "type" => ["required", "in:".implode(",", $fields["type"]["allowedValues"])],
            "scope" => ["nullable", "in:".implode(",", $fields["scope"]["allowedValues"])],
            "date_from" => ["nullable", "date"],
            "date_to" => ["nullable", "date", "after_or_equal:date_from"],
            "sort_direction" => ["nullable", "in:asc,desc"],
        ];

    }

    public function messages(): array {

        $fields = EssentialsFormLimits::FORMS["settlementReport"];

        return SystemFormLimits::messages("settlementReport") + [
            "type.in" => $fields["type"]["messages"]["allowedValues"],
            "scope.in" => $fields["scope"]["messages"]["allowedValues"],
            "date_from.date" => "Ingresa una fecha válida.",
            "date_to.date" => "Ingresa una fecha válida.",
            "date_to.after_or_equal" => $fields["date_to"]["messages"]["afterOrEqual"],
        ];

    }

}
