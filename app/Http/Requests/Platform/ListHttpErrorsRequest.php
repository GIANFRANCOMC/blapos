<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class ListHttpErrorsRequest extends HttpErrorReadRequest {

    protected function prepareForValidation(): void {

        foreach(["uuid", "date_from", "date_to", "cursor"] as $field) {

            if(is_string($this->input($field))) $this->merge([$field => trim($this->input($field))]);

        }

    }

    public function rules(): array {

        return [
            "uuid" => ["nullable", "uuid"],
            "code" => ["nullable", "integer", "between:400,599"],
            "date_from" => ["nullable", "date_format:Y-m-d"],
            "date_to" => array_filter(["nullable", "date_format:Y-m-d", $this->filled("date_from") ? "after_or_equal:date_from" : null]),
            "per_page" => ["nullable", "integer", "between:1,50"],
            "sort_direction" => ["nullable", "in:asc,desc"],
            "cursor" => ["nullable", "string", "max:4096"],
        ];

    }

    public function messages(): array {

        return [
            "uuid.uuid" => "Ingresa una referencia UUID válida.",
            "code.integer" => "Ingresa un código HTTP válido.",
            "code.between" => "El código debe estar entre 400 y 599.",
            "date_from.date_format" => "Ingresa una fecha válida.",
            "date_to.date_format" => "Ingresa una fecha válida.",
            "date_to.after_or_equal" => "La fecha final debe ser igual o posterior a la inicial.",
            "sort_direction.in" => "Selecciona un orden válido para la fecha.",
            "cursor.max" => "La página no es válida. Vuelve a buscar.",
        ];

    }

}
