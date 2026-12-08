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

        return PlatformFormFields::rules(PlatformFormFields::HTTP_FILTERS, $this->filled("date_from"));

    }

    public function messages(): array {

        return PlatformFormFields::messages(PlatformFormFields::HTTP_FILTERS);

    }

}
