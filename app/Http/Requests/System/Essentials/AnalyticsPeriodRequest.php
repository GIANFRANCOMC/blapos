<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Essentials;

use App\Http\Requests\System\Validation\{EssentialsFormLimits, SystemFormLimits};
use Carbon\{CarbonImmutable};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Validator};

abstract class AnalyticsPeriodRequest extends FormRequest {

    public function rules(): array {

        return [
            "from" => ["required", "date_format:Y-m-d"],
            "to" => ["required", "date_format:Y-m-d", "after_or_equal:from"],
            "branch_id" => ["nullable", "integer", "min:1"],
            "page" => ["sometimes", "integer", "min:1", "max:2147483647"],
        ];

    }

    public function attributes(): array {

        return ["from" => "Desde", "to" => "Hasta", "branch_id" => "Sucursal"];

    }

    public function messages(): array {

        $fields = EssentialsFormLimits::FORMS["analyticsPeriod"];

        return SystemFormLimits::messages("analyticsPeriod") + [
            "from.date_format" => "Ingresa una fecha válida.",
            "to.date_format" => "Ingresa una fecha válida.",
            "to.after_or_equal" => $fields["to"]["messages"]["afterOrEqual"],
        ];

    }

    public function withValidator(Validator $validator): void {

        $validator->after(function(Validator $validator): void {

            if($validator->errors()->hasAny(["from", "to"])) {
                return;
            }

            $from = CarbonImmutable::parse($this->input("from"), "UTC");
            $to = CarbonImmutable::parse($this->input("to"), "UTC");

            $days = SystemFormLimits::bound("analyticsPeriod", "to", "maxSpanDays");
            if($to->greaterThan($from->addDays($days - 1))) {
                $message = EssentialsFormLimits::FORMS["analyticsPeriod"]["to"]["messages"]["maxDate"];
                $validator->errors()->add("to", str_replace(":max", (string) $days, $message));
            }

        });

    }

}
