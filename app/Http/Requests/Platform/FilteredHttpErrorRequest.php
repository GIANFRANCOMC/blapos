<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

abstract class FilteredHttpErrorRequest extends HttpErrorReadRequest {

    protected const TRIMMED_INPUTS = ["uuid", "date_from", "date_to"];

    public function rules(): array {

        return PlatformFormFields::rules(PlatformFormFields::HTTP_FILTERS, $this->filled("date_from"));

    }

    public function messages(): array {

        return PlatformFormFields::messages(PlatformFormFields::HTTP_FILTERS);

    }

}
