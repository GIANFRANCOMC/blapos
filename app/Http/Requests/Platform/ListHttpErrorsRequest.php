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
            ...PlatformFormFields::rules(PlatformFormFields::HTTP_FILTERS, $this->filled("date_from")),
            "per_page" => ["nullable", "integer", "between:1,50"],
            "cursor" => ["nullable", "string", "max:4096"],
        ];

    }

    public function messages(): array {

        return PlatformFormFields::messages(PlatformFormFields::HTTP_FILTERS) + ["cursor.max" => "La página no es válida. Vuelve a buscar."];

    }

}
