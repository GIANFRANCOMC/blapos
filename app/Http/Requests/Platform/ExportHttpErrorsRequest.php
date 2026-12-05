<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class ExportHttpErrorsRequest extends HttpErrorReadRequest {

    protected function prepareForValidation(): void {

        foreach(["uuid", "date_from", "date_to"] as $field) {

            if(is_string($this->input($field))) $this->merge([$field => trim($this->input($field))]);

        }

    }

    public function rules(): array {

        return ["uuid" => ["nullable", "uuid"], "code" => ["nullable", "integer", "between:400,599"],
            "date_from" => ["nullable", "date_format:Y-m-d"],
            "date_to" => array_filter(["nullable", "date_format:Y-m-d", $this->filled("date_from") ? "after_or_equal:date_from" : null]),
            "sort_direction" => ["nullable", "in:asc,desc"]];

    }

    public function messages(): array {

        return (new ListHttpErrorsRequest)->messages();

    }

}
